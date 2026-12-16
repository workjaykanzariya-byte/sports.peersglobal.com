<?php

namespace App\Services\Scoring\Engines;

use App\Models\FixtureMatch;
use App\Services\Scoring\ScoringEngine;
use Illuminate\Validation\ValidationException;

class FootballEngine implements ScoringEngine
{
    public function __construct(private readonly array $sportConfig = []) {}

    public function initialState(FixtureMatch $f, array $setup): array
    {
        return [
            'sport' => 'football',
            'setup' => [
                'is_knockout' => (bool) ($setup['is_knockout'] ?? false),
                'team_a_name' => $f->participant_a_name ?: 'Team A',
                'team_b_name' => $f->participant_b_name ?: 'Team B',
            ],
            'status' => 'live',
            'period' => 'first_half',
            'goals' => ['a' => 0, 'b' => 0],
            'goal_events' => [],
            'cards' => ['a' => ['yellow' => 0, 'red' => 0], 'b' => ['yellow' => 0, 'red' => 0]],
            'card_events' => [],
            'substitutions' => [],
            'penalty_shootout' => ['a' => 0, 'b' => 0, 'kicks' => []],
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
        if (! in_array($type, ['goal', 'card', 'substitution', 'period', 'penalty_shootout'], true)) {
            throw ValidationException::withMessages(['type' => "Unsupported football event '{$type}'."]);
        }
    }

    public function apply(array $state, array $event): array
    {
        $this->validate($state, $event);
        $type = $event['type'];
        $p = $event['payload'] ?? [];
        $side = (($p['team'] ?? $p['side'] ?? 'a') === 'b') ? 'b' : 'a';

        if ($type === 'goal') {
            $goalType = $p['type'] ?? 'normal';
            $awardSide = $goalType === 'own_goal' ? ($side === 'a' ? 'b' : 'a') : $side;
            $state['goals'][$awardSide]++;
            $state['goal_events'][] = [
                'team' => $awardSide,
                'player' => $p['player'] ?? 'Player',
                'minute' => $p['minute'] ?? null,
                'type' => $goalType,
            ];
        } elseif ($type === 'card') {
            $cardType = ($p['card'] ?? $p['type'] ?? 'yellow') === 'red' ? 'red' : 'yellow';
            $state['cards'][$side][$cardType]++;
            $state['card_events'][] = [
                'team' => $side,
                'player' => $p['player'] ?? 'Player',
                'card' => $cardType,
                'minute' => $p['minute'] ?? null,
            ];
        } elseif ($type === 'substitution') {
            $state['substitutions'][] = [
                'team' => $side,
                'in' => $p['in'] ?? '',
                'out' => $p['out'] ?? '',
                'minute' => $p['minute'] ?? null,
            ];
        } elseif ($type === 'penalty_shootout') {
            $scored = (bool) ($p['scored'] ?? true);
            if ($scored) {
                $state['penalty_shootout'][$side]++;
            }
            $state['penalty_shootout']['kicks'][] = ['team' => $side, 'scored' => $scored, 'player' => $p['player'] ?? null];
        } elseif ($type === 'period') {
            $phase = $p['phase'] ?? $p['period'] ?? 'full_time';
            $state['period'] = $phase;
            if ($phase === 'full_time') {
                $ga = $state['goals']['a'];
                $gb = $state['goals']['b'];
                $pa = $state['penalty_shootout']['a'];
                $pb = $state['penalty_shootout']['b'];
                if ($ga === $gb && ($state['setup']['is_knockout'] ?? false) && $pa === $pb) {
                    throw ValidationException::withMessages(['period' => 'Knockout draw requires penalty shootout winner before full time.']);
                }
                $state['status'] = 'completed';
                if ($ga > $gb || ($ga === $gb && $pa > $pb)) {
                    $state['winner_side'] = 'a';
                    $state['winner_name'] = $state['setup']['team_a_name'];
                } elseif ($gb > $ga || ($ga === $gb && $pb > $pa)) {
                    $state['winner_side'] = 'b';
                    $state['winner_name'] = $state['setup']['team_b_name'];
                }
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
            'score_a' => (string) ($state['goals']['a'] ?? 0),
            'score_b' => (string) ($state['goals']['b'] ?? 0),
            'status' => $state['status'] ?? 'live',
            'winner_name' => $state['winner_name'] ?? null,
        ];
    }
}
