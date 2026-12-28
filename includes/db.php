<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

/**
 * Open a PDO connection to PostgreSQL.
 * Exceptions are enabled (SR7). Emulated prepares are disabled so real
 * prepared statements are used (SR1).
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
