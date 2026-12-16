<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\MatchScoreUpdated;
use App\Http\Controllers\Controller;
use App\Mail\PeersTransactionalMail;
use App\Models\FixtureMatch;
use App\Models\Organisation;
use App\Models\Registration;
use App\Models\Tournament;
use App\Models\TournamentCategory;
use App\Services\OrganisationPermission;
use App\Services\Scoring\MatchScoringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TournamentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Tournament::with(['organisation', 'categories']);

        if ($status = $request->query('status')) {
            if ($status === 'completed') {
                $query->whereIn('status', ['recent', 'completed']);
            } elseif ($status === 'play_days') {
                $query->whereDate('start_date', '<=', now()->addDays(7))
                    ->whereDate('end_date', '>=', now());
            } elseif ($status !== 'all') {
                $query->where('status', $status);
            }
        }
        if ($sport = $request->query('sport')) {
            $query->where('sport', $sport);
        }
        if ($city = $request->query('city')) {
            $query->where('city', 'like', "%{$city}%");
        }
        if ($venue = $request->query('venue')) {
            $query->where('venue', 'like', "%{$venue}%");
        }
        if ($format = $request->query('format')) {
            $query->where('format', $format);
        }
        if ($search = $request->query('q')) {
            $query->where(fn ($q) => $q->where('title', 'like', "%{$search}%")
                ->orWhere('city', 'like', "%{$search}%")
                ->orWhere('venue', 'like', "%{$search}%")
                ->orWhereHas('organisation', fn ($oq) => $oq->where('name', 'like', "%{$search}%")));
        }

        $sort = $request->query('sort', 'date');
        $sort === 'popular'
            ? $query->withCount('registrations')->orderByDesc('registrations_count')
            : $query->orderBy('start_date');

        $paginated = $query->paginate(12)->toArray();
        $paginated['counts'] = [
            'all' => Tournament::count(),
            'live' => Tournament::where('status', 'live')->count(),
            'upcoming' => Tournament::where('status', 'upcoming')->count(),
            'completed' => Tournament::whereIn('status', ['recent', 'completed'])->count(),
            'play_days' => Tournament::whereDate('start_date', '<=', now()->addDays(7))
                ->whereDate('end_date', '>=', now())
                ->count(),
        ];
        $paginated['venues'] = Tournament::select('venue')->distinct()->orderBy('venue')->pluck('venue');

        return response()->json($paginated);
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $tournament = Tournament::where('slug', $slug)
            ->with([
                'organisation',
                'categories',
                'fixtures' => fn ($q) => $q->orderBy('match_number'),
                'registrations' => fn ($q) => $q->where('status', 'confirmed')->select('id', 'tournament_id', 'category_id', 'participant_name', 'partner_name', 'team_name', 'roster', 'pass_type'),
            ])
            ->firstOrFail();

        $user = $request->user('sanctum');
        $myRole = $user && $tournament->organisation
            ? OrganisationPermission::roleForUser($tournament->organisation, $user)
            : null;

        $payload = $tournament->toArray();
        if (isset($payload['organisation']) && is_array($payload['organisation']) && ! in_array($myRole, ['owner', 'admin'], true)) {
            unset($payload['organisation']['join_code']);
        }

        return response()->json([
            'data' => [
                ...$payload,
                'my_role' => $myRole,
                'registration_open' => $this->isRegistrationOpen($tournament),
                'confirmed_registrations' => $tournament->registrations,
                'teams' => \App\Models\Team::where('tournament_id', $tournament->id)
                    ->where('status', 'confirmed')
                    ->with('teamPlayers.player')
                    ->orderBy('id')
                    ->get(),
            ],
        ]);
    }

    private function isRegistrationOpen(Tournament $tournament): bool
    {
        if ($tournament->status === 'completed' || ! $tournament->accept_registrations) {
            return false;
        }
        if ($tournament->end_date && now()->startOfDay()->greaterThan($tournament->end_date)) {
            return false;
        }
        if ($tournament->registration_opens_at && now()->lessThan($tournament->registration_opens_at)) {
            return false;
        }
        if ($tournament->registration_deadline && now()->greaterThan($tournament->registration_deadline)) {
            return false;
        }
        return true;
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateTournament($request);
        $user = $request->user();

        if (! empty($data['organisation_id'])) {
            $org = Organisation::findOrFail($data['organisation_id']);
            OrganisationPermission::authorize($org, $user, 'admin');
            $orgId = $org->id;
        } else {
            $orgId = Organisation::where('owner_id', $user->id)->value('id');
            if (! $orgId) {
                $org = Organisation::create([
                    'owner_id' => $user->id,
                    'name' => "{$user->name} Sports Club",
                    'slug' => Str::slug($user->name . '-club-' . Str::random(4)),
                    'sport_focus' => $data['sport'],
                    'sports' => [$data['sport']],
                    'city' => $data['city'],
                    'join_code' => strtoupper(Str::random(8)),
                ]);
                $orgId = $org->id;
            }
        }

        $slug = ! empty($data['slug'])
            ? $data['slug']
            : Str::slug($data['title']) . '-' . Str::lower(Str::random(5));

        $tournament = Tournament::create([
            'organisation_id' => $orgId,
            'created_by' => $user->id,
            'title' => $data['title'],
            'slug' => $slug,
            'sport' => $data['sport'],
            'format' => $data['format'],
            'status' => 'upcoming',
            'accept_registrations' => $data['accept_registrations'] ?? true,
            'registration_opens_at' => $data['registration_opens_at'] ?? null,
            'registration_deadline' => $data['registration_deadline'] ?? null,
            'squad_size' => $data['squad_size'] ?? null,
            'custom_questions' => $data['custom_questions'] ?? null,
            'country' => $data['country'] ?? 'India',
            'city' => $data['city'],
            'venue' => $data['venue'],
            'map_url' => $data['map_url'] ?? null,
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'description' => $data['description'] ?? null,
            'rules' => $data['rules'] ?? null,
            'currency' => $data['currency'] ?? 'INR',
            'fee_note' => $data['fee_note'] ?? null,
            'prize_pool' => $data['prize_pool'] ?? null,
            'payment_method' => $data['payment_method'] ?? 'free',
            'payment_notes' => $data['payment_notes'] ?? null,
            'cover_url' => $data['cover_url'] ?? null,
            'posters' => $data['posters'] ?? (! empty($data['cover_url']) ? [$data['cover_url']] : []),
            'rulebook_url' => $data['rulebook_url'] ?? null,
            'whatsapp_url' => $data['whatsapp_url'] ?? null,
            'contact' => $data['contact'] ?? null,
        ]);

        foreach ($data['categories'] as $cat) {
            $tournament->categories()->create($cat);
        }

        return response()->json(['data' => $tournament->load('categories', 'organisation')], 201);
    }

    public function update(Request $request, string $slug): JsonResponse
    {
        $tournament = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($tournament->organisation, $request->user(), 'admin');

        $data = $this->validateTournament($request, $tournament->id);
        $categories = $data['categories'] ?? null;
        unset($data['categories'], $data['organisation_id']);

        $tournament->update($data);

        if (is_array($categories)) {
            foreach ($categories as $cat) {
                if (! empty($cat['id'])) {
                    TournamentCategory::where('tournament_id', $tournament->id)
                        ->where('id', $cat['id'])
                        ->update([
                            'name' => $cat['name'],
                            'entry_type' => $cat['entry_type'],
                            'entry_fee' => $cat['entry_fee'],
                            'max_entries' => $cat['max_entries'] ?? null,
                        ]);
                } else {
                    $tournament->categories()->create($cat);
                }
            }
        }

        return response()->json(['data' => $tournament->fresh(['categories', 'organisation'])]);
    }

    public function destroy(Request $request, string $slug): JsonResponse
    {
        $tournament = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($tournament->organisation, $request->user(), 'owner');

        DB::transaction(function () use ($tournament) {
            $auctionIds = DB::table('auctions')->where('tournament_id', $tournament->id)->pluck('id');
            if ($auctionIds->isNotEmpty()) {
                DB::table('auction_conductors')->whereIn('auction_id', $auctionIds)->delete();
                DB::table('auction_bids')->whereIn('auction_id', $auctionIds)->delete();
                DB::table('auction_events')->whereIn('auction_id', $auctionIds)->delete();
                DB::table('auction_players')->whereIn('auction_id', $auctionIds)->delete();
                DB::table('auction_teams')->whereIn('auction_id', $auctionIds)->delete();
                DB::table('auctions')->whereIn('id', $auctionIds)->delete();
            }
            DB::table('overlay_settings')->where('tournament_id', $tournament->id)->delete();
            DB::table('fixture_matches')->where('tournament_id', $tournament->id)->delete();
            DB::table('registrations')->where('tournament_id', $tournament->id)->delete();
            $tournament->delete();
        });

        return response()->json(['message' => 'Tournament deleted.']);
    }

    public function toggleRegistrations(Request $request, string $slug): JsonResponse
    {
        $tournament = Tournament::where('slug', $slug)->with('organisation')->firstOrFail();
        OrganisationPermission::authorize($tournament->organisation, $request->user(), 'admin');
        $tournament->update(['accept_registrations' => ! $tournament->accept_registrations]);

        return response()->json([
            'accept_registrations' => $tournament->fresh()->accept_registrations,
        ]);
    }

    public function register(Request $request, string $slug): JsonResponse
    {
        $tournament = Tournament::where('slug', $slug)->firstOrFail();

        if (! $this->isRegistrationOpen($tournament)) {
            throw ValidationException::withMessages(['registration' => 'Registrations are closed for this tournament.']);
        }

        $user = $request->user('sanctum');
        if (! $user) {
            abort(401, 'Please sign in before registering.');
        }
        if (! $user->hasCompletedProfile()) {
            throw ValidationException::withMessages([
                'profile' => 'Please complete your Athlete Profile (name, email, handle, Athlete ID) before registering.',
            ]);
        }

        $data = $request->validate([
            'category_id' => 'required|integer|exists:tournament_categories,id',
            'participant_name' => 'required|string|max:140',
            'partner_name' => 'nullable|string|max:140',
            'team_name' => 'nullable|string|max:140',
            'email' => 'required|email',
            'phone' => 'required|string|max:30',
            'roster' => 'nullable|array',
            'pass_type' => 'nullable|string|max:40',
            'answers' => 'nullable|array',
            'payment_proof_url' => 'nullable|string|max:500',
        ]);

        $category = TournamentCategory::where('tournament_id', $tournament->id)->findOrFail($data['category_id']);

        // Validate team squad size (B7)
        if ($category->entry_type === 'team') {
            $rosterList = array_values(array_filter(array_map(
                fn ($item) => is_array($item) ? trim((string) ($item['name'] ?? '')) : trim((string) $item),
                is_array($data['roster'] ?? null) ? $data['roster'] : []
            )));
            $minSquad = (int) ($tournament->squad_size ?: 5);
            $maxSquad = max($minSquad, 18);
            if (count($rosterList) < $minSquad || count($rosterList) > $maxSquad) {
                throw ValidationException::withMessages([
                    'roster' => "Team squad must have between {$minSquad} and {$maxSquad} players (got " . count($rosterList) . ').',
                ]);
            }
        }

        // Enforce Pass Type open/close dates and enabled flag if configured
        $passTypeKey = $data['pass_type'] ?? 'team';
        $passRule = DB::table('registration_pass_types')
            ->where('tournament_id', $tournament->id)
            ->where('type', $passTypeKey)
            ->first();
        if ($passRule) {
            if (property_exists($passRule, 'enabled') && ! $passRule->enabled) {
                throw ValidationException::withMessages(['pass_type' => 'Selected pass type is currently disabled.']);
            }
            if (! empty($passRule->opens_at) && now()->lessThan($passRule->opens_at)) {
                throw ValidationException::withMessages(['pass_type' => 'Selected pass type registrations have not opened yet.']);
            }
            if (! empty($passRule->closes_at) && now()->greaterThan($passRule->closes_at)) {
                throw ValidationException::withMessages(['pass_type' => 'Selected pass type registration window has closed.']);
            }
        }

        // Validate required custom questions
        $submittedAnswers = is_array($data['answers'] ?? null) ? $data['answers'] : [];
        foreach ((array) ($tournament->custom_questions ?? []) as $rawQ) {
            $q = is_string($rawQ) ? ['label' => $rawQ, 'required' => false] : (array) $rawQ;
            $label = trim((string) ($q['label'] ?? ''));
            if ($label !== '' && ! empty($q['required']) && trim((string) ($submittedAnswers[$label] ?? '')) === '') {
                throw ValidationException::withMessages([
                    'answers' => "Please answer the required question: {$label}.",
                ]);
            }
        }

        $normalizedEmail = strtolower(trim($data['email']));
        $normalizedPhone = preg_replace('/\D+/', '', $data['phone']);
        $duplicate = Registration::where('tournament_id', $tournament->id)
            ->where('category_id', $category->id)
            ->whereNotIn('status', ['rejected', 'cancelled'])
            ->where(function ($q) use ($user, $normalizedEmail, $normalizedPhone, $data) {
                if ($user) {
                    $q->where('user_id', $user->id);
                }
                $q->orWhereRaw('LOWER(email) = ?', [$normalizedEmail])
                    ->orWhere('phone', trim($data['phone']));
                if ($normalizedPhone !== '' && DB::getDriverName() === 'pgsql') {
                    $q->orWhereRaw("regexp_replace(phone, '\\D', '', 'g') = ?", [$normalizedPhone]);
                }
            })
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'registration' => 'An active registration with this user, email, or phone already exists in this category.',
            ]);
        }
        $isFree = (int) $category->entry_fee === 0 || $tournament->payment_method === 'free';
        $isManual = in_array($tournament->payment_method, ['upi', 'bank', 'upi_and_bank', 'cash', 'contact_organiser'], true);
        $hasProof = ! empty($data['payment_proof_url']);

        $paymentStatus = $isFree
            ? 'free'
            : ($isManual && $hasProof ? 'submitted' : 'unpaid');
        $status = $isFree
            ? (($tournament->auto_approve ?? false) ? 'confirmed' : 'pending')
            : 'pending_payment';

        $registration = Registration::create([
            'tournament_id' => $tournament->id,
            'category_id' => $category->id,
            'user_id' => $user?->id,
            'participant_name' => $data['participant_name'],
            'partner_name' => $data['partner_name'] ?? null,
            'team_name' => $data['team_name'] ?? null,
            'email' => $data['email'],
            'phone' => $data['phone'],
            'roster' => $data['roster'] ?? null,
            'pass_type' => $data['pass_type'] ?? 'team',
            'pass_code' => 'PS-' . strtoupper(Str::random(8)),
            'answers' => $data['answers'] ?? null,
            'payment_proof_url' => $data['payment_proof_url'] ?? null,
            'amount_inr' => (int) $category->entry_fee,
            'payment_status' => $paymentStatus,
            'status' => $status,
        ]);

        if ($category->entry_type === 'team') {
            $tName = trim((string) ($data['team_name'] ?? $data['participant_name']));
            $team = \App\Models\Team::create([
                'tournament_id' => $tournament->id,
                'organisation_id' => $tournament->organisation_id,
                'category_id' => $category->id,
                'registration_id' => $registration->id,
                'name' => $tName,
                'short_code' => strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $tName), 0, 4)),
                'city' => $tournament->city,
                'colour' => '#1D4ED8',
                'status' => $status === 'confirmed' ? 'confirmed' : 'pending',
                'invite_code' => 'TM-' . strtoupper(Str::random(6)),
            ]);
            foreach ((array) ($data['roster'] ?? []) as $idx => $item) {
                $pName = is_array($item) ? trim((string) ($item['name'] ?? $item['full_name'] ?? '')) : trim((string) $item);
                if ($pName === '') {
                    continue;
                }
                $player = \App\Models\Player::create(['full_name' => $pName]);
                \App\Models\TeamPlayer::create([
                    'team_id' => $team->id,
                    'player_id' => $player->id,
                    'is_captain' => $idx === 0,
                    'status' => 'active',
                ]);
                if ($idx === 0) {
                    $team->update(['captain_player_id' => $player->id]);
                }
            }
        }

        if ($tournament->email_on_submit ?? true) {
            Mail::to($registration->email)->send(new PeersTransactionalMail(
                "Registration submitted: {$tournament->title}",
                "Hi {$registration->participant_name},\n\nYour registration for {$tournament->title} ({$category->name}) has been received.\nPass Code: {$registration->pass_code}\nStatus: {$registration->status}"
            ));
        }

        return response()->json([
            'data' => $registration,
            'requires_razorpay' => ! $isFree && ! $isManual,
            'is_manual_payment' => $isManual,
        ], 201);
    }

    public function generateDraws(Request $request, string $slug): JsonResponse
    {
        $tournament = Tournament::where('slug', $slug)->with(['organisation', 'categories'])->firstOrFail();
        OrganisationPermission::authorize($tournament->organisation, $request->user(), 'admin');

        $data = $request->validate([
            'category_id' => 'required|integer|exists:tournament_categories,id',
            'court_name' => 'nullable|string|max:60',
            'start_time' => 'nullable|date',
        ]);

        $entries = Registration::where('tournament_id', $tournament->id)
            ->where('category_id', $data['category_id'])
            ->where('status', 'confirmed')
            ->pluck('participant_name')
            ->values();

        if ($entries->count() < 2) {
            throw ValidationException::withMessages(['entries' => 'At least 2 confirmed entries are required.']);
        }

        $matches = [];
        $baseTime = $data['start_time'] ? now()->parse($data['start_time']) : now()->addDay()->setTime(9, 0);
        $court = $data['court_name'] ?? 'Court 1';

        for ($i = 0; $i < $entries->count(); $i += 2) {
            $a = $entries[$i];
            $b = $entries[$i + 1] ?? 'BYE';
            $slotTime = $baseTime->copy()->addMinutes(($i / 2) * 45);

            $conflict = FixtureMatch::where('tournament_id', $tournament->id)
                ->where('court_name', $court)
                ->where('scheduled_at', $slotTime)
                ->exists();
            if ($conflict) {
                $slotTime->addMinutes(45);
            }

            $matches[] = FixtureMatch::create([
                'tournament_id' => $tournament->id,
                'category_id' => $data['category_id'],
                'round_name' => 'Round 1',
                'match_number' => ($i / 2) + 1,
                'court_name' => $court,
                'scheduled_at' => $slotTime,
                'participant_a_name' => $a,
                'participant_b_name' => $b,
                'status' => 'scheduled',
            ]);
        }

        return response()->json(['data' => $matches], 201);
    }

    public function updateScore(Request $request, int $matchId): JsonResponse
    {
        $match = FixtureMatch::with('tournament.organisation')->findOrFail($matchId);
        OrganisationPermission::authorize($match->tournament->organisation, $request->user(), 'scorer');

        $raw = $request->all();
        foreach (['score_a', 'score_b'] as $field) {
            if (array_key_exists($field, $raw) && (is_int($raw[$field]) || is_float($raw[$field]))) {
                $raw[$field] = (string) $raw[$field];
            }
        }
        $request->replace($raw);

        $data = $request->validate([
            'score_a' => 'required|string|max:60',
            'score_b' => 'required|string|max:60',
            'status' => 'required|in:scheduled,live,completed',
            'winner_name' => 'nullable|string|max:140',
            'score_payload' => 'nullable|array',
            'expected_revision' => 'nullable|integer|min:1',
            'mutation_id' => 'nullable|string|max:120',
        ]);

        $hasRevisionCol = \Illuminate\Support\Facades\Schema::hasColumn('fixture_matches', 'revision');
        $hasMutationCol = \Illuminate\Support\Facades\Schema::hasColumn('fixture_matches', 'last_mutation_id');

        $result = DB::transaction(function () use ($matchId, $data, $hasRevisionCol, $hasMutationCol) {
            $locked = FixtureMatch::with('tournament')->where('id', $matchId)->lockForUpdate()->firstOrFail();

            if ($hasMutationCol && ! empty($data['mutation_id']) && $locked->last_mutation_id === $data['mutation_id']) {
                return ['status' => 200, 'match' => $locked, 'deduplicated' => true];
            }

            if ($hasRevisionCol && isset($data['expected_revision'])) {
                $currentRev = (int) ($locked->revision ?? 1);
                if ($currentRev !== (int) $data['expected_revision']) {
                    return ['status' => 409, 'match' => $locked, 'deduplicated' => false];
                }
            }

            $updatePayload = [
                'score_a' => (string) $data['score_a'],
                'score_b' => (string) $data['score_b'],
                'status' => $data['status'],
            ];
            if (array_key_exists('winner_name', $data)) {
                $updatePayload['winner_name'] = $data['winner_name'];
            }
            if (array_key_exists('score_payload', $data)) {
                $updatePayload['score_payload'] = $data['score_payload'];
            }
            if ($hasRevisionCol) {
                $updatePayload['revision'] = ((int) ($locked->revision ?? 1)) + 1;
            }
            if ($hasMutationCol && ! empty($data['mutation_id'])) {
                $updatePayload['last_mutation_id'] = $data['mutation_id'];
            }

            $locked->update($updatePayload);

            return ['status' => 200, 'match' => $locked->fresh('tournament'), 'deduplicated' => false];
        });

        if ($result['status'] === 409) {
            return response()->json([
                'message' => 'Match was updated by another scorer.',
                'data' => $result['match'],
            ], 409);
        }

        $fresh = $result['match'];
        if (! $result['deduplicated']) {
            $freshArray = $fresh->toArray();
            $freshArray['sport'] = $fresh->tournament?->sport;
            $freshArray['revision'] = (int) ($fresh->revision ?? 1);

            broadcast(new MatchScoreUpdated(
                $fresh->tournament_id,
                $fresh->id,
                $fresh->court_name,
                $freshArray
            ));

            $rev = (int) ($fresh->revision ?? 1);
            foreach (['match.updated', 'fixture.updated'] as $evt) {
                broadcast(new \App\Events\TournamentLiveUpdated(
                    $evt,
                    (string) \Illuminate\Support\Str::uuid(),
                    (int) $fresh->tournament_id,
                    (int) $fresh->id,
                    $rev,
                    $freshArray
                ));
            }

            if ($fresh->status === 'completed') {
                app(MatchScoringService::class)->advanceKnockoutIfReady($fresh);
                broadcast(new \App\Events\TournamentLiveUpdated(
                    'standings.updated',
                    (string) \Illuminate\Support\Str::uuid(),
                    (int) $fresh->tournament_id,
                    (int) $fresh->id,
                    $rev,
                    $freshArray
                ));
            }
        }

        return response()->json(['data' => $fresh]);
    }

    public function standings(Request $request, string $slug): JsonResponse
    {
        $tournament = Tournament::where('slug', $slug)->with(['categories', 'fixtures'])->firstOrFail();
        $categoryId = $request->query('category_id');
        $cats = $tournament->categories->when($categoryId, fn ($c) => $c->where('id', (int) $categoryId));
        if ($cats->isEmpty()) {
            $cats = collect([(object) ['id' => 0, 'name' => 'General']]);
        }

        $completed = $tournament->fixtures->filter(
            fn ($m) => $m->status === 'completed'
                && strcasecmp((string) $m->participant_a_name, 'BYE') !== 0
                && strcasecmp((string) $m->participant_b_name, 'BYE') !== 0
        );

        $isCricket = strtolower((string) $tournament->sport) === 'cricket';
        $parseCricketScore = function (?string $raw, array $payload = [], int $inningsIdx = 0): array {
            if (! empty($payload['innings'][$inningsIdx])) {
                $inn = $payload['innings'][$inningsIdx];
                $runs = (int) ($inn['runs'] ?? 0);
                $balls = (int) ($inn['legal_balls'] ?? $inn['balls'] ?? 0);
                $overs = $balls > 0 ? ($balls / 6.0) : (float) ($inn['overs_float'] ?? 0);
                return [$runs, $overs];
            }
            $str = (string) ($raw ?? '');
            $runs = (int) preg_replace('/[^0-9].*$/', '', $str);
            $overs = 0.0;
            if (preg_match('/\((\d+)(?:\.(\d))?\)/', $str, $m)) {
                $overs = (int) $m[1] + ((int) ($m[2] ?? 0) / 6.0);
            }
            return [$runs, $overs];
        };

        $tables = [];
        foreach ($cats as $cat) {
            $catMatches = $completed->filter(fn ($m) => ! $m->category_id || (int) $m->category_id === (int) $cat->id || (int) $cat->id === 0);
            $stats = [];
            $ensure = function (string $name) use (&$stats) {
                if (! isset($stats[$name])) {
                    $stats[$name] = [
                        'team' => $name,
                        'played' => 0,
                        'won' => 0,
                        'lost' => 0,
                        'tied' => 0,
                        'points' => 0,
                        'difference' => 0,
                        'runs_for' => 0,
                        'overs_faced' => 0.0,
                        'runs_against' => 0,
                        'overs_bowled' => 0.0,
                        'nrr' => 0.0,
                    ];
                }
            };
            foreach ($catMatches as $m) {
                $ensure($m->participant_a_name);
                $ensure($m->participant_b_name);
                $stats[$m->participant_a_name]['played']++;
                $stats[$m->participant_b_name]['played']++;
                $sa = (int) preg_replace('/[^0-9-].*$/', '', (string) ($m->score_a ?? '0'));
                $sb = (int) preg_replace('/[^0-9-].*$/', '', (string) ($m->score_b ?? '0'));
                $stats[$m->participant_a_name]['difference'] += ($sa - $sb);
                $stats[$m->participant_b_name]['difference'] += ($sb - $sa);

                if ($isCricket) {
                    $payload = is_array($m->score_payload) ? $m->score_payload : [];
                    [$ra, $oa] = $parseCricketScore($m->score_a, $payload, 0);
                    [$rb, $ob] = $parseCricketScore($m->score_b, $payload, 1);
                    if ($oa <= 0) {
                        $oa = 20.0;
                    }
                    if ($ob <= 0) {
                        $ob = 20.0;
                    }
                    $stats[$m->participant_a_name]['runs_for'] += $ra;
                    $stats[$m->participant_a_name]['overs_faced'] += $oa;
                    $stats[$m->participant_a_name]['runs_against'] += $rb;
                    $stats[$m->participant_a_name]['overs_bowled'] += $ob;

                    $stats[$m->participant_b_name]['runs_for'] += $rb;
                    $stats[$m->participant_b_name]['overs_faced'] += $ob;
                    $stats[$m->participant_b_name]['runs_against'] += $ra;
                    $stats[$m->participant_b_name]['overs_bowled'] += $oa;
                }

                if ($m->winner_name === $m->participant_a_name) {
                    $stats[$m->participant_a_name]['won']++;
                    $stats[$m->participant_a_name]['points'] += 2;
                    $stats[$m->participant_b_name]['lost']++;
                } elseif ($m->winner_name === $m->participant_b_name) {
                    $stats[$m->participant_b_name]['won']++;
                    $stats[$m->participant_b_name]['points'] += 2;
                    $stats[$m->participant_a_name]['lost']++;
                } else {
                    $stats[$m->participant_a_name]['tied']++;
                    $stats[$m->participant_b_name]['tied']++;
                    $stats[$m->participant_a_name]['points'] += 1;
                    $stats[$m->participant_b_name]['points'] += 1;
                }
            }
            $rows = array_map(function ($row) use ($isCricket) {
                if ($isCricket && $row['overs_faced'] > 0 && $row['overs_bowled'] > 0) {
                    $row['nrr'] = round(($row['runs_for'] / $row['overs_faced']) - ($row['runs_against'] / $row['overs_bowled']), 3);
                }
                return $row;
            }, array_values($stats));
            usort($rows, fn ($a, $b) => ($b['points'] <=> $a['points'])
                ?: ($isCricket ? ($b['nrr'] <=> $a['nrr']) : ($b['difference'] <=> $a['difference']))
                ?: ($b['won'] <=> $a['won']));
            $tables[] = ['category_id' => $cat->id, 'category_name' => $cat->name, 'sport' => $tournament->sport, 'rows' => $rows];
        }

        return response()->json(['data' => $tables]);
    }

    public function winners(string $slug): JsonResponse
    {
        $tournament = Tournament::where('slug', $slug)->with(['categories', 'fixtures'])->firstOrFail();
        $cats = $tournament->categories->isNotEmpty() ? $tournament->categories : collect([(object) ['id' => 0, 'name' => 'Overall']]);
        $completed = $tournament->fixtures->where('status', 'completed');

        $winners = [];
        foreach ($cats as $cat) {
            $final = $completed->filter(function ($m) use ($cat) {
                $r = strtolower((string) $m->round_name);
                return ! empty($m->winner_name)
                    && str_contains($r, 'final')
                    && ! str_contains($r, 'semi')
                    && ! str_contains($r, 'quarter')
                    && (! $m->category_id || (int) $m->category_id === (int) $cat->id || (int) $cat->id === 0);
            })->last();

            if ($final) {
                $runnerUp = $final->winner_name === $final->participant_a_name ? $final->participant_b_name : $final->participant_a_name;
                $winners[] = [
                    'category_id' => $cat->id,
                    'category_name' => $cat->name,
                    'champion' => $final->winner_name,
                    'runner_up' => strcasecmp((string) $runnerUp, 'BYE') === 0 ? null : $runnerUp,
                ];
            }
        }

        return response()->json(['data' => $winners]);
    }

    public function myDashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        $tournaments = Tournament::where('created_by', $user->id)
            ->with(['categories', 'registrations.payments'])
            ->latest()
            ->get();

        $myRegistrations = Registration::where('user_id', $user->id)
            ->with(['tournament', 'category', 'payments'])
            ->latest()
            ->get();

        return response()->json([
            'tournaments' => $tournaments,
            'registrations' => $myRegistrations,
        ]);
    }

    private function validateTournament(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'organisation_id' => 'nullable|integer|exists:organisations,id',
            'title' => 'required|string|max:160',
            'slug' => ['nullable', 'string', 'max:160', 'alpha_dash', Rule::unique('tournaments', 'slug')->ignore($ignoreId)],
            'sport' => 'required|string|max:40',
            'format' => 'required|in:knockout,round_robin,group_knockout',
            'accept_registrations' => 'nullable|boolean',
            'registration_opens_at' => 'nullable|date',
            'registration_deadline' => 'nullable|date',
            'squad_size' => 'nullable|integer|min:5|max:15',
            'custom_questions' => 'nullable|array',
            'posters' => 'nullable|array',
            'country' => 'nullable|string|max:80',
            'city' => 'required|string|max:100',
            'venue' => 'required|string|max:200',
            'map_url' => 'nullable|url|max:500',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'description' => 'nullable|string',
            'rules' => 'nullable|string',
            'currency' => 'nullable|string|max:10',
            'fee_note' => 'nullable|string|max:500',
            'prize_pool' => 'nullable|string|max:255',
            'payment_method' => 'nullable|in:free,upi,bank,upi_and_bank,cash,contact_organiser,razorpay',
            'payment_notes' => 'nullable|string',
            'cover_url' => 'nullable|string|max:500',
            'rulebook_url' => 'nullable|string|max:500',
            'whatsapp_url' => 'nullable|url|max:500',
            'contact' => 'nullable|string|max:255',
            'categories' => $ignoreId ? 'nullable|array' : 'required|array|min:1',
            'categories.*.id' => 'nullable|integer',
            'categories.*.name' => 'required_with:categories|string|max:120',
            'categories.*.entry_type' => 'required_with:categories|in:individual,doubles,team',
            'categories.*.entry_fee' => 'required_with:categories|integer|min:0',
            'categories.*.max_entries' => 'nullable|integer|min:2',
        ]);
    }
}
