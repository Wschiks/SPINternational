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

class GameSettingsTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith([0, 0, 0])]
    #[TestWith([10, 0, 50])]
    #[TestWith([20, 3, 100])]
    public function test_the_general_assist_setting_overrides_the_advanced_settings(int $general, int $correctAnswers, int $chance): void
    {
        config(['spin.assist.general' => $general, 'spin.assist.advanced' => ['base' => 1, 'per_correct_answer' => 1, 'max' => 2]]);

        $this->assertSame($chance, app(ReelService::class)->assistChance($correctAnswers));
    }

    #[TestWith([0, 25])]
    #[TestWith([1, 35])]
    #[TestWith([2, 45])]
    #[TestWith([5, 50])]
    public function test_the_advanced_assist_grows_with_correct_answers_up_to_the_max(int $correctAnswers, int $chance): void
    {
        config(['spin.assist.general' => null, 'spin.assist.advanced' => ['base' => 5, 'per_correct_answer' => 2, 'max' => 10]]);

        $this->assertSame($chance, app(ReelService::class)->assistChance($correctAnswers));
    }

    public function test_a_full_assist_completes_the_held_pair(): void
    {
        config(['spin.assist.general' => 20]);
        $session = $this->startGameSession();
        $session->update(['current_reel_result' => [7, 7, 3], 'held_reels' => [1, 2], 'round_spins' => 1]);

        $this->postJson("/game/{$session->id}/spin")->assertOk()
            ->assertJsonPath('reels', [7, 7, 7])
            ->assertJsonPath('match_type', 'triple');
    }

    public function test_correct_answers_count_for_the_round_and_reset_with_it(): void
    {
        $session = $this->startGameSession();
        $question = QuestionFactory::new()->create();
        $session->update(['current_reel_result' => [7, 2, 3], 'round_spins' => 1]);
        $this->postJson("/game/{$session->id}/hold", ['reel' => 1])->assertOk();
        $this->postJson("/game/{$session->id}/answer", ['question_id' => $question->id, 'answer' => $question->correct_answer])->assertOk();
        $this->assertSame(1, $session->refresh()->round_correct_answers);

        $session->update(['led_krans_pending' => false, 'round_spins' => 2, 'held_reels' => []]);
        $this->postJson("/game/{$session->id}/spin")->assertOk()->assertJsonPath('round_spins', 1);
        $this->assertSame(0, $session->refresh()->round_correct_answers);
    }

    public function test_the_round_ends_after_the_free_spins(): void
    {
        config(['spin.free_spins_after_pair' => 1, 'spin.spins_per_round' => 2]);
        $session = $this->startGameSession();
        $this->partialMock(ReelService::class)
            ->shouldAllowMockingProtectedMethods()
            ->shouldReceive('randomCategory')->times(7)->andReturn(7, 7, 3, 4, 5, 6, 8);

        $this->postJson("/game/{$session->id}/spin")->assertOk()->assertJsonPath('bonus_spins_remaining', 1);
        $session->update(['held_reels' => [1, 2]]);
        $this->postJson("/game/{$session->id}/spin")->assertOk()
            ->assertJsonPath('reels', [7, 7, 4])
            ->assertJsonPath('bonus_spins_remaining', 0);

        $this->postJson("/game/{$session->id}/spin")->assertOk()
            ->assertJsonPath('held_reels', [])
            ->assertJsonPath('round_spins', 1)
            ->assertJsonPath('bonus_spins_remaining', 0);
    }

    public function test_points_and_penalties_come_from_the_settings_file(): void
    {
        config(['spin.starting_points' => 500, 'spin.spin_cost' => 25, 'spin.reject_penalty' => 7]);
        $session = $this->startGameSession();
        QuestionFactory::new()->create();

        $this->postJson("/game/{$session->id}/spin")->assertOk()->assertJsonPath('current_score', 475);
        $session->update(['current_reel_result' => [7, 2, 3]]);
        $this->postJson("/game/{$session->id}/hold", ['reel' => 1])->assertOk();
        $this->postJson("/game/{$session->id}/reject")->assertOk()->assertJsonPath('penalty', -7);
        $this->assertSame(468, $session->refresh()->current_score);
    }

    private function startGameSession(): GameSession
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        return app(GameEngine::class)->start($user, 1);
    }
}
