<?php
/**
 * Loaded first by every page and API endpoint.
 * Each entry point defines APP_DEPTH (how many folders below the site root it lives)
 * before requiring this file, so links can be built correctly from any folder.
 */
declare(strict_types=1);

define('BMC', true);
define('BMC_ROOT', dirname(__DIR__));

if (!is_file(__DIR__ . '/config.php')) {
    http_response_code(500);
    exit('Missing includes/config.php. Copy it back from the project files.');
}
require __DIR__ . '/config.php';

date_default_timezone_set(APP_TIMEZONE);
if (function_exists('mb_internal_encoding')) {
    mb_internal_encoding('UTF-8');
}

require __DIR__ . '/helpers.php';
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';
