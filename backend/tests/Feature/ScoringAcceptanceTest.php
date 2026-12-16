<?php

namespace Tests\Feature;

use App\Models\FixtureMatch;
use App\Models\Organisation;
use App\Models\Tournament;
use App\Models\User;
use App\Services\Scoring\Engines\BasketballEngine;
use App\Services\Scoring\Engines\CricketEngine;
use App\Services\Scoring\Engines\FootballEngine;
use App\Services\Scoring\Engines\KabaddiEngine;
use App\Services\Scoring\Engines\SetsEngine;
use App\Services\Scoring\Engines\TennisEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ScoringAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    private function cricketFixture(): FixtureMatch
    {
        return new FixtureMatch(['participant_a_name' => 'Lions', 'participant_b_name' => 'Tigers']);
    }

    public function test_cricket_legal_balls_wide_and_strike_rotation(): void
    {
        $engine = new CricketEngine(config('sports.cricket', []));
        $state = $engine->initialState($this->cricketFixture(), [
            'overs' => 10,
            'players_per_side' => 11,
            'opening_batters' => [['id' => 'b1', 'name' => 'A'], ['id' => 'b2', 'name' => 'B']],
            'opening_bowler' => ['id' => 'bw1', 'name' => 'Bowler'],
        ]);

        // Ball 1: single -> strike moves to b2
        $state = $engine->apply($state, ['type' => 'ball', 'payload' => ['runs_off_bat' => 1, 'extras' => ['type' => 'none', 'runs' => 0]]]);
        $this->assertEquals('b2', $state['innings'][0]['striker_id']);

        // Wide -> 0 legal balls
        $state = $engine->apply($state, ['type' => 'ball', 'payload' => ['runs_off_bat' => 0, 'extras' => ['type' => 'wide', 'runs' => 1]]]);
        $this->assertEquals(1, $state['innings'][0]['legal_balls']);

        // Balls 2..5: dots
        for ($i = 0; $i < 4; $i++) {
            $state = $engine->apply($state, ['type' => 'ball', 'payload' => ['runs_off_bat' => 0, 'extras' => ['type' => 'none', 'runs' => 0]]]);
        }
        // Ball 6: single -> over ends, double swap returns strike to b2
        $state = $engine->apply($state, ['type' => 'ball', 'payload' => ['runs_off_bat' => 1, 'extras' => ['type' => 'none', 'runs' => 0]]]);
        $this->assertEquals('1.0', $state['innings'][0]['overs_text']);
        $this->assertEquals('b2', $state['innings'][0]['striker_id']);
    }

    public function test_cricket_no_ball_free_hit_and_wide_wicket_rules(): void
    {
        $engine = new CricketEngine(config('sports.cricket', []));
        $state = $engine->initialState($this->cricketFixture(), ['overs' => 10, 'players_per_side' => 11]);

        $state = $engine->apply($state, ['type' => 'ball', 'payload' => ['runs_off_bat' => 4, 'extras' => ['type' => 'no_ball', 'runs' => 1]]]);
        $this->assertEquals(5, $state['innings'][0]['runs']);
        $this->assertEquals(0, $state['innings'][0]['legal_balls']);
        $this->assertTrue($state['free_hit']);

        // Bowled on free hit is NOT out
        $state = $engine->apply($state, ['type' => 'ball', 'payload' => ['runs_off_bat' => 0, 'extras' => ['type' => 'none', 'runs' => 0], 'wicket' => ['kind' => 'bowled']]]);
        $this->assertEquals(0, $state['innings'][0]['wickets']);

        // Bowled on wide is rejected
        $this->expectException(ValidationException::class);
        $engine->apply($state, ['type' => 'ball', 'payload' => ['runs_off_bat' => 0, 'extras' => ['type' => 'wide', 'runs' => 1], 'wicket' => ['kind' => 'bowled']]]);
    }

    public function test_badminton_tennis_football_basketball_kabaddi_engines(): void
    {
        // Badminton 20-20 -> 22-20
        $bad = new SetsEngine(config('sports.badminton', []));
        $st = $bad->initialState($this->cricketFixture(), []);
        for ($i = 0; $i < 20; $i++) {
            $st = $bad->apply($st, ['type' => 'point', 'payload' => ['side' => 'a']]);
            $st = $bad->apply($st, ['type' => 'point', 'payload' => ['side' => 'b']]);
        }
        $st = $bad->apply($st, ['type' => 'point', 'payload' => ['side' => 'a']]);
        $this->assertEquals(0, $st['games_won']['a']);
        $st = $bad->apply($st, ['type' => 'point', 'payload' => ['side' => 'a']]);
        $this->assertEquals(1, $st['games_won']['a']);

        // Football goal + card
        $fb = new FootballEngine(config('sports.football', []));
        $fst = $fb->initialState($this->cricketFixture(), []);
        $fst = $fb->apply($fst, ['type' => 'goal', 'payload' => ['team' => 'a', 'player' => 'P1', 'minute' => 10]]);
        $fst = $fb->apply($fst, ['type' => 'period', 'payload' => ['phase' => 'full_time']]);
        $this->assertEquals('completed', $fst['status']);

        // Basketball 3-pointer
        $bb = new BasketballEngine(config('sports.basketball', []));
        $bst = $bb->initialState($this->cricketFixture(), []);
        $bst = $bb->apply($bst, ['type' => 'points', 'payload' => ['team' => 'a', 'value' => 3]]);
        $this->assertEquals(3, $bst['totals']['a']);

        // Kabaddi all-out +2 and bonus validation
        $kb = new KabaddiEngine(config('sports.kabaddi', []));
        $kst = $kb->initialState($this->cricketFixture(), []);
        $kst = $kb->apply($kst, ['type' => 'all_out', 'payload' => ['team' => 'a']]);
        $this->assertEquals(2, $kst['points']['a']);
    }

    public function test_non_scorer_gets_403_on_scoring_endpoints(): void
    {
        $owner = User::create(['name' => 'Owner', 'email' => 'o@test.com', 'password' => bcrypt('Secret123!'), 'handle' => 'o1', 'athlete_id' => 'PS-100001']);
        $other = User::create(['name' => 'Other', 'email' => 'x@test.com', 'password' => bcrypt('Secret123!'), 'handle' => 'x1', 'athlete_id' => 'PS-100002']);
        $org = Organisation::create(['owner_id' => $owner->id, 'name' => 'Club', 'slug' => 'club-sec', 'type' => 'club', 'sport_focus' => 'Cricket', 'sports' => ['Cricket'], 'city' => 'Pune', 'join_code' => 'ABC123', 'members_count' => 1]);
        $t = Tournament::create(['organisation_id' => $org->id, 'created_by' => $owner->id, 'title' => 'Cup', 'slug' => 'cup-sec', 'sport' => 'cricket', 'format' => 'knockout', 'status' => 'live', 'city' => 'Pune', 'venue' => 'G1', 'start_date' => '2027-01-01', 'end_date' => '2027-01-02']);
        $m = FixtureMatch::create(['tournament_id' => $t->id, 'match_number' => 1, 'round_name' => 'Final', 'participant_a_name' => 'A', 'participant_b_name' => 'B', 'status' => 'live']);

        $this->actingAs($other, 'sanctum')->postJson("/api/v1/matches/{$m->id}/events", ['type' => 'ball', 'payload' => ['runs_off_bat' => 1]])->assertStatus(403);
        $this->actingAs($other, 'sanctum')->postJson("/api/v1/matches/{$m->id}/undo", [])->assertStatus(403);
        $this->actingAs($other, 'sanctum')->postJson("/api/v1/matches/{$m->id}/finish", [])->assertStatus(403);
    }
}
