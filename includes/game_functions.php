<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

/**
 * Return the settings for a given level.
 *
 * Levels 1 to 3 come from the fixed associative array in config.php.
 * From level 4 onward the upper limit and the number of attempts are
 * calculated with the formula:
 *     upper     = 100 * (n - 2)
 *     attempts  = floor(log2(upper)) + 1
 *
 * @param int $level The level number (>= 1).
 * @return array ['upper' => int, 'attempts' => int]
 */
function get_level_settings(int $level): array {
    global $LEVELS;
    if (isset($LEVELS[$level])) {
        return $LEVELS[$level];
    }
    $upper = 100 * ($level - 2);
    $attempts = (int) floor(log($upper, 2)) + 1;
    return ['upper' => $upper, 'attempts' => $attempts];
}

/**
 * Start a new vault for the given progress record: pick a secret number
 * with random_int(), reset attempts and guess history, set status to
 * playing. The secret is stored server-side only (SR5).
 *
 * @param array $progress The progress record (modified in place).
 * @return void
 */
function start_new_vault(array &$progress): void {
    $settings = get_level_settings((int) $progress['level']);
    $progress['secret_number'] = random_int(1, (int) $settings['upper']);
    $progress['attempts_used'] = 0;
    $progress['guess_history'] = [];
    $progress['status'] = 'playing';
}

/**
 * Validate and process a single guess against the current vault.
 *
 * A guess is valid only if it is a whole number inside the current range
 * and has not already been tried (Section 3.2). Invalid guesses are
 * rejected without consuming an attempt. A correct guess opens the vault
 * and awards points; a wrong guess consumes an attempt and records
 * "too high" or "too low". When the last attempt is used the vault locks.
 *
 * @param array  $progress The progress record (modified in place).
 * @param int    $guess    The player's guess.
 * @return array ['valid' => bool, 'message' => string, 'class' => string]
 */
function process_guess(array &$progress, int $guess): array {
    $settings = get_level_settings((int) $progress['level']);
    $upper = (int) $settings['upper'];
    $attemptsAllowed = (int) $settings['attempts'];
    $secret = (int) $progress['secret_number'];

    /* Reject out-of-range guesses without consuming an attempt. */
    if ($guess < 1 || $guess > $upper) {
        return [
            'valid'  => false,
            'message' => "Enter a whole number from 1 to {$upper}.",
            'class'   => '',
        ];
    }

    /* Reject already-tried guesses without consuming an attempt. */
    $history = (array) json_decode((string) ($progress['guess_history'] ?? '[]'), true);
    foreach ($history as $entry) {
        if ((int) ($entry['guess'] ?? 0) === $guess) {
            return [
                'valid'  => false,
                'message' => "You already tried {$guess}.",
                'class'   => '',
            ];
        }
    }

    /* Valid guess: consume one attempt. */
    $progress['attempts_used'] = (int) $progress['attempts_used'] + 1;
    $used = (int) $progress['attempts_used'];

    /* Correct guess opens the vault (rule 5, Section 3.2). */
    if ($guess === $secret) {
        $history[] = ['guess' => $guess, 'result' => 'correct'];
        $progress['guess_history'] = json_encode($history);
        $points = BASE_POINTS + POINTS_PER_UNUSED_ATTEMPT * ($attemptsAllowed - $used);
        $progress['score'] = (int) $progress['score'] + $points;
        $progress['vaults_opened'] = (int) $progress['vaults_opened'] + 1;
        $progress['status'] = 'won';
        return [
            'valid'  => true,
            'message' => "+{$points} points",
            'class'   => 'win',
        ];
    }

    /* Wrong guess: record too high / too low. */
    if ($guess > $secret) {
        $result = 'too high';
        $class = 'high';
        $direction = 'smaller';
    } else {
        $result = 'too low';
        $class = 'low';
        $direction = 'larger';
    }
    $history[] = ['guess' => $guess, 'result' => $result];
    $progress['guess_history'] = json_encode($history);

    /* If the last attempt was used without success, the vault locks (rule 6). */
    if ($used >= $attemptsAllowed) {
        $progress['status'] = 'lost';
        return [
            'valid'  => true,
            'message' => "The code was {$secret}. No points this time.",
            'class'   => 'lose',
        ];
    }

    return [
        'valid'  => true,
        'message' => "{$guess} is {$result}. Try a {$direction} number.",
        'class'   => $class,
    ];
}

/**
 * Persist the progress record to the database after every state change
 * (Section 3.4). Uses a PDO prepared statement with bound parameters (SR1).
 *
 * @param PDO  $pdo      Database connection.
 * @param int  $userId   Owner of the record.
 * @param array $progress Progress record to save.
 * @return void
 */
function save_progress(PDO $pdo, int $userId, array $progress): void {
    $history = is_array($progress['guess_history'])
        ? json_encode($progress['guess_history'])
        : (string) $progress['guess_history'];
    $stmt = $pdo->prepare(
        'UPDATE game_progress
           SET level = ?,
               score = ?,
               vaults_opened = ?,
               secret_number = ?,
               attempts_used = ?,
               guess_history = ?::jsonb,
               status = ?,
               last_played = NOW()
         WHERE user_id = ?'
    );
    $stmt->execute([
        $progress['level'],
        $progress['score'],
        $progress['vaults_opened'],
        $progress['secret_number'],
        $progress['attempts_used'],
        $history,
        $progress['status'],
        $userId,
    ]);
}
