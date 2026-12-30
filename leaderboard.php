<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

/* Only logged-in users can see the leaderboard. */
require_login();
auth_start();

$conn = db_connect();
$userId = (int) $_SESSION['user_id'];
$username = $_SESSION['username'];

/* Escape the username so it is safe to print in the HTML. */
$escUser = htmlspecialchars($username, ENT_QUOTES, 'UTF-8');

/* Get every player joined with their progress, ordered by
   score (highest first), then level (highest first), then username. */
$result = pg_query(
    $conn,
    'SELECT u.username, gp.level, gp.vaults_opened, gp.score
       FROM users u
       JOIN game_progress gp ON gp.user_id = u.id
      ORDER BY gp.score DESC, gp.level DESC, u.username ASC'
);
$rows = pg_fetch_all($result) ?: [];

/* Give each player a rank number. No two players share the same rank.
   Also remember the logged-in player's rank and score. */
$ranked = [];
$myRank = null;
$myScore = null;
$position = 0;
foreach ($rows as $row) {
    $position++;
    $entry = [
        'rank'         => $position,
        'username'     => $row['username'],
        'level'        => (int) $row['level'],
        'vaults_opened'=> (int) $row['vaults_opened'],
        'score'        => (int) $row['score'],
        'isMe'         => $row['username'] === $username,
    ];
    $ranked[] = $entry;
    if ($entry['isMe']) {
        $myRank = $position;
        $myScore = $entry['score'];
    }
}

/* Only show the top ten players in the table. */
$topTen = array_slice($ranked, 0, 10);

/* If the player is not in the top ten, fetch their own score
   so we can still show their rank in the "my rank" box. */
if ($myRank === null) {
    $result = pg_query_params(
        $conn,
        'SELECT gp.level, gp.vaults_opened, gp.score
           FROM game_progress gp
          WHERE gp.user_id = $1',
        [$userId]
    );
    $mine = pg_fetch_assoc($result);
    if ($mine) {
        $myRank   = $position + 1;
        $myScore  = (int) $mine['score'];
    } else {
        $myRank   = null;
        $myScore  = 0;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Leaderboard · Crack the Vault</title>
  <link rel="stylesheet" href="css/style.css">
</head>
<body>

  <header class="topbar">
    <a href="game.php" class="brand"><span class="brand-icon"></span>CRACK THE VAULT</a>
    <nav class="nav">
      <a href="game.php">Play</a>
      <a href="leaderboard.php" class="active">Leaderboard</a>
      <span class="user">Signed in as <strong><?= $escUser ?></strong></span>
      <a href="logout.php" class="btn btn-ghost btn-small">Log out</a>
    </nav>
  </header>

  <main class="container">

    <section class="page-head">
      <h1>Top safecrackers</h1>
      <p>The ten highest scores, ranked by score, then level, then username.</p>
    </section>

    <div class="my-rank">
      <p>You are ranked <strong>#<?= $myRank !== null ? $myRank : '-' ?></strong> with <?= $myScore ?? 0 ?> points.</p>
      <a href="game.php" class="btn btn-primary btn-small">Keep playing</a>
    </div>

    <div class="card table-card">
      <table>
        <thead>
          <tr>
            <th>Rank</th>
            <th>Player</th>
            <th class="num">Level</th>
            <th class="num">Vaults opened</th>
            <th class="num">Score</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($topTen)): ?>
            <tr><td colspan="5" class="empty">No players yet.</td></tr>
          <?php else: ?>
            <?php foreach ($topTen as $row): ?>
              <tr class="<?= $row['isMe'] ? 'me' : '' ?>">
                <td><span class="rank<?= $row['rank'] <= 3 ? ' top' : '' ?>"><?= $row['rank'] ?></span></td>
                <td><?= htmlspecialchars($row['username'], ENT_QUOTES, 'UTF-8') ?><?= $row['isMe'] ? ' (you)' : '' ?></td>
                <td class="num"><?= $row['level'] ?></td>
                <td class="num"><?= $row['vaults_opened'] ?></td>
                <td class="num"><?= $row['score'] ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </main>

  <footer class="footer">Crack the Vault · CSU/ITU07315 · Assignment I</footer>

</body>
</html>
