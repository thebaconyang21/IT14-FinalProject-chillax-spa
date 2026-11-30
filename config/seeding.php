<?php

return [
    'initial_accounts' => [
        'admin' => [
            'name' => env('INITIAL_ADMIN_NAME', 'Spa Administrator'),
            'username' => env('INITIAL_ADMIN_USERNAME', 'admin'),
            'email' => env('INITIAL_ADMIN_EMAIL'),
            'password' => env('INITIAL_ADMIN_PASSWORD'),
        ],
        'cashier' => [
            'name' => env('INITIAL_CASHIER_NAME', 'Spa Cashier'),
            'username' => env('INITIAL_CASHIER_USERNAME', 'cashier'),
            'email' => env('INITIAL_CASHIER_EMAIL'),
            'password' => env('INITIAL_CASHIER_PASSWORD'),
        ],
    ],
];
