<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

/* Only people who are not logged in can see the login page. */
require_guest();
auth_start();

$conn = db_connect();

/* Show a flash message if there is one (for example after registering). */
$flash = get_flash();
$loginError = false;

/* Pre-fill the username from the "remember me" cookie, if set. */
$usernameInput = $_COOKIE['remember_username'] ?? '';
$rememberChecked = ($usernameInput !== '') ? ' checked' : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    /* Get the values the user typed into the form. */
    $usernameInput = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $remember = !empty($_POST['remember']);

    /* Look up the user by username (ignoring case). */
    $result = pg_query_params(
        $conn,
        'SELECT id, username, password_hash FROM users WHERE lower(username) = lower($1) LIMIT 1',
        [$usernameInput]
    );
    $user = pg_fetch_assoc($result);

    /* Check the password using password_verify(). */
    if ($user && password_verify($password, $user['password_hash'])) {
        /* Login succeeded: start a fresh session and remember the user. */
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['username'] = $user['username'];

        /* If "remember me" was ticked, save the username in a cookie for 30 days. */
        if ($remember) {
            setcookie('remember_username', $user['username'], time() + REMEMBER_COOKIE_LIFETIME, '/');
        } else {
            setcookie('remember_username', '', time() - 3600, '/');
        }

        header('Location: game.php');
        exit;
    }

    /* Login failed: show a generic message (never say which part was wrong). */
    $loginError = true;
}

/* Escape the username so it is safe to print in the HTML form. */
$usernameValue = htmlspecialchars($usernameInput, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Log in · Crack the Vault</title>
  <link rel="stylesheet" href="css/style.css">
</head>
<body>

  <header class="topbar">
    <a href="login.php" class="brand"><span class="brand-icon"></span>CRACK THE VAULT</a>
    <nav class="nav">
      <a href="login.php" class="active">Log in</a>
      <a href="register.php">Register</a>
    </nav>
  </header>

  <main class="auth-wrap">
    <div class="card auth-card">
      <div class="auth-mark" aria-hidden="true"></div>
      <h1>Welcome back</h1>
      <p class="subtitle">Log in to continue where you left off.</p>

      <?php if ($flash): ?>
        <div class="alert alert-success"><?= htmlspecialchars($flash, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <?php if ($loginError): ?>
        <div class="alert alert-error">Wrong username or password.</div>
      <?php endif; ?>

      <form action="login.php" method="post">
        <div class="field">
          <label for="username">Username</label>
          <input type="text" id="username" name="username" value="<?= $usernameValue ?>" required autocomplete="username">
        </div>

        <div class="field">
          <label for="password">Password</label>
          <input type="password" id="password" name="password" required autocomplete="current-password">
        </div>

        <div class="checkbox">
          <input type="checkbox" id="remember" name="remember" value="1"<?= $rememberChecked ?>>
          <label for="remember">Remember my username on this computer</label>
        </div>

        <button type="submit" class="btn btn-primary btn-block">Log in</button>
      </form>

      <p class="auth-footer">New here? <a href="register.php">Create an account</a></p>
    </div>
  </main>

  <footer class="footer">Crack the Vault · CSU/ITU07315 · Assignment I</footer>

</body>
</html>
