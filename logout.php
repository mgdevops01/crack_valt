<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

/* Only logged-in users can log out. */
require_login();
auth_start();

/* Remove the "remember me" cookie if it exists. */
setcookie('remember_username', '', time() - 3600, '/');

/* Clear the session and destroy it completely. */
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params['path'], $params['domain'],
        $params['secure'], $params['httponly']);
}
session_destroy();

/* Show a message on the login page confirming the logout. */
set_flash('You have logged out. Your progress is saved.');
header('Location: login.php');
exit;
