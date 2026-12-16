<?php

namespace App\Services\Scoring\Engines;

use App\Models\FixtureMatch;
use App\Services\Scoring\ScoringEngine;
use Illuminate\Validation\ValidationException;

class RaceEngine implements ScoringEngine
{
    public function __construct(private readonly array $sportConfig = []) {}

    public function initialState(FixtureMatch $f, array $setup): array
    {
        return [
            'sport' => 'race-sports',
            'setup' => [
                'team_a_name' => $f->participant_a_name ?: 'Lane 1',
                'team_b_name' => $f->participant_b_name ?: 'Lane 2',
            ],
            'status' => 'live',
            'results' => [],
            'winner_name' => null,
        ];
    }

    public function validate(array $state, array $event): void
    {
        if (($state['status'] ?? 'live') === 'completed') {
            throw ValidationException::withMessages(['match' => 'Race is already completed.']);
        }
    }

    public function apply(array $state, array $event): array
    {
        $this->validate($state, $event);
        if (($event['type'] ?? '') === 'heat_result') {
            $p = $event['payload'] ?? [];
            $state['results'][] = [
                'athlete' => $p['athlete'] ?? 'Athlete',
                'lane' => $p['lane'] ?? null,
                'time_ms' => $p['time_ms'] ?? null,
                'position' => $p['position'] ?? null,
                'status' => $p['status'] ?? 'finished',
            ];
            if (($p['position'] ?? null) === 1 && ($p['status'] ?? 'finished') === 'finished') {
                $state['winner_name'] = $p['athlete'] ?? null;
            }
            if (! empty($p['final'])) {
                $state['status'] = 'completed';
            }
        }
        return $state;
    }

    public function undo(array $state, array $events): array
    {
        $replayed = $this->initialState(
            new FixtureMatch([
                'participant_a_name' => $state['setup']['team_a_name'] ?? 'Lane 1',
                'participant_b_name' => $state['setup']['team_b_name'] ?? 'Lane 2',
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
        $r0 = $state['results'][0]['time_ms'] ?? null;
        $r1 = $state['results'][1]['time_ms'] ?? null;
        return [
            'score_a' => $r0 !== null ? sprintf('%.2fs', $r0 / 1000) : '0',
            'score_b' => $r1 !== null ? sprintf('%.2fs', $r1 / 1000) : '0',
            'status' => $state['status'] ?? 'live',
            'winner_name' => $state['winner_name'] ?? null,
        ];
    }
}
