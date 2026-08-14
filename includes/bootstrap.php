<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$config = require dirname(__DIR__) . '/config/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/media.php';
require_once __DIR__ . '/inventory.php';
require_once __DIR__ . '/billing.php';
require_once __DIR__ . '/auth.php';
