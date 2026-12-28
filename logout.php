<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

require_login();
auth_start();

/* FR10: end the session completely and remove the remember-me cookie. */
setcookie('remember_username', '', time() - 3600, '/');
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params['path'], $params['domain'],
        $params['secure'], $params['httponly']);
}
session_destroy();

set_flash('You have logged out. Your progress is saved.');
header('Location: login.php');
exit;
