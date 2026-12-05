<?php

namespace CwrayTech\MailThrottle\Commands;

use Illuminate\Console\Command;
use CwrayTech\MailThrottle\MailThrottle;

class StatusCommand extends Command
{
    protected $signature = 'mail-throttle:status {limiter? : Only show this limiter}';

    protected $description = 'Show how much of each mail throttle budget is in use right now';

    public function handle(MailThrottle $throttle): int
    {
        if (! $throttle->enabled()) {
            $this->components->warn('Mail throttling is disabled (MAIL_THROTTLE_ENABLED=false).');
        }

        $limiters = $this->argument('limiter')
            ? [$this->argument('limiter') => $throttle->limiter($this->argument('limiter'))]
            : $throttle->limiters();

        foreach ($limiters as $name => $limiter) {
            $rows = array_map(fn (array $usage) => [
                'per '.$usage['window']->label(),
                $usage['used'],
                $usage['window']->max,
                max(0, $usage['window']->max - $usage['used']),
            ], $throttle->usage($limiter));

            $this->components->twoColumnDetail("<fg=green;options=bold>{$name}</>", 'next slot in '.$throttle->availableIn($limiter).' ms');
            $this->table(['Window', 'Used', 'Limit', 'Remaining'], $rows);
        }

        return self::SUCCESS;
    }
}
