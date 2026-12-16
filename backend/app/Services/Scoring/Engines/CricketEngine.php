<?php

namespace App\Services\Scoring\Engines;

use App\Models\FixtureMatch;
use App\Services\Scoring\ScoringEngine;
use Illuminate\Validation\ValidationException;

class CricketEngine implements ScoringEngine
{
    public function __construct(private readonly array $sportConfig = []) {}

    public function initialState(FixtureMatch $f, array $setup): array
    {
        $overs = max(1, (int) ($setup['overs'] ?? 20));
        $playersPerSide = max(2, (int) ($setup['players_per_side'] ?? ($this->sportConfig['playing_size'] ?? 11)));
        $maxOversPerBowler = max(1, (int) ($setup['max_overs_per_bowler'] ?? ceil($overs / 5)));

        $teamA = $f->participant_a_name ?: 'Team A';
        $teamB = $f->participant_b_name ?: 'Team B';
        $tossWinner = $setup['toss_winner'] ?? 'a';
        $tossDecision = $setup['toss_decision'] ?? 'bat';

        $batFirst = ($tossWinner === 'a' && $tossDecision === 'bat') || ($tossWinner === 'b' && $tossDecision === 'bowl')
            ? 'a' : 'b';
        $bowlFirst = $batFirst === 'a' ? 'b' : 'a';

        $xiA = $setup['playing_xi_a'] ?? [];
        $xiB = $setup['playing_xi_b'] ?? [];

        $makeInnings = function (string $batSide, string $bowlSide) use ($teamA, $teamB, $xiA, $xiB) {
            $batXi = $batSide === 'a' ? $xiA : $xiB;
            $bowlXi = $bowlSide === 'a' ? $xiA : $xiB;
            return [
                'batting_side' => $batSide,
                'bowling_side' => $bowlSide,
                'batting_team' => $batSide === 'a' ? $teamA : $teamB,
                'bowling_team' => $bowlSide === 'a' ? $teamA : $teamB,
                'runs' => 0,
                'wickets' => 0,
                'legal_balls' => 0,
                'overs_text' => '0.0',
                'extras' => ['b' => 0, 'lb' => 0, 'w' => 0, 'nb' => 0, 'pen' => 0, 'total' => 0],
                'batters' => [],
                'bowlers' => [],
                'fall_of_wickets' => [],
                'this_over' => [],
                'last_six_balls' => [],
                'striker_id' => null,
                'non_striker_id' => null,
                'current_bowler_id' => null,
                'last_over_bowler_id' => null,
                'partnership' => ['runs' => 0, 'balls' => 0],
                'playing_xi' => $batXi,
                'bowling_xi' => $bowlXi,
                'completed' => false,
                'end_reason' => null,
            ];
        };

        $innings0 = $makeInnings($batFirst, $bowlFirst);
        if (! empty($setup['opening_batters'][0])) {
            $b1 = $setup['opening_batters'][0];
            $innings0['striker_id'] = $b1['id'] ?? $b1;
            $innings0['batters'][$innings0['striker_id']] = $this->emptyBatter($innings0['striker_id'], $b1['name'] ?? (string) $innings0['striker_id']);
        }
        if (! empty($setup['opening_batters'][1])) {
            $b2 = $setup['opening_batters'][1];
            $innings0['non_striker_id'] = $b2['id'] ?? $b2;
            $innings0['batters'][$innings0['non_striker_id']] = $this->emptyBatter($innings0['non_striker_id'], $b2['name'] ?? (string) $innings0['non_striker_id']);
        }
        if (! empty($setup['opening_bowler'])) {
            $bw = $setup['opening_bowler'];
            $innings0['current_bowler_id'] = $bw['id'] ?? $bw;
            $innings0['bowlers'][$innings0['current_bowler_id']] = $this->emptyBowler($innings0['current_bowler_id'], $bw['name'] ?? (string) $innings0['current_bowler_id']);
        }

        return [
            'sport' => 'cricket',
            'setup' => [
                'overs' => $overs,
                'players_per_side' => $playersPerSide,
                'last_man_stands' => (bool) ($setup['last_man_stands'] ?? false),
                'max_overs_per_bowler' => $maxOversPerBowler,
                'toss_winner' => $tossWinner,
                'toss_decision' => $tossDecision,
                'team_a_name' => $teamA,
                'team_b_name' => $teamB,
            ],
            'status' => 'live',
            'current_innings' => 0,
            'target' => null,
            'free_hit' => false,
            'winner_side' => null,
            'winner_name' => null,
            'result_text' => null,
            'innings' => [$innings0, $makeInnings($bowlFirst, $batFirst)],
        ];
    }

    public function validate(array $state, array $event): void
    {
        if (($state['status'] ?? 'live') === 'completed') {
            throw ValidationException::withMessages(['match' => 'Match is already completed. Reopen it before scoring.']);
        }

        $type = $event['type'] ?? '';
        $p = $event['payload'] ?? [];
        $idx = (int) ($state['current_innings'] ?? 0);
        $inn = $state['innings'][$idx] ?? null;

        if (! $inn) {
            throw ValidationException::withMessages(['innings' => 'Invalid innings state.']);
        }

        if ($type === 'ball') {
            $maxWickets = ($state['setup']['last_man_stands'] ?? false)
                ? $state['setup']['players_per_side']
                : $state['setup']['players_per_side'] - 1;
            if ($inn['wickets'] >= $maxWickets || $inn['completed']) {
                throw ValidationException::withMessages(['innings' => 'Innings is already complete.']);
            }
            $maxLegal = $state['setup']['overs'] * 6;
            $extraType = $p['extras']['type'] ?? 'none';
            if ($inn['legal_balls'] >= $maxLegal && ! in_array($extraType, ['wide', 'no_ball'], true)) {
                throw ValidationException::withMessages(['overs' => 'Maximum overs already bowled in this innings.']);
            }

            if (! empty($p['wicket'])) {
                $kind = $p['wicket']['kind'] ?? 'bowled';
                if ($extraType === 'wide' && ! in_array($kind, ['run_out', 'stumped'], true)) {
                    throw ValidationException::withMessages(['wicket' => "A batter cannot be {$kind} off a wide ball (only run_out or stumped allowed)."]);
                }
                if ($extraType === 'no_ball' && $kind !== 'run_out') {
                    throw ValidationException::withMessages(['wicket' => "A batter cannot be {$kind} off a no-ball (only run_out allowed)."]);
                }
            }
        }

        if ($type === 'new_bowler') {
            $bowlerId = $p['bowler_id'] ?? $p['id'] ?? null;
            if ($bowlerId !== null && $inn['last_over_bowler_id'] !== null && (string) $bowlerId === (string) $inn['last_over_bowler_id']) {
                throw ValidationException::withMessages(['bowler' => 'Same bowler cannot bowl consecutive overs.']);
            }
            if ($bowlerId !== null && isset($inn['bowlers'][$bowlerId])) {
                $maxBalls = $state['setup']['max_overs_per_bowler'] * 6;
                if ($inn['bowlers'][$bowlerId]['legal_balls'] >= $maxBalls) {
                    throw ValidationException::withMessages(['bowler' => 'Bowler has reached maximum allowed overs.']);
                }
            }
        }
    }

    public function apply(array $state, array $event): array
    {
        $this->validate($state, $event);

        $type = $event['type'] ?? '';
        $p = $event['payload'] ?? [];
        $idx = (int) ($state['current_innings'] ?? 0);
        $inn = $state['innings'][$idx];

        if ($type === 'new_batter') {
            $id = $p['batter_id'] ?? $p['id'] ?? ('b_' . uniqid());
            $name = $p['name'] ?? (string) $id;
            $end = $p['end'] ?? ($inn['striker_id'] === null ? 'striker' : 'non_striker');
            if (! isset($inn['batters'][$id])) {
                $inn['batters'][$id] = $this->emptyBatter($id, $name);
            }
            if ($end === 'non_striker') {
                $inn['non_striker_id'] = $id;
            } else {
                $inn['striker_id'] = $id;
            }
            $state['innings'][$idx] = $inn;
            return $state;
        }

        if ($type === 'new_bowler') {
            $id = $p['bowler_id'] ?? $p['id'] ?? ('bw_' . uniqid());
            $name = $p['name'] ?? (string) $id;
            if (! isset($inn['bowlers'][$id])) {
                $inn['bowlers'][$id] = $this->emptyBowler($id, $name);
            }
            $inn['current_bowler_id'] = $id;
            $state['innings'][$idx] = $inn;
            return $state;
        }

        if ($type === 'swap_strike') {
            [$inn['striker_id'], $inn['non_striker_id']] = [$inn['non_striker_id'], $inn['striker_id']];
            $state['innings'][$idx] = $inn;
            return $state;
        }

        if ($type === 'end_innings') {
            $inn['completed'] = true;
            $inn['end_reason'] = $p['reason'] ?? 'ended';
            $state['innings'][$idx] = $inn;
            return $this->advanceInningsOrFinish($state, $idx);
        }

        if ($type === 'ball') {
            $runsOffBat = max(0, (int) ($p['runs_off_bat'] ?? 0));
            $extras = $p['extras'] ?? ['type' => 'none', 'runs' => 0];
            $extraType = $extras['type'] ?? 'none';
            $extraRuns = max(0, (int) ($extras['runs'] ?? 0));
            if ($extraType === 'wide' && $extraRuns === 0) {
                $extraRuns = 1;
            }
            if ($extraType === 'no_ball' && $extraRuns === 0) {
                $extraRuns = 1;
            }

            $isLegal = ! in_array($extraType, ['wide', 'no_ball'], true);
            $wasFreeHit = (bool) ($state['free_hit'] ?? false);

            // Ensure striker & bowler entries exist
            $strikerId = $inn['striker_id'] ?? 'striker';
            if (! isset($inn['batters'][$strikerId])) {
                $inn['batters'][$strikerId] = $this->emptyBatter($strikerId, $p['striker_name'] ?? 'Batter 1');
                $inn['striker_id'] = $strikerId;
            }
            $bowlerId = $inn['current_bowler_id'] ?? 'bowler';
            if (! isset($inn['bowlers'][$bowlerId])) {
                $inn['bowlers'][$bowlerId] = $this->emptyBowler($bowlerId, $p['bowler_name'] ?? 'Bowler 1');
                $inn['current_bowler_id'] = $bowlerId;
            }

            $totalBallRuns = $runsOffBat + $extraRuns;
            $inn['runs'] += $totalBallRuns;
            $inn['partnership']['runs'] += $totalBallRuns;
            if ($isLegal) {
                $inn['legal_balls']++;
                $inn['partnership']['balls']++;
            }
            $inn['overs_text'] = $this->formatOvers($inn['legal_balls']);

            // Extras accounting
            if ($extraType === 'wide') {
                $inn['extras']['w'] += $extraRuns;
                $inn['bowlers'][$bowlerId]['wides'] += $extraRuns;
            } elseif ($extraType === 'no_ball') {
                $inn['extras']['nb'] += $extraRuns;
                $inn['bowlers'][$bowlerId]['no_balls'] += $extraRuns;
            } elseif ($extraType === 'bye') {
                $inn['extras']['b'] += $extraRuns;
            } elseif ($extraType === 'leg_bye') {
                $inn['extras']['lb'] += $extraRuns;
            } elseif ($extraType === 'penalty') {
                $inn['extras']['pen'] += $extraRuns;
            }
            $inn['extras']['total'] = $inn['extras']['b'] + $inn['extras']['lb'] + $inn['extras']['w'] + $inn['extras']['nb'] + $inn['extras']['pen'];

            // Batter stats (wide does not count as ball faced)
            if ($extraType !== 'wide') {
                $inn['batters'][$strikerId]['balls']++;
            }
            if (! in_array($extraType, ['bye', 'leg_bye', 'wide'], true) && $runsOffBat > 0) {
                $inn['batters'][$strikerId]['runs'] += $runsOffBat;
                if ($runsOffBat === 4 || ($p['boundary'] ?? null) === 4) {
                    $inn['batters'][$strikerId]['fours']++;
                }
                if ($runsOffBat === 6 || ($p['boundary'] ?? null) === 6) {
                    $inn['batters'][$strikerId]['sixes']++;
                }
            }
            $bBalls = $inn['batters'][$strikerId]['balls'];
            $inn['batters'][$strikerId]['strike_rate'] = $bBalls > 0 ? round(($inn['batters'][$strikerId]['runs'] / $bBalls) * 100, 1) : 0.0;

            // Bowler stats (byes & leg_byes not charged to bowler)
            $bowlerRuns = $runsOffBat + (in_array($extraType, ['wide', 'no_ball'], true) ? $extraRuns : 0);
            $inn['bowlers'][$bowlerId]['runs'] += $bowlerRuns;
            if ($isLegal) {
                $inn['bowlers'][$bowlerId]['legal_balls']++;
            }
            $bwBalls = $inn['bowlers'][$bowlerId]['legal_balls'];
            $inn['bowlers'][$bowlerId]['overs'] = $this->formatOvers($bwBalls);
            $inn['bowlers'][$bowlerId]['economy'] = $bwBalls > 0 ? round($inn['bowlers'][$bowlerId]['runs'] / ($bwBalls / 6), 2) : 0.0;

            // Ball label for this_over & last_six_balls
            $label = (string) $runsOffBat;
            if ($extraType === 'wide') $label = $extraRuns > 1 ? "{$extraRuns}Wd" : 'Wd';
            elseif ($extraType === 'no_ball') $label = $runsOffBat > 0 ? "{$runsOffBat}+Nb" : 'Nb';
            elseif ($extraType === 'bye') $label = "{$extraRuns}B";
            elseif ($extraType === 'leg_bye') $label = "{$extraRuns}Lb";

            // Wicket handling (free hit blocks non-run_out wickets)
            if (! empty($p['wicket'])) {
                $kind = $p['wicket']['kind'] ?? 'bowled';
                if (! ($wasFreeHit && $kind !== 'run_out')) {
                    $outId = $p['wicket']['batter_out_id'] ?? $strikerId;
                    $inn['wickets']++;
                    if (isset($inn['batters'][$outId])) {
                        $bwName = $inn['bowlers'][$bowlerId]['name'] ?? 'Bowler';
                        $fName = $p['wicket']['fielder_name'] ?? '';
                        $howOut = match ($kind) {
                            'bowled' => "b {$bwName}",
                            'caught' => $fName ? "c {$fName} b {$bwName}" : "c & b {$bwName}",
                            'lbw' => "lbw b {$bwName}",
                            'stumped' => "st {$fName} b {$bwName}",
                            'run_out' => $fName ? "run out ({$fName})" : 'run out',
                            default => $kind,
                        };
                        $inn['batters'][$outId]['out'] = true;
                        $inn['batters'][$outId]['how_out'] = $howOut;
                    }
                    if ($kind !== 'run_out') {
                        $inn['bowlers'][$bowlerId]['wickets']++;
                    }
                    $inn['fall_of_wickets'][] = [
                        'wicket' => $inn['wickets'],
                        'runs' => $inn['runs'],
                        'over' => $inn['overs_text'],
                        'batter' => $inn['batters'][$outId]['name'] ?? $outId,
                    ];
                    $inn['partnership'] = ['runs' => 0, 'balls' => 0];
                    if ((string) $outId === (string) $inn['striker_id']) {
                        $inn['striker_id'] = null;
                    } elseif ((string) $outId === (string) $inn['non_striker_id']) {
                        $inn['non_striker_id'] = null;
                    }
                    $label = 'W';
                }
            }

            $inn['this_over'][] = $label;
            $inn['last_six_balls'][] = $label;
            if (count($inn['last_six_balls']) > 6) {
                $inn['last_six_balls'] = array_slice($inn['last_six_balls'], -6);
            }

            // Free hit next?
            $state['free_hit'] = ($extraType === 'no_ball');

            // Strike rotation on odd runs (runs_off_bat + bye/leg_bye/wide running)
            $runningRuns = in_array($extraType, ['bye', 'leg_bye'], true) ? $extraRuns : $runsOffBat;
            if ($extraType === 'wide' && $extraRuns > 1) {
                $runningRuns += ($extraRuns - 1);
            }
            if ($runningRuns % 2 === 1) {
                [$inn['striker_id'], $inn['non_striker_id']] = [$inn['non_striker_id'], $inn['striker_id']];
            }

            // Over complete at 6 legal balls
            if ($isLegal && $inn['legal_balls'] > 0 && $inn['legal_balls'] % 6 === 0) {
                [$inn['striker_id'], $inn['non_striker_id']] = [$inn['non_striker_id'], $inn['striker_id']];
                $inn['last_over_bowler_id'] = $bowlerId;
                $inn['this_over'] = [];
            }

            // Check innings/match end conditions
            $maxWickets = ($state['setup']['last_man_stands'] ?? false)
                ? $state['setup']['players_per_side']
                : $state['setup']['players_per_side'] - 1;
            $maxLegal = $state['setup']['overs'] * 6;

            if ($idx === 1 && $state['target'] !== null && $inn['runs'] >= $state['target']) {
                $inn['completed'] = true;
                $inn['end_reason'] = 'target_chased';
                $state['innings'][$idx] = $inn;
                return $this->advanceInningsOrFinish($state, $idx);
            }
            if ($inn['wickets'] >= $maxWickets) {
                $inn['completed'] = true;
                $inn['end_reason'] = 'all_out';
                $state['innings'][$idx] = $inn;
                return $this->advanceInningsOrFinish($state, $idx);
            }
            if ($inn['legal_balls'] >= $maxLegal) {
                $inn['completed'] = true;
                $inn['end_reason'] = 'overs_done';
                $state['innings'][$idx] = $inn;
                return $this->advanceInningsOrFinish($state, $idx);
            }

            $state['innings'][$idx] = $inn;
        }

        return $state;
    }

    public function undo(array $state, array $events): array
    {
        $replayed = $this->initialState(
            new FixtureMatch([
                'participant_a_name' => $state['setup']['team_a_name'] ?? 'Team A',
                'participant_b_name' => $state['setup']['team_b_name'] ?? 'Team B',
            ]),
            $state['setup'] ?? []
        );
        foreach ($events as $ev) {
            $replayed = $this->apply($replayed, $ev);
        }
        return $replayed;
    }

    public function summary(array $state): array
    {
        $bySide = ['a' => '0/0 (0.0)', 'b' => '0/0 (0.0)'];
        foreach ($state['innings'] ?? [] as $inn) {
            $side = $inn['batting_side'] ?? 'a';
            $bySide[$side] = sprintf('%d/%d (%s)', $inn['runs'] ?? 0, $inn['wickets'] ?? 0, $inn['overs_text'] ?? '0.0');
        }

        return [
            'score_a' => $bySide['a'],
            'score_b' => $bySide['b'],
            'status' => $state['status'] ?? 'live',
            'winner_name' => $state['winner_name'] ?? null,
        ];
    }

    private function advanceInningsOrFinish(array $state, int $idx): array
    {
        if ($idx === 0) {
            $state['current_innings'] = 1;
            $state['target'] = $state['innings'][0]['runs'] + 1;
            $state['free_hit'] = false;
            return $state;
        }

        $inn0 = $state['innings'][0];
        $inn1 = $state['innings'][1];
        $state['status'] = 'completed';

        if ($inn1['runs'] > $inn0['runs']) {
            $wktsLeft = max(1, ($state['setup']['players_per_side'] - 1) - $inn1['wickets']);
            $state['winner_side'] = $inn1['batting_side'];
            $state['winner_name'] = $inn1['batting_team'];
            $state['result_text'] = "{$inn1['batting_team']} won by {$wktsLeft} wickets";
        } elseif ($inn0['runs'] > $inn1['runs']) {
            $margin = $inn0['runs'] - $inn1['runs'];
            $state['winner_side'] = $inn0['batting_side'];
            $state['winner_name'] = $inn0['batting_team'];
            $state['result_text'] = "{$inn0['batting_team']} won by {$margin} runs";
        } else {
            $state['winner_side'] = null;
            $state['winner_name'] = null;
            $state['result_text'] = 'Match tied';
        }

        return $state;
    }

    private function formatOvers(int $legalBalls): string
    {
        return sprintf('%d.%d', intdiv($legalBalls, 6), $legalBalls % 6);
    }

    private function emptyBatter(string|int $id, string $name): array
    {
        return ['id' => $id, 'name' => $name, 'runs' => 0, 'balls' => 0, 'fours' => 0, 'sixes' => 0, 'strike_rate' => 0.0, 'out' => false, 'how_out' => 'not out'];
    }

    private function emptyBowler(string|int $id, string $name): array
    {
        return ['id' => $id, 'name' => $name, 'overs' => '0.0', 'legal_balls' => 0, 'maidens' => 0, 'runs' => 0, 'wickets' => 0, 'economy' => 0.0, 'wides' => 0, 'no_balls' => 0];
    }
}
