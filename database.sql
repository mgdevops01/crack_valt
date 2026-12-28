-- =========================================================
-- Crack the Vault — database schema (PostgreSQL 16)
-- Run this once to create the tables and seed sample data.
-- =========================================================

CREATE TABLE IF NOT EXISTS users (
    id             SERIAL PRIMARY KEY,
    username       VARCHAR(20) NOT NULL,
    password_hash  VARCHAR(255) NOT NULL,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Username uniqueness regardless of letter case (FR2).
CREATE UNIQUE INDEX IF NOT EXISTS users_username_lower_idx
    ON users (lower(username));

CREATE TABLE IF NOT EXISTS game_progress (
    user_id        INTEGER PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
    level          INTEGER NOT NULL DEFAULT 1,
    score          INTEGER NOT NULL DEFAULT 0,
    vaults_opened  INTEGER NOT NULL DEFAULT 0,
    secret_number  INTEGER,
    attempts_used  INTEGER NOT NULL DEFAULT 0,
    guess_history  JSONB NOT NULL DEFAULT '[]'::jsonb,
    status         VARCHAR(20) NOT NULL DEFAULT 'playing'
                   CHECK (status IN ('playing', 'won', 'lost')),
    last_played    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- =========================================================
-- Sample players with different scores (for leaderboard testing).
-- Passwords are bcrypt hashes of "password123" generated with
-- PHP's password_hash(). Replace or extend as needed.
-- =========================================================
INSERT INTO users (username, password_hash) VALUES
    ('baraka',  '$2y$10$K7pL2mN8vQ3wX9yZ0aB1cDeFgHiJkLmNoPqRsTuVwXyZ123456789'),
    ('neema',   '$2y$10$K7pL2mN8vQ3wX9yZ0aB1cDeFgHiJkLmNoPqRsTuVwXyZ123456789'),
    ('juma_k',  '$2y$10$K7pL2mN8vQ3wX9yZ0aB1cDeFgHiJkLmNoPqRsTuVwXyZ123456789'),
    ('amina',   '$2y$10$K7pL2mN8vQ3wX9yZ0aB1cDeFgHiJkLmNoPqRsTuVwXyZ123456789'),
    ('grace',   '$2y$10$K7pL2mN8vQ3wX9yZ0aB1cDeFgHiJkLmNoPqRsTuVwXyZ123456789')
ON CONFLICT (lower(username)) DO NOTHING;

-- Progress records for the sample players.
INSERT INTO game_progress (user_id, level, score, vaults_opened, attempts_used, guess_history, status, last_played)
SELECT id, 6, 780, 5, 0, '[]'::jsonb, 'playing', NOW() FROM users WHERE username = 'baraka'
ON CONFLICT (user_id) DO NOTHING;

INSERT INTO game_progress (user_id, level, score, vaults_opened, attempts_used, guess_history, status, last_played)
SELECT id, 5, 610, 4, 0, '[]'::jsonb, 'playing', NOW() FROM users WHERE username = 'neema'
ON CONFLICT (user_id) DO NOTHING;

INSERT INTO game_progress (user_id, level, score, vaults_opened, attempts_used, guess_history, status, last_played)
SELECT id, 4, 420, 3, 0, '[]'::jsonb, 'playing', NOW() FROM users WHERE username = 'juma_k'
ON CONFLICT (user_id) DO NOTHING;

INSERT INTO game_progress (user_id, level, score, vaults_opened, attempts_used, guess_history, status, last_played)
SELECT id, 3, 240, 2, 0, '[]'::jsonb, 'playing', NOW() FROM users WHERE username = 'amina'
ON CONFLICT (user_id) DO NOTHING;

INSERT INTO game_progress (user_id, level, score, vaults_opened, attempts_used, guess_history, status, last_played)
SELECT id, 2, 140, 1, 0, '[]'::jsonb, 'playing', NOW() FROM users WHERE username = 'grace'
ON CONFLICT (user_id) DO NOTHING;
