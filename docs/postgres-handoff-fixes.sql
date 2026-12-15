-- Peers Sports: Flutter Backend Handoff (P0 + P1) additive PostgreSQL updates
-- Safe to run multiple times (idempotent).

ALTER TABLE fixture_matches
    ADD COLUMN IF NOT EXISTS revision INTEGER NOT NULL DEFAULT 1;

ALTER TABLE fixture_matches
    ADD COLUMN IF NOT EXISTS last_mutation_id VARCHAR(120) NULL;

CREATE INDEX IF NOT EXISTS fixture_matches_last_mutation_id_idx
    ON fixture_matches (last_mutation_id);
