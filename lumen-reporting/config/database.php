<?php
return [
    'default' => env('DB_CONNECTION', 'sqlite'),
    'connections' => [
        'sqlite' => [
            'driver' => 'sqlite',
            'database' => env('DB_DATABASE', __DIR__.'/../database/reporting.sqlite'),
            'prefix' => '',
            'foreign_key_constraints' => true,
        ],
    ],
];
