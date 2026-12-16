<?php

namespace App\Services\Scoring\Engines;

use App\Models\FixtureMatch;
use App\Services\Scoring\ScoringEngine;
use Illuminate\Validation\ValidationException;

class CarromEngine implements ScoringEngine
{
    public function __construct(private readonly array $sportConfig = []) {}

    public function initialState(FixtureMatch $f, array $setup): array
    {
        return [
            'sport' => 'carrom',
            'setup' => [
                'target' => (int) ($setup['target'] ?? 25),
                'team_a_name' => $f->participant_a_name ?: 'Player A',
                'team_b_name' => $f->participant_b_name ?: 'Player B',
            ],
            'status' => 'live',
            'points' => ['a' => 0, 'b' => 0],
            'boards' => [],
            'winner_side' => null,
            'winner_name' => null,
        ];
    }

    public function validate(array $state, array $event): void
    {
        if (($state['status'] ?? 'live') === 'completed') {
            throw ValidationException::withMessages(['match' => 'Match is already completed.']);
        }
    }

    public function apply(array $state, array $event): array
    {
        $this->validate($state, $event);
        if (($event['type'] ?? '') === 'board_won') {
            $p = $event['payload'] ?? [];
            $side = (($p['side'] ?? 'a') === 'b') ? 'b' : 'a';
            $pts = max(1, (int) ($p['points'] ?? $p['points_queen_included'] ?? 1));
            $state['points'][$side] += $pts;
            $state['boards'][] = ['board' => count($state['boards']) + 1, 'winner' => $side, 'points' => $pts];
            if ($state['points'][$side] >= (int) $state['setup']['target']) {
                $state['status'] = 'completed';
                $state['winner_side'] = $side;
                $state['winner_name'] = $side === 'a' ? $state['setup']['team_a_name'] : $state['setup']['team_b_name'];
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
        return [
            'score_a' => (string) ($state['points']['a'] ?? 0),
            'score_b' => (string) ($state['points']['b'] ?? 0),
            'status' => $state['status'] ?? 'live',
            'winner_name' => $state['winner_name'] ?? null,
        ];
    }
}
