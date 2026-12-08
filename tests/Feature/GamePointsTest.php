<?php

namespace Tests\Feature;

use App\Models\GameSession;
use App\Models\ThemeQuestion;
use App\Models\User;
use App\Services\Game\GameEngine;
use App\Services\Game\ReelService;
use Database\Factories\QuestionFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class GamePointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_game_starts_with_100_points_and_exposes_spin_cost(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/game/start', ['level' => 1]);

        $response->assertOk()
            ->assertJsonPath('current_score', 100)
            ->assertJsonPath('spin_cost', 10)
            ->assertJsonCount(1, 'score_history')
            ->assertJsonPath('score_history.0.event_type', 'starting_points')
            ->assertJsonPath('score_history.0.points_delta', 100)
            ->assertJsonPath('score_history.0.cumulative_score', 100);
        $this->assertDatabaseHas('game_sessions', ['id' => $response->json('session_id'), 'current_score' => 100]);
        $this->assertDatabaseHas('score_events', [
            'session_id' => $response->json('session_id'),
            'event_type' => 'starting_points',
            'points_delta' => 100,
            'cumulative_score' => 100,
        ]);
    }

    #[TestWith([100, 90])]
    #[TestWith([10, 0])]
    public function test_spin_deducts_ten_points_and_records_the_cost(int $balance, int $remaining): void
    {
        $session = $this->startGameSession();
        $session->update(['current_score' => $balance]);

        $response = $this->postJson("/game/{$session->id}/spin");

        $response->assertOk()
            ->assertJsonPath('current_score', $remaining)
            ->assertJsonCount(3, 'reels')
            ->assertJsonPath('score_history.0.event_type', 'spin_cost')
            ->assertJsonPath('score_history.0.points_delta', -10)
            ->assertJsonPath('score_history.0.cumulative_score', $remaining);
        $this->assertDatabaseHas('game_sessions', ['id' => $session->id, 'current_score' => $remaining]);
        $this->assertDatabaseHas('score_events', [
            'session_id' => $session->id,
            'event_type' => 'spin_cost',
            'points_delta' => -10,
            'cumulative_score' => $remaining,
        ]);
    }

    #[TestWith([0])]
    #[TestWith([9])]
    public function test_insufficient_points_returns_422_without_changing_reels_or_score(int $balance): void
    {
        $session = $this->startGameSession();
        $session->update(['current_score' => $balance, 'current_reel_result' => [1, 2, 3]]);

        $this->postJson("/game/{$session->id}/spin")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Niet genoeg punten. Een spin kost 10 punten.');

        $this->assertSame($balance, $session->fresh()->current_score);
        $this->assertSame([1, 2, 3], $session->fresh()->current_reel_result);
        $this->assertDatabaseMissing('score_events', ['event_type' => 'spin_cost']);
    }

    #[TestWith(['current_question_id', 1])]
    #[TestWith(['current_theme_question_id', 1])]
    #[TestWith(['led_krans_pending', true])]
    #[TestWith(['is_won', true])]
    public function test_blocked_spin_returns_422_without_charging(string $attribute, mixed $value): void
    {
        $session = $this->startGameSession();
        $session->update([$attribute => $value]);

        $this->postJson("/game/{$session->id}/spin")->assertUnprocessable();

        $this->assertDatabaseHas('game_sessions', ['id' => $session->id, 'current_score' => 100]);
        $this->assertDatabaseMissing('score_events', ['event_type' => 'spin_cost']);
    }

    #[TestWith([[7, 2, 3], 10, [1]])]
    #[TestWith([[7, 3, 7], 40, [1, 3]])]
    #[TestWith([[7, 7, 7], 50, [1, 2, 3]])]
    public function test_each_hold_opens_its_category_question_and_holds_every_reel_with_that_symbol(array $reels, int $points, array $held): void
    {
        $session = $this->startGameSession();
        $question = QuestionFactory::new()->create();
        $session->update(['current_reel_result' => $reels]);

        $this->postJson("/game/{$session->id}/hold", ['reel' => 1])->assertOk()
            ->assertJsonPath('question.id', $question->id)
            ->assertJsonPath('points', $points)
            ->assertJsonPath('state.held_reels', $held)
            ->assertJsonPath('state.active_question.question.id', $question->id);
        $this->assertDatabaseHas('game_sessions', ['id' => $session->id, 'current_question_id' => $question->id]);
    }

    public function test_a_held_reel_stays_for_the_round_and_the_spin_after_it_resets(): void
    {
        $session = $this->startGameSession();
        $this->partialMock(ReelService::class)
            ->shouldAllowMockingProtectedMethods()
            ->shouldReceive('randomCategory')->times(8)->andReturn(1, 2, 3, 4, 5, 6, 8, 9);

        $this->postJson("/game/{$session->id}/spin")->assertOk()->assertJsonPath('reels', [1, 2, 3]);
        $session->update(['held_reels' => [1]]);

        $this->postJson("/game/{$session->id}/spin")->assertOk()
            ->assertJsonPath('reels', [1, 4, 5])
            ->assertJsonPath('held_reels', [1]);

        $this->postJson("/game/{$session->id}/spin")->assertOk()
            ->assertJsonPath('reels', [6, 8, 9])
            ->assertJsonPath('held_reels', [])
            ->assertJsonPath('round_spins', 1);
    }

    public function test_spin_with_all_reels_held_releases_them(): void
    {
        $session = $this->startGameSession();
        $session->update(['held_reels' => [1, 2, 3], 'current_reel_result' => [7, 7, 7]]);

        $this->postJson("/game/{$session->id}/spin")->assertOk()->assertJsonPath('held_reels', []);

        $this->assertDatabaseHas('game_sessions', ['id' => $session->id, 'current_score' => 90]);
    }

    public function test_failed_spin_rolls_back_the_cost(): void
    {
        $session = $this->startGameSession();
        $this->mock(ReelService::class)->shouldReceive('spin')->once()->andThrow(new RuntimeException('Spin failed.'));

        $this->postJson("/game/{$session->id}/spin")->assertUnprocessable();

        $this->assertDatabaseHas('game_sessions', ['id' => $session->id, 'current_score' => 100]);
        $this->assertDatabaseMissing('score_events', ['event_type' => 'spin_cost']);
    }

    #[TestWith([1])]
    #[TestWith([2])]
    #[TestWith([3])]
    public function test_correct_answer_adds_the_shown_reward_once_even_with_zero_balance(int $level): void
    {
        $reward = 50;
        $session = $this->startGameSession($level);
        $question = QuestionFactory::new()->create(['difficulty' => $level]);
        $session->update(['current_score' => 0, 'current_reel_result' => [7, 7, 7], 'held_reels' => [1, 2]]);
        $this->postJson("/game/{$session->id}/hold", ['reel' => 3])->assertOk()->assertJsonPath('points', $reward);

        $this->postJson("/game/{$session->id}/answer", ['question_id' => $question->id, 'answer' => 'a'])
            ->assertOk()->assertJsonPath('correct', true)->assertJsonPath('points_awarded', $reward)
            ->assertJsonPath('state.current_score', $reward);

        $this->assertDatabaseHas('score_events', [
            'session_id' => $session->id,
            'event_type' => 'question_correct',
            'points_delta' => $reward,
            'cumulative_score' => $reward,
            'question_id' => $question->id,
        ]);

        $this->postJson("/game/{$session->id}/answer", ['question_id' => $question->id, 'answer' => 'a'])
            ->assertUnprocessable();
        $this->assertDatabaseHas('game_sessions', ['id' => $session->id, 'current_score' => $reward]);
        $this->assertSame(1, $session->scoreEvents()->where('event_type', 'question_correct')->count());
    }

    public function test_wrong_answer_does_not_award_points_and_releases_the_reel(): void
    {
        $session = $this->startGameSession();
        $question = QuestionFactory::new()->create();
        $session->update(['current_reel_result' => [7, 7, 7], 'held_reels' => [1, 2]]);
        $this->postJson("/game/{$session->id}/hold", ['reel' => 3])->assertOk();

        $this->postJson("/game/{$session->id}/answer", ['question_id' => $question->id, 'answer' => 'b'])
            ->assertOk()->assertJsonPath('correct', false)->assertJsonPath('points_awarded', 0)
            ->assertJsonPath('state.current_score', 100)
            ->assertJsonPath('state.held_reels', [1, 2]);

        $this->assertDatabaseHas('game_sessions', ['id' => $session->id, 'current_score' => 100]);
        $this->assertDatabaseMissing('score_events', ['event_type' => 'question_correct']);
    }

    public function test_a_wrong_answer_releases_the_whole_pair_and_reject_frees_it_again(): void
    {
        $session = $this->startGameSession();
        $question = QuestionFactory::new()->create();
        $session->update(['current_reel_result' => [7, 3, 7]]);

        $this->postJson("/game/{$session->id}/hold", ['reel' => 3])->assertOk()->assertJsonPath('state.held_reels', [1, 3]);
        $this->postJson("/game/{$session->id}/reject")->assertOk()
            ->assertJsonPath('state.held_reels', [])
            ->assertJsonPath('state.used_reels', []);

        $this->postJson("/game/{$session->id}/hold", ['reel' => 1])->assertOk();
        $this->postJson("/game/{$session->id}/answer", ['question_id' => $question->id, 'answer' => 'b'])->assertOk()
            ->assertJsonPath('state.held_reels', [])
            ->assertJsonPath('state.used_reels', [1, 3]);
    }

    #[TestWith([[7, 2, 3], false])]
    #[TestWith([[7, 7, 3], false])]
    #[TestWith([[7, 7, 7], true])]
    public function test_a_badgeboard_icon_only_lights_up_for_three_of_a_kind(array $reels, bool $lightsUp): void
    {
        $session = $this->startGameSession();
        $question = QuestionFactory::new()->create();
        $session->update(['current_reel_result' => $reels]);
        $this->postJson("/game/{$session->id}/hold", ['reel' => 1])->assertOk();

        $this->postJson("/game/{$session->id}/answer", ['question_id' => $question->id, 'answer' => $question->correct_answer])->assertOk()
            ->assertJsonPath('correct', true)
            ->assertJsonPath('badgeboard_update.category_id', $lightsUp ? 7 : null)
            ->assertJsonPath('state.badgeboard.icon_states.4.4', $lightsUp ? 1 : 0); // Nederland: category 7, row 4, col 4
    }

    public function test_active_question_can_be_restored_from_game_state(): void
    {
        $session = $this->startGameSession();
        $question = QuestionFactory::new()->create();
        $session->update(['current_reel_result' => [7, 7, 7], 'held_reels' => [1, 2]]);
        $this->postJson("/game/{$session->id}/hold", ['reel' => 3])->assertOk();

        $response = $this->getJson("/game/{$session->id}/state");

        $response->assertOk()
            ->assertJsonPath('current_reel_index', 3)
            ->assertJsonPath('active_question.kind', 'regular')
            ->assertJsonPath('active_question.question.id', $question->id)
            ->assertJsonPath('active_question.points', 50)
            ->assertJsonPath('active_question.slot', null);
    }

    public function test_skip_replaces_the_active_question_and_records_the_penalty(): void
    {
        $session = $this->startGameSession();
        QuestionFactory::new()->count(2)->create();
        $session->update(['current_reel_result' => [7, 7, 7], 'held_reels' => [1, 2]]);
        $questionId = $this->postJson("/game/{$session->id}/hold", ['reel' => 3])->assertOk()->json('question.id');

        $response = $this->postJson("/game/{$session->id}/skip");

        $response->assertOk()
            ->assertJsonPath('penalty', -20)
            ->assertJsonPath('state.current_score', 80)
            ->assertJsonPath('state.active_question.kind', 'regular');
        $this->assertNotSame($questionId, $response->json('question.id'));
        $this->assertDatabaseHas('score_events', [
            'session_id' => $session->id,
            'event_type' => 'penalty_skip',
            'points_delta' => -20,
            'cumulative_score' => 80,
            'question_id' => $questionId,
        ]);
    }

    public function test_reject_closes_the_active_question_and_records_the_penalty(): void
    {
        $session = $this->startGameSession();
        QuestionFactory::new()->create();
        $session->update(['current_reel_result' => [7, 7, 7], 'held_reels' => [1, 2]]);
        $questionId = $this->postJson("/game/{$session->id}/hold", ['reel' => 3])->assertOk()->json('question.id');

        $response = $this->postJson("/game/{$session->id}/reject");

        $response->assertOk()
            ->assertJsonPath('penalty', -10)
            ->assertJsonPath('state.held_reels', [1, 2])
            ->assertJsonPath('state.current_score', 90)
            ->assertJsonPath('state.active_question', null);
        $this->assertDatabaseHas('game_sessions', [
            'id' => $session->id,
            'current_score' => 90,
            'current_question_id' => null,
            'current_reel_index' => null,
        ]);
        $this->assertDatabaseHas('score_events', [
            'session_id' => $session->id,
            'event_type' => 'penalty_reject',
            'points_delta' => -10,
            'cumulative_score' => 90,
            'question_id' => $questionId,
        ]);
    }

    public function test_another_player_cannot_spend_session_points(): void
    {
        $session = $this->startGameSession();

        $this->actingAs(User::factory()->create())->postJson("/game/{$session->id}/spin")->assertForbidden();

        $this->assertDatabaseHas('game_sessions', ['id' => $session->id, 'current_score' => 100]);
        $this->assertDatabaseMissing('score_events', ['event_type' => 'spin_cost']);
    }

    public function test_game_page_shows_the_point_rules(): void
    {
        $this->actingAs(User::factory()->create())->get('/game')
            ->assertOk()
            ->assertSee('Jouw punten')
            ->assertSee('game-stage')
            ->assertDontSee('START SPEL')
            ->assertSee('Spelregels')
            ->assertSee('Tutorial')
            ->assertSee('Scorehistorie')
            ->assertSee('Instellingen')
            ->assertSee('VOORTGANG OPSLAAN')
            ->assertSee('REJECT')
            ->assertSee('SKIP');
    }

    #[TestWith([true, 1])]
    #[TestWith([false, 0])]
    public function test_completing_a_row_spins_a_theme_question_and_resets_the_row(bool $answerRight, int $checks): void
    {
        $session = $this->startGameSession();
        $themeQuestion = ThemeQuestion::create([
            'theme_id' => 1, 'theme_name' => 'Duurzaamheid', 'question_number' => 1, 'question_type' => 'mc_1goed',
            'question_text' => 'Groen?', 'difficulty' => 1, 'points_base' => 10,
            'answer_options' => [['key' => 'a', 'text' => 'Ja'], ['key' => 'b', 'text' => 'Nee']],
            'correct_answer' => 'a', 'feedback_correct' => 'Goed', 'feedback_wrong' => 'Fout',
        ]);
        $session->update([
            'theme_ict_checks' => 3, 'theme_inclusie_checks' => 3, 'theme_wereldburger_checks' => 3,
            'current_reel_result' => [7, 7, 7],
            'held_reels' => [1, 2],
        ]);
        $grid = $session->badgeboardState->icon_states;
        $grid[4] = [1 => 1, 2 => 1, 3 => null, 4 => 0, 5 => 1]; // only Nederland (category 7, row 4, col 4) missing
        $session->badgeboardState->update(['icon_states' => $grid]);
        $question = QuestionFactory::new()->create();
        $this->postJson("/game/{$session->id}/hold", ['reel' => 3])->assertOk();

        $this->postJson("/game/{$session->id}/answer", ['question_id' => $question->id, 'answer' => 'a'])
            ->assertOk()
            ->assertJsonPath('horizontal_bonus.row', 4)
            ->assertJsonPath('horizontal_bonus.theme_id', 1)
            ->assertJsonPath('horizontal_bonus.slot', 1)
            ->assertJsonPath('horizontal_bonus.question.id', $themeQuestion->id)
            ->assertJsonPath('state.active_question.kind', 'theme')
            ->assertJsonPath('state.active_question.question.id', $themeQuestion->id)
            ->assertJsonPath('state.active_question.points', 50)
            ->assertJsonPath('state.active_question.slot', 1)
            ->assertJsonPath('state.badgeboard.icon_states.4', [1 => 1, 2 => 1, 3 => null, 4 => 1, 5 => 1]);

        $this->postJson("/game/{$session->id}/theme-answer", ['question_id' => $themeQuestion->id, 'answer' => $answerRight ? 'a' : 'b'])
            ->assertOk()
            ->assertJsonPath('correct', $answerRight)
            ->assertJsonPath('state.themes.1.checks', $checks)
            ->assertJsonPath('state.themes.1.active', $answerRight)
            ->assertJsonPath('state.badgeboard.icon_states.4', [1 => 0, 2 => 0, 3 => null, 4 => 0, 5 => 0])
            ->assertJsonPath('state.badgeboard.horizontals.4', false);
    }

    #[TestWith(['hold'])]
    #[TestWith(['unhold'])]
    public function test_reel_actions_cannot_interrupt_a_pending_bonus(string $action): void
    {
        $session = $this->startGameSession();
        $session->update(['current_reel_result' => [7, 2, 3], 'held_reels' => [2], 'led_krans_pending' => true]);

        $this->postJson("/game/{$session->id}/{$action}", ['reel' => $action === 'hold' ? 1 : 2])->assertUnprocessable();

        $this->assertSame([2], $session->fresh()->held_reels);
        $this->assertNull($session->fresh()->current_question_id);
    }

    public function test_winning_game_can_claim_its_last_bonus_once_and_updates_leaderboard(): void
    {
        $session = $this->startGameSession();
        $session->update([
            'theme_duurzaamheid_active' => true, 'theme_ict_active' => true,
            'theme_inclusie_active' => true, 'theme_wereldburger_active' => true,
            'theme_duurzaamheid_checks' => 3, 'theme_ict_checks' => 3,
            'theme_inclusie_checks' => 3, 'theme_wereldburger_checks' => 3,
            'led_krans_pending' => true,
        ]);
        app(GameEngine::class)->checkWin($session);

        $response = $this->postJson("/game/{$session->id}/led-krans/stop", ['index' => 0])->assertOk();
        $score = 100 + $response->json('points');
        $this->assertDatabaseHas('game_sessions', ['id' => $session->id, 'final_score' => $score, 'led_krans_pending' => false]);
        $this->assertDatabaseHas('leaderboard', ['session_id' => $session->id, 'final_score' => $score]);
        $this->postJson("/game/{$session->id}/led-krans/stop", ['index' => 0])->assertUnprocessable();
        $this->assertSame($score, $session->fresh()->current_score);
    }

    private function startGameSession(int $level = 1): GameSession
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        return app(GameEngine::class)->start($user, $level);
    }
}
