<?php

use CwrayTech\MailThrottle\Limiter\Window;
use CwrayTech\MailThrottle\Tests\TestCase;

uses(TestCase::class)->in('Feature');

/**
 * Assert that no window ever contains more sends than it allows.
 *
 * @param  list<int>  $timestamps  ms
 * @param  list<Window>  $windows
 */
function assertWithinLimits(array $timestamps, array $windows): void
{
    sort($timestamps);

    foreach ($windows as $window) {
        foreach ($timestamps as $i => $start) {
            $inWindow = count(array_filter(
                $timestamps,
                fn ($t) => $t >= $start && $t < $start + $window->milliseconds,
            ));

            expect($inWindow)->toBeLessThanOrEqual(
                $window->max,
                "Window of {$window->milliseconds}ms starting at send #{$i} holds {$inWindow} sends (max {$window->max}).",
            );
        }
    }
}
