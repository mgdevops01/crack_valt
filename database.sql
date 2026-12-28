-- =========================================================
-- Crack the Vault — database schema (PostgreSQL 16)
-- Run this once to create the tables.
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
