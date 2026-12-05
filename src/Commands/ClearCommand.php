<?php

namespace CwrayTech\MailThrottle\Commands;

use Illuminate\Console\Command;
use CwrayTech\MailThrottle\MailThrottle;

class ClearCommand extends Command
{
    protected $signature = 'mail-throttle:clear {limiter? : Only clear this limiter}';

    protected $description = 'Forget recorded sends so the mail throttle budget starts empty';

    public function handle(MailThrottle $throttle): int
    {
        $names = $this->argument('limiter')
            ? [$this->argument('limiter')]
            : array_keys($throttle->limiters());

        foreach ($names as $name) {
            $throttle->clear($name);
            $this->components->info("Cleared mail throttle limiter [{$name}].");
        }

        return self::SUCCESS;
    }
}
