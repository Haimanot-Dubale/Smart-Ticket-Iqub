<?php

return [
    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),
        'url' => env('SMS_URL', 'https://api.afromessage.com/api/send'),
        'token' => env('SMS_TOKEN'),
        'identifier' => env('SMS_IDENTIFIER'),
        'sender' => env('SMS_SENDER'),
    ],
    'admin' => [
        'username' => env('ADMIN_USERNAME', 'superadmin'),
        'password' => env('ADMIN_PASSWORD'),
    ],
];
