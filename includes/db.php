<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

/**
 * Open a connection to the PostgreSQL database using PDO.
 *
 * We turn on exceptions so database errors are easy to catch,
 * and we turn off emulated prepares so real prepared statements
 * are used (this protects against SQL injection).
 *
 * @return PDO
 */
function db_connect(): PDO {
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    return new PDO(DB_DSN, DB_USER, DB_PASS, $options);
}
