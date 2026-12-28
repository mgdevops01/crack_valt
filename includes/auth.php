<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/* Start the PHP session if it has not started yet.
   We mark cookies as HttpOnly and SameSite=Lax for basic security. */
function auth_start(): void {
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', 'Lax');
        session_start();
    }
}

/* Return true if a user is currently logged in. */
function is_logged_in(): bool {
    return !empty($_SESSION['user_id'] ?? null);
}

/* Return the logged-in user's id, or null if nobody is logged in. */
function get_user_id(): ?int {
    return (int) ($_SESSION['user_id'] ?? null);
}

/* Return the logged-in user's username. */
function get_username(): string {
    return (string) ($_SESSION['username'] ?? '');
}

/* Send the user to login.php if they are not logged in.
   This protects pages that should only be seen by logged-in users. */
function require_login(): void {
    auth_start();
    if (!is_logged_in()) {
        header('Location: login.php');
        exit;
    }
}

/* Send the user to game.php if they are already logged in.
   This stops logged-in users from seeing the login or register page. */
function require_guest(): void {
    auth_start();
    if (is_logged_in()) {
        header('Location: game.php');
        exit;
    }
}

/* Save a flash message in the session so it can be shown once
   on the next page load (for example after registering or logging out). */
function set_flash(string $message): void {
    auth_start();
    $_SESSION[FLASH_KEY] = $message;
}

/* Read the flash message and remove it from the session so it
   is shown only one time.
 *
 * @return string|null
 */
function get_flash(): ?string {
    auth_start();
    $message = $_SESSION[FLASH_KEY] ?? null;
    unset($_SESSION[FLASH_KEY]);
    return $message;
}
