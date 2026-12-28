<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/**
 * Start the session with secure cookie settings if it has not started yet.
 */
function auth_start(): void {
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', 'Lax');
        session_start();
    }
}

/**
 * @return bool True if a user is logged in.
 */
function is_logged_in(): bool {
    return !empty($_SESSION['user_id'] ?? null);
}

/**
 * @return int|null The logged-in user's id, or null.
 */
function get_user_id(): ?int {
    return (int) ($_SESSION['user_id'] ?? null);
}

/**
 * @return string The logged-in user's username.
 */
function get_username(): string {
    return (string) ($_SESSION['username'] ?? '');
}

/**
 * Redirect unauthenticated visitors to login.php (FR8).
 */
function require_login(): void {
    auth_start();
    if (!is_logged_in()) {
        header('Location: login.php');
        exit;
    }
}

/**
 * Redirect already-logged-in users to game.php (FR9).
 */
function require_guest(): void {
    auth_start();
    if (is_logged_in()) {
        header('Location: game.php');
        exit;
    }
}

/**
 * Store a one-time flash message in the session.
 */
function set_flash(string $message): void {
    auth_start();
    $_SESSION[FLASH_KEY] = $message;
}

/**
 * Retrieve and consume the flash message.
 *
 * @return string|null
 */
function get_flash(): ?string {
    auth_start();
    $message = $_SESSION[FLASH_KEY] ?? null;
    unset($_SESSION[FLASH_KEY]);
    return $message;
}
