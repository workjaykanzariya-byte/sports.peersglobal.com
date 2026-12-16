<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\MatchScoreUpdated;
use App\Events\TournamentLiveUpdated;
use App\Http\Controllers\Controller;
use App\Models\FixtureMatch;
use App\Models\MatchEvent;
use App\Models\MatchState;
use App\Models\Team;
use App\Services\OrganisationPermission;
use App\Services\Scoring\MatchScoringService;
use App\Services\Scoring\ScoringEngineFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MatchScoringController extends Controller
{
    public function __construct(private readonly MatchScoringService $legacyScoring) {}

    public function show(int $id): JsonResponse
    {
        $match = FixtureMatch::with(['tournament.organisation', 'category'])->findOrFail($id);
        $sport = strtolower((string) ($match->tournament?->sport ?? 'cricket'));
        $ms = MatchState::where('fixture_id', $match->id)->first();

        $teams = Team::where('tournament_id', $match->tournament_id)
            ->whereIn('name', array_filter([$match->participant_a_name, $match->participant_b_name]))
            ->with('teamPlayers.player')
            ->get();

        return response()->json([
            'data' => [
                ...$match->toArray(),
                'sport' => $sport,
                'revision' => (int) ($ms?->revision ?? $match->revision ?? 1),
                'state' => $ms?->state ?? $match->score_payload,
                'teams' => $teams,
                'sport_config' => config("sports.{$sport}", []),
            ],
        ]);
    }

    public function index(Request $request, int $id): JsonResponse
    {
        $match = FixtureMatch::findOrFail($id);
        $afterSeq = (int) $request->query('after_seq', 0);

        $query = MatchEvent::where('match_id', $match->id)
            ->where('seq', '>', $afterSeq)
            ->orderBy('seq');

        if (Schema::hasColumn('match_events', 'reverted_at')) {
            $query->whereNull('reverted_at');
        }

        $events = $query->paginate((int) $request->query('per_page', 50));

        return response()->json([
            'match' => $match,
            'events' => $events->items(),
            'meta' => [
                'current_page' => $events->currentPage(),
                'last_page' => $events->lastPage(),
                'total' => $events->total(),
            ],
        ]);
    }

    public function start(Request $request, int $id): JsonResponse
    {
        $match = FixtureMatch::with('tournament.organisation')->findOrFail($id);
        OrganisationPermission::authorize($match->tournament->organisation, $request->user(), 'scorer');

        $sport = strtolower((string) ($match->tournament?->sport ?? 'cricket'));
        $engine = ScoringEngineFactory::forSport($sport);
        $setup = $request->all();

        $state = $engine->initialState($match, $setup);
        $summary = $engine->summary($state);

        $ms = DB::transaction(function () use ($match, $sport, $state, $summary) {
            $ms = MatchState::updateOrCreate(
                ['fixture_id' => $match->id],
                ['sport' => $sport, 'state' => $state, 'revision' => 1]
            );
            $match->update([
                'status' => $summary['status'] ?? 'live',
                'score_a' => $summary['score_a'],
                'score_b' => $summary['score_b'],
                'winner_name' => $summary['winner_name'],
                'score_payload' => $state,
                'revision' => 1,
            ]);
            return $ms;
        });

        $fresh = $match->fresh();
        $this->broadcastMatch($fresh, $ms->revision);

        return response()->json([
            'data' => [
                ...$fresh->toArray(),
                'revision' => $ms->revision,
                'state' => $ms->state,
            ],
        ]);
    }

    public function storeBatch(Request $request, int $id): JsonResponse
    {
        $match = FixtureMatch::with('tournament.organisation')->findOrFail($id);
        OrganisationPermission::authorize($match->tournament->organisation, $request->user(), 'scorer');

        // Support both single event {type, payload, client_mutation_id, revision} and batch {events: [...]}
        if (! $request->has('events')) {
            return $this->storeSingleEvent($request, $match);
        }

        $data = $request->validate([
            'events' => 'required|array|min:1|max:100',
            'events.*.client_event_id' => 'required|string|max:120',
            'events.*.type' => 'required|string|max:40',
            'events.*.payload' => 'nullable|array',
        ]);

        $userId = $request->user()->id;
        $inserted = [];

        DB::transaction(function () use ($match, $data, $userId, &$inserted) {
            $seq = (int) MatchEvent::where('match_id', $match->id)->max('seq');
            foreach ($data['events'] as $ev) {
                $existing = MatchEvent::where('client_event_id', $ev['client_event_id'])->first();
                if ($existing) {
                    $inserted[] = $existing;
                    continue;
                }
                $seq++;
                $inserted[] = MatchEvent::create([
                    'match_id' => $match->id,
                    'fixture_id' => $match->id,
                    'seq' => $seq,
                    'type' => $ev['type'],
                    'payload' => $ev['payload'] ?? [],
                    'client_event_id' => $ev['client_event_id'],
                    'client_mutation_id' => $ev['client_event_id'],
                    'created_by' => $userId,
                ]);
            }
        });

        $updatedMatch = $this->legacyScoring->recompute($match);

        return response()->json([
            'match' => $updatedMatch,
            'events' => $inserted,
        ], 201);
    }

    private function storeSingleEvent(Request $request, FixtureMatch $match): JsonResponse
    {
        $data = $request->validate([
            'type' => 'required|string|max:40',
            'payload' => 'nullable|array',
            'client_mutation_id' => 'nullable|string|max:120',
            'client_event_id' => 'nullable|string|max:120',
            'revision' => 'nullable|integer|min:1',
        ]);

        $mutationId = $data['client_mutation_id'] ?? $data['client_event_id'] ?? ('mut_' . Str::uuid());
        $sport = strtolower((string) ($match->tournament?->sport ?? 'cricket'));
        $engine = ScoringEngineFactory::forSport($sport);
        $userId = $request->user()->id;

        // Idempotency check
        $existing = MatchEvent::where('client_event_id', $mutationId)->first();
        if ($existing) {
            $ms = MatchState::where('fixture_id', $match->id)->first();
            return response()->json([
                'data' => [
                    ...$match->fresh()->toArray(),
                    'revision' => (int) ($ms?->revision ?? $match->revision ?? 1),
                    'state' => $ms?->state ?? $match->score_payload,
                ],
                'event' => $existing,
                'deduplicated' => true,
            ]);
        }

        $result = DB::transaction(function () use ($match, $sport, $engine, $data, $mutationId, $userId) {
            $lockedMatch = FixtureMatch::where('id', $match->id)->lockForUpdate()->firstOrFail();
            if ($lockedMatch->status === 'completed') {
                throw ValidationException::withMessages(['match' => 'Match is already completed. Reopen it before scoring.']);
            }

            $ms = MatchState::where('fixture_id', $lockedMatch->id)->lockForUpdate()->first();
            if (! $ms) {
                $initState = $engine->initialState($lockedMatch, []);
                $ms = MatchState::create([
                    'fixture_id' => $lockedMatch->id,
                    'sport' => $sport,
                    'state' => $initState,
                    'revision' => (int) ($lockedMatch->revision ?? 1),
                ]);
            }

            if (isset($data['revision']) && (int) $data['revision'] !== (int) $ms->revision) {
                return ['conflict' => true, 'match' => $lockedMatch, 'ms' => $ms];
            }

            $eventData = ['type' => $data['type'], 'payload' => $data['payload'] ?? []];
            $nextState = $engine->apply($ms->state, $eventData);
            $summary = $engine->summary($nextState);

            $seq = (int) MatchEvent::where('match_id', $lockedMatch->id)->max('seq') + 1;
            $event = MatchEvent::create([
                'match_id' => $lockedMatch->id,
                'fixture_id' => $lockedMatch->id,
                'seq' => $seq,
                'type' => $data['type'],
                'payload' => $data['payload'] ?? [],
                'client_event_id' => $mutationId,
                'client_mutation_id' => $mutationId,
                'created_by' => $userId,
            ]);

            $newRev = $ms->revision + 1;
            $ms->update(['state' => $nextState, 'revision' => $newRev]);
            $lockedMatch->update([
                'score_a' => $summary['score_a'],
                'score_b' => $summary['score_b'],
                'status' => $summary['status'],
                'winner_name' => $summary['winner_name'],
                'score_payload' => $nextState,
                'revision' => $newRev,
            ]);

            return ['conflict' => false, 'match' => $lockedMatch->fresh(), 'ms' => $ms->fresh(), 'event' => $event];
        });

        if (! empty($result['conflict'])) {
            return response()->json([
                'message' => 'Match was updated by another scorer.',
                'data' => [
                    ...$result['match']->toArray(),
                    'revision' => $result['ms']->revision,
                    'state' => $result['ms']->state,
                ],
            ], 409);
        }

        $fresh = $result['match'];
        $ms = $result['ms'];
        if ($fresh->status === 'completed') {
            $this->legacyScoring->advanceKnockoutIfReady($fresh);
        }
        $this->broadcastMatch($fresh, $ms->revision);

        return response()->json([
            'data' => [
                ...$fresh->toArray(),
                'revision' => $ms->revision,
                'state' => $ms->state,
            ],
            'event' => $result['event'],
        ], 201);
    }

    public function undo(Request $request, int $id): JsonResponse
    {
        $match = FixtureMatch::with('tournament.organisation')->findOrFail($id);
        OrganisationPermission::authorize($match->tournament->organisation, $request->user(), 'scorer');

        $sport = strtolower((string) ($match->tournament?->sport ?? 'cricket'));
        $engine = ScoringEngineFactory::forSport($sport);

        $ms = DB::transaction(function () use ($match, $sport, $engine) {
            $last = MatchEvent::where('match_id', $match->id)
                ->when(Schema::hasColumn('match_events', 'reverted_at'), fn ($q) => $q->whereNull('reverted_at'))
                ->orderByDesc('seq')
                ->first();

            if ($last) {
                if (Schema::hasColumn('match_events', 'reverted_at')) {
                    $last->update(['reverted_at' => now()]);
                } else {
                    $last->delete();
                }
            }

            $ms = MatchState::where('fixture_id', $match->id)->first();
            $remaining = MatchEvent::where('match_id', $match->id)
                ->when(Schema::hasColumn('match_events', 'reverted_at'), fn ($q) => $q->whereNull('reverted_at'))
                ->orderBy('seq')
                ->get()
                ->map(fn ($e) => ['type' => $e->type, 'payload' => $e->payload ?? []])
                ->all();

            $baseState = $ms?->state ?? $engine->initialState($match, []);
            $replayed = $engine->undo($baseState, $remaining);
            $summary = $engine->summary($replayed);
            $newRev = ($ms?->revision ?? $match->revision ?? 1) + 1;

            $ms = MatchState::updateOrCreate(
                ['fixture_id' => $match->id],
                ['sport' => $sport, 'state' => $replayed, 'revision' => $newRev]
            );
            $match->update([
                'score_a' => $summary['score_a'],
                'score_b' => $summary['score_b'],
                'status' => $summary['status'],
                'winner_name' => $summary['winner_name'],
                'score_payload' => $replayed,
                'revision' => $newRev,
            ]);

            return $ms;
        });

        $fresh = $match->fresh();
        $this->broadcastMatch($fresh, $ms->revision);

        return response()->json([
            'data' => [
                ...$fresh->toArray(),
                'revision' => $ms->revision,
                'state' => $ms->state,
            ],
        ]);
    }

    public function finish(Request $request, int $id): JsonResponse
    {
        $match = FixtureMatch::with('tournament.organisation')->findOrFail($id);
        OrganisationPermission::authorize($match->tournament->organisation, $request->user(), 'scorer');

        $data = $request->validate([
            'result_type' => 'nullable|string|max:40',
            'winner_team_id' => 'nullable|integer',
            'winner_name' => 'nullable|string|max:140',
            'note' => 'nullable|string|max:240',
        ]);

        $winnerName = $data['winner_name'] ?? $match->winner_name;
        if (! empty($data['winner_team_id'])) {
            $t = Team::find($data['winner_team_id']);
            if ($t) {
                $winnerName = $t->name;
            }
        }

        $ms = MatchState::where('fixture_id', $match->id)->first();
        $newRev = ($ms?->revision ?? $match->revision ?? 1) + 1;
        if ($ms) {
            $st = $ms->state ?? [];
            $st['status'] = 'completed';
            $st['winner_name'] = $winnerName;
            if (! empty($data['note'])) {
                $st['result_text'] = $data['note'];
            }
            $ms->update(['state' => $st, 'revision' => $newRev]);
        }

        $match->update([
            'status' => 'completed',
            'winner_name' => $winnerName,
            'winner_team_id' => $data['winner_team_id'] ?? $match->winner_team_id,
            'score_payload' => $ms?->state ?? $match->score_payload,
            'revision' => $newRev,
        ]);

        $fresh = $match->fresh();
        $this->legacyScoring->advanceKnockoutIfReady($fresh);
        $this->broadcastMatch($fresh, $newRev, true);

        return response()->json([
            'data' => [
                ...$fresh->toArray(),
                'revision' => $newRev,
                'state' => $ms?->state ?? $fresh->score_payload,
            ],
        ]);
    }

    public function stream(int $id): StreamedResponse
    {
        FixtureMatch::findOrFail($id);

        return response()->stream(function () use ($id) {
            $lastRev = (int) (MatchState::where('fixture_id', $id)->value('revision') ?? FixtureMatch::where('id', $id)->value('revision') ?? 1);
            $startedAt = time();
            echo "event: connected\n";
            echo 'data: ' . json_encode(['match_id' => $id, 'revision' => $lastRev]) . "\n\n";
            @ob_flush();
            @flush();

            while (! connection_aborted() && (time() - $startedAt) < 25) {
                sleep(2);
                $curRev = (int) (MatchState::where('fixture_id', $id)->value('revision') ?? FixtureMatch::where('id', $id)->value('revision') ?? 1);
                if ($curRev !== $lastRev) {
                    $lastRev = $curRev;
                    $m = FixtureMatch::find($id);
                    $ms = MatchState::where('fixture_id', $id)->first();
                    echo "event: match.updated\n";
                    echo 'data: ' . json_encode([
                        'match_id' => $id,
                        'revision' => $curRev,
                        'fixture' => $m,
                        'state' => $ms?->state ?? $m?->score_payload,
                    ]) . "\n\n";
                } else {
                    echo ": keepalive\n\n";
                }
                @ob_flush();
                @flush();
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    private function broadcastMatch(FixtureMatch $fresh, int $revision, bool $standingsToo = false): void
    {
        $arr = $fresh->toArray();
        $arr['revision'] = $revision;
        broadcast(new MatchScoreUpdated($fresh->tournament_id, $fresh->id, $fresh->court_name, $arr));
        broadcast(new TournamentLiveUpdated('match.updated', (string) Str::uuid(), (int) $fresh->tournament_id, (int) $fresh->id, $revision, $arr));
        if ($standingsToo || $fresh->status === 'completed') {
            broadcast(new TournamentLiveUpdated('standings.updated', (string) Str::uuid(), (int) $fresh->tournament_id, (int) $fresh->id, $revision, $arr));
        }
    }
}
