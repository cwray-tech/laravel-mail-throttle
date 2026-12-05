<?php

namespace CwrayTech\MailThrottle\Limiter;

use Illuminate\Contracts\Redis\Factory as RedisFactory;
use Illuminate\Redis\Connections\Connection;

/**
 * Strict sliding-window-log limiter backed by one Redis sorted set per limiter.
 *
 * Every check-and-reserve runs in a single Lua script, so any number of
 * workers on any number of servers can share a limiter without races. The
 * clock is Redis' own TIME, so PHP servers with drifting clocks agree.
 */
class RedisSlidingWindowLimiter implements RateLimiter
{
    /**
     * KEYS[1]  sorted set: member = unique id, score = send time (ms)
     * ARGV[1]  1 = reserve a slot when one is free, 0 = only check
     * ARGV[2]  unique member id for this send
     * ARGV[3]  longest window (ms)
     * ARGV[4…] pairs of: max, window length (ms)
     *
     * Returns 0 when a slot is free (and reserved, if asked), otherwise the
     * milliseconds until one may be free.
     */
    public const SCRIPT = <<<'LUA'
local time = redis.call('TIME')
local now = tonumber(time[1]) * 1000 + math.floor(tonumber(time[2]) / 1000)
local longest = tonumber(ARGV[3])

redis.call('ZREMRANGEBYSCORE', KEYS[1], '-inf', now - longest)

local wait = 0
for i = 4, #ARGV, 2 do
    local max = tonumber(ARGV[i])
    local length = tonumber(ARGV[i + 1])
    local start = '(' .. (now - length)
    local count = redis.call('ZCOUNT', KEYS[1], start, '+inf')

    if count >= max then
        local blocking = redis.call('ZRANGEBYSCORE', KEYS[1], start, '+inf', 'WITHSCORES', 'LIMIT', count - max, 1)
        local until_free = tonumber(blocking[2]) + length - now
        if until_free > wait then
            wait = until_free
        end
    end
end

if wait > 0 then
    return wait
end

if ARGV[1] == '1' then
    redis.call('ZADD', KEYS[1], now, ARGV[2])
    redis.call('PEXPIRE', KEYS[1], longest)
end

return 0
LUA;

    /**
     * Returns the count of entries in each window, in the order given.
     */
    public const USAGE_SCRIPT = <<<'LUA'
local time = redis.call('TIME')
local now = tonumber(time[1]) * 1000 + math.floor(tonumber(time[2]) / 1000)
local counts = {}
for i = 1, #ARGV do
    counts[i] = redis.call('ZCOUNT', KEYS[1], '(' .. (now - tonumber(ARGV[i])), '+inf')
end
return counts
LUA;

    public function __construct(
        protected RedisFactory $redis,
        protected ?string $connection = null,
        protected string $prefix = 'mail-throttle',
    ) {}

    public function attempt(LimiterConfig $limiter): int
    {
        return $this->run($limiter, reserve: true);
    }

    public function availableIn(LimiterConfig $limiter): int
    {
        return $this->run($limiter, reserve: false);
    }

    public function usage(LimiterConfig $limiter): array
    {
        $lengths = array_map(fn (Window $w) => $w->milliseconds, $limiter->windows);

        $counts = $this->connection()->eval(self::USAGE_SCRIPT, 1, $this->key($limiter), ...$lengths);

        return array_map(
            fn (Window $window, $count) => ['window' => $window, 'used' => (int) $count],
            $limiter->windows,
            array_values((array) $counts),
        );
    }

    public function clear(LimiterConfig $limiter): void
    {
        $this->connection()->del($this->key($limiter));
    }

    protected function run(LimiterConfig $limiter, bool $reserve): int
    {
        $arguments = [$reserve ? '1' : '0', bin2hex(random_bytes(10)), $limiter->longestWindowMs()];

        foreach ($limiter->windows as $window) {
            $arguments[] = $window->max;
            $arguments[] = $window->milliseconds;
        }

        return (int) $this->connection()->eval(self::SCRIPT, 1, $this->key($limiter), ...$arguments);
    }

    protected function key(LimiterConfig $limiter): string
    {
        return "{$this->prefix}:{$limiter->name}";
    }

    protected function connection(): Connection
    {
        return $this->redis->connection($this->connection);
    }
}
