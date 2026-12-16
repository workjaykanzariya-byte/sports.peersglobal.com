<?php

namespace Database\Seeders;

use App\Models\FixtureMatch;
use App\Models\MatchEvent;
use App\Models\MatchState;
use App\Models\Organisation;
use App\Models\Player;
use App\Models\Team;
use App\Models\TeamPlayer;
use App\Models\Tournament;
use App\Models\User;
use App\Services\Scoring\ScoringEngineFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ScoringDemoSeeder extends Seeder
{
    public function run(): void
    {
        $owner = User::first() ?? User::create([
            'name' => 'Demo Organiser',
            'email' => 'demo-organiser@peersglobal.com',
            'password' => bcrypt('Demo@12345'),
            'handle' => 'demo_organiser',
            'athlete_id' => 'PS-DEMO01',
        ]);

        $sports = config('sports', []);
        foreach ($sports as $slug => $cfg) {
            $orgSlug = "demo-{$slug}-club";
            $org = Organisation::firstOrCreate(
                ['slug' => $orgSlug],
                [
                    'owner_id' => $owner->id,
                    'name' => "Peers {$cfg['name']} Club",
                    'type' => 'club',
                    'sport_focus' => $cfg['name'],
                    'sports' => [$cfg['name']],
                    'city' => 'Mumbai',
                    'join_code' => strtoupper(Str::random(8)),
                    'members_count' => 1,
                ]
            );
            DB::table('organisation_members')->updateOrInsert(
                ['organisation_id' => $org->id, 'user_id' => $owner->id],
                ['role' => 'owner', 'created_at' => now(), 'updated_at' => now()]
            );

            $tSlug = "demo-{$slug}-championship";
            $tournament = Tournament::firstOrCreate(
                ['slug' => $tSlug],
                [
                    'organisation_id' => $org->id,
                    'created_by' => $owner->id,
                    'title' => "Peers {$cfg['name']} Championship 2026",
                    'sport' => $slug,
                    'format' => 'round_robin',
                    'status' => 'live',
                    'accept_registrations' => true,
                    'squad_size' => $cfg['squad_min'] ?? 5,
                    'country' => 'India',
                    'city' => 'Mumbai',
                    'venue' => "Peers {$cfg['name']} Arena",
                    'start_date' => now()->toDateString(),
                    'end_date' => now()->addDays(3)->toDateString(),
                    'payment_method' => 'free',
                ]
            );

            $cat = $tournament->categories()->firstOrCreate(
                ['name' => 'Open'],
                ['entry_type' => $cfg['entry_types'][0] ?? 'team', 'entry_fee' => 0]
            );

            $teamNames = ["{$cfg['name']} Titans", "{$cfg['name']} Royals", "{$cfg['name']} Warriors", "{$cfg['name']} Strikers"];
            $teams = [];
            foreach ($teamNames as $idx => $tName) {
                $team = Team::firstOrCreate(
                    ['tournament_id' => $tournament->id, 'name' => $tName],
                    [
                        'organisation_id' => $org->id,
                        'category_id' => $cat->id,
                        'short_code' => strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $tName), 0, 3) . ($idx + 1)),
                        'city' => 'Mumbai',
                        'colour' => ['#1D4ED8', '#E11D48', '#059669', '#D97706'][$idx],
                        'status' => 'confirmed',
                        'invite_code' => 'DM-' . strtoupper(Str::random(6)),
                    ]
                );
                $squadCount = max(2, (int) ($cfg['squad_min'] ?? 5));
                if ($team->teamPlayers()->count() === 0) {
                    for ($p = 1; $p <= $squadCount; $p++) {
                        $player = Player::create(['full_name' => "{$tName} Player {$p}"]);
                        TeamPlayer::create([
                            'team_id' => $team->id,
                            'player_id' => $player->id,
                            'jersey_no' => $p,
                            'role' => $cfg['roles'][($p - 1) % max(1, count($cfg['roles'] ?? []))] ?? 'Player',
                            'is_captain' => $p === 1,
                            'status' => 'active',
                        ]);
                    }
                }
                $teams[] = $team;
            }

            // Seed 1 completed + 1 live fixture with real engine events
            if (FixtureMatch::where('tournament_id', $tournament->id)->count() === 0) {
                $this->seedMatchWithEvents($tournament, $cat->id, $slug, $teams[0], $teams[1], true, 1, $owner->id);
                $this->seedMatchWithEvents($tournament, $cat->id, $slug, $teams[2], $teams[3], false, 2, $owner->id);
            }
        }
    }

    private function seedMatchWithEvents(
        Tournament $tournament,
        int $catId,
        string $sport,
        Team $teamA,
        Team $teamB,
        bool $completed,
        int $matchNum,
        int $userId
    ): void {
        $match = FixtureMatch::create([
            'tournament_id' => $tournament->id,
            'category_id' => $catId,
            'match_number' => $matchNum,
            'round_name' => $completed ? 'Round 1' : 'Round 2',
            'court_name' => 'Arena 1',
            'participant_a_name' => $teamA->name,
            'participant_b_name' => $teamB->name,
            'team_a_id' => $teamA->id,
            'team_b_id' => $teamB->id,
            'status' => 'live',
        ]);

        $engine = ScoringEngineFactory::forSport($sport);
        $setup = $sport === 'cricket' ? ['overs' => 10, 'players_per_side' => 11, 'toss_winner' => 'a', 'toss_decision' => 'bat'] : [];
        $state = $engine->initialState($match, $setup);
        $events = $this->sampleEvents($sport, $completed);

        $seq = 0;
        foreach ($events as $ev) {
            if (($state['status'] ?? 'live') === 'completed') {
                break;
            }
            $state = $engine->apply($state, $ev);
            $seq++;
            MatchEvent::create([
                'match_id' => $match->id,
                'fixture_id' => $match->id,
                'seq' => $seq,
                'type' => $ev['type'],
                'payload' => $ev['payload'] ?? [],
                'client_event_id' => "seed_{$match->id}_{$seq}",
                'client_mutation_id' => "seed_{$match->id}_{$seq}",
                'created_by' => $userId,
            ]);
        }

        $summary = $engine->summary($state);
        MatchState::updateOrCreate(
            ['fixture_id' => $match->id],
            ['sport' => $sport, 'state' => $state, 'revision' => max(1, $seq)]
        );
        $match->update([
            'score_a' => $summary['score_a'],
            'score_b' => $summary['score_b'],
            'status' => $summary['status'],
            'winner_name' => $summary['winner_name'],
            'score_payload' => $state,
            'revision' => max(1, $seq),
        ]);
    }

    private function sampleEvents(string $sport, bool $completed): array
    {
        if ($sport === 'cricket') {
            $evs = [
                ['type' => 'new_batter', 'payload' => ['batter_id' => 'b1', 'name' => 'Aarav Sharma', 'end' => 'striker']],
                ['type' => 'new_batter', 'payload' => ['batter_id' => 'b2', 'name' => 'Rohan Verma', 'end' => 'non_striker']],
                ['type' => 'new_bowler', 'payload' => ['bowler_id' => 'bw1', 'name' => 'Karan Patel']],
            ];
            $balls = $completed ? 60 : 18;
            for ($i = 0; $i < $balls; $i++) {
                if ($i === 10) {
                    $evs[] = ['type' => 'ball', 'payload' => ['runs_off_bat' => 0, 'extras' => ['type' => 'wide', 'runs' => 1]]];
                }
                if ($i === 15) {
                    $evs[] = ['type' => 'ball', 'payload' => ['runs_off_bat' => 0, 'extras' => ['type' => 'none', 'runs' => 0], 'wicket' => ['kind' => 'bowled']]];
                    $evs[] = ['type' => 'new_batter', 'payload' => ['batter_id' => 'b3', 'name' => 'Vikram Nair', 'end' => 'striker']];
                    continue;
                }
                $runs = [1, 4, 0, 2, 6, 1][$i % 6];
                $evs[] = ['type' => 'ball', 'payload' => ['runs_off_bat' => $runs, 'extras' => ['type' => 'none', 'runs' => 0]]];
            }
            if ($completed) {
                $evs[] = ['type' => 'end_innings', 'payload' => ['reason' => 'overs_done']];
                $evs[] = ['type' => 'new_batter', 'payload' => ['batter_id' => 'c1', 'name' => 'Siddharth Rao', 'end' => 'striker']];
                $evs[] = ['type' => 'new_batter', 'payload' => ['batter_id' => 'c2', 'name' => 'Dev Joshi', 'end' => 'non_striker']];
                $evs[] = ['type' => 'new_bowler', 'payload' => ['bowler_id' => 'bw2', 'name' => 'Arjun Mehta']];
                for ($i = 0; $i < 58; $i++) {
                    $evs[] = ['type' => 'ball', 'payload' => ['runs_off_bat' => $i % 3 === 0 ? 4 : 1, 'extras' => ['type' => 'none', 'runs' => 0]]];
                }
            }
            return $evs;
        }
        if ($sport === 'football') {
            $evs = [
                ['type' => 'goal', 'payload' => ['team' => 'a', 'player' => 'Striker 9', 'minute' => 18]],
                ['type' => 'card', 'payload' => ['team' => 'b', 'player' => 'Defender 4', 'card' => 'yellow', 'minute' => 31]],
                ['type' => 'goal', 'payload' => ['team' => 'a', 'player' => 'Midfielder 8', 'minute' => 54]],
            ];
            if ($completed) {
                $evs[] = ['type' => 'period', 'payload' => ['phase' => 'full_time']];
            }
            return $evs;
        }
        if ($sport === 'basketball') {
            $evs = [
                ['type' => 'points', 'payload' => ['team' => 'a', 'player' => 'PG 1', 'value' => 3]],
                ['type' => 'points', 'payload' => ['team' => 'b', 'player' => 'SG 2', 'value' => 2]],
                ['type' => 'points', 'payload' => ['team' => 'a', 'player' => 'SF 3', 'value' => 2]],
            ];
            if ($completed) {
                $evs[] = ['type' => 'period', 'payload' => ['phase' => 'end_match']];
            }
            return $evs;
        }
        if ($sport === 'kabaddi') {
            $evs = [
                ['type' => 'raid', 'payload' => ['team' => 'a', 'outcome' => 'success', 'touch_points' => 2, 'bonus' => true, 'defenders_on_mat' => 7]],
                ['type' => 'all_out', 'payload' => ['team' => 'a']],
                ['type' => 'tackle', 'payload' => ['team' => 'b', 'points' => 1]],
            ];
            if ($completed) {
                $evs[] = ['type' => 'period', 'payload' => ['phase' => 'full_time']];
            }
            return $evs;
        }
        if ($sport === 'carrom') {
            return [['type' => 'board_won', 'payload' => ['side' => 'a', 'points' => $completed ? 25 : 12]]];
        }
        if ($sport === 'chess') {
            return $completed ? [['type' => 'result', 'payload' => ['result' => '1-0']]] : [];
        }
        if ($sport === 'race-sports') {
            return [
                ['type' => 'heat_result', 'payload' => ['athlete' => 'Sprinter 1', 'lane' => 1, 'time_ms' => 10840, 'position' => 1, 'final' => $completed]],
            ];
        }
        // Sets & Tennis sports
        $evs = [];
        $count = $completed ? 45 : 10;
        for ($i = 0; $i < $count; $i++) {
            $evs[] = ['type' => 'point', 'payload' => ['side' => $i % 4 === 0 ? 'b' : 'a']];
        }
        return $evs;
    }
}
