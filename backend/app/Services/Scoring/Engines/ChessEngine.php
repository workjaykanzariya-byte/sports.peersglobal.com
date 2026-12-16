<?php

namespace App\Services\Scoring\Engines;

use App\Models\FixtureMatch;
use App\Services\Scoring\ScoringEngine;
use Illuminate\Validation\ValidationException;

class ChessEngine implements ScoringEngine
{
    public function __construct(private readonly array $sportConfig = []) {}

    public function initialState(FixtureMatch $f, array $setup): array
    {
        return [
            'sport' => 'chess',
            'setup' => [
                'team_a_name' => $f->participant_a_name ?: 'White',
                'team_b_name' => $f->participant_b_name ?: 'Black',
            ],
            'status' => 'live',
            'result' => null,
            'score_a' => '0',
            'score_b' => '0',
            'winner_side' => null,
            'winner_name' => null,
        ];
    }

    public function validate(array $state, array $event): void
    {
        if (($state['status'] ?? 'live') === 'completed') {
            throw ValidationException::withMessages(['match' => 'Match is already completed.']);
        }
        $res = $event['payload']['result'] ?? null;
        if (($event['type'] ?? '') === 'result' && ! in_array($res, ['1-0', '0-1', 'draw', '1/2-1/2'], true)) {
            throw ValidationException::withMessages(['result' => 'Chess result must be 1-0, 0-1, or draw.']);
        }
    }

    public function apply(array $state, array $event): array
    {
        $this->validate($state, $event);
        if (($event['type'] ?? '') === 'result') {
            $res = $event['payload']['result'];
            $state['result'] = $res;
            $state['status'] = 'completed';
            if ($res === '1-0') {
                $state['score_a'] = '1';
                $state['score_b'] = '0';
                $state['winner_side'] = 'a';
                $state['winner_name'] = $state['setup']['team_a_name'];
            } elseif ($res === '0-1') {
                $state['score_a'] = '0';
                $state['score_b'] = '1';
                $state['winner_side'] = 'b';
                $state['winner_name'] = $state['setup']['team_b_name'];
            } else {
                $state['score_a'] = '0.5';
                $state['score_b'] = '0.5';
            }
        }
        return $state;
    }

    public function undo(array $state, array $events): array
    {
        $replayed = $this->initialState(
            new FixtureMatch([
                'participant_a_name' => $state['setup']['team_a_name'] ?? 'White',
                'participant_b_name' => $state['setup']['team_b_name'] ?? 'Black',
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
            'score_a' => (string) ($state['score_a'] ?? '0'),
            'score_b' => (string) ($state['score_b'] ?? '0'),
            'status' => $state['status'] ?? 'live',
            'winner_name' => $state['winner_name'] ?? null,
        ];
    }
}
