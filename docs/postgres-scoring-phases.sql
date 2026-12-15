-- Peers Sports: Master Scoring, Teams & Players Phases (PostgreSQL additive SQL)
-- Safe to run multiple times (idempotent).

-- =====================================================================
-- PHASE 1: Real Teams, Players, Team Players, Invites, Fixture links
-- =====================================================================

ALTER TABLE teams ADD COLUMN IF NOT EXISTS category_id BIGINT NULL;
ALTER TABLE teams ADD COLUMN IF NOT EXISTS organisation_id BIGINT NULL;
ALTER TABLE teams ADD COLUMN IF NOT EXISTS short_code VARCHAR(16) NULL;
ALTER TABLE teams ADD COLUMN IF NOT EXISTS city VARCHAR(120) NULL;
ALTER TABLE teams ADD COLUMN IF NOT EXISTS logo_url VARCHAR(500) NULL;
ALTER TABLE teams ADD COLUMN IF NOT EXISTS colour VARCHAR(32) NULL;
ALTER TABLE teams ADD COLUMN IF NOT EXISTS group_name VARCHAR(80) NULL;
ALTER TABLE teams ADD COLUMN IF NOT EXISTS captain_player_id BIGINT NULL;
ALTER TABLE teams ADD COLUMN IF NOT EXISTS registration_id BIGINT NULL;
ALTER TABLE teams ADD COLUMN IF NOT EXISTS seed INTEGER NULL;
ALTER TABLE teams ADD COLUMN IF NOT EXISTS status VARCHAR(32) NOT NULL DEFAULT 'confirmed';
ALTER TABLE teams ADD COLUMN IF NOT EXISTS invite_code VARCHAR(32) NULL;

CREATE TABLE IF NOT EXISTS players (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT NULL,
    full_name VARCHAR(140) NOT NULL,
    dob DATE NULL,
    gender VARCHAR(32) NULL,
    phone VARCHAR(40) NULL,
    email VARCHAR(160) NULL,
    photo_url VARCHAR(500) NULL,
    handle VARCHAR(80) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);
CREATE INDEX IF NOT EXISTS players_user_id_idx ON players (user_id);
CREATE INDEX IF NOT EXISTS players_full_name_idx ON players (full_name);

CREATE TABLE IF NOT EXISTS team_players (
    id BIGSERIAL PRIMARY KEY,
    team_id BIGINT NOT NULL,
    player_id BIGINT NOT NULL,
    jersey_no INTEGER NULL,
    role VARCHAR(60) NULL,
    is_captain BOOLEAN NOT NULL DEFAULT FALSE,
    is_vice_captain BOOLEAN NOT NULL DEFAULT FALSE,
    is_wicketkeeper BOOLEAN NOT NULL DEFAULT FALSE,
    batting_style VARCHAR(40) NULL,
    bowling_style VARCHAR(40) NULL,
    position VARCHAR(60) NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS team_players_team_player_uidx ON team_players (team_id, player_id);

CREATE TABLE IF NOT EXISTS team_invites (
    id BIGSERIAL PRIMARY KEY,
    team_id BIGINT NOT NULL,
    code VARCHAR(32) NOT NULL UNIQUE,
    phone VARCHAR(40) NULL,
    email VARCHAR(160) NULL,
    role VARCHAR(60) NULL,
    created_by BIGINT NULL,
    accepted_by BIGINT NULL,
    accepted_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);

ALTER TABLE fixture_matches ADD COLUMN IF NOT EXISTS team_a_id BIGINT NULL;
ALTER TABLE fixture_matches ADD COLUMN IF NOT EXISTS team_b_id BIGINT NULL;
ALTER TABLE fixture_matches ADD COLUMN IF NOT EXISTS player_a_id BIGINT NULL;
ALTER TABLE fixture_matches ADD COLUMN IF NOT EXISTS player_b_id BIGINT NULL;
ALTER TABLE fixture_matches ADD COLUMN IF NOT EXISTS winner_team_id BIGINT NULL;

-- =====================================================================
-- PHASE 3: Scoring Engine Event Log & Match State
-- =====================================================================

CREATE TABLE IF NOT EXISTS match_states (
    id BIGSERIAL PRIMARY KEY,
    fixture_id BIGINT NOT NULL UNIQUE,
    sport VARCHAR(60) NOT NULL,
    state JSONB NOT NULL DEFAULT '{}'::jsonb,
    revision INTEGER NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);

ALTER TABLE match_events ADD COLUMN IF NOT EXISTS fixture_id BIGINT NULL;
ALTER TABLE match_events ADD COLUMN IF NOT EXISTS reverted_at TIMESTAMP NULL;
ALTER TABLE match_events ADD COLUMN IF NOT EXISTS client_mutation_id VARCHAR(120) NULL;
CREATE UNIQUE INDEX IF NOT EXISTS match_events_client_mutation_uidx ON match_events (client_mutation_id) WHERE client_mutation_id IS NOT NULL;
