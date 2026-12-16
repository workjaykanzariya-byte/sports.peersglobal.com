<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Player;
use App\Models\Team;
use App\Models\TeamInvite;
use App\Models\TeamPlayer;
use App\Models\Tournament;
use App\Services\OrganisationPermission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TeamController extends Controller
{
    public function index(string $slug): JsonResponse
    {
        $tournament = Tournament::where('slug', $slug)->firstOrFail();
        $sportCfg = config('sports.' . strtolower((string) $tournament->sport), []);
        $minSquad = (int) ($tournament->squad_size ?: ($sportCfg['squad_min'] ?? 5));
        $maxSquad = (int) ($sportCfg['squad_max'] ?? max($minSquad, 18));

        $teams = Team::where('tournament_id', $tournament->id)
            ->with(['teamPlayers.player', 'category:id,name'])
            ->orderBy('id')
            ->get()
            ->map(function (Team $team) use ($minSquad, $maxSquad) {
                $arr = $team->toArray();
                $arr['squad_count'] = $team->teamPlayers->count();
                $arr['min_squad'] = $minSquad;
                $arr['max_squad'] = $maxSquad;
                $arr['below_minimum'] = $team->teamPlayers->count() < $minSquad;
                return $arr;
            });

        return response()->json(['data' => $teams]);
    }

    public function store(Request $request, string $slug): JsonResponse
    {
        $tournament = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($tournament->organisation, $request->user(), 'admin');

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'short_code' => 'nullable|string|max:16',
            'category_id' => 'nullable|integer|exists:tournament_categories,id',
            'city' => 'nullable|string|max:120',
            'logo_url' => 'nullable|string|max:500',
            'colour' => 'nullable|string|max:32',
            'group_name' => 'nullable|string|max:80',
            'seed' => 'nullable|integer|min:1',
            'squad' => 'nullable|array',
        ]);

        $team = DB::transaction(function () use ($tournament, $data) {
            $team = Team::create([
                'tournament_id' => $tournament->id,
                'organisation_id' => $tournament->organisation_id,
                'category_id' => $data['category_id'] ?? null,
                'name' => $data['name'],
                'short_code' => strtoupper($data['short_code'] ?? substr(preg_replace('/[^A-Za-z0-9]/', '', $data['name']), 0, 4)),
                'city' => $data['city'] ?? $tournament->city,
                'logo_url' => $data['logo_url'] ?? null,
                'colour' => $data['colour'] ?? '#1D4ED8',
                'group_name' => $data['group_name'] ?? null,
                'seed' => $data['seed'] ?? null,
                'status' => 'confirmed',
                'invite_code' => 'TM-' . strtoupper(Str::random(6)),
            ]);

            if (! empty($data['squad'])) {
                foreach ($data['squad'] as $item) {
                    $name = is_array($item) ? trim((string) ($item['name'] ?? $item['full_name'] ?? '')) : trim((string) $item);
                    if ($name === '') {
                        continue;
                    }
                    $player = Player::create(['full_name' => $name]);
                    TeamPlayer::create([
                        'team_id' => $team->id,
                        'player_id' => $player->id,
                        'jersey_no' => is_array($item) ? ($item['jersey_no'] ?? null) : null,
                        'role' => is_array($item) ? ($item['role'] ?? null) : null,
                        'status' => 'active',
                    ]);
                }
            }

            return $team;
        });

        return response()->json(['data' => $team->load('teamPlayers.player')], 201);
    }

    public function show(int $id): JsonResponse
    {
        $team = Team::with(['teamPlayers.player', 'tournament:id,slug,title,sport', 'category:id,name'])->findOrFail($id);
        return response()->json(['data' => $team]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $team = Team::with('tournament.organisation')->findOrFail($id);
        OrganisationPermission::authorize($team->tournament->organisation, $request->user(), 'admin');

        $data = $request->validate([
            'name' => 'sometimes|required|string|max:120',
            'short_code' => 'nullable|string|max:16',
            'city' => 'nullable|string|max:120',
            'logo_url' => 'nullable|string|max:500',
            'colour' => 'nullable|string|max:32',
            'group_name' => 'nullable|string|max:80',
            'seed' => 'nullable|integer|min:1',
            'status' => 'nullable|in:confirmed,pending,withdrawn',
        ]);

        if (isset($data['short_code'])) {
            $data['short_code'] = strtoupper($data['short_code']);
        }
        $team->update($data);

        return response()->json(['data' => $team->fresh('teamPlayers.player')]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $team = Team::with('tournament.organisation')->findOrFail($id);
        OrganisationPermission::authorize($team->tournament->organisation, $request->user(), 'admin');

        DB::transaction(function () use ($team) {
            TeamPlayer::where('team_id', $team->id)->delete();
            TeamInvite::where('team_id', $team->id)->delete();
            $team->delete();
        });

        return response()->json(['message' => 'Team deleted.']);
    }

    public function addPlayer(Request $request, int $id): JsonResponse
    {
        $team = Team::with('tournament.organisation')->findOrFail($id);
        OrganisationPermission::authorize($team->tournament->organisation, $request->user(), 'admin');

        // Support bulk paste via players[] or single player
        if ($request->has('players') && is_array($request->input('players'))) {
            $added = [];
            DB::transaction(function () use ($request, $team, &$added) {
                foreach ($request->input('players') as $row) {
                    $name = trim((string) ($row['full_name'] ?? $row['name'] ?? ''));
                    if ($name === '') {
                        continue;
                    }
                    $player = ! empty($row['player_id'])
                        ? Player::findOrFail((int) $row['player_id'])
                        : Player::create([
                            'full_name' => $name,
                            'phone' => $row['phone'] ?? null,
                            'email' => $row['email'] ?? null,
                        ]);

                    $tp = TeamPlayer::updateOrCreate(
                        ['team_id' => $team->id, 'player_id' => $player->id],
                        [
                            'jersey_no' => $row['jersey_no'] ?? null,
                            'role' => $row['role'] ?? null,
                            'is_captain' => (bool) ($row['is_captain'] ?? false),
                            'is_vice_captain' => (bool) ($row['is_vice_captain'] ?? false),
                            'is_wicketkeeper' => (bool) ($row['is_wicketkeeper'] ?? false),
                            'position' => $row['position'] ?? null,
                            'status' => $row['status'] ?? 'active',
                        ]
                    );
                    $added[] = $tp->load('player');
                }
            });
            return response()->json(['data' => $added], 201);
        }

        $data = $request->validate([
            'player_id' => 'nullable|integer|exists:players,id',
            'full_name' => 'required_without:player_id|string|max:140',
            'phone' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:160',
            'jersey_no' => 'nullable|integer|min:0|max:999',
            'role' => 'nullable|string|max:60',
            'is_captain' => 'nullable|boolean',
            'is_vice_captain' => 'nullable|boolean',
            'is_wicketkeeper' => 'nullable|boolean',
            'batting_style' => 'nullable|string|max:40',
            'bowling_style' => 'nullable|string|max:40',
            'position' => 'nullable|string|max:60',
            'status' => 'nullable|in:active,bench',
        ]);

        $tp = DB::transaction(function () use ($team, $data) {
            if (! empty($data['player_id'])) {
                $player = Player::findOrFail((int) $data['player_id']);
            } else {
                $player = Player::create([
                    'full_name' => $data['full_name'],
                    'phone' => $data['phone'] ?? null,
                    'email' => $data['email'] ?? null,
                ]);
            }

            if (! empty($data['is_captain'])) {
                TeamPlayer::where('team_id', $team->id)->update(['is_captain' => false]);
                $team->update(['captain_player_id' => $player->id]);
            }

            return TeamPlayer::updateOrCreate(
                ['team_id' => $team->id, 'player_id' => $player->id],
                [
                    'jersey_no' => $data['jersey_no'] ?? null,
                    'role' => $data['role'] ?? null,
                    'is_captain' => (bool) ($data['is_captain'] ?? false),
                    'is_vice_captain' => (bool) ($data['is_vice_captain'] ?? false),
                    'is_wicketkeeper' => (bool) ($data['is_wicketkeeper'] ?? false),
                    'batting_style' => $data['batting_style'] ?? null,
                    'bowling_style' => $data['bowling_style'] ?? null,
                    'position' => $data['position'] ?? null,
                    'status' => $data['status'] ?? 'active',
                ]
            );
        });

        return response()->json(['data' => $tp->load('player')], 201);
    }

    public function updatePlayer(Request $request, int $id, int $playerId): JsonResponse
    {
        $team = Team::with('tournament.organisation')->findOrFail($id);
        OrganisationPermission::authorize($team->tournament->organisation, $request->user(), 'admin');

        $tp = TeamPlayer::where('team_id', $team->id)->where('player_id', $playerId)->firstOrFail();

        $data = $request->validate([
            'jersey_no' => 'nullable|integer|min:0|max:999',
            'role' => 'nullable|string|max:60',
            'is_captain' => 'nullable|boolean',
            'is_vice_captain' => 'nullable|boolean',
            'is_wicketkeeper' => 'nullable|boolean',
            'batting_style' => 'nullable|string|max:40',
            'bowling_style' => 'nullable|string|max:40',
            'position' => 'nullable|string|max:60',
            'status' => 'nullable|in:active,bench',
        ]);

        if (! empty($data['is_captain'])) {
            TeamPlayer::where('team_id', $team->id)->update(['is_captain' => false]);
            $team->update(['captain_player_id' => $playerId]);
        }

        $tp->update($data);

        return response()->json(['data' => $tp->fresh('player')]);
    }

    public function removePlayer(Request $request, int $id, int $playerId): JsonResponse
    {
        $team = Team::with('tournament.organisation')->findOrFail($id);
        OrganisationPermission::authorize($team->tournament->organisation, $request->user(), 'admin');

        TeamPlayer::where('team_id', $team->id)->where('player_id', $playerId)->delete();

        return response()->json(['message' => 'Player removed from team.']);
    }

    public function createInvite(Request $request, int $id): JsonResponse
    {
        $team = Team::with('tournament.organisation')->findOrFail($id);
        OrganisationPermission::authorize($team->tournament->organisation, $request->user(), 'admin');

        $data = $request->validate([
            'phone' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:160',
            'role' => 'nullable|string|max:60',
        ]);

        $invite = TeamInvite::create([
            'team_id' => $team->id,
            'code' => 'INV-' . strtoupper(Str::random(8)),
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'role' => $data['role'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        return response()->json([
            'data' => $invite,
            'invite_url' => url("/invites/{$invite->code}"),
        ], 201);
    }

    public function acceptInvite(Request $request, string $code): JsonResponse
    {
        $user = $request->user();
        $invite = TeamInvite::where('code', $code)->firstOrFail();

        if ($invite->accepted_at) {
            return response()->json(['message' => 'Invite already accepted.', 'team_id' => $invite->team_id]);
        }

        $tp = DB::transaction(function () use ($user, $invite) {
            $player = Player::where('user_id', $user->id)->first();
            if (! $player) {
                $player = Player::create([
                    'user_id' => $user->id,
                    'full_name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'photo_url' => $user->photo_url,
                    'handle' => $user->handle,
                ]);
            }

            $tp = TeamPlayer::updateOrCreate(
                ['team_id' => $invite->team_id, 'player_id' => $player->id],
                ['role' => $invite->role, 'status' => 'active']
            );

            $invite->update([
                'accepted_by' => $user->id,
                'accepted_at' => now(),
            ]);

            return $tp;
        });

        return response()->json(['data' => $tp->load(['player', 'team'])]);
    }

    public function searchPlayers(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $players = Player::when($q !== '', function ($query) use ($q) {
            $like = '%' . strtolower($q) . '%';
            $query->whereRaw('LOWER(full_name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE ?', [$like])
                ->orWhereRaw('LOWER(COALESCE(phone, \'\')) LIKE ?', [$like])
                ->orWhereRaw('LOWER(COALESCE(handle, \'\')) LIKE ?', [$like]);
        })
            ->orderBy('full_name')
            ->limit(25)
            ->get();

        return response()->json(['data' => $players]);
    }

    public function playerProfile(int $id): JsonResponse
    {
        $player = Player::with(['user:id,name,handle,athlete_id,photo_url', 'teamPlayers.team.tournament:id,slug,title,sport'])
            ->findOrFail($id);

        $userStats = $player->user_id
            ? DB::table('player_stats')->where('user_id', $player->user_id)->get()
            : collect();

        return response()->json([
            'data' => [
                'player' => $player,
                'teams' => $player->teamPlayers->map(fn ($tp) => [
                    'team_id' => $tp->team_id,
                    'team_name' => $tp->team?->name,
                    'tournament_slug' => $tp->team?->tournament?->slug,
                    'tournament_title' => $tp->team?->tournament?->title,
                    'sport' => $tp->team?->tournament?->sport,
                    'jersey_no' => $tp->jersey_no,
                    'role' => $tp->role,
                    'is_captain' => $tp->is_captain,
                ]),
                'stats' => $userStats,
            ],
        ]);
    }
}
