<?php

namespace Tests\Feature;

use App\Models\FixtureMatch;
use App\Models\Organisation;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HandoffContractTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $email = 'owner@example.com'): User
    {
        return User::create([
            'name' => 'Test Owner',
            'email' => $email,
            'password' => bcrypt('Password123!'),
            'handle' => 'owner_' . uniqid(),
            'athlete_id' => 'PS-' . rand(100000, 999999),
        ]);
    }

    public function test_sync_and_lookups_return_permissions_match_metadata_and_no_500(): void
    {
        $owner = $this->makeUser();
        $org = Organisation::create([
            'owner_id' => $owner->id,
            'name' => 'River Club',
            'slug' => 'river-club',
            'type' => 'club',
            'sport_focus' => 'Cricket',
            'sports' => ['Cricket'],
            'city' => 'Mumbai',
            'join_code' => 'RIVER123',
            'members_count' => 1,
        ]);
        DB::table('organisation_members')->insert([
            'organisation_id' => $org->id,
            'user_id' => $owner->id,
            'role' => 'owner',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $t = Tournament::create([
            'organisation_id' => $org->id,
            'created_by' => $owner->id,
            'title' => 'River Open',
            'slug' => 'river-open',
            'sport' => 'cricket',
            'format' => 'knockout',
            'status' => 'upcoming',
            'city' => 'Mumbai',
            'venue' => 'Club court',
            'start_date' => '2027-02-03',
            'end_date' => '2027-02-05',
        ]);
        $cat = $t->categories()->create([
            'name' => 'Open',
            'entry_type' => 'team',
            'entry_fee' => 0,
        ]);
        FixtureMatch::create([
            'tournament_id' => $t->id,
            'category_id' => $cat->id,
            'match_number' => 1,
            'round_name' => 'Quarter Final',
            'participant_a_name' => 'North',
            'participant_b_name' => 'South',
            'status' => 'live',
            'score_a' => '12',
            'score_b' => '0',
        ]);

        $res = $this->actingAs($owner, 'sanctum')->getJson('/api/v1/sync');
        $res->assertOk()
            ->assertJsonPath('organisations.0.my_role', 'owner')
            ->assertJsonPath('organisations.0.can_create_tournament', true)
            ->assertJsonPath('matches.0.sport', 'cricket')
            ->assertJsonPath('matches.0.can_score', true)
            ->assertJsonStructure([
                'lookups' => ['sports', 'organisation_types', 'formats', 'payment_methods', 'countries', 'cities', 'venues'],
            ]);

        $this->getJson('/api/v1/lookups')
            ->assertOk()
            ->assertJsonStructure(['sports', 'organisation_types', 'formats', 'payment_methods']);
    }

    public function test_organisation_create_returns_role_and_patch_preserves_omitted_fields(): void
    {
        $owner = $this->makeUser();

        $create = $this->actingAs($owner, 'sanctum')->postJson('/api/v1/organisations', [
            'name' => 'River Club',
            'city' => 'Mumbai',
            'type' => 'club',
            'sport_focus' => 'Cricket',
            'sports' => ['Cricket', 'Football'],
        ]);

        $create->assertStatus(201)
            ->assertJsonPath('data.name', 'River Club')
            ->assertJsonPath('data.my_role', 'owner')
            ->assertJsonPath('data.can_create_tournament', true);

        $slug = $create->json('data.slug');

        $patch = $this->actingAs($owner, 'sanctum')->patchJson("/api/v1/organisations/{$slug}", [
            'description' => 'Updated bio only',
        ]);
        $patch->assertOk()
            ->assertJsonPath('data.name', 'River Club')
            ->assertJsonPath('data.city', 'Mumbai')
            ->assertJsonPath('data.description', 'Updated bio only');
    }

    public function test_tournament_detail_manage_and_uploads_contract(): void
    {
        Storage::fake('public');
        $owner = $this->makeUser();
        $org = Organisation::create([
            'owner_id' => $owner->id,
            'name' => 'River Club',
            'slug' => 'river-club-2',
            'type' => 'club',
            'sport_focus' => 'Cricket',
            'sports' => ['Cricket'],
            'city' => 'Mumbai',
            'join_code' => 'RIV12345',
            'members_count' => 1,
        ]);
        DB::table('organisation_members')->insert([
            'organisation_id' => $org->id,
            'user_id' => $owner->id,
            'role' => 'owner',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $tRes = $this->actingAs($owner, 'sanctum')->postJson('/api/v1/tournaments', [
            'organisation_id' => $org->id,
            'sport' => 'cricket',
            'title' => 'River Open',
            'format' => 'knockout',
            'start_date' => '2027-02-03',
            'end_date' => '2027-02-05',
            'country' => 'India',
            'city' => 'Mumbai',
            'venue' => 'Club court',
            'squad_size' => 11,
            'payment_method' => 'free',
            'categories' => [
                ['name' => 'Open', 'entry_type' => 'team', 'entry_fee' => 0, 'max_entries' => 16, 'gender' => 'mixed'],
            ],
        ]);
        $tRes->assertStatus(201)->assertJsonPath('data.title', 'River Open');
        $slug = $tRes->json('data.slug');

        $this->actingAs($owner, 'sanctum')
            ->getJson("/api/v1/tournaments/{$slug}")
            ->assertOk()
            ->assertJsonPath('data.my_role', 'owner')
            ->assertJsonPath('data.sport', 'cricket')
            ->assertJsonStructure(['data' => ['categories', 'fixtures', 'confirmed_registrations']]);

        $this->actingAs($owner, 'sanctum')
            ->getJson("/api/v1/tournaments/{$slug}/manage")
            ->assertOk()
            ->assertJsonStructure(['groups', 'eligible_owners'])
            ->assertJsonPath('eligible_owners.0.id', $owner->id);

        $file = UploadedFile::fake()->image('logo.png', 100, 100);
        $this->actingAs($owner, 'sanctum')
            ->post('/api/v1/uploads', ['file' => $file, 'folder' => 'logos'])
            ->assertStatus(201)
            ->assertJsonStructure(['url', 'data' => ['url', 'path']]);
    }

    public function test_score_update_accepts_integers_clears_winner_and_enforces_revision(): void
    {
        $owner = $this->makeUser();
        $spectator = $this->makeUser('spectator@example.com');
        $org = Organisation::create([
            'owner_id' => $owner->id,
            'name' => 'Score Club',
            'slug' => 'score-club',
            'type' => 'club',
            'sport_focus' => 'Football',
            'sports' => ['Football'],
            'city' => 'Mumbai',
            'join_code' => 'SCR12345',
            'members_count' => 1,
        ]);
        $t = Tournament::create([
            'organisation_id' => $org->id,
            'created_by' => $owner->id,
            'title' => 'Score Cup',
            'slug' => 'score-cup',
            'sport' => 'football',
            'format' => 'knockout',
            'status' => 'live',
            'city' => 'Mumbai',
            'venue' => 'Turf',
            'start_date' => '2027-02-03',
            'end_date' => '2027-02-05',
        ]);
        $cat = $t->categories()->create(['name' => 'Open', 'entry_type' => 'team', 'entry_fee' => 0]);
        $match = FixtureMatch::create([
            'tournament_id' => $t->id,
            'category_id' => $cat->id,
            'match_number' => 1,
            'participant_a_name' => 'Alpha',
            'participant_b_name' => 'Beta',
            'status' => 'live',
            'winner_name' => 'Alpha',
        ]);

        // Unauthorised spectator gets 403
        $this->actingAs($spectator, 'sanctum')
            ->patchJson("/api/v1/matches/{$match->id}/score", [
                'score_a' => 1,
                'score_b' => 0,
                'status' => 'live',
            ])
            ->assertStatus(403);

        // Scorer sends integer scores + null winner_name + score_payload
        $res = $this->actingAs($owner, 'sanctum')
            ->patchJson("/api/v1/matches/{$match->id}/score", [
                'score_a' => 1,
                'score_b' => 1,
                'status' => 'completed',
                'winner_name' => null,
                'score_payload' => [
                    'peers_events' => [['side' => 'a', 'label' => 'Goal', 'at' => '2027-02-03T09:12:00Z']],
                    'peers_started' => '2027-02-03T09:00:00Z',
                    'peers_elapsed' => 90,
                ],
                'mutation_id' => 'mut-1',
            ]);

        $res->assertOk()
            ->assertJsonPath('data.score_a', '1')
            ->assertJsonPath('data.score_b', '1')
            ->assertJsonPath('data.winner_name', null)
            ->assertJsonPath('data.score_payload.peers_elapsed', 90);

        if (Schema::hasColumn('fixture_matches', 'revision')) {
            $stale = $this->actingAs($owner, 'sanctum')
                ->patchJson("/api/v1/matches/{$match->id}/score", [
                    'score_a' => 2,
                    'score_b' => 1,
                    'status' => 'completed',
                    'expected_revision' => 1,
                ]);
            $stale->assertStatus(409)->assertJsonStructure(['message', 'data']);
        }
    }
}
