<?php

namespace App\Services\Scoring\Engines;

use App\Models\FixtureMatch;
use App\Services\Scoring\ScoringEngine;
use Illuminate\Validation\ValidationException;

class TennisEngine implements ScoringEngine
{
    public function __construct(private readonly array $sportConfig = []) {}

    public function initialState(FixtureMatch $f, array $setup): array
    {
        $cfg = $this->sportConfig['tennis_config'] ?? [];
        return [
            'sport' => $this->sportConfig['slug'] ?? 'tennis',
            'setup' => [
                'best_of' => (int) ($setup['best_of'] ?? $cfg['best_of'] ?? 3),
                'games_per_set' => (int) ($setup['games_per_set'] ?? $cfg['games_per_set'] ?? 6),
                'tiebreak_at' => (int) ($setup['tiebreak_at'] ?? $cfg['tiebreak_at'] ?? 6),
                'golden_point' => (bool) ($setup['golden_point'] ?? $cfg['golden_point'] ?? false),
                'team_a_name' => $f->participant_a_name ?: 'Player A',
                'team_b_name' => $f->participant_b_name ?: 'Player B',
            ],
            'status' => 'live',
            'sets' => [['a' => 0, 'b' => 0]],
            'current_set' => 0,
            'sets_won' => ['a' => 0, 'b' => 0],
            'points' => ['a' => 0, 'b' => 0],
            'in_tiebreak' => false,
            'server' => $setup['first_server'] ?? 'a',
            'winner_side' => null,
            'winner_name' => null,
        ];
    }

    public function validate(array $state, array $event): void
    {
        if (($state['status'] ?? 'live') === 'completed') {
            throw ValidationException::withMessages(['match' => 'Match is already completed.']);
        }
        if (($event['type'] ?? '') !== 'point') {
            throw ValidationException::withMessages(['type' => 'Tennis only supports point events.']);
        }
    }

    public function apply(array $state, array $event): array
    {
        $this->validate($state, $event);
        $side = (($event['payload']['side'] ?? 'a') === 'b') ? 'b' : 'a';
        $other = $side === 'a' ? 'b' : 'a';

        $state['points'][$side]++;
        $pa = $state['points']['a'];
        $pb = $state['points']['b'];
        $setIdx = (int) $state['current_set'];

        if ($state['in_tiebreak']) {
            if (($pa >= 7 || $pb >= 7) && abs($pa - $pb) >= 2) {
                $winSide = $pa > $pb ? 'a' : 'b';
                $state['sets'][$setIdx][$winSide]++;
                $state['points'] = ['a' => 0, 'b' => 0];
                $state['in_tiebreak'] = false;
                $state['server'] = $state['server'] === 'a' ? 'b' : 'a';
                $state = $this->completeSet($state, $setIdx, $winSide);
            }
            return $state;
        }

        $golden = (bool) $state['setup']['golden_point'];
        $gameWon = null;
        if ($golden && $pa >= 4 && $pa === 4 && $pb === 3) {
            $gameWon = 'a';
        } elseif ($golden && $pb >= 4 && $pb === 4 && $pa === 3) {
            $gameWon = 'b';
        } elseif (($pa >= 4 || $pb >= 4) && abs($pa - $pb) >= 2) {
            $gameWon = $pa > $pb ? 'a' : 'b';
        } elseif ($pa >= 4 && $pb >= 4) {
            // Normalize deuce/advantage back to 3-3 / 4-3
            if ($pa === $pb) {
                $state['points'] = ['a' => 3, 'b' => 3];
            }
        }

        if ($gameWon !== null) {
            $state['sets'][$setIdx][$gameWon]++;
            $state['points'] = ['a' => 0, 'b' => 0];
            $state['server'] = $state['server'] === 'a' ? 'b' : 'a';

            $ga = $state['sets'][$setIdx]['a'];
            $gb = $state['sets'][$setIdx]['b'];
            $gps = (int) $state['setup']['games_per_set'];
            $tbAt = (int) $state['setup']['tiebreak_at'];

            if ($ga === $tbAt && $gb === $tbAt) {
                $state['in_tiebreak'] = true;
            } elseif (($ga >= $gps || $gb >= $gps) && abs($ga - $gb) >= 2) {
                $state = $this->completeSet($state, $setIdx, $ga > $gb ? 'a' : 'b');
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
        $aSets = array_map(fn ($s) => (string) $s['a'], $state['sets'] ?? [['a' => 0, 'b' => 0]]);
        $bSets = array_map(fn ($s) => (string) $s['b'], $state['sets'] ?? [['a' => 0, 'b' => 0]]);

        return [
            'score_a' => implode(' ', $aSets),
            'score_b' => implode(' ', $bSets),
            'status' => $state['status'] ?? 'live',
            'winner_name' => $state['winner_name'] ?? null,
        ];
    }

    private function completeSet(array $state, int $setIdx, string $winSide): array
    {
        $state['sets_won'][$winSide]++;
        $needed = intdiv((int) $state['setup']['best_of'], 2) + 1;
        if ($state['sets_won'][$winSide] >= $needed) {
            $state['status'] = 'completed';
            $state['winner_side'] = $winSide;
            $state['winner_name'] = $winSide === 'a' ? $state['setup']['team_a_name'] : $state['setup']['team_b_name'];
        } else {
            $state['sets'][] = ['a' => 0, 'b' => 0];
            $state['current_set'] = $setIdx + 1;
        }
        return $state;
    }

    public static function formatPoints(int $pa, int $pb, bool $inTiebreak): array
    {
        if ($inTiebreak) {
            return [(string) $pa, (string) $pb];
        }
        $map = [0 => '0', 1 => '15', 2 => '30', 3 => '40'];
        if ($pa >= 3 && $pb >= 3) {
            if ($pa === $pb) return ['40', '40'];
            return $pa > $pb ? ['Ad', '40'] : ['40', 'Ad'];
        }
        return [$map[$pa] ?? '40', $map[$pb] ?? '40'];
    }
}
