<?php

namespace App\Services\Scoring;

use App\Models\FixtureMatch;

interface ScoringEngine
{
    public function initialState(FixtureMatch $f, array $setup): array;

    public function apply(array $state, array $event): array;

    public function undo(array $state, array $events): array;

    public function summary(array $state): array;

    public function validate(array $state, array $event): void;
}
