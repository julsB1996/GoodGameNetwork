<?php
/**
 * Database and app settings — adjust MySQL user/password for your XAMPP install.
 */
return [
    'base_url' => '/isp-job-order',
    'mail' => [
        // Used by PHP mail() for invitation emails.
        // Change these to match your environment.
        'from' => 'no-reply@example.com',
        'from_name' => 'ISP Job Order',
    ],
    'db' => [
        'host' => '127.0.0.1',
        'name' => 'isp_job_order',
        'user' => 'root',
        'pass' => '',
        'charset' => 'utf8mb4',
    ],
    'app_name' => 'Good Game Network',
    // Optional default logo path (relative to project root). Admin can upload via Settings.
    'company_logo' => '',
    // Public landing page defaults (admin can override in Settings).
    'contact_phone' => '09171234567',
    'facebook_url' => 'https://www.facebook.com/GoodGameNetwork',
];
