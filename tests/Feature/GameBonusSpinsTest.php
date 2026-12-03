<?php

namespace Tests\Feature;

use App\Models\GameSession;
use App\Models\User;
use App\Services\Game\GameEngine;
use App\Services\Game\ReelService;
use Database\Factories\QuestionFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class GameBonusSpinsTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith([[7, 7, 3], [1, 2]])]
    #[TestWith([[7, 3, 7], [1, 3]])]
    #[TestWith([[3, 7, 7], [2, 3]])]
    public function test_double_grants_three_bonus_spins_and_reserves_the_matching_pair(array $reels, array $held): void
    {
        $session = $this->startGameSession();
        $this->mockCategories($reels);

        $this->postJson("/game/{$session->id}/spin")->assertOk()
            ->assertJsonPath('reels', $reels)
            ->assertJsonPath('bonus_spins_remaining', 3)
            ->assertJsonPath('bonus_held_reels', $held)
            ->assertJsonPath('held_reels', [])
            ->assertJsonPath('current_score', 90);

        $this->assertDatabaseHas('game_sessions', ['id' => $session->id, 'bonus_spins_remaining' => 3]);
    }

    #[TestWith([[1, 2, 3]])]
    #[TestWith([[7, 7, 7]])]
    public function test_non_double_does_not_grant_bonus_spins(array $reels): void
    {
        $session = $this->startGameSession();
        $this->mockCategories($reels);

        $this->postJson("/game/{$session->id}/spin")->assertOk()
            ->assertJsonPath('bonus_spins_remaining', 0)
            ->assertJsonPath('bonus_held_reels', []);
    }

    #[TestWith([0])]
    #[TestWith([1])]
    public function test_three_bonus_attempts_keep_the_pair_without_refilling_or_charging(int $previousSpins): void
    {
        $session = $this->startGameSession();
        $session->update(['round_spins' => $previousSpins]);
        $this->mockCategories([7, 7, 3, 4, 5, 6, 1, 2, 3]);
        $this->postJson("/game/{$session->id}/spin")->assertOk();

        foreach ([4, 5, 6] as $attempt => $category) {
            $this->postJson("/game/{$session->id}/spin")->assertOk()
                ->assertJsonPath('reels', [7, 7, $category])
                ->assertJsonPath('bonus_spins_remaining', 2 - $attempt)
                ->assertJsonPath('current_score', 90);
        }

        $this->assertDatabaseHas('game_sessions', ['id' => $session->id, 'bonus_spins_remaining' => 0]);
        $this->assertDatabaseCount('score_events', 2);
        $this->postJson("/game/{$session->id}/spin")->assertOk()
            ->assertJsonPath('reels', [1, 2, 3])
            ->assertJsonPath('held_reels', [])
            ->assertJsonPath('bonus_held_reels', [])
            ->assertJsonPath('round_spins', 1)
            ->assertJsonPath('current_score', 80);
    }

    #[TestWith([[7, 7, 3], [1, 2], [7, 7, 4]])]
    #[TestWith([[7, 3, 7], [1, 3], [7, 4, 7]])]
    #[TestWith([[3, 7, 7], [2, 3], [4, 7, 7]])]
    public function test_bonus_only_spins_the_unmatched_reel_even_if_all_reels_were_held(array $previous, array $held, array $expected): void
    {
        $session = $this->startGameSession();
        $session->update([
            'current_reel_result' => $previous,
            'held_reels' => [1, 2, 3],
            'round_spins' => 2,
            'bonus_spins_remaining' => 3,
        ]);
        $this->mockCategories([4]);

        $this->postJson("/game/{$session->id}/spin")->assertOk()
            ->assertJsonPath('reels', $expected)
            ->assertJsonPath('held_reels', $held)
            ->assertJsonPath('bonus_held_reels', $held)
            ->assertJsonPath('bonus_spins_remaining', 2);
    }

    public function test_a_triple_ends_the_bonus_and_the_next_spin_is_a_paid_new_round(): void
    {
        $session = $this->startGameSession();
        $this->mockCategories([7, 7, 3, 7, 1, 2, 3]);
        $this->postJson("/game/{$session->id}/spin")->assertOk();

        $this->postJson("/game/{$session->id}/spin")->assertOk()
            ->assertJsonPath('reels', [7, 7, 7])
            ->assertJsonPath('match_type', 'triple')
            ->assertJsonPath('bonus_spins_remaining', 0)
            ->assertJsonPath('bonus_held_reels', [])
            ->assertJsonPath('current_score', 90);

        $this->postJson("/game/{$session->id}/spin")->assertOk()
            ->assertJsonPath('reels', [1, 2, 3])
            ->assertJsonPath('round_spins', 1)
            ->assertJsonPath('current_score', 80);
    }

    public function test_bonus_spins_remain_playable_at_zero_points_and_survive_state_reload(): void
    {
        $session = $this->startGameSession();
        $session->update(['current_score' => 10]);
        $this->mockCategories([7, 7, 3, 4]);
        $this->postJson("/game/{$session->id}/spin")->assertOk();

        $this->getJson("/game/{$session->id}/state")->assertOk()
            ->assertJsonPath('bonus_spins_remaining', 3)
            ->assertJsonPath('bonus_held_reels', [1, 2]);
        $this->postJson("/game/{$session->id}/spin")->assertOk()
            ->assertJsonPath('current_score', 0)
            ->assertJsonPath('bonus_spins_remaining', 2);

        $this->assertDatabaseCount('score_events', 2);
    }

    public function test_holding_a_bonus_pair_symbol_still_opens_its_question(): void
    {
        $session = $this->startGameSession();
        $question = QuestionFactory::new()->create();
        $session->update(['current_reel_result' => [7, 7, 3], 'bonus_spins_remaining' => 3]);

        $this->postJson("/game/{$session->id}/hold", ['reel' => 1])->assertOk()
            ->assertJsonPath('question.id', $question->id)
            ->assertJsonPath('points', 40)
            ->assertJsonPath('state.bonus_spins_remaining', 3);

        $this->postJson("/game/{$session->id}/spin")->assertUnprocessable();
        $this->assertDatabaseHas('game_sessions', ['id' => $session->id, 'bonus_spins_remaining' => 3]);
    }

    #[TestWith(['current_theme_question_id', 1])]
    #[TestWith(['led_krans_pending', true])]
    #[TestWith(['is_won', true])]
    public function test_blocked_bonus_spin_returns_422_without_consuming_an_attempt(string $attribute, mixed $value): void
    {
        $session = $this->startGameSession();
        $session->update(['current_reel_result' => [7, 7, 3], 'bonus_spins_remaining' => 3, $attribute => $value]);

        $this->postJson("/game/{$session->id}/spin")->assertUnprocessable();

        $this->assertDatabaseHas('game_sessions', ['id' => $session->id, 'bonus_spins_remaining' => 3, 'current_score' => 100]);
    }

    /** @param list<int> $categories */
    private function mockCategories(array $categories): void
    {
        $this->partialMock(ReelService::class)
            ->shouldAllowMockingProtectedMethods()
            ->shouldReceive('randomCategory')->times(count($categories))->andReturn(...$categories);
    }

    private function startGameSession(): GameSession
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        return app(GameEngine::class)->start($user, 1);
    }
}
