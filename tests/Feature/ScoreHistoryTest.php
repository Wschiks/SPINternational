<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScoreHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_history_lists_the_players_score_changes_over_all_their_games_newest_first(): void
    {
        $player = User::factory()->create();
        $this->actingAs($player);
        $this->postJson('/game/start', ['level' => 1])->assertOk();
        $secondGame = $this->postJson('/game/start', ['level' => 1])->assertOk()->json('session_id');
        $this->postJson("/game/{$secondGame}/spin")->assertOk();

        $this->actingAs(User::factory()->create())->postJson('/game/start', ['level' => 1])->assertOk();

        $response = $this->actingAs($player)->getJson('/game/history');

        $response->assertOk()
            ->assertJsonCount(3, 'events')
            ->assertJsonPath('events.0.event_type', 'spin_cost')
            ->assertJsonPath('events.0.points_delta', -10)
            ->assertJsonPath('events.2.event_type', 'starting_points');
    }

    public function test_guests_cannot_see_a_score_history(): void
    {
        $this->getJson('/game/history')->assertUnauthorized();
    }
}
