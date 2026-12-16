<?php

namespace App\Services\Scoring\Engines;

use App\Models\FixtureMatch;
use App\Services\Scoring\ScoringEngine;
use Illuminate\Validation\ValidationException;

class KabaddiEngine implements ScoringEngine
{
    public function __construct(private readonly array $sportConfig = []) {}

    public function initialState(FixtureMatch $f, array $setup): array
    {
        return [
            'sport' => 'kabaddi',
            'setup' => [
                'half_minutes' => (int) ($setup['half_minutes'] ?? 20),
                'team_a_name' => $f->participant_a_name ?: 'Team A',
                'team_b_name' => $f->participant_b_name ?: 'Team B',
            ],
            'status' => 'live',
            'half' => 1,
            'points' => ['a' => 0, 'b' => 0],
            'raid_points' => ['a' => 0, 'b' => 0],
            'tackle_points' => ['a' => 0, 'b' => 0],
            'bonus_points' => ['a' => 0, 'b' => 0],
            'all_out_points' => ['a' => 0, 'b' => 0],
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
        $p = $event['payload'] ?? [];
        if ($type === 'raid' && ! empty($p['bonus'])) {
            $defenders = (int) ($p['defenders_on_mat'] ?? 7);
            if ($defenders < 6) {
                throw ValidationException::withMessages(['bonus' => 'Bonus point is only awarded when at least 6 defenders are on the mat.']);
            }
        }
    }

    public function apply(array $state, array $event): array
    {
        $this->validate($state, $event);
        $type = $event['type'] ?? '';
        $p = $event['payload'] ?? [];
        $side = (($p['team'] ?? $p['side'] ?? 'a') === 'b') ? 'b' : 'a';
        $other = $side === 'a' ? 'b' : 'a';

        if ($type === 'raid') {
            $outcome = $p['outcome'] ?? 'success';
            $touch = (int) ($p['touch_points'] ?? 0);
            $bonus = ! empty($p['bonus']) ? 1 : 0;
            if ($outcome === 'success') {
                $state['raid_points'][$side] += $touch;
                $state['bonus_points'][$side] += $bonus;
                $state['points'][$side] += ($touch + $bonus);
            } elseif ($outcome === 'do_or_die_fail') {
                $state['tackle_points'][$other] += 1;
                $state['points'][$other] += 1;
            }
        } elseif ($type === 'tackle' || $type === 'super_tackle') {
            $pts = $type === 'super_tackle' ? 2 : (int) ($p['points'] ?? 1);
            $state['tackle_points'][$side] += $pts;
            $state['points'][$side] += $pts;
        } elseif ($type === 'all_out') {
            $state['all_out_points'][$side] += 2;
            $state['points'][$side] += 2;
        } elseif ($type === 'time_out') {
            $state['timeouts'][$side]++;
        } elseif ($type === 'period') {
            if (($p['phase'] ?? '') === 'full_time') {
                $state['status'] = 'completed';
                if ($state['points']['a'] > $state['points']['b']) {
                    $state['winner_side'] = 'a';
                    $state['winner_name'] = $state['setup']['team_a_name'];
                } elseif ($state['points']['b'] > $state['points']['a']) {
                    $state['winner_side'] = 'b';
                    $state['winner_name'] = $state['setup']['team_b_name'];
                }
            } else {
                $state['half'] = 2;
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
            'score_a' => (string) ($state['points']['a'] ?? 0),
            'score_b' => (string) ($state['points']['b'] ?? 0),
            'status' => $state['status'] ?? 'live',
            'winner_name' => $state['winner_name'] ?? null,
        ];
    }
}
