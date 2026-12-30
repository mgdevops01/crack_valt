# Crack the Vault — Full Configuration & Implementation Guide

## Project Overview

**Crack the Vault** is a PHP + PostgreSQL guessing game where a registered player tries to guess a secret number within a limited number of attempts. Each correct guess opens the vault, awards points, and advances the player to the next level. The player's progress (level, score, vaults opened, guess history) is persisted in PostgreSQL.

**Stack:**
- PHP 8.5 (XAMPP)
- PostgreSQL 16 (native `pgsql` extension — PDO removed)
- HTML/CSS frontend
- Session-based authentication

---

## 1. Database Design

Schema file: `database.sql` (run once against PostgreSQL).

### Table: `users`

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| `id` | `SERIAL` | `PRIMARY KEY` | Auto-incrementing user identifier |
| `username` | `VARCHAR(20)` | `NOT NULL` | Player's login name |
| `password_hash` | `VARCHAR(255)` | `NOT NULL` | `password_hash()` output (bcrypt/argon2) |
| `created_at` | `TIMESTAMP` | `NOT NULL DEFAULT CURRENT_TIMESTAMP` | Account creation time |

### Table: `game_progress`

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| `user_id` | `INTEGER` | `PRIMARY KEY`, `REFERENCES users(id) ON DELETE CASCADE` | Links to one user |
| `level` | `INTEGER` | `NOT NULL DEFAULT 1` | Current vault level |
| `score` | `INTEGER` | `NOT NULL DEFAULT 0` | Accumulated points |
| `vaults_opened` | `INTEGER` | `NOT NULL DEFAULT 0` | Vaults successfully cracked |
| `secret_number` | `INTEGER` | nullable | The code the player is trying to guess |
| `attempts_used` | `INTEGER` | `NOT NULL DEFAULT 0` | Attempts used on current vault |
| `guess_history` | `JSONB` | `NOT NULL DEFAULT '[]'::jsonb` | Array of `{guess, result}` entries |
| `status` | `VARCHAR(20)` | `CHECK ('playing','won','lost')` | Current vault state |
| `last_played` | `TIMESTAMP` | `NOT NULL DEFAULT CURRENT_TIMESTAMP` | Last activity timestamp |

### Indexes

- `users_username_lower_idx` — unique index on `lower(username)` so usernames are unique case-insensitively (e.g. "Alice" and "ALICE" cannot both exist).

### Relationship

`game_progress.user_id` → `users.id` (one-to-one: each user has exactly one progress record). Deleting a user cascades to delete their progress.

---

## 2. Environment & PHP Configuration

### XAMPP `php.ini` (`C:\xampp\php\php.ini`)

| Setting | Value | Reason |
|---------|-------|--------|
| `extension=pgsql` | enabled | Native PostgreSQL extension used for all DB queries |
| `extension=pdo_pgsql` | commented out (`;extension=pdo_pgsql`) | PDO removed from the project; prevents the startup warning |
| `display_errors` / `display_startup_errors` / `error_reporting` | `E_ALL` | Development debugging |

> **Restart Apache in XAMPP** after editing `php.ini` so the extension changes take effect.

### `config.php`

Single source of truth for database credentials, game constants, and level settings.

```php
define('DB_HOST', 'localhost');
define('DB_PORT', '5432');
define('DB_NAME', 'crack_the_vault');
define('DB_USER', 'postgres');
define('DB_PASS', 'heartcode');

define('DB_CONN_STR', sprintf(
    'host=%s port=%s dbname=%s user=%s password=%s',
    DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS
));
```

**Game constants:**

| Constant | Value | Meaning |
|----------|-------|---------|
| `BASE_POINTS` | `100` | Points awarded for opening a vault |
| `POINTS_PER_UNUSED_ATTEMPT` | `20` | Bonus points per attempt left over |
| `REMEMBER_COOKIE_LIFETIME` | `30 days` | "Remember my username" cookie expiry |
| `FLASH_KEY` | `'ctv_flash'` | Session key for one-time flash messages |

**Levels 1–3** (hard-coded in `$LEVELS`):

| Level | Upper bound | Attempts |
|-------|-------------|----------|
| 1 | 10 | 4 |
| 2 | 50 | 6 |
| 3 | 100 | 7 |

> Levels 4+ are calculated dynamically in `get_level_settings()` using `upper = 100 * (level - 2)` and `attempts = floor(log2(upper)) + 1`.

---

## 3. Backend Architecture — File by File

### `includes/db.php` — Database Connection

**Function:** `db_connect()`

- Calls `pg_connect(DB_CONN_STR)` using the native `pgsql` extension.
- Returns a PostgreSQL connection resource (not a PDO object).
- Calls `die('Database connection failed.')` if the connection cannot be established.
- Required by every page that touches the database.

**Why native `pgsql` instead of PDO?** The project was migrated from PDO to the built-in `pg_*` family. Prepared statements use PostgreSQL positional parameters `$1`, `$2`, … via `pg_query_params()`.

---

### `includes/auth.php` — Session & Access Control

| Function | Purpose |
|----------|---------|
| `auth_start()` | Starts the PHP session with `HttpOnly` and `SameSite=Lax` cookie flags |
| `is_logged_in()` | Returns `true` if `$_SESSION['user_id']` is set |
| `get_user_id()` | Returns the logged-in user's id (or `null`) |
| `get_username()` | Returns the logged-in username (or `''`) |
| `require_login()` | Redirects to `login.php` if the user is not authenticated (protects `game.php`, `leaderboard.php`, `logout.php`) |
| `require_guest()` | Redirects to `game.php` if the user is already logged in (protects `login.php`, `register.php`) |
| `set_flash($msg)` | Stores a one-time flash message in `$_SESSION[FLASH_KEY]` |
| `get_flash()` | Reads and deletes the flash message (shown once) |

**Session security:** `session_regenerate_id(true)` is called on successful login to prevent session fixation. The "remember me" cookie stores only the username (never the password) for 30 days.

---

### `includes/game_functions.php` — Core Game Logic

#### `get_level_settings(int $level): array`

- Levels 1–3 return values from `$LEVELS` in `config.php`.
- Levels 4+ compute:
  - `upper = 100 * ($level - 2)`
  - `attempts = floor(log($upper, 2)) + 1`
- Returns `['upper' => int, 'attempts' => int]`.

#### `start_new_vault(array &$progress): void`

Picks a new secret number, resets attempts and guess history, and sets status to `'playing'`. The secret number is generated server-side with `random_int()` and never sent to the browser.

#### `process_guess(array &$progress, int $guess): array`

Validates and processes a single guess:

1. **Range check** — if the guess is outside `[1, upper]`, reject without consuming an attempt.
2. **Duplicate check** — if the guess was already tried, reject without consuming an attempt.
3. **Consume attempt** — increment `attempts_used`.
4. **Correct guess** (`$guess === $secret`):
   - Record `['guess' => $guess, 'result' => 'correct']` in history.
   - Award `BASE_POINTS + POINTS_PER_UNUSED_ATTEMPT * (attemptsAllowed - used)`.
   - Increment `vaults_opened`, set status to `'won'`.
5. **Wrong guess** — record `'too high'` or `'too low'` with direction hint (`smaller` / `larger`).
6. **Lock check** — if all attempts are used, set status to `'lost'`.

Returns `['valid' => bool, 'message' => string, 'class' => string]`.

#### `save_progress($conn, int $userId, array $progress): void`

Persists the player's progress to PostgreSQL using a parameterized `UPDATE`:

```sql
UPDATE game_progress
   SET level = $1, score = $2, vaults_opened = $3,
       secret_number = $4, attempts_used = $5,
       guess_history = $6::jsonb, status = $7,
       last_played = NOW()
 WHERE user_id = $8
```

- `guess_history` is cast to `jsonb`.
- Uses `pg_query_params()` so user data cannot be used for SQL injection.

---

### `game.php` — Main Game Page

**Access:** Requires login (`require_login()`).

**Flow (GET):**
1. Connect to DB via `db_connect()`.
2. Load the player's `game_progress` row for `$_SESSION['user_id']`.
3. If no row exists, insert a new level-1 vault record.
4. Extract level, score, vaults opened, secret number, attempts used, status, last played.
5. Decode `guess_history` JSON into a PHP array.
6. Determine which of three views to render:
   - **`won`** — Win screen: shows secret number, points earned, "Next vault →" button.
   - **`lost`** — Lose screen: reveals the code, "Retry vault" button.
   - **`playing`** — Active game: shows range, attempt pips, guess form, feedback, history.

**Flow (POST — PRG pattern):**
| Action | Condition | Behaviour |
|--------|-----------|-----------|
| `guess` | always | Validates input, calls `process_guess()`, saves progress, stores feedback in `$_SESSION['ctv_feedback']`, redirects to `game.php` |
| `next_level` | status === `won` | Increments level, starts new vault, saves, redirects |
| `retry` | status === `lost` | Starts new vault at same level, saves, redirects |

**Post/Redirect/Get:** Every form submission ends with `header('Location: game.php'); exit;` so refreshing the page never resubmits a guess.

---

### `login.php` — Authentication Entry

**Access:** Guests only (`require_guest()`).

- Pre-fills the username from the `remember_username` cookie if set.
- On POST:
  1. Looks up the user case-insensitively: `WHERE lower(username) = lower($1) LIMIT 1`.
  2. Verifies the password with `password_verify($password, $user['password_hash'])`.
  3. On success: `session_regenerate_id(true)`, stores `$_SESSION['user_id']` and `$_SESSION['username']`, sets/clears the remember-me cookie, redirects to `game.php`.
  4. On failure: sets `$loginError = true` and shows a generic "Wrong username or password" message (never reveals which part failed).

---

### `register.php` — Account Creation

**Access:** Guests only (`require_guest()`).

**Validation (all must pass):**
1. Username matches `/^[A-Za-z0-9_]{3,20}$/`.
2. Username not already taken (case-insensitive lookup).
3. Password is at least 6 characters.
4. Password and confirmation match.

**On success (inside a transaction):**
1. `pg_query($conn, 'BEGIN')`.
2. Hash password with `password_hash($password, PASSWORD_DEFAULT)`.
3. `INSERT INTO users ... RETURNING id` → captures the new `userId`.
4. `INSERT INTO game_progress` for level 1 with a fresh random secret and `'playing'` status.
5. `pg_query($conn, 'COMMIT')`.

**On failure:** `pg_query($conn, 'ROLLBACK')` and show a generic error. On success, set a flash message and redirect to `login.php`.

> The transaction guarantees the user and their progress record are created atomically — never one without the other.

---

### `leaderboard.php` — High Scores

**Access:** Requires login.

- Fetches all players joined with their progress, ordered by `score DESC, level DESC, username ASC`.
- Assigns a unique rank to each player.
- Shows the top 10 in a table.
- If the logged-in player is not in the top 10, runs a second query for their own row and shows their rank as `position + 1` (immediately below the top 10).
- Highlights the logged-in player's row with `(you)`.

---

### `logout.php` — Session Termination

**Access:** Requires login.

- Deletes the `remember_username` cookie.
- Clears `$_SESSION`, invalidates the session cookie, calls `session_destroy()`.
- Sets a flash message ("You have logged out. Your progress is saved.") and redirects to `login.php`.

---

## 4. Page Connection Map

```
                    +----------------+
                    |  login.php     |  (guests only)
                    +----------------+
                         | login success
                         v
+----------------+   +----------------+   +-----------------+
| register.php   |-->|   game.php     |<->|  logout.php     |
|  (guests only) |   |  (logged in)   |   |  (logged in)    |
+----------------+   +-----------------+   +-----------------+
                         |
                         v (leaderboard link)
                  +--------------+
                  | leaderboard  |
                  |   (logged in)|
                  +--------------+
```

**Shared includes on every PHP page:**

| Page | Includes |
|------|----------|
| `game.php` | `auth.php`, `game_functions.php`, `db.php` |
| `login.php` | `auth.php`, `db.php` |
| `register.php` | `auth.php`, `game_functions.php`, `db.php` |
| `leaderboard.php` | `auth.php`, `db.php` |
| `logout.php` | `auth.php` |

**How pages connect through session state:**
- `$_SESSION['user_id']` and `$_SESSION['username']` are set at login and read on every protected page to identify the player.
- `$_SESSION['ctv_feedback']` carries guess feedback across the POST→redirect in `game.php`.
- `$_SESSION[FLASH_KEY]` carries one-time messages between `register.php`→`login.php` and `logout.php`→`login.php`.
- The `remember_username` cookie persists the username across browser sessions.

---

## 5. Game Logic Walkthrough (Start → Win/Lose → Next Level)

### A. New player registers
1. `register.php` validates input.
2. Transaction creates a `users` row and a matching `game_progress` row (`level=1`, `score=0`, `status='playing'`, new random `secret_number`).
3. Flash message: "Account created. You can log in now." → redirect to `login.php`.

### B. Player logs in
1. `login.php` looks up the user case-insensitively and verifies the password hash.
2. Session is regenerated and populated with `user_id` and `username`.
3. Redirect to `game.php`.

### C. Playing a vault (`game.php`, status = `playing`)
1. Loads `game_progress` for the user.
2. Shows the range (`1` to `upper`), remaining attempts, and a number input form.
3. Player submits a guess.
4. `process_guess()` validates range and duplicates, consumes an attempt, compares to the secret.
5. `save_progress()` writes the updated state (history, attempts, score, status) back to PostgreSQL.
6. Feedback is stored in session and the page redirects to itself.
7. The feedback message ("5 is too low. Try a larger number.") is shown once.

### D. Winning (`status = 'won'`)
- Points = `100 + 20 × (attemptsAllowed − attemptsUsed)`.
- `vaults_opened` incremented.
- Player sees the secret number and a "Next vault →" button.

### E. Losing (`status = 'lost'`)
- All attempts used without guessing correctly.
- The secret number is revealed; no points awarded.
- Player sees a "Retry vault" button.

### F. Advancing (`next_level`)
- Level incremented, new vault generated at the new level, progress saved, redirect to `game.php`.

### G. Retrying (`retry`)
- Same level, new secret, attempts reset to 0, history cleared, status back to `playing`.

---

## 6. Security Measures

| Threat | Countermeasure |
|--------|---------------|
| SQL injection | All queries use `pg_query_params()` with `$1…$n` placeholders; no string interpolation of user input |
| Password exposure | Passwords stored via `password_hash()`; verified via `password_verify()`; never stored or logged in plain text |
| Session fixation | `session_regenerate_id(true)` on login |
| XSS | All output passed through `htmlspecialchars($value, ENT_QUOTES, 'UTF-8')` |
| Case-duplicate usernames | Unique index on `lower(username)` |
| CSRF on state changes | All mutations use POST + redirect; no GET state-changing links |
| Cookie theft | Session cookies marked `HttpOnly` and `SameSite=Lax` |
| Error leakage | Development error reporting enabled; production should set `display_errors = 0` |

---

## 7. Setup & Run Instructions

1. **Install XAMPP** with PHP 8.5 and PostgreSQL.
2. **Enable PostgreSQL extension:** In `C:\xampp\php\php.ini`, ensure `extension=pgsql` is uncommented and `extension=pdo_pgsql` is commented out. Restart Apache.
3. **Create the database:** `createdb crack_the_vault` (or via pgAdmin/psql).
4. **Load the schema:** `psql -d crack_the_vault -f database.sql`.
5. **Deploy:** Place the `crack-the-vault` folder in `C:\xampp\htdocs\`.
6. **Access:** Open `http://localhost/crack-the-vault/login.php` in a browser.
7. **Register** a new account, **log in**, and start playing.

---

## 8. Why the Migration to Native `pgsql` Succeeds

| Before (PDO) | After (native `pgsql`) |
|--------------|------------------------|
| `new PDO(DB_DSN, DB_USER, DB_PASS)` | `pg_connect(DB_CONN_STR)` |
| `$pdo->prepare('... ? ...')` | `pg_query_params($conn, '... $1 ...', [...])` |
| `$stmt->execute([...])` | handled inside `pg_query_params()` |
| `$stmt->fetch()` / `fetchAll()` | `pg_fetch_assoc()` / `pg_fetch_all()` |
| `$pdo->lastInsertId()` | `RETURNING id` in the `INSERT` + `pg_fetch_assoc()` |
| `beginTransaction()` / `commit()` / `rollBack()` | `pg_query($conn, 'BEGIN'/'COMMIT'/'ROLLBACK')` |

The connection string format is libpq-compatible: `host=... port=... dbname=... user=... password=...`. All queries are parameterized, so the security properties of prepared statements are preserved without the PDO abstraction layer.

---

## 9. File Summary

| File | Role |
|------|------|
| `database.sql` | PostgreSQL schema (users, game_progress, index) |
| `config.php` | DB credentials, connection string, game constants, level table |
| `includes/db.php` | `db_connect()` — native `pg_connect` wrapper |
| `includes/auth.php` | Session start, login guards, flash messages |
| `includes/game_functions.php` | Level settings, vault generation, guess processing, progress save |
| `game.php` | Main gameplay (load, guess, next level, retry, render) |
| `login.php` | Authentication |
| `register.php` | Account creation with transaction |
| `leaderboard.php` | Top-10 ranking with player's own rank |
| `logout.php` | Session destruction |
| `css/style.css` | Styling |

---

## 10. Troubleshooting

| Symptom | Likely cause | Fix |
|---------|-------------|-----|
| `htmlspecialchars(): Argument #1 must be of type string, int given` | `$entry['guess']` is an `int` from `json_decode` | Cast to `(string)` before `htmlspecialchars()` (already fixed in `game.php`) |
| `Database connection failed.` | `pg_connect` returned `false` | Verify PostgreSQL is running, `DB_CONN_STR` credentials are correct, `extension=pgsql` is enabled |
| `extension=pdo_pgsql` startup warning | `pdo_pgsql` still enabled in `php.ini` | Comment out `extension=pdo_pgsql`, restart Apache |
| Username already taken (case variants) | Unique index on `lower(username)` | Registration blocks `lower()` duplicates by design |
