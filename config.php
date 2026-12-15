<?php
/**
 * Esru Apartment and Building Rent Management System — configuration
 * Edit these values to match your hosting.
 */
return [
    'db' => [
        'host' => 'localhost',
        'name' => 'esru_rent',
        'user' => 'root',
        'pass' => '',
        'port' => 3306,
    ],

    // Full URL path where the app lives, no trailing slash.
    // '' if installed at the domain root, '/esru' if in a sub-folder.
    'base_url' => '',

    'app_name'  => 'Esru Apartment and Building Rent Management System',
    'short_name'=> 'Esru Rent',
    'currency'  => 'ETB',
    'timezone'  => 'Africa/Addis_Ababa',

    // Max upload size for screenshots (bytes)
    'max_upload' => 5 * 1024 * 1024,

    // SMS (optional). Works with most Ethiopian SMS gateways that accept an HTTP POST.
    // Leave 'enabled' => false until you have an account; messages are then written to uploads/sms.log
    'sms' => [
        'enabled'  => false,
        'url'      => '',            // provider API endpoint
        'token'    => '',            // API key / bearer token
        'sender'   => '',            // approved sender name
        'to_field' => 'to',          // field names the provider expects
        'msg_field'=> 'message',
    ],
];
