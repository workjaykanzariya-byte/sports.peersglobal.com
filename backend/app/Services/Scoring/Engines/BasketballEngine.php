<?php

namespace App\Services\Scoring\Engines;

use App\Models\FixtureMatch;
use App\Services\Scoring\ScoringEngine;
use Illuminate\Validation\ValidationException;

class BasketballEngine implements ScoringEngine
{
    public function __construct(private readonly array $sportConfig = []) {}

    public function initialState(FixtureMatch $f, array $setup): array
    {
        return [
            'sport' => 'basketball',
            'setup' => [
                'quarters' => (int) ($setup['quarters'] ?? 4),
                'team_a_name' => $f->participant_a_name ?: 'Team A',
                'team_b_name' => $f->participant_b_name ?: 'Team B',
            ],
            'status' => 'live',
            'current_quarter' => 1,
            'quarters' => [['a' => 0, 'b' => 0]],
            'totals' => ['a' => 0, 'b' => 0],
            'fouls' => ['a' => 0, 'b' => 0],
            'timeouts' => ['a' => 0, 'b' => 0],
            'box_score' => [],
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
        if ($type === 'points') {
            $val = (int) ($event['payload']['value'] ?? 0);
            if (! in_array($val, [1, 2, 3], true)) {
                throw ValidationException::withMessages(['value' => 'Basketball points must be 1, 2, or 3.']);
            }
        }
    }

    public function apply(array $state, array $event): array
    {
        $this->validate($state, $event);
        $type = $event['type'] ?? '';
        $p = $event['payload'] ?? [];
        $side = (($p['team'] ?? $p['side'] ?? 'a') === 'b') ? 'b' : 'a';

        if ($type === 'points') {
            $val = (int) $p['value'];
            $qIdx = count($state['quarters']) - 1;
            $state['quarters'][$qIdx][$side] += $val;
            $state['totals'][$side] += $val;
            $player = $p['player'] ?? 'Player';
            $key = "{$side}:{$player}";
            if (! isset($state['box_score'][$key])) {
                $state['box_score'][$key] = ['team' => $side, 'player' => $player, 'points' => 0, 'fouls' => 0];
            }
            $state['box_score'][$key]['points'] += $val;
        } elseif ($type === 'foul') {
            $state['fouls'][$side]++;
        } elseif ($type === 'timeout') {
            $state['timeouts'][$side]++;
        } elseif ($type === 'period') {
            if (($p['phase'] ?? '') === 'end_match') {
                $state['status'] = 'completed';
                if ($state['totals']['a'] > $state['totals']['b']) {
                    $state['winner_side'] = 'a';
                    $state['winner_name'] = $state['setup']['team_a_name'];
                } elseif ($state['totals']['b'] > $state['totals']['a']) {
                    $state['winner_side'] = 'b';
                    $state['winner_name'] = $state['setup']['team_b_name'];
                }
            } else {
                $state['current_quarter']++;
                $state['quarters'][] = ['a' => 0, 'b' => 0];
            }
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
        return [
            'score_a' => (string) ($state['totals']['a'] ?? 0),
            'score_b' => (string) ($state['totals']['b'] ?? 0),
            'status' => $state['status'] ?? 'live',
            'winner_name' => $state['winner_name'] ?? null,
        ];
    }
}
