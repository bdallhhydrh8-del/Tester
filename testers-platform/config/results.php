<?php

return [
    'per_page' => 20,
    'summary_delay_seconds' => 60,

    // FR-R3 obstacle level (assumption A14). PLACEHOLDERS: agree the values with the team.
    // A task's average time divided by the average of the project's OTHER tasks:
    // >= very_high_ratio -> "very_high", >= medium_ratio -> "medium", else "normal".
    'obstacle' => ['medium_ratio' => 1.25, 'very_high_ratio' => 2.0],
];
