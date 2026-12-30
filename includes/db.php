<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

/**
 * Open a connection to the PostgreSQL database using the native pgsql extension.
 *
 * @return resource|null
 */
function db_connect() {
    $conn = pg_connect(DB_CONN_STR);

    if (!$conn) {
        die('Database connection failed.');
    }

    return $conn;
}
