# Changelog — Teams, Players & Sport-Specific Live Scoring

## Phase 0 — Bug Fixes (B1–B15)
- **B1**: Scoped `GET /api/v1/venues?organisation_id=` to return only the selected organisation's venues in the tournament wizard.
- **B2**: Fixed preview formatting (`Round Robin`, `Group + Knockout`) and avoided duplicating city in venue preview.
- **B3**: Sport-specific squad size rules; hidden for individual/doubles sports.
- **B4**: Manage > Draws format now defaults to the tournament's configured format.
- **B5**: Added "Open registrations immediately on publish" toggle in wizard + prominent banner on tournament page when closed.
- **B6**: Linked teams and registrations via `teams`, `players`, and `team_players`.
- **B7**: Enforced min/max squad size on both client (`register/page.tsx`) and server (`TournamentController::register`).
- **B8**: `TournamentController::register` respects `auto_approve` for free entries (`pending` vs `confirmed`).
- **B10**: `GET /api/v1/tournaments/{slug}` hides `organisation.join_code` unless the caller is `owner` or `admin`.
- **B14**: Added Net Run Rate (NRR) calculation and sorting for cricket standings.

## Phase 1 — Real Teams & Players
- Added additive PostgreSQL tables (`players`, `team_players`, `team_invites`) and columns (`teams.*`, `fixture_matches.*`) in `docs/postgres-scoring-phases.sql`.
- Added `Team`, `Player`, `TeamPlayer`, `TeamInvite` models and `TeamController` (`/tournaments/{slug}/teams`, `/teams/{id}`, `/teams/{id}/players`, `/teams/{id}/invites`, `/invites/{code}/accept`, `/players`, `/players/{id}`).
- Upgraded Organiser Desk `Manage > Teams` with real squad counts, below-minimum badge, player add/bulk-paste/bench/remove, and invite link copying.
- Upgraded public `Teams or Players` tab to show confirmed teams and full squads with links to `/players/{id}`.

## Phase 2 — Unified Sport Configuration
- Created `backend/config/sports.php` covering all 14 sports and exposed `GET /api/v1/sports`.

## Phase 3 & 4 — Authoritative Scoring Engine & Live Updates
- Created `ScoringEngine` interface, `ScoringEngineFactory`, `MatchState` model, and 9 sport engines (`CricketEngine`, `SetsEngine`, `TennisEngine`, `FootballEngine`, `BasketballEngine`, `KabaddiEngine`, `CarromEngine`, `ChessEngine`, `RaceEngine`).
- Upgraded `MatchScoringController` with `GET /matches/{id}`, `POST /matches/{id}/start`, `POST /matches/{id}/events` (with `409` revision check & `client_mutation_id` idempotency), `POST /matches/{id}/undo`, `POST /matches/{id}/finish`, and `GET /matches/{id}/stream` (SSE).

## Phase 5 — Web Screens
- Added public match page `/tournaments/[slug]/matches/[id]` (live SSE + polling fallback, Summary/Scorecard/Commentary/Squads tabs).
- Added mobile-friendly web scorer console `/tournaments/[slug]/matches/[id]/score`.
- Added player profile page `/players/[id]`.

## Phase 6 — Demo Seeder & Acceptance Tests
- Added `Database\Seeders\ScoringDemoSeeder` seeding all 14 sports with clubs, tournaments, 4 teams each, squads, and live/completed matches with real event logs.
- Added `Tests\Feature\ScoringAcceptanceTest`.
