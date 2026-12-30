<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/game_functions.php';
require_once __DIR__ . '/includes/db.php';

/* Only people who are not logged in can see the register page. */
require_guest();
auth_start();

$conn = db_connect();

$usernameInput = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    /* Get the values the user typed into the form. */
    $usernameInput = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    /* Check the username: 3 to 20 characters, letters/digits/underscore only. */
    if (!preg_match('/^[A-Za-z0-9_]{3,20}$/', $usernameInput)) {
        $errors['username'] = 'Username must be 3 to 20 characters: letters, digits or underscore.';
    } else {
        /* Make sure no other user already has this username (ignoring case). */
        $result = pg_query_params(
            $conn,
            'SELECT id FROM users WHERE lower(username) = lower($1) LIMIT 1',
            [$usernameInput]
        );
        if (pg_fetch_assoc($result)) {
            $errors['username'] = 'That username is already taken.';
        }
    }

    /* Check the password is at least 6 characters long. */
    if (strlen($password) < 6) {
        $errors['password'] = 'Password must be at least 6 characters.';
    }

    /* Check both password fields match. */
    if ($password !== $confirm) {
        $errors['confirm'] = 'Passwords do not match.';
    }

    if (empty($errors)) {
        /* All checks passed: create the user account. */
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        pg_query($conn, 'BEGIN');
        try {
            /* Add the user to the users table. */
            $result = pg_query_params(
                $conn,
                'INSERT INTO users (username, password_hash) VALUES ($1, $2) RETURNING id',
                [$usernameInput, $passwordHash]
            );
            $row = pg_fetch_assoc($result);
            $userId = (int) $row['id'];

            /* Add a matching progress record starting at level 1 with a new vault. */
            $settings = get_level_settings(1);
            $secret = random_int(1, (int) $settings['upper']);
            pg_query_params(
                $conn,
                'INSERT INTO game_progress
                     (user_id, level, score, vaults_opened, secret_number, attempts_used, guess_history, status, last_played)
                 VALUES ($1, 1, 0, 0, $2, 0, $3::jsonb, $4, NOW())',
                [$userId, $secret, '[]', 'playing']
            );

            pg_query($conn, 'COMMIT');
        } catch (\Throwable $e) {
            /* If anything fails, undo all changes. */
            pg_query($conn, 'ROLLBACK');
            $errors['general'] = 'Account could not be created. Please try again.';
        }

        if (empty($errors)) {
            /* Show a success message on the login page. */
            set_flash('Account created. You can log in now.');
            header('Location: login.php');
            exit;
        }
    }
}

/* Prepare values to show in the HTML form (escaped so they are safe to print). */
$usernameValue = htmlspecialchars($usernameInput, ENT_QUOTES, 'UTF-8');
$usernameInvalidClass = isset($errors['username']) ? ' is-invalid' : '';
$usernameError = $errors['username'] ?? '';
$passwordError = $errors['password'] ?? '';
$confirmError = $errors['confirm'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Register · Crack the Vault</title>
  <link rel="stylesheet" href="css/style.css">
</head>
<body>

  <header class="topbar">
    <a href="login.php" class="brand"><span class="brand-icon"></span>CRACK THE VAULT</a>
    <nav class="nav">
      <a href="login.php">Log in</a>
      <a href="register.php" class="active">Register</a>
    </nav>
  </header>

  <main class="auth-wrap">
    <div class="card auth-card">
      <div class="auth-mark" aria-hidden="true"></div>
      <h1>Join the crew</h1>
      <p class="subtitle">Create an account to start cracking vaults.</p>

      <form action="register.php" method="post">
        <div class="field">
          <label for="username">Username</label>
          <input type="text" id="username" name="username" value="<?= $usernameValue ?>"<?= $usernameInvalidClass ?> required minlength="3" maxlength="20" autocomplete="username">
          <div class="hint">3 to 20 characters: letters, digits or underscore.</div>
          <?php if ($usernameError): ?>
            <div class="field-error"><?= htmlspecialchars($usernameError, ENT_QUOTES, 'UTF-8') ?></div>
          <?php endif; ?>
        </div>

        <div class="field">
          <label for="password">Password</label>
          <input type="password" id="password" name="password" required minlength="6" autocomplete="new-password" class="<?= isset($errors['password']) ? 'is-invalid' : '' ?>">
          <div class="hint">At least 6 characters.</div>
          <?php if ($passwordError): ?>
            <div class="field-error"><?= htmlspecialchars($passwordError, ENT_QUOTES, 'UTF-8') ?></div>
          <?php endif; ?>
        </div>

        <div class="field">
          <label for="confirm_password">Confirm password</label>
          <input type="password" id="confirm_password" name="confirm_password" required minlength="6" autocomplete="new-password" class="<?= isset($errors['confirm']) ? 'is-invalid' : '' ?>">
          <?php if ($confirmError): ?>
            <div class="field-error"><?= htmlspecialchars($confirmError, ENT_QUOTES, 'UTF-8') ?></div>
          <?php endif; ?>
        </div>

        <button type="submit" class="btn btn-primary btn-block">Create account</button>
      </form>

      <p class="auth-footer">Already have an account? <a href="login.php">Log in</a></p>
    </div>
  </main>

  <footer class="footer">Crack the Vault · CSU/ITU07315 · Assignment I</footer>

</body>
</html>
