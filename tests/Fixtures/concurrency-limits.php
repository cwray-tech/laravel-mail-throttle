<?php

return [
    'windows' => [
        ['max' => 3, 'seconds' => 0.2],
        ['max' => 5, 'seconds' => 0.5],
        // never reached: keeps every send in the sorted set for inspection
        ['max' => 100_000, 'seconds' => 3600],
    ],
];
