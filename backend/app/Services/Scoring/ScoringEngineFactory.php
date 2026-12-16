<?php

namespace App\Services\Scoring;

use App\Services\Scoring\Engines\BasketballEngine;
use App\Services\Scoring\Engines\CarromEngine;
use App\Services\Scoring\Engines\ChessEngine;
use App\Services\Scoring\Engines\CricketEngine;
use App\Services\Scoring\Engines\FootballEngine;
use App\Services\Scoring\Engines\KabaddiEngine;
use App\Services\Scoring\Engines\RaceEngine;
use App\Services\Scoring\Engines\SetsEngine;
use App\Services\Scoring\Engines\TennisEngine;

class ScoringEngineFactory
{
    public static function forSport(string $sport): ScoringEngine
    {
        $key = strtolower(str_replace('_', '-', trim($sport)));
        $cfg = config("sports.{$key}", []);
        $model = $cfg['scoring_model'] ?? $key;

        return match ($model) {
            'cricket' => new CricketEngine($cfg),
            'sets' => new SetsEngine($cfg),
            'tennis' => new TennisEngine($cfg),
            'football' => new FootballEngine($cfg),
            'basketball' => new BasketballEngine($cfg),
            'kabaddi' => new KabaddiEngine($cfg),
            'carrom' => new CarromEngine($cfg),
            'chess' => new ChessEngine($cfg),
            'race' => new RaceEngine($cfg),
            default => new SetsEngine($cfg),
        };
    }
}
