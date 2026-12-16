<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Mail\PeersTransactionalMail;
use App\Models\Auction;
use App\Models\AuctionPlayer;
use App\Models\AuctionTeam;
use App\Models\Certificate;
use App\Models\FixtureMatch;
use App\Models\Registration;
use App\Models\Tournament;
use App\Models\TournamentCategory;
use App\Models\User;
use App\Services\NotificationDispatcher;
use App\Services\OrganisationPermission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrganiserDeskController extends Controller
{
    public function overview(Request $request, string $slug): JsonResponse
    {
        $t = Tournament::where('slug', $slug)->with(['organisation', 'categories', 'fixtures'])->firstOrFail();
        $role = OrganisationPermission::authorize($t->organisation, $request->user(), 'scorer');

        $regs = Registration::where('tournament_id', $t->id)->with('category')->latest()->get();
        $teams = DB::table('teams')->where('tournament_id', $t->id)->get();
        $groups = DB::table('tournament_groups')->where('tournament_id', $t->id)->get();
        $passTypes = DB::table('registration_pass_types')->where('tournament_id', $t->id)->get();
        $courts = DB::table('courts')->where('tournament_id', $t->id)->orderBy('sort_order')->get();
        $schedule = DB::table('schedule_settings')->where('tournament_id', $t->id)->first();
        $overlay = DB::table('overlay_settings')->where('tournament_id', $t->id)->first();
        $auction = Auction::where('tournament_id', $t->id)->with(['teams', 'players'])->first();
        $conductors = $auction
            ? DB::table('auction_conductors')
                ->join('users', 'users.id', '=', 'auction_conductors.user_id')
                ->where('auction_conductors.auction_id', $auction->id)
                ->select('users.id', 'users.name', 'users.email', 'auction_conductors.role')
                ->get()
            : [];

        $eligibleOwners = collect();
        if ($t->organisation) {
            $memberIds = DB::table('organisation_members')
                ->where('organisation_id', $t->organisation->id)
                ->pluck('user_id')
                ->push($t->organisation->owner_id)
                ->filter()
                ->unique()
                ->values();
            if ($memberIds->isNotEmpty()) {
                $eligibleOwners = User::whereIn('id', $memberIds)
                    ->select('id', 'name', 'email', 'handle', 'athlete_id')
                    ->orderBy('name')
                    ->get()
                    ->map(fn ($u) => [
                        'id' => $u->id,
                        'name' => $u->name,
                        'display_name' => $u->name,
                        'email' => $u->email,
                        'handle' => $u->handle,
                        'athlete_id' => $u->athlete_id,
                    ])
                    ->values();
            }
        }

        return response()->json([
            'tournament' => $t,
            'my_role' => $role,
            'registrations' => $regs,
            'teams' => $teams,
            'groups' => $groups,
            'pass_types' => $passTypes,
            'courts' => $courts,
            'schedule' => $schedule,
            'overlay' => $overlay,
            'auction' => $auction,
            'conductors' => $conductors,
            'eligible_owners' => $eligibleOwners,
        ]);
    }

    public function reviewRegistration(Request $request, string $slug, int $regId): JsonResponse
    {
        $t = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($t->organisation, $request->user(), 'moderator');

        $data = $request->validate(['action' => 'required|in:approve,reject']);
        $reg = Registration::where('tournament_id', $t->id)->findOrFail($regId);

        if ($data['action'] === 'approve') {
            $reg->update(['status' => 'confirmed', 'payment_status' => $reg->amount_inr > 0 ? 'paid' : 'free']);
            \App\Models\Team::where('registration_id', $reg->id)->update(['status' => 'confirmed']);
            if ($t->qr_pass_on_approval ?? true) {
                $note = $t->approval_note ? "\n\nNote from organiser: {$t->approval_note}" : '';
                Mail::to($reg->email)->send(new PeersTransactionalMail(
                    "Registration confirmed: {$t->title}",
                    "Hi {$reg->participant_name},\n\nYour registration for {$t->title} is confirmed!\nPass Code / QR: {$reg->pass_code}{$note}"
                ));
            }
            if ($reg->user_id) {
                NotificationDispatcher::notifyUser(
                    (int) $reg->user_id,
                    'registration_approved',
                    'Registration Confirmed',
                    "Your entry for {$t->title} is confirmed (Pass: {$reg->pass_code}).",
                    ['tournament_id' => $t->id, 'registration_id' => $reg->id, 'pass_code' => $reg->pass_code]
                );
            }
        } else {
            $reg->update(['status' => 'cancelled']);
            \App\Models\Team::where('registration_id', $reg->id)->update(['status' => 'withdrawn']);
            if ($t->email_on_rejection ?? true) {
                Mail::to($reg->email)->send(new PeersTransactionalMail(
                    "Registration update: {$t->title}",
                    "Hi {$reg->participant_name},\n\nYour registration for {$t->title} could not be approved and has been cancelled."
                ));
            }
            if ($reg->user_id) {
                NotificationDispatcher::notifyUser(
                    (int) $reg->user_id,
                    'registration_rejected',
                    'Registration Cancelled',
                    "Your entry for {$t->title} was not approved.",
                    ['tournament_id' => $t->id, 'registration_id' => $reg->id]
                );
            }
        }

        return response()->json(['data' => $reg->fresh()]);
    }

    public function issueCertificate(Request $request, string $slug): JsonResponse
    {
        $t = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($t->organisation, $request->user(), 'admin');

        $data = $request->validate([
            'registration_id' => 'nullable|integer|exists:registrations,id',
            'recipient_name' => 'required_without:registration_id|string|max:140',
            'achievement' => 'required|string|max:140',
        ]);

        $reg = ! empty($data['registration_id'])
            ? Registration::where('tournament_id', $t->id)->findOrFail($data['registration_id'])
            : null;

        $recipient = $data['recipient_name'] ?? $reg?->participant_name;
        do {
            $code = 'PS-' . strtoupper(Str::random(8));
        } while (Certificate::where('verification_code', $code)->exists());

        $cert = Certificate::create([
            'tournament_id' => $t->id,
            'registration_id' => $reg?->id,
            'recipient_name' => $recipient,
            'achievement' => $data['achievement'],
            'verification_code' => $code,
            'issued_at' => now(),
        ]);

        return response()->json(['data' => $cert], 201);
    }

    public function updateRegistration(Request $request, string $slug, int $regId): JsonResponse
    {
        $t = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($t->organisation, $request->user(), 'moderator');

        $reg = Registration::where('tournament_id', $t->id)->findOrFail($regId);
        $data = $request->validate([
            'participant_name' => 'nullable|string|max:140',
            'team_name' => 'nullable|string|max:140',
            'status' => 'nullable|in:pending_payment,confirmed,cancelled',
        ]);
        $reg->update($data);

        return response()->json(['data' => $reg->fresh()]);
    }

    public function saveEmailSettings(Request $request, string $slug): JsonResponse
    {
        $t = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($t->organisation, $request->user(), 'admin');

        $data = $request->validate([
            'auto_approve' => 'boolean',
            'email_on_submit' => 'boolean',
            'qr_pass_on_approval' => 'boolean',
            'email_on_rejection' => 'boolean',
            'approval_note' => 'nullable|string|max:1000',
        ]);
        $t->update($data);

        return response()->json(['data' => $t->fresh()]);
    }

    public function savePassType(Request $request, string $slug): JsonResponse
    {
        $t = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($t->organisation, $request->user(), 'admin');

        $data = $request->validate([
            'name' => 'required|string|max:80',
            'type' => 'required|in:team,visitor,vip',
            'enabled' => 'boolean',
            'capacity' => 'nullable|integer|min:1',
            'opens_at' => 'nullable|date',
            'closes_at' => 'nullable|date',
            'fee' => 'required|integer|min:0',
            'fee_text' => 'nullable|string|max:100',
            'includes_food' => 'boolean',
            'auto_approve' => 'boolean',
            'email_confirmation' => 'boolean',
        ]);

        $id = DB::table('registration_pass_types')->insertGetId([
            'tournament_id' => $t->id,
            'name' => $data['name'],
            'type' => $data['type'],
            'enabled' => $data['enabled'] ?? true,
            'capacity' => $data['capacity'] ?? null,
            'opens_at' => $data['opens_at'] ?? null,
            'closes_at' => $data['closes_at'] ?? null,
            'fee' => $data['fee'],
            'fee_text' => $data['fee_text'] ?? null,
            'includes_food' => $data['includes_food'] ?? false,
            'auto_approve' => $data['auto_approve'] ?? false,
            'email_confirmation' => $data['email_confirmation'] ?? true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['id' => $id], 201);
    }

    public function saveCategory(Request $request, string $slug): JsonResponse
    {
        $t = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($t->organisation, $request->user(), 'admin');

        $data = $request->validate([
            'id' => 'nullable|integer',
            'name' => 'required|string|max:120',
            'entry_type' => 'required|in:individual,doubles,team',
            'entry_fee' => 'required|integer|min:0',
        ]);

        if (! empty($data['id'])) {
            $cat = TournamentCategory::where('tournament_id', $t->id)->findOrFail($data['id']);
            $cat->update($data);
            return response()->json(['data' => $cat]);
        }

        $cat = $t->categories()->create($data);
        return response()->json(['data' => $cat], 201);
    }

    public function deleteCategory(Request $request, string $slug, int $catId): JsonResponse
    {
        $t = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($t->organisation, $request->user(), 'admin');
        TournamentCategory::where('tournament_id', $t->id)->where('id', $catId)->delete();
        return response()->json(['message' => 'Category removed.']);
    }

    public function saveGroup(Request $request, string $slug): JsonResponse
    {
        $t = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($t->organisation, $request->user(), 'admin');

        $data = $request->validate([
            'name' => 'required|string|max:80',
            'qualifiers_count' => 'required|integer|min:1|max:16',
        ]);

        $id = DB::table('tournament_groups')->insertGetId([
            'tournament_id' => $t->id,
            'name' => $data['name'],
            'qualifiers_count' => $data['qualifiers_count'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['id' => $id], 201);
    }

    public function addTeam(Request $request, string $slug): JsonResponse
    {
        $t = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($t->organisation, $request->user(), 'admin');

        $data = $request->validate([
            'name' => 'required|string|max:140',
            'short_code' => 'nullable|string|max:16',
            'group_id' => 'nullable|integer',
            'city_or_club' => 'nullable|string|max:140',
            'members' => 'nullable|array',
        ]);

        $teamId = DB::table('teams')->insertGetId([
            'tournament_id' => $t->id,
            'group_id' => $data['group_id'] ?? null,
            'name' => $data['name'],
            'short_code' => $data['short_code'] ?? strtoupper(substr($data['name'], 0, 3)),
            'city_or_club' => $data['city_or_club'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($data['members'] ?? [] as $mName) {
            if (trim((string) $mName) !== '') {
                DB::table('team_members')->insert([
                    'team_id' => $teamId,
                    'name' => trim((string) $mName),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return response()->json(['id' => $teamId], 201);
    }

    public function assignRemainingEvenly(Request $request, string $slug): JsonResponse
    {
        $t = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($t->organisation, $request->user(), 'admin');

        $groups = DB::table('tournament_groups')->where('tournament_id', $t->id)->pluck('id')->values();
        if ($groups->isEmpty()) {
            throw ValidationException::withMessages(['groups' => 'Create at least one group first.']);
        }

        $unassigned = DB::table('teams')->where('tournament_id', $t->id)->whereNull('group_id')->pluck('id');
        foreach ($unassigned as $idx => $teamId) {
            DB::table('teams')->where('id', $teamId)->update(['group_id' => $groups[$idx % $groups->count()]]);
        }

        return response()->json(['assigned' => $unassigned->count()]);
    }

    public function updateTeam(Request $request, string $slug, int $teamId): JsonResponse
    {
        $t = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($t->organisation, $request->user(), 'admin');

        $data = $request->validate([
            'name' => 'required|string|max:140',
            'group_id' => 'nullable|integer',
        ]);
        DB::table('teams')->where('tournament_id', $t->id)->where('id', $teamId)->update($data);

        return response()->json(['message' => 'Team updated.']);
    }

    public function deleteTeam(Request $request, string $slug, int $teamId): JsonResponse
    {
        $t = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($t->organisation, $request->user(), 'admin');
        DB::table('teams')->where('tournament_id', $t->id)->where('id', $teamId)->delete();
        return response()->json(['message' => 'Team removed.']);
    }

    public function enableAuction(Request $request, string $slug): JsonResponse
    {
        $t = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($t->organisation, $request->user(), 'admin');

        $auction = Auction::firstOrCreate(
            ['tournament_id' => $t->id],
            [
                'organizer_id' => $request->user()->id,
                'title' => "{$t->title} Player Auction",
                'slug' => "{$t->slug}-auction-" . Str::lower(Str::random(4)),
                'sport' => $t->sport,
                'status' => 'upcoming',
                'city' => $t->city,
                'venue' => $t->venue,
                'starts_at' => $t->start_date,
                'team_purse' => 1000000,
                'min_squad_size' => 5,
                'max_squad_size' => 15,
                'bid_timer_seconds' => 20,
            ]
        );

        return response()->json(['data' => $auction->load(['teams', 'players'])], 201);
    }

    public function updateAuctionConfig(Request $request, string $slug): JsonResponse
    {
        $t = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($t->organisation, $request->user(), 'admin');
        $auction = Auction::where('tournament_id', $t->id)->firstOrFail();

        $data = $request->validate([
            'team_purse' => 'required|integer|min:1000',
            'min_squad_size' => 'required|integer|min:1|max:50',
            'max_squad_size' => 'required|integer|min:1|max:50|gte:min_squad_size',
            'bid_timer_seconds' => 'required|integer|min:5|max:300',
            'increment_slabs' => 'nullable|array',
            'player_registration_fee' => 'required|integer|min:0',
        ]);

        $auction->update($data);

        return response()->json(['data' => $auction->fresh()]);
    }

    public function addAuctionTeam(Request $request, string $slug): JsonResponse
    {
        $t = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($t->organisation, $request->user(), 'admin');
        $auction = Auction::where('tournament_id', $t->id)->firstOrFail();

        $data = $request->validate([
            'name' => 'required|string|max:140',
            'short_code' => 'required|string|max:10',
            'color_hex' => 'nullable|string|max:20',
            'initial_purse' => 'nullable|integer|min:1000',
        ]);

        $purse = $data['initial_purse'] ?? $auction->team_purse;
        $team = AuctionTeam::create([
            'auction_id' => $auction->id,
            'name' => $data['name'],
            'short_code' => strtoupper($data['short_code']),
            'color_hex' => $data['color_hex'] ?? '#1D4ED8',
            'initial_purse' => $purse,
            'remaining_purse' => $purse,
            'players_count' => 0,
        ]);

        return response()->json(['data' => $team], 201);
    }

    public function addAuctionPlayer(Request $request, string $slug): JsonResponse
    {
        $t = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($t->organisation, $request->user(), 'admin');
        $auction = Auction::where('tournament_id', $t->id)->firstOrFail();

        $data = $request->validate([
            'name' => 'required|string|max:140',
            'role' => 'required|string|max:60',
            'category_set' => 'nullable|string|max:40',
            'base_price' => 'required|integer|min:100',
        ]);

        $player = AuctionPlayer::create([
            'auction_id' => $auction->id,
            'name' => $data['name'],
            'role' => $data['role'],
            'category_set' => $data['category_set'] ?? 'Set A',
            'base_price' => $data['base_price'],
            'status' => 'pending',
            'approved' => true,
        ]);

        return response()->json(['data' => $player], 201);
    }

    public function addConductor(Request $request, string $slug): JsonResponse
    {
        $t = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($t->organisation, $request->user(), 'admin');
        $auction = Auction::where('tournament_id', $t->id)->firstOrFail();

        $data = $request->validate(['email' => 'required|email']);
        $user = User::where('email', $data['email'])->firstOrFail();

        DB::table('auction_conductors')->updateOrInsert(
            ['auction_id' => $auction->id, 'user_id' => $user->id],
            ['role' => 'auctioneer', 'created_at' => now(), 'updated_at' => now()]
        );

        return response()->json(['message' => "{$user->name} added as auction conductor."], 201);
    }

    public function checkIn(Request $request, string $slug): JsonResponse
    {
        $t = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($t->organisation, $request->user(), 'moderator');

        $data = $request->validate(['pass_code' => 'required|string|max:32']);
        $reg = Registration::where('tournament_id', $t->id)
            ->where('pass_code', strtoupper(trim($data['pass_code'])))
            ->first();

        if (! $reg) {
            throw ValidationException::withMessages(['pass_code' => 'No registration found with that pass code.']);
        }

        $reg->update(['checked_in_at' => now()]);
        return response()->json(['data' => $reg->fresh()]);
    }

    public function generateDraws(Request $request, string $slug): JsonResponse
    {
        $t = Tournament::where('slug', $slug)->with(['organisation', 'categories'])->firstOrFail();
        OrganisationPermission::authorize($t->organisation, $request->user(), 'admin');

        $data = $request->validate([
            'category_id' => 'required|integer',
            'draw_format' => 'required|in:knockout,round_robin,group_knockout',
        ]);

        $teamNames = DB::table('teams')->where('tournament_id', $t->id)->pluck('name')->values();
        if ($teamNames->count() < 2) {
            $teamNames = Registration::where('tournament_id', $t->id)
                ->where('category_id', $data['category_id'])
                ->where('status', 'confirmed')
                ->pluck('participant_name')
                ->values();
        }

        if ($teamNames->count() < 2) {
            throw ValidationException::withMessages(['teams' => 'At least 2 confirmed teams/entries are required to generate a draw.']);
        }

        $matches = [];
        $matchNo = 1;
        if ($data['draw_format'] === 'round_robin' || $data['draw_format'] === 'group_knockout') {
            for ($i = 0; $i < $teamNames->count(); $i++) {
                for ($j = $i + 1; $j < $teamNames->count(); $j++) {
                    $matches[] = FixtureMatch::create([
                        'tournament_id' => $t->id,
                        'category_id' => $data['category_id'],
                        'round_name' => $data['draw_format'] === 'group_knockout' ? 'Group Stage' : 'Round Robin',
                        'match_number' => $matchNo++,
                        'court_name' => 'Court ' . (($matchNo % 2) + 1),
                        'participant_a_name' => $teamNames[$i],
                        'participant_b_name' => $teamNames[$j],
                        'status' => 'scheduled',
                    ]);
                }
            }
        } else {
            $round1 = [];
            for ($i = 0; $i < $teamNames->count(); $i += 2) {
                $teamA = $teamNames[$i];
                $teamB = $teamNames[$i + 1] ?? 'BYE';
                $isBye = strcasecmp($teamB, 'BYE') === 0;
                $m = FixtureMatch::create([
                    'tournament_id' => $t->id,
                    'category_id' => $data['category_id'],
                    'round_name' => 'Round 1',
                    'match_number' => $matchNo++,
                    'court_name' => $isBye ? null : 'Court 1',
                    'participant_a_name' => $teamA,
                    'participant_b_name' => $teamB,
                    'status' => $isBye ? 'completed' : 'scheduled',
                    'winner_name' => $isBye ? $teamA : null,
                    'score_summary' => $isBye ? 'BYE' : null,
                ]);
                $round1[] = $m;
                $matches[] = $m;
            }

            // Auto-advance BYE winners into Round 2 slots
            if (count($round1) > 1) {
                for ($k = 0; $k < count($round1); $k += 2) {
                    $mA = $round1[$k] ?? null;
                    $mB = $round1[$k + 1] ?? null;
                    $advA = ($mA && $mA->status === 'completed' && $mA->winner_name) ? $mA->winner_name : ($mA ? "Winner M{$mA->match_number}" : 'TBD');
                    $advB = ($mB && $mB->status === 'completed' && $mB->winner_name) ? $mB->winner_name : ($mB ? "Winner M{$mB->match_number}" : 'BYE');
                    $r2Bye = strcasecmp($advB, 'BYE') === 0;
                    $matches[] = FixtureMatch::create([
                        'tournament_id' => $t->id,
                        'category_id' => $data['category_id'],
                        'round_name' => 'Round 2',
                        'match_number' => $matchNo++,
                        'court_name' => $r2Bye ? null : 'Court 1',
                        'participant_a_name' => $advA,
                        'participant_b_name' => $advB,
                        'status' => $r2Bye ? 'completed' : 'scheduled',
                        'winner_name' => $r2Bye ? $advA : null,
                        'score_summary' => $r2Bye ? 'BYE' : null,
                    ]);
                }
            }
        }

        return response()->json(['data' => $matches], 201);
    }

    public function updateMatch(Request $request, string $slug, int $matchId): JsonResponse
    {
        $t = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($t->organisation, $request->user(), 'moderator');

        $match = FixtureMatch::where('tournament_id', $t->id)->findOrFail($matchId);
        $data = $request->validate([
            'court_name' => 'nullable|string|max:60',
            'scheduled_at' => 'nullable|date',
            'participant_a_name' => 'required|string|max:140',
            'participant_b_name' => 'required|string|max:140',
        ]);

        $match->update($data);
        return response()->json(['data' => $match->fresh()]);
    }

    public function saveSchedule(Request $request, string $slug): JsonResponse
    {
        $t = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($t->organisation, $request->user(), 'admin');

        $data = $request->validate([
            'venue' => 'nullable|string|max:255',
            'match_length_minutes' => 'required|integer|min:10|max:360',
            'parallel_matches' => 'required|integer|min:1|max:20',
            'courts' => 'nullable|array',
            'playing_days' => 'nullable|array',
            'breaks' => 'nullable|array',
            'apply' => 'boolean',
        ]);

        $playingDays = ! empty($data['playing_days'])
            ? $data['playing_days']
            : [['date' => now()->parse($t->start_date)->toDateString(), 'start_time' => '09:00', 'end_time' => '18:00']];
        $breaks = $data['breaks'] ?? [];

        DB::table('schedule_settings')->updateOrInsert(
            ['tournament_id' => $t->id],
            [
                'venue' => $data['venue'] ?? $t->venue,
                'match_length_minutes' => $data['match_length_minutes'],
                'parallel_matches' => $data['parallel_matches'],
                'playing_days' => json_encode($playingDays),
                'breaks' => json_encode($breaks),
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );
        if (! empty($data['venue'])) {
            $t->update(['venue' => $data['venue']]);
        }

        $courtList = ! empty($data['courts']) ? $data['courts'] : ['Court 1', 'Court 2'];
        $matches = FixtureMatch::where('tournament_id', $t->id)
            ->where('participant_a_name', '!=', 'BYE')
            ->where('participant_b_name', '!=', 'BYE')
            ->orderBy('match_number')
            ->get();

        $preview = [];
        $clashes = [];
        $dayIdx = 0;
        $curDay = $playingDays[0];
        $slotTime = now()->parse(($curDay['date'] ?? now()->parse($t->start_date)->toDateString()) . ' ' . ($curDay['start_time'] ?? '09:00'));
        $dayEnd = now()->parse(($curDay['date'] ?? now()->parse($t->start_date)->toDateString()) . ' ' . ($curDay['end_time'] ?? '18:00'));
        $usedInSlot = 0;

        foreach ($matches as $idx => $m) {
            if ($usedInSlot >= (int) $data['parallel_matches']) {
                $slotTime = $slotTime->copy()->addMinutes((int) $data['match_length_minutes']);
                $usedInSlot = 0;
            }

            // Skip break windows
            foreach ($breaks as $brk) {
                $bStart = now()->parse($slotTime->toDateString() . ' ' . ($brk['start_time'] ?? '13:00'));
                $bEnd = now()->parse($slotTime->toDateString() . ' ' . ($brk['end_time'] ?? '14:00'));
                if ($slotTime->gte($bStart) && $slotTime->lt($bEnd)) {
                    $slotTime = $bEnd->copy();
                    $usedInSlot = 0;
                }
            }

            // Advance to next playing day if past daily end_time
            if ($slotTime->copy()->addMinutes((int) $data['match_length_minutes'])->gt($dayEnd) && isset($playingDays[$dayIdx + 1])) {
                $dayIdx++;
                $curDay = $playingDays[$dayIdx];
                $slotTime = now()->parse(($curDay['date'] ?? now()->toDateString()) . ' ' . ($curDay['start_time'] ?? '09:00'));
                $dayEnd = now()->parse(($curDay['date'] ?? now()->toDateString()) . ' ' . ($curDay['end_time'] ?? '18:00'));
                $usedInSlot = 0;
            }

            $court = $courtList[$usedInSlot % count($courtList)];
            $usedInSlot++;

            // Court & player clash check in same slot
            foreach ($preview as $prev) {
                if ($prev['scheduled_at'] === $slotTime->toIso8601String() && (
                    $prev['participant_a_name'] === $m->participant_a_name ||
                    $prev['participant_b_name'] === $m->participant_b_name ||
                    $prev['court_name'] === $court
                )) {
                    $clashes[] = "Court/player clash detected & resolved for Match #{$m->match_number}";
                    $slotTime = $slotTime->copy()->addMinutes((int) $data['match_length_minutes']);
                    $usedInSlot = 1;
                }
            }

            $item = [
                'id' => $m->id,
                'match_number' => $m->match_number,
                'court_name' => $court,
                'scheduled_at' => $slotTime->toIso8601String(),
                'participant_a_name' => $m->participant_a_name,
                'participant_b_name' => $m->participant_b_name,
            ];
            $preview[] = $item;

            if (! empty($data['apply'])) {
                $m->update(['court_name' => $court, 'scheduled_at' => $slotTime]);
            }
            $slotIdx++;
        }

        return response()->json(['preview' => $preview, 'clashes' => $clashes, 'applied' => (bool) ($data['apply'] ?? false)]);
    }

    public function saveCourt(Request $request, string $slug): JsonResponse
    {
        $t = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($t->organisation, $request->user(), 'moderator');

        $data = $request->validate([
            'name' => 'required|string|max:80',
            'area_label' => 'nullable|string|max:80',
        ]);

        $id = DB::table('courts')->insertGetId([
            'tournament_id' => $t->id,
            'name' => $data['name'],
            'area_label' => $data['area_label'] ?? $data['name'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['id' => $id], 201);
    }
}
