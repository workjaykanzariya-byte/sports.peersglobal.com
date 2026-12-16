<?php

namespace App\Services\Scoring\Engines;

use App\Models\FixtureMatch;
use App\Services\Scoring\ScoringEngine;
use Illuminate\Validation\ValidationException;

class SetsEngine implements ScoringEngine
{
    public function __construct(private readonly array $sportConfig = []) {}

    public function initialState(FixtureMatch $f, array $setup): array
    {
        $cfg = $this->sportConfig['sets_config'] ?? [];
        return [
            'sport' => $this->sportConfig['slug'] ?? 'badminton',
            'setup' => [
                'best_of' => (int) ($setup['best_of'] ?? $cfg['best_of'] ?? 3),
                'points_to_win' => (int) ($setup['points_to_win'] ?? $cfg['points_to_win'] ?? 21),
                'decider_points' => (int) ($setup['decider_points'] ?? $cfg['decider_points'] ?? $cfg['points_to_win'] ?? 21),
                'win_by' => (int) ($setup['win_by'] ?? $cfg['win_by'] ?? 2),
                'cap' => $setup['cap'] ?? $cfg['cap'] ?? null,
                'team_a_name' => $f->participant_a_name ?: 'Player A',
                'team_b_name' => $f->participant_b_name ?: 'Player B',
            ],
            'status' => 'live',
            'games' => [['a' => 0, 'b' => 0]],
            'current_game' => 0,
            'games_won' => ['a' => 0, 'b' => 0],
            'server' => $setup['first_server'] ?? 'a',
            'timeouts' => ['a' => 0, 'b' => 0],
            'winner_side' => null,
            'winner_name' => null,
        ];
    }

    public function validate(array $state, array $event): void
    {
        if (($state['status'] ?? 'live') === 'completed') {
            throw ValidationException::withMessages(['match' => 'Match is already completed.']);
        }
        $type = $event['type'] ?? '';
        if (! in_array($type, ['point', 'fault', 'timeout'], true)) {
            throw ValidationException::withMessages(['type' => "Unsupported event type '{$type}' for sets scoring."]);
        }
    }

    public function apply(array $state, array $event): array
    {
        $this->validate($state, $event);
        $type = $event['type'] ?? '';
        $p = $event['payload'] ?? [];
        $side = ($p['side'] ?? 'a') === 'b' ? 'b' : 'a';

        if ($type === 'timeout') {
            $state['timeouts'][$side] = ($state['timeouts'][$side] ?? 0) + 1;
            return $state;
        }

        // 'fault' awards a point to the opponent; 'point' awards to $side
        $scorer = $type === 'fault' ? ($side === 'a' ? 'b' : 'a') : $side;
        $idx = (int) ($state['current_game'] ?? 0);
        $state['games'][$idx][$scorer]++;
        $state['server'] = $scorer;

        $a = $state['games'][$idx]['a'];
        $b = $state['games'][$idx]['b'];
        $bestOf = (int) $state['setup']['best_of'];
        $isDecider = ($idx + 1) === $bestOf;
        $target = $isDecider ? (int) $state['setup']['decider_points'] : (int) $state['setup']['points_to_win'];
        $winBy = (int) $state['setup']['win_by'];
        $cap = $state['setup']['cap'];

        $wonGame = null;
        if ($cap !== null && ($a >= (int) $cap || $b >= (int) $cap)) {
            $wonGame = $a > $b ? 'a' : 'b';
        } elseif (($a >= $target || $b >= $target) && abs($a - $b) >= $winBy) {
            $wonGame = $a > $b ? 'a' : 'b';
        }

        if ($wonGame !== null) {
            $state['games_won'][$wonGame]++;
            $needed = intdiv($bestOf, 2) + 1;
            if ($state['games_won'][$wonGame] >= $needed) {
                $state['status'] = 'completed';
                $state['winner_side'] = $wonGame;
                $state['winner_name'] = $wonGame === 'a' ? $state['setup']['team_a_name'] : $state['setup']['team_b_name'];
            } else {
                $state['games'][] = ['a' => 0, 'b' => 0];
                $state['current_game'] = $idx + 1;
            }
        }

        return $state;
    }

    public function undo(array $state, array $events): array
    {
        $replayed = $this->initialState(
            new FixtureMatch([
                'participant_a_name' => $state['setup']['team_a_name'] ?? 'Player A',
                'participant_b_name' => $state['setup']['team_b_name'] ?? 'Player B',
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
        $aScores = array_map(fn ($g) => (string) $g['a'], $state['games'] ?? [['a' => 0, 'b' => 0]]);
        $bScores = array_map(fn ($g) => (string) $g['b'], $state['games'] ?? [['a' => 0, 'b' => 0]]);

        return [
            'score_a' => implode(' ', $aScores),
            'score_b' => implode(' ', $bScores),
            'status' => $state['status'] ?? 'live',
            'winner_name' => $state['winner_name'] ?? null,
        ];
    }
}
