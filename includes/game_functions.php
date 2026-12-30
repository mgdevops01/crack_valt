<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

/**
 * Get the settings for a level.
 *
 * Levels 1 to 3 are defined in config.php. From level 4 onwards,
 * we calculate the range and attempts using the game formula:
 *   upper     = 100 * (level - 2)
 *   attempts  = floor(log2(upper)) + 1
 *
 * @param int $level The level number (1 or higher).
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
 * Start a new vault for a player.
 *
 * Picks a secret number using random_int(), resets the attempt count
 * and guess history, and sets the vault status to "playing".
 * The secret number stays on the server only.
 *
 * @param array $progress The player's progress record (updated here).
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
 * Check one guess against the current vault.
 *
 * - A guess outside the allowed range is rejected (no attempt used).
 * - A guess already tried is rejected (no attempt used).
 * - A correct guess opens the vault and awards points.
 * - A wrong guess uses one attempt and says "too high" or "too low".
 * - If the last attempt is used, the vault locks.
 *
 * @param array  $progress The player's progress record (updated here).
 * @param int    $guess    The player's guess.
 * @return array ['valid' => bool, 'message' => string, 'class' => string]
 */
function process_guess(array &$progress, int $guess): array {
    $settings = get_level_settings((int) $progress['level']);
    $upper = (int) $settings['upper'];
    $attemptsAllowed = (int) $settings['attempts'];
    $secret = (int) $progress['secret_number'];

    /* Reject guesses outside the allowed range without using an attempt. */
    if ($guess < 1 || $guess > $upper) {
        return [
            'valid'  => false,
            'message' => "Enter a whole number from 1 to {$upper}.",
            'class'   => '',
        ];
    }

    /* Reject guesses the player already tried without using an attempt. */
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

    /* This is a valid guess, so use one attempt. */
    $progress['attempts_used'] = (int) $progress['attempts_used'] + 1;
    $used = (int) $progress['attempts_used'];

    /* Correct guess: open the vault and give points. */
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

    /* Wrong guess: record whether it was too high or too low. */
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

    /* If all attempts are used up, the vault locks. */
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
 * Save the player's progress to the database.
 *
 * Uses a prepared statement with bound parameters so user data
 * cannot be used for SQL injection.
 *
 * @param resource $conn  Database connection.
 * @param int  $userId   The player's id.
 * @param array $progress The player's progress record.
 * @return void
 */
function save_progress($conn, int $userId, array $progress): void {
    $history = is_array($progress['guess_history'])
        ? json_encode($progress['guess_history'])
        : (string) $progress['guess_history'];

    pg_query_params(
        $conn,
        'UPDATE game_progress
           SET level = $1,
               score = $2,
               vaults_opened = $3,
               secret_number = $4,
               attempts_used = $5,
               guess_history = $6::jsonb,
               status = $7,
               last_played = NOW()
         WHERE user_id = $8',
        [
            $progress['level'],
            $progress['score'],
            $progress['vaults_opened'],
            $progress['secret_number'],
            $progress['attempts_used'],
            $history,
            $progress['status'],
            $userId,
        ]
    );
}
