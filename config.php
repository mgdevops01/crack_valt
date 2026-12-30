<?php
declare(strict_types=1);

/* Show all PHP errors so we can spot mistakes while developing. */
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

/* =========================================================
   Crack the Vault — configuration
   Database settings and game settings live in this one file.
   ========================================================= */

/* Database connection details for PostgreSQL (used with PDO - disabled for pg_connect migration). */
/* define('DB_DSN', 'pgsql:host=localhost;port=5432;dbname=crack_the_vault'); */
/* define('DB_USER', 'postgres'); */
/* define('DB_PASS', 'heartcode'); */

/* Database connection details for PostgreSQL (used with pg_connect). */
define('DB_HOST', 'localhost');
define('DB_PORT', '5432');
define('DB_NAME', 'crack_the_vault');
define('DB_USER', 'postgres');
define('DB_PASS', 'heartcode');

define(
    'DB_CONN_STR',
    sprintf(
        'host=%s port=%s dbname=%s user=%s password=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_USER,
        DB_PASS
    )
);

/* Scoring rules: 100 points for opening a vault, plus 20 points
   for every attempt left over. */
define('BASE_POINTS', 100);
define('POINTS_PER_UNUSED_ATTEMPT', 20);

/* "Remember my username" cookie lasts for 30 days. */
define('REMEMBER_COOKIE_LIFETIME', 30 * 24 * 60 * 60);

/* Key used to store a one-time flash message in the session. */
define('FLASH_KEY', 'ctv_flash');

/* Level settings for levels 1 to 3.
   Each level has an upper limit (the biggest possible secret number)
   and the number of attempts allowed. */
$LEVELS = [
    1 => ['upper' => 10,  'attempts' => 4],
    2 => ['upper' => 50,  'attempts' => 6],
    3 => ['upper' => 100, 'attempts' => 7],
];

/* If something unexpected goes wrong, show a friendly error page
   instead of raw error messages (which could leak secrets). */
// set_exception_handler(function (\Throwable $e) {
//     http_response_code(500);
//     echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Error · Crack the Vault</title><link rel="stylesheet" href="css/style.css"></head><body><main class="container"><section class="page-head"><h1>Something went wrong</h1><p>A server error occurred. Please try again later.</p></section></main></body></html>';
//     exit;
// });


set_exception_handler(function (\Throwable $e) {
    echo '<pre>' . $e->getMessage() . '</pre>';
    exit;
});