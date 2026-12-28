<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/game_functions.php';
require_once __DIR__ . '/includes/db.php';

require_login();
auth_start();

$pdo = db_connect();
$userId = (int) $_SESSION['user_id'];
$username = $_SESSION['username'];

/* Read and consume guess feedback from the Post/Redirect/Get cycle (FR15). */
$feedback = $_SESSION['ctv_feedback'] ?? null;
unset($_SESSION['ctv_feedback']);

/* Load the player's saved state from the database on every request (FR11). */
$stmt = $pdo->prepare('SELECT * FROM game_progress WHERE user_id = ?');
$stmt->execute([$userId]);
$progress = $stmt->fetch();

if (!$progress) {
    $settings = get_level_settings(1);
    $secret = random_int(1, (int) $settings['upper']);
    $stmt = $pdo->prepare(
        'INSERT INTO game_progress
             (user_id, level, score, vaults_opened, secret_number, attempts_used, guess_history, status, last_played)
         VALUES (?, 1, 0, 0, ?, 0, ?::jsonb, ?, NOW())'
    );
    $stmt->execute([$userId, $secret, '[]'::jsonb, 'playing']);
    $stmt = $pdo->prepare('SELECT * FROM game_progress WHERE user_id = ?');
    $stmt->execute([$userId]);
    $progress = $stmt->fetch();
}

$level = (int) $progress['level'];
$score = (int) $progress['score'];
$vaultsOpened = (int) $progress['vaults_opened'];
$secretNumber = (int) $progress['secret_number'];
$attemptsUsed = (int) $progress['attempts_used'];
$status = (string) $progress['status'];
$lastPlayed = (string) $progress['last_played'];

$settings = get_level_settings($level);
$upper = (int) $settings['upper'];
$attemptsAllowed = (int) $settings['attempts'];
$attemptsLeft = $attemptsAllowed - $attemptsUsed;

$history = (array) json_decode((string) ($progress['guess_history'] ?? '[]'), true);

/* ----------------------------------------------------------------
   POST actions: guess / next_level / retry (SR6: only via POST).
   Post/Redirect:Get (FR15) so refreshing never resubmits.
   ---------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'guess') {
        $guess = filter_input(INPUT_POST, 'guess', FILTER_VALIDATE_INT);
        if ($guess === false || $guess === null) {
            $_SESSION['ctv_feedback'] = [
                'message' => 'Enter a whole number.',
                'class'   => '',
            ];
        } else {
            $result = process_guess($progress, $guess);
            save_progress($pdo, $userId, $progress);
            $_SESSION['ctv_feedback'] = [
                'message' => $result['message'],
                'class'   => $result['class'],
            ];
        }
        header('Location: game.php');
        exit;
    }

    if ($action === 'next_level' && $status === 'won') { // FR17
        $progress['level'] = $level + 1;
        start_new_vault($progress);
        save_progress($pdo, $userId, $progress);
        header('Location: game.php');
        exit;
    }

    if ($action === 'retry' && $status === 'lost') { // FR17
        start_new_vault($progress);
        save_progress($pdo, $userId, $progress);
        header('Location: game.php');
        exit;
    }
}

/* FR12: last played formatted "28 Nov 2026, 19:42". */
function last_played_text(string $lastPlayed, array $history, string $status): string {
    $hasGuessed = !empty($history);
    if ($status === 'playing' && !$hasGuessed) {
        return 'This is your first vault. Good luck.';
    }
    $ts = strtotime($lastPlayed);
    return $ts !== false ? date('d M Y, H:i', $ts) : $lastPlayed;
}

$playedText = last_played_text($lastPlayed, $history, $status);

/* Points for the most recent win (displayed on the won screen). */
$pointsEarned = 0;
$unusedAttempts = 0;
if ($status === 'won') {
    $unusedAttempts = $attemptsAllowed - $attemptsUsed;
    $pointsEarned = BASE_POINTS + POINTS_PER_UNUSED_ATTEMPT * $unusedAttempts;
}

/* Next level range/attempts shown after a win (FR16). */
$nextSettings = get_level_settings($level + 1);
$nextUpper = (int) $nextSettings['upper'];
$nextAttempts = (int) $nextSettings['attempts'];

/* Escaped username for HTML output (SR2). */
$escUser = htmlspecialchars($username, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Play · Crack the Vault</title>
  <link rel="stylesheet" href="css/style.css">
</head>
<body>

  <header class="topbar">
    <a href="game.php" class="brand"><span class="brand-icon"></span>CRACK THE VAULT</a>
    <nav class="nav">
      <a href="game.php" class="active">Play</a>
      <a href="leaderboard.php">Leaderboard</a>
      <span class="user">Signed in as <strong><?= $escUser ?></strong></span>
      <a href="logout.php" class="btn btn-ghost btn-small">Log out</a>
    </nav>
  </header>

  <main class="container">

    <?php if ($status === 'won'): ?>
      <section class="page-head">
        <h1>Nice work, <?= $escUser ?></h1>
        <p>Last played <?= htmlspecialchars($playedText, ENT_QUOTES, 'UTF-8') ?>.</p>
      </section>

      <section class="stats">
        <div class="stat"><div class="label">Level</div><div class="value"><?= $level ?></div></div>
        <div class="stat"><div class="label">Score</div><div class="value"><?= $score ?></div></div>
        <div class="stat"><div class="label">Attempts left</div><div class="value"><?= $attemptsLeft ?><small> / <?= $attemptsAllowed ?></small></div></div>
        <div class="stat"><div class="label">Vaults opened</div><div class="value"><?= $vaultsOpened ?></div></div>
      </section>

      <div class="game-grid">

        <section class="card vault">
          <h2>Vault #<?= $level ?> is open</h2>
          <p class="range">You cracked the code in <strong><?= $attemptsUsed ?></strong> attempts.</p>

          <div class="dial open"><?= $secretNumber ?></div>

          <p class="feedback win">+<?= $pointsEarned ?> points</p>
          <p class="result-note">100 for the vault + <?= $unusedAttempts ?> unused attempts × 20</p>

          <div class="actions">
            <form action="game.php" method="post">
              <input type="hidden" name="action" value="next_level">
              <button type="submit" class="btn btn-primary">Next vault →</button>
            </form>
          </div>
        </section>

        <aside class="card side">
          <section>
            <h3>Your guesses</h3>
            <?php if (empty($history)): ?>
              <p class="empty">No guesses yet.</p>
            <?php else: ?>
              <ul class="history">
                <?php $n = 0; foreach ($history as $entry): $n++; ?>
                  <li><?= htmlspecialchars($entry['guess'], ENT_QUOTES, 'UTF-8') ?> <span class="tag tag-<?= $entry['result'] === 'correct' ? 'hit' : ($entry['result'] === 'too high' ? 'high' : 'low') ?>"><?= htmlspecialchars($entry['result'], ENT_QUOTES, 'UTF-8') ?></span></li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>
          </section>

          <section>
            <h3>Next up</h3>
            <p class="empty">Vault #<?= $level + 1 ?>: a number from 1 to <?= $nextUpper ?>, with <?= $nextAttempts ?> attempts.</p>
          </section>

          <section>
            <p class="save-note"><span class="dot"></span>Progress is saved after every guess.</p>
          </section>
        </aside>

      </div>

    <?php elseif ($status === 'lost'): ?>
      <section class="page-head">
        <h1>Unlucky, <?= $escUser ?></h1>
        <p>Last played <?= htmlspecialchars($playedText, ENT_QUOTES, 'UTF-8') ?>.</p>
      </section>

      <section class="stats">
        <div class="stat"><div class="label">Level</div><div class="value"><?= $level ?></div></div>
        <div class="stat"><div class="label">Score</div><div class="value"><?= $score ?></div></div>
        <div class="stat"><div class="label">Attempts left</div><div class="value">0<small> / <?= $attemptsAllowed ?></small></div></div>
        <div class="stat"><div class="label">Vaults opened</div><div class="value"><?= $vaultsOpened ?></div></div>
      </section>

      <div class="game-grid">

        <section class="card vault">
          <h2>Vault #<?= $level ?> is locked</h2>
          <p class="range">You used all <strong><?= $attemptsAllowed ?></strong> attempts.</p>

          <div class="dial locked"><?= $secretNumber ?></div>

          <p class="feedback lose">The code was <?= $secretNumber ?>. No points this time.</p>
          <p class="result-note">Retrying gives you a new code and a full set of attempts.</p>

          <div class="actions">
            <form action="game.php" method="post">
              <input type="hidden" name="action" value="retry">
              <button type="submit" class="btn btn-primary">Retry vault</button>
            </form>
            <a href="leaderboard.php" class="btn btn-ghost">View leaderboard</a>
          </div>
        </section>

        <aside class="card side">
          <section>
            <h3>Your guesses</h3>
            <?php if (empty($history)): ?>
              <p class="empty">No guesses yet.</p>
            <?php else: ?>
              <ul class="history">
                <?php $n = 0; foreach ($history as $entry): $n++; ?>
                  <li><?= htmlspecialchars($entry['guess'], ENT_QUOTES, 'UTF-8') ?> <span class="tag tag-<?= $entry['result'] === 'too high' ? 'high' : 'low' ?>"><?= htmlspecialchars($entry['result'], ENT_QUOTES, 'UTF-8') ?></span></li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>
          </section>

          <section>
            <p class="save-note"><span class="dot"></span>Progress is saved after every guess.</p>
          </section>
        </aside>

      </div>

    <?php else: ?>
      <!-- status === 'playing': vault in play (FR11, FR13, FR14) -->
      <section class="page-head">
        <h1>Welcome back, <?= $escUser ?></h1>
        <p>Last played <?= htmlspecialchars($playedText, ENT_QUOTES, 'UTF-8') ?>. Your progress has been restored.</p>
      </section>

      <section class="stats">
        <div class="stat"><div class="label">Level</div><div class="value"><?= $level ?></div></div>
        <div class="stat"><div class="label">Score</div><div class="value"><?= $score ?></div></div>
        <div class="stat"><div class="label">Attempts left</div><div class="value"><?= $attemptsLeft ?><small> / <?= $attemptsAllowed ?></small></div></div>
        <div class="stat"><div class="label">Vaults opened</div><div class="value"><?= $vaultsOpened ?></div></div>
      </section>

      <div class="game-grid">

        <section class="card vault">
          <h2>Vault #<?= $level ?></h2>
          <p class="range">The code is a whole number from <strong>1</strong> to <strong><?= $upper ?></strong></p>

          <div class="dial">?</div>

          <p class="attempts-label"><?= $attemptsLeft ?> of <?= $attemptsAllowed ?> attempts left</p>
          <div class="attempts" aria-hidden="true">
            <?php for ($i = 1; $i <= $attemptsAllowed; $i++): ?>
              <span class="pip<?= $i <= $attemptsUsed ? ' used' : '' ?>"></span>
            <?php endfor; ?>
          </div>

          <form class="guess-form" action="game.php" method="post">
            <input type="hidden" name="action" value="guess">
            <input type="number" name="guess" min="1" max="<?= $upper ?>" required placeholder="Your guess" aria-label="Your guess" autofocus>
            <button type="submit" class="btn btn-primary">Try</button>
          </form>

          <?php if ($feedback): ?>
            <p class="feedback<?= $feedback['class'] ? ' ' . $feedback['class'] : '' ?>"><?= htmlspecialchars($feedback['message'], ENT_QUOTES, 'UTF-8') ?></p>
          <?php endif; ?>
        </section>

        <aside class="card side">
          <section>
            <h3>Your guesses</h3>
            <?php if (empty($history)): ?>
              <p class="empty">No guesses yet.</p>
            <?php else: ?>
              <ul class="history">
                <?php $n = 0; foreach ($history as $entry): $n++; ?>
                  <li><?= htmlspecialchars($entry['guess'], ENT_QUOTES, 'UTF-8') ?> <span class="tag tag-<?= $entry['result'] === 'too high' ? 'high' : 'low' ?>"><?= htmlspecialchars($entry['result'], ENT_QUOTES, 'UTF-8') ?></span></li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>
          </section>

          <section>
            <h3>Scoring</h3>
            <p class="empty">Opening a vault earns 100 points, plus 20 for each attempt you have not used.</p>
          </section>

          <section>
            <p class="save-note"><span class="dot"></span>Progress is saved after every guess.</p>
          </section>
        </aside>

      </div>
    <?php endif; ?>

  </main>

  <footer class="footer">Crack the Vault · CSU/ITU07315 · Assignment I </footer>

</body>
</html>
