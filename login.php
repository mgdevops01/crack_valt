<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

require_guest();
auth_start();

$pdo = db_connect();

$flash = get_flash(); // FR4 / FR10 flash message
$loginError = false;
$usernameInput = $_COOKIE['remember_username'] ?? '';
$rememberChecked = ($usernameInput !== '') ? ' checked' : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usernameInput = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $remember = !empty($_POST['remember']);

    /* FR5: look up the user case-insensitively and verify the password. */
    $stmt = $pdo->prepare('SELECT id, username, password_hash FROM users WHERE lower(username) = lower(?) LIMIT 1');
    $stmt->execute([$usernameInput]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        /* FR6: regenerate session id, store user id and username. */
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['username'] = $user['username'];

        /* FR7: remember-me cookie (username only, 30 days). */
        if ($remember) {
            setcookie('remember_username', $user['username'], time() + REMEMBER_COOKIE_LIFETIME, '/');
        } else {
            setcookie('remember_username', '', time() - 3600, '/');
        }

        header('Location: game.php');
        exit;
    }

    /* Any failure shows the single generic message (FR5). */
    $loginError = true;
}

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
