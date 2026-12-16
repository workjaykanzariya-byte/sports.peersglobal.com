# Peers Sports — Flutter App API Answers (Part A)

> **Verified against:** Live Laravel `/api/v1` + PostgreSQL 19 (`PeersSports` seeded data) and backend source code.
> **Note:** Passwords and Sanctum tokens are redacted as `<PASSWORD>` / `<SANCTUM_TOKEN>`.

---

## 1. Production & Staging Base URLs
- **Local:** `http://127.0.0.1:8000/api/v1` (`APP_URL` on backend, `NEXT_PUBLIC_API_URL` on frontend)
- **Production:** `https://sports.peersglobal.com/api/v1` (live subdomain; CORS already whitelists `https://sports.peersglobal.com`). Configure separate `APP_URL` env values per environment.

---

## 2. `POST /api/v1/uploads`
- **Auth:** `Authorization: Bearer <SANCTUM_TOKEN>` (`auth:sanctum`)
- **Content-Type:** `multipart/form-data`
- **Field names:**
  - `file` (**required**, `file`, `mimes:jpg,jpeg,png,webp,gif,pdf`, max `5120` KB = **5 MB**)
  - `folder` (optional, `in:logos,banners,posters,rulebooks,proofs`; defaults to `'general'`)
- **Storage:** Saved on Laravel `public` disk under `storage/app/public/uploads/{folder}`.
- **Response (`201 Created`):**
  ```json
  {
    "url": "https://sports.peersglobal.com/storage/uploads/posters/abc123.jpg",
    "path": "uploads/posters/abc123.jpg"
  }
  ```

---

## 3. Real Sample JSON Requests & Responses (from Seeded Demo Data)

### `POST /api/v1/auth/login`
**Request:**
```json
{
  "email": "admin@peerssports.com",
  "password": "<PASSWORD>",
  "device_name": "flutter-test"
}
```
**Response (`200 OK`):**
```json
{
  "user": {
    "id": 1,
    "name": "admin",
    "email": "admin@peerssports.com",
    "email_verified_at": null,
    "created_at": "2026-12-15T05:14:07.000000Z",
    "updated_at": "2026-12-15T05:14:07.000000Z",
    "handle": "admin",
    "athlete_id": "PS-ADMIN1",
    "photo_url": null,
    "google_id": null,
    "profile_complete": true
  },
  "token": "<SANCTUM_TOKEN>"
}
```

### `GET /api/v1/auth/me` *(there is no `/me`; use `/auth/me`)*
**Response (`200 OK`):**
```json
{
  "user": {
    "id": 1,
    "name": "admin",
    "email": "admin@peerssports.com",
    "email_verified_at": null,
    "created_at": "2026-12-15T05:14:07.000000Z",
    "updated_at": "2026-12-15T05:14:07.000000Z",
    "handle": "admin",
    "athlete_id": "PS-ADMIN1",
    "photo_url": null,
    "google_id": null,
    "profile_complete": true
  }
}
```

### `GET /api/v1/tournaments` (List, trimmed to 1 item)
**Response (`200 OK`):**
```json
{
  "current_page": 1,
  "data": [
    {
      "id": 1001,
      "organisation_id": 1001,
      "title": "Skyline Winter Open",
      "slug": "skyline-winter-open",
      "sport": "badminton",
      "format": "knockout",
      "status": "upcoming",
      "city": "Bengaluru",
      "venue": "Skyline Indoor Arena",
      "start_date": "2027-01-03T00:00:00.000000Z",
      "end_date": "2027-01-05T00:00:00.000000Z",
      "accept_registrations": true,
      "payment_method": "free"
    }
  ],
  "per_page": 12,
  "total": 4,
  "counts": {
    "all": 4,
    "live": 1,
    "upcoming": 2,
    "completed": 1,
    "play_days": 0
  },
  "venues": ["Andheri Turf Ground", "Capital Tennis Club", "Skyline Indoor Arena", "Western Sports Complex"]
}
```

### `GET /api/v1/tournaments/skyline-winter-open` (Detail, trimmed)
**Response (`200 OK`):**
```json
{
  "data": {
    "id": 1001,
    "organisation_id": 1001,
    "created_by": 1001,
    "title": "Skyline Winter Open",
    "slug": "skyline-winter-open",
    "sport": "badminton",
    "format": "knockout",
    "status": "upcoming",
    "city": "Bengaluru",
    "venue": "Skyline Indoor Arena",
    "start_date": "2027-01-03T00:00:00.000000Z",
    "end_date": "2027-01-05T00:00:00.000000Z",
    "registration_deadline": "2026-12-29T23:59:00.000000Z",
    "accept_registrations": true,
    "country": "India",
    "currency": "INR",
    "payment_method": "free",
    "organisation": {
      "id": 1001,
      "name": "Skyline Shuttle Club",
      "slug": "skyline-shuttle-club",
      "sport_focus": "Badminton",
      "city": "Bengaluru",
      "members_count": 3
    },
    "categories": [
      {
        "id": 1001,
        "tournament_id": 1001,
        "name": "Men's Singles",
        "entry_type": "individual",
        "entry_fee": 0
      }
    ],
    "fixtures": [],
    "registrations": [],
    "my_role": null,
    "registration_open": true
  }
}
```

### `GET /api/v1/sync` & `GET /api/v1/sync/stream`
- **`GET /api/v1/sync`:** Returns `server_time`, `incremental`, `user`, `organisations`, `tournaments`, `registrations`, `matches`, `auctions`, `crew_profile`, `crew_bookings`, `active_devices_count`. *(Note: prior to Part B/C fix, `crew_bookings` query in `AppSyncController` referenced `requester_email` instead of `organizer_id`, returning 500 on PostgreSQL.)*
- **`GET /api/v1/sync/stream` (SSE initial + change events):**
  ```text
  event: connected
  data: {"server_time":"2026-12-15T06:45:00+00:00","cursor":"2026-12-15 05:14:07||"}

  event: sync
  data: {"changed":true,"server_time":"2026-12-15T06:45:04+00:00","cursor":"2026-12-15 06:45:03||"}
  ```

### `GET /api/v1/tournaments/{slug}/manage` (Organiser Desk Overview)
Requires `scorer+` role on the tournament's organisation. Returns:
```json
{
  "tournament": { "id": 1001, "title": "Skyline Winter Open", "categories": [], "fixtures": [] },
  "my_role": "owner",
  "registrations": [],
  "teams": [],
  "groups": [],
  "pass_types": [],
  "courts": [],
  "schedule": null,
  "overlay": null,
  "auction": null,
  "conductors": []
}
```

### `GET /api/v1/auctions/western-premier-auction` (Detail, trimmed)
**Response (`200 OK`):**
```json
{
  "data": {
    "id": 1001,
    "organizer_id": 1001,
    "tournament_id": 1002,
    "title": "Western Premier Player Auction",
    "slug": "western-premier-auction",
    "sport": "cricket",
    "status": "live",
    "city": "Mumbai",
    "venue": "Andheri Turf Ground",
    "starts_at": "2026-12-14T11:00:00.000000Z",
    "team_purse": 1000000,
    "min_squad_size": 5,
    "max_squad_size": 15,
    "bid_timer_seconds": 20,
    "registration_fee": 0,
    "increment_slabs": [
      {"step": 5000, "upto": 50000},
      {"step": 10000, "upto": 200000}
    ],
    "current_player_id": 1002,
    "current_bid": 20000,
    "leading_team_id": 1002,
    "timer_ends_at": null,
    "teams": [
      {
        "id": 1001,
        "auction_id": 1001,
        "owner_user_id": 1003,
        "name": "Apex Strikers",
        "short_code": "APX",
        "color_hex": "#1D4ED8",
        "initial_purse": 1000000,
        "remaining_purse": 940000,
        "players_count": 1
      }
    ],
    "players": [],
    "permissions": {
      "can_control": false,
      "is_team_owner": false,
      "owned_team_ids": []
    }
  }
}
```

### `POST /api/v1/auctions/{id}/bid` *(Note: route takes numeric `{id}`, not `{slug}`)*
**Request:**
```json
{
  "team_id": 1001,
  "amount": 25000,
  "idempotency_key": "bid-1001-1002-25000"
}
```
**Response (`200 OK`):**
```json
{
  "bid": {
    "id": 1,
    "auction_id": 1001,
    "auction_player_id": 1002,
    "auction_team_id": 1001,
    "user_id": 1003,
    "amount": 25000,
    "idempotency_key": "bid-1001-1002-25000"
  },
  "auction": { "id": 1001, "current_bid": 25000, "leading_team_id": 1001 },
  "duplicate": false
}
```

---

## 4. Exact Bid Validation & Auction `permissions` Object

### `AuctionEngine::placeBid` Validation Rules & Errors (all `422` unless noted)
1. **Auth (`403`):** Caller must be team owner (`auction_teams.owner_user_id = $user->id`), assigned conductor, or org `admin`/`owner`. Message: `"Only assigned team owners or auction conductors can place bids for this team."`
2. **Idempotency:** If `idempotency_key` already exists in `auction_bids`, returns `200` immediately. *(Part B bug #8 fixes it to return full shape including `auction`.)*
3. **Auction status:** `auction.status !== 'live'` → `422` `{"auction": ["Auction is not live."]}`
4. **Active player:** `!auction.current_player_id` → `422` `{"player": ["No active player on the block."]}`
5. **Timer check:** `auction.timer_ends_at` set and `now() > timer_ends_at` → `422` `{"timer": ["Bid timer has expired."]}` (On valid bid, `timer_ends_at` resets to `now()->addSeconds(bid_timer_seconds)`).
6. **Squad limit:** `team.players_count >= auction.max_squad_size` → `422` `{"squad": ["{Team Name} has reached max squad size."]}`
7. **Not already leading:** `auction.leading_team_id === team.id` → `422` `{"team": ["{Team Name} is already the highest bidder."]}`
8. **Increment steps (`incrementFor`):**
   - If `current_bid` is null/0: `minNextBid = player.base_price`.
   - Otherwise: `minNextBid = current_bid + step`, checking `increment_slabs` (`up_to`, default `[50000->2000, 200000->5000, 999999999->10000]`, fallback `5000`).
   - If `bidAmount < minNextBid` → `422` `{"amount": ["Bid must be at least {minNextBid}."]}`
9. **Purse reserve check:**
   - `slotsNeededAfterThis = max(0, (min_squad_size - 1) - team.players_count)`
   - `reserveNeeded = slotsNeededAfterThis * 10000`
   - `maxBidAllowed = max(0, team.remaining_purse - reserveNeeded)`
   - If `bidAmount > maxBidAllowed` → `422` `{"purse": ["Insufficient purse. Max bid allowed for {Team Name} is {maxBidAllowed}." ]}`

### `permissions` Object in `GET /api/v1/auctions/{slug}`
- `can_control` (`boolean`): `true` if authenticated user is in `auction_conductors` for this auction OR has `admin`/`owner` role on the auction's organisation.
- `is_team_owner` (`boolean`): `true` if `owned_team_ids` is non-empty.
- `owned_team_ids` (`int[]`): IDs of `auction_teams` where `owner_user_id === $user->id`.

---

## 5. `/sync?since=` & Offline Deletions
- `GET /api/v1/sync?since=<ISO8601>` **does NOT return deleted rows** (none of the tables use `softDeletes`).
- **How offline clients should handle deletions:**
  1. Perform a full `GET /api/v1/sync` (without `since`) periodically or on app foreground/reconnect and reconcile local SQLite/Drift IDs against the returned IDs.
  2. When `GET /api/v1/sync/stream` emits `event: sync`, call `GET /api/v1/sync` (without `since` if local counts differ, or `?since=` for incremental updates).

---

## 6. `POST /tournaments` & `PATCH /tournaments/{slug}` Fields + Full Valid Body
- **`categories` (`required` on create, `nullable` on update):** Array of `{ id?: int, name: string(120), entry_type: "individual"|"doubles"|"team", entry_fee: int>=0, max_entries?: int>=2 }`.
- **Divisions:** Stored inside `categories` (each division is a category row).
- **`custom_questions` (`nullable|array`):** Array of `{ label: string, type: "text"|"number"|"date"|"date_of_birth"|"dropdown", options?: string[], required?: boolean }`.
- **`posters` (`nullable|array`):** Array of image URLs (`string[]`) uploaded via `POST /api/v1/uploads`.
- **`pass_types`:** **Not accepted** on `POST/PATCH /tournaments`; configured separately via `POST /api/v1/tournaments/{slug}/manage/pass-types`.

**Full Valid `POST /api/v1/tournaments` Request Body:**
```json
{
  "organisation_id": 1001,
  "title": "Peers Winter Badminton Open",
  "sport": "badminton",
  "format": "knockout",
  "accept_registrations": true,
  "registration_opens_at": "2026-12-20T00:00:00Z",
  "registration_deadline": "2027-01-01T23:59:00Z",
  "squad_size": 8,
  "country": "India",
  "city": "Bengaluru",
  "venue": "Skyline Indoor Arena",
  "map_url": "https://maps.google.com/?q=Skyline+Arena",
  "start_date": "2027-01-05",
  "end_date": "2027-01-07",
  "description": "Annual winter championship.",
  "rules": "BWF 21-point rally scoring.",
  "currency": "INR",
  "fee_note": "Includes shuttlecocks.",
  "prize_pool": "INR 50,000",
  "payment_method": "upi",
  "payment_notes": "Pay to skyline@upi and enter UTR.",
  "posters": ["https://sports.peersglobal.com/storage/uploads/posters/poster1.jpg"],
  "custom_questions": [
    {"label": "Date of Birth", "type": "date_of_birth", "required": true},
    {"label": "T-Shirt Size", "type": "dropdown", "options": ["S", "M", "L", "XL"], "required": true}
  ],
  "categories": [
    {"name": "Men's Singles Open", "entry_type": "individual", "entry_fee": 500, "max_entries": 64},
    {"name": "Mixed Doubles", "entry_type": "doubles", "entry_fee": 800, "max_entries": 32}
  ]
}
```

---

## 7. Accepted `role` Values
- **Organisation members:** `owner` (assigned on org creation), `admin`, `moderator`, `scorer`, `member` (accepted on add/update role: `admin|moderator|scorer|member`).
- **Crew (`POST /api/v1/marketplace/join`):** `scorer`, `umpire`, `commentator`, `streamer`.

---

## 8. Real-Time Broadcasting Connection Settings (Flutter)
- **Driver:** Configured via `BROADCAST_CONNECTION` (`reverb`, `pusher`, `log`, or `null` in `backend/config/broadcasting.php`).
- **Env variables (no secrets):**
  - Reverb: `REVERB_APP_KEY`, `REVERB_APP_SECRET`, `REVERB_APP_ID`, `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME`
  - Pusher: `PUSHER_APP_KEY`, `PUSHER_APP_SECRET`, `PUSHER_APP_ID`, `PUSHER_APP_CLUSTER`, `PUSHER_HOST`, `PUSHER_PORT`, `PUSHER_SCHEME`
- **Channel Auth Endpoint:** `POST /broadcasting/auth` (outside `/api/v1`), protected by `auth:sanctum`. Send `Authorization: Bearer <SANCTUM_TOKEN>` and `Accept: application/json`.
- **Private Channels (`backend/routes/channels.php`):**
  - `private-auction.{id}` (event: `.auction.updated`) — authorized for any signed-in user
  - `private-match.{id}` (event: `.match.score.updated`) — authorized for any signed-in user
  - `private-user.{id}` — authorized only when `$user->id === $id`


---

## Teams, Players & Sport-Specific Scoring Endpoints (Added Dec 2026)

- **`GET /api/v1/sports`** (public): Returns `config('sports')` array for all 14 sports (`slug`, `name`, `scoring_model`, `entry_types`, `squad_min`, `squad_max`, `playing_size`, `match_formats`, `default_points`, `standings_columns`, `tiebreakers`, `roles`).
- **`GET /api/v1/tournaments/{slug}/teams`** (public): Lists tournament teams with `team_players.player`, `squad_count`, `min_squad`, `below_minimum`.
- **`POST /api/v1/tournaments/{slug}/teams`** (auth `admin+`): `{ name, short_code?, city?, colour?, group_name?, squad?: [] }` → `201`.
- **`GET/PATCH/DELETE /api/v1/teams/{id}`**: Team detail/update/delete.
- **`POST /api/v1/teams/{id}/players`** (auth `admin+`): Single `{ full_name|player_id, jersey_no?, role?, is_captain?, is_vice_captain?, is_wicketkeeper?, position?, status? }` or bulk `{ players: [...] }` → `201`.
- **`PATCH/DELETE /api/v1/teams/{id}/players/{playerId}`** (auth `admin+`): Update role/status (`active`/`bench`) or remove player.
- **`POST /api/v1/teams/{id}/invites`** & **`POST /api/v1/invites/{code}/accept`**: Generate/accept team invite linking user to `Player`.
- **`GET /api/v1/players?q=`** & **`GET /api/v1/players/{id}`**: Player search and career stats profile.
- **`GET /api/v1/matches/{id}`** (public): Returns fixture + `state` (full scorecard) + `revision` + `teams` + `sport_config`.
- **`POST /api/v1/matches/{id}/start`** (auth `scorer+`): `{ overs?, players_per_side?, toss_winner?, toss_decision?, playing_xi_a?, playing_xi_b?, opening_batters?, opening_bowler? }` → initializes `match_states` & sets status `live`.
- **`POST /api/v1/matches/{id}/events`** (auth `scorer+`): `{ type, payload, client_mutation_id?, revision? }` → `201` (or `200` if `client_mutation_id` deduplicated, `409` on stale `revision`, `422` on invalid sport rule or completed match, `403` for non-scorer).
- **`POST /api/v1/matches/{id}/undo`** (auth `scorer+`): Reverts last event and replays state from `initialState`.
- **`POST /api/v1/matches/{id}/finish`** (auth `scorer+`): `{ result_type?, winner_team_id?, winner_name?, note? }` → completes match and advances knockout.
- **`GET /api/v1/matches/{id}/stream`** (public SSE): Emits `connected` and `match.updated` events whenever `revision` changes.
