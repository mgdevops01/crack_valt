<?php
declare(strict_types=1);

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

/* =========================================================
   Crack the Vault — configuration
   Database credentials and level settings live here only.
   ========================================================= */

/* Database (PostgreSQL via PDO) */
define('DB_DSN', 'pgsql:host=localhost;port=5432;dbname=crack_the_vault');
define('DB_USER', 'postgres');
define('DB_PASS', 'postgres');

/* Scoring constants (CQ3: no magic numbers in page files) */
define('BASE_POINTS', 100);
define('POINTS_PER_UNUSED_ATTEMPT', 20);

/* "Remember my username" cookie lifetime: 30 days (CQ3, FR7) */
define('REMEMBER_COOKIE_LIFETIME', 30 * 24 * 60 * 60);

/* Session flash message key */
define('FLASH_KEY', 'ctv_flash');

/* Level settings: levels 1 to 3 are defined here as an associative array.
   From level 4 onward, upper limit and attempts are calculated with the
   formula in game_functions.php (Section 3.1). */
$LEVELS = [
    1 => ['upper' => 10,  'attempts' => 4],
    2 => ['upper' => 50,  'attempts' => 6],
    3 => ['upper' => 100, 'attempts' => 7],
];

/* SR7: convert uncaught exceptions (including PDO) into a generic message
   so SQL errors and file paths never leak to the browser. */
set_exception_handler(function (\Throwable $e) {
    http_response_code(500);
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Error · Crack the Vault</title><link rel="stylesheet" href="css/style.css"></head><body><main class="container"><section class="page-head"><h1>Something went wrong</h1><p>A server error occurred. Please try again later.</p></section></main></body></html>';
    exit;
});
