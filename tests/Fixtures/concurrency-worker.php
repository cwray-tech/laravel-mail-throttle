<?php

/*
 * Concurrency worker: reserves $sends slots from a shared Redis limiter as
 * fast as it can, the way a busy queue worker would.
 *
 * Usage: php concurrency-worker.php <port> <prefix> <sends> <start-at-microtime>
 */

use Illuminate\Contracts\Redis\Factory;
use Illuminate\Redis\Connections\PhpRedisConnection;
use CwrayTech\MailThrottle\Limiter\LimiterConfig;
use CwrayTech\MailThrottle\Limiter\RedisSlidingWindowLimiter;

require __DIR__.'/../../vendor/autoload.php';

[, $port, $prefix, $sends, $startAt] = $argv;

$client = new Redis;
$client->connect('127.0.0.1', (int) $port);

$factory = new class(new PhpRedisConnection($client)) implements Factory
{
    public function __construct(private $connection) {}

    public function connection($name = null)
    {
        return $this->connection;
    }
};

$limiter = new RedisSlidingWindowLimiter($factory, null, $prefix);
$config = LimiterConfig::fromArray('concurrency', require __DIR__.'/concurrency-limits.php');

// Line every worker up so they all start hammering at once.
while (microtime(true) < (float) $startAt) {
    usleep(500);
}

for ($i = 0; $i < (int) $sends; $i++) {
    while (($wait = $limiter->attempt($config)) > 0) {
        usleep(($wait + random_int(0, 5)) * 1000);
    }
}
