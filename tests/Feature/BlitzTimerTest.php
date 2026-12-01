<?php

namespace Tests\Feature;

use App\Models\GameSession;
use App\Models\ThemeQuestion;
use App\Models\User;
use App\Services\Game\GameEngine;
use Database\Factories\QuestionFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class BlitzTimerTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_timer_starts_only_after_ready_and_remains_unchanged_when_resuming(bool $theme): void
    {
        $this->travelTo(now()->setDateTime(2026, 11, 26, 12, 0, 0)->setMicrosecond(125000));
        [$session, $questionId] = $this->activeBlitzQuestion($theme);
        $kind = $theme ? 'theme' : 'regular';
        $this->getJson("/game/{$session->id}/state")
            ->assertJsonPath('active_question.timer.deadline_at', null)
            ->assertJsonPath('active_question.timer.remaining_ms', 10000);

        $started = $this->postJson("/game/{$session->id}/question-ready", ['question_id' => $questionId, 'kind' => $kind]);

        $started->assertOk()->assertJsonPath('time_limit_seconds', 10)->assertJsonPath('remaining_ms', 10000);
        $deadline = $started->json('deadline_at');
        $this->assertSame('2026-11-26T12:00:10.125000Z', $deadline);
        $this->assertSame(1795694410125, $session->fresh()->blitz_deadline_ms);
        $this->travel(4)->seconds();
        $this->getJson("/game/{$session->id}/state")
            ->assertJsonPath('active_question.timer.deadline_at', $deadline)
            ->assertJsonPath('active_question.timer.remaining_ms', 6000);
        $this->postJson("/game/{$session->id}/question-ready", ['question_id' => $questionId, 'kind' => $kind])
            ->assertOk()->assertJsonPath('deadline_at', $deadline)->assertJsonPath('remaining_ms', 6000);
    }

    #[TestWith([false, 9, true, 50])]
    #[TestWith([false, 10, false, 0])]
    #[TestWith([true, 9, true, 50])]
    #[TestWith([true, 10, false, 0])]
    public function test_only_correct_answers_received_before_the_deadline_earn_points(bool $theme, int $elapsed, bool $correct, int $reward): void
    {
        $this->freezeTime();
        [$session, $questionId] = $this->activeBlitzQuestion($theme);
        $this->postJson("/game/{$session->id}/question-ready", ['question_id' => $questionId, 'kind' => $theme ? 'theme' : 'regular'])->assertOk();
        $this->travel($elapsed)->seconds();
        $path = $theme ? 'theme-answer' : 'answer';

        $response = $this->postJson("/game/{$session->id}/{$path}", ['question_id' => $questionId, 'answer' => 'a']);

        $response->assertOk()
            ->assertJsonPath('correct', $correct)
            ->assertJsonPath('timed_out', ! $correct)
            ->assertJsonPath('points_awarded', $reward)
            ->assertJsonPath('state.current_score', 100 + $reward)
            ->assertJsonPath('state.active_question', null);
        $this->assertNull($session->fresh()->blitz_deadline_ms);
        $this->assertSame($correct ? 1 : 0, $session->scoreEvents()->where('event_type', $theme ? 'theme_correct' : 'question_correct')->count());
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_timeout_accepts_a_null_answer_once_and_closes_the_question(bool $theme): void
    {
        $this->freezeTime();
        [$session, $questionId] = $this->activeBlitzQuestion($theme);
        $kind = $theme ? 'theme' : 'regular';
        $path = $theme ? 'theme-answer' : 'answer';
        $this->postJson("/game/{$session->id}/question-ready", ['question_id' => $questionId, 'kind' => $kind]);
        $this->travel(15)->seconds();
        $this->postJson("/game/{$session->id}/question-ready", ['question_id' => $questionId, 'kind' => $kind])
            ->assertOk()->assertJsonPath('remaining_ms', 0);

        $response = $this->postJson("/game/{$session->id}/{$path}", ['question_id' => $questionId, 'answer' => null]);

        $response->assertOk()->assertJsonPath('timed_out', true)->assertJsonPath('correct', false)
            ->assertJsonPath('points_awarded', 0)->assertJsonPath('state.active_question', null);
        $this->assertStringStartsWith('Tijd voorbij!', $response->json('feedback'));
        $this->assertSame(100, $session->fresh()->current_score);
        $this->postJson("/game/{$session->id}/{$path}", ['question_id' => $questionId, 'answer' => null])->assertUnprocessable();
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_answering_before_the_timer_started_returns_422_without_consuming_the_question(bool $theme): void
    {
        [$session, $questionId] = $this->activeBlitzQuestion($theme);
        $path = $theme ? 'theme-answer' : 'answer';

        $this->postJson("/game/{$session->id}/{$path}", ['question_id' => $questionId, 'answer' => 'a'])
            ->assertUnprocessable()->assertJsonPath('message', 'Start eerst de blitz-timer nadat de afbeelding geladen is.');

        $this->assertSame(100, $session->fresh()->current_score);
        $this->assertSame($questionId, $theme ? $session->current_theme_question_id : $session->current_question_id);
        $this->assertNull($session->blitz_deadline_ms);
    }

    public function test_guest_cannot_start_a_timer(): void
    {
        [$session, $questionId] = $this->activeBlitzQuestion();
        auth()->logout();

        $this->postJson("/game/{$session->id}/question-ready", ['question_id' => $questionId, 'kind' => 'regular'])->assertUnauthorized();

        $this->assertNull($session->fresh()->blitz_deadline_ms);
    }

    public function test_another_player_cannot_start_a_timer(): void
    {
        [$session, $questionId] = $this->activeBlitzQuestion();

        $this->actingAs(User::factory()->create())->postJson("/game/{$session->id}/question-ready", ['question_id' => $questionId, 'kind' => 'regular'])->assertForbidden();

        $this->assertNull($session->fresh()->blitz_deadline_ms);
    }

    #[TestWith([[], ['question_id', 'kind']])]
    #[TestWith([['question_id' => 'invalid', 'kind' => 'regular'], ['question_id']])]
    #[TestWith([['question_id' => 1, 'kind' => 'invalid'], ['kind']])]
    public function test_invalid_ready_payload_returns_422(array $payload, array $fields): void
    {
        [$session] = $this->activeBlitzQuestion();

        $this->postJson("/game/{$session->id}/question-ready", $payload)->assertUnprocessable()->assertJsonValidationErrors($fields);

        $this->assertNull($session->fresh()->blitz_deadline_ms);
    }

    public function test_a_stale_or_different_kind_of_question_cannot_start_the_timer(): void
    {
        [$session, $questionId] = $this->activeBlitzQuestion();

        $this->postJson("/game/{$session->id}/question-ready", ['question_id' => $questionId + 1, 'kind' => 'regular'])->assertUnprocessable();
        $this->postJson("/game/{$session->id}/question-ready", ['question_id' => $questionId, 'kind' => 'theme'])->assertUnprocessable();

        $this->assertNull($session->fresh()->blitz_deadline_ms);
    }

    public function test_non_blitz_questions_have_no_timer_and_can_still_be_answered(): void
    {
        [$session, $questionId] = $this->activeBlitzQuestion(false, 'mc_1goed');

        $this->postJson("/game/{$session->id}/question-ready", ['question_id' => $questionId, 'kind' => 'regular'])
            ->assertUnprocessable()->assertJsonPath('message', 'Deze vraag heeft geen blitz-timer.');

        $this->getJson("/game/{$session->id}/state")->assertJsonPath('active_question.timer', null);
        $this->postJson("/game/{$session->id}/answer", ['question_id' => $questionId, 'answer' => 'a'])
            ->assertOk()->assertJsonPath('correct', true)->assertJsonPath('timed_out', false)->assertJsonPath('points_awarded', 50);
    }

    public function test_skipping_resets_the_timer_and_the_replacement_waits_for_ready(): void
    {
        [$session, $questionId] = $this->activeBlitzQuestion();
        $replacement = QuestionFactory::new()->create(['question_type' => 'blitz']);
        $this->postJson("/game/{$session->id}/question-ready", ['question_id' => $questionId, 'kind' => 'regular']);

        $this->postJson("/game/{$session->id}/skip")
            ->assertOk()->assertJsonPath('question.id', $replacement->id)->assertJsonPath('timer.deadline_at', null)
            ->assertJsonPath('timer.remaining_ms', 10000)->assertJsonPath('state.current_score', 80);

        $this->assertNull($session->fresh()->blitz_deadline_ms);
    }

    public function test_rejecting_resets_the_timer_and_a_new_hold_does_not_start_it(): void
    {
        [$session, $questionId] = $this->activeBlitzQuestion();
        $this->postJson("/game/{$session->id}/question-ready", ['question_id' => $questionId, 'kind' => 'regular']);

        $this->postJson("/game/{$session->id}/reject")->assertOk()->assertJsonPath('state.active_question', null);

        $this->assertNull($session->fresh()->blitz_deadline_ms);
        $this->postJson("/game/{$session->id}/unhold", ['reel' => 1])->assertOk();
        $this->postJson("/game/{$session->id}/hold", ['reel' => 1])
            ->assertOk()->assertJsonPath('timer.deadline_at', null)->assertJsonPath('timer.remaining_ms', 10000);
    }

    public function test_holding_an_incomplete_match_opens_a_question_without_starting_its_timer(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $session = app(GameEngine::class)->start($user, 1);
        $session->update(['current_reel_result' => [7, 2, 3], 'round_spins' => 1]);
        $question = QuestionFactory::new()->create(['question_type' => 'blitz']);

        $this->postJson("/game/{$session->id}/hold", ['reel' => 1])
            ->assertOk()->assertJsonPath('question.id', $question->id)->assertJsonPath('timer.deadline_at', null)
            ->assertJsonPath('timer.remaining_ms', 10000)
            ->assertJsonPath('state.active_question.question.id', $question->id)->assertJsonPath('state.held_reels', [1]);

        $this->assertNull($session->fresh()->blitz_deadline_ms);
    }

    public function test_holding_a_reel_cannot_replace_an_active_theme_timer(): void
    {
        [$session, $questionId] = $this->activeBlitzQuestion(true);
        $started = $this->postJson("/game/{$session->id}/question-ready", ['question_id' => $questionId, 'kind' => 'theme'])->json('deadline_at');

        $this->postJson("/game/{$session->id}/hold", ['reel' => 1])->assertUnprocessable();

        $this->getJson("/game/{$session->id}/state")->assertJsonPath('active_question.timer.deadline_at', $started);
    }

    /** @return array{GameSession, int} */
    private function activeBlitzQuestion(bool $theme = false, string $type = 'blitz'): array
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $session = app(GameEngine::class)->start($user, 1);
        $session->update(['current_reel_result' => [7, 7, 7], 'round_spins' => 1, 'held_reels' => [1, 2, 3]]);

        if ($theme) {
            $question = ThemeQuestion::create([
                'theme_id' => 1, 'theme_name' => 'Duurzaamheid', 'question_number' => 1,
                'question_type' => $type, 'question_text' => 'Wat zie je?', 'difficulty' => 1, 'points_base' => 10,
                'answer_options' => [['key' => 'a', 'text' => 'Boom'], ['key' => 'b', 'text' => 'Auto']],
                'correct_answer' => 'a', 'feedback_correct' => 'Goed.', 'feedback_wrong' => 'Het is een boom.',
            ]);
            $session->update(['current_theme_id' => 1, 'current_theme_question_id' => $question->id]);
        } else {
            $question = QuestionFactory::new()->create(['question_type' => $type]);
            $session->update(['current_category_id' => 7, 'current_question_id' => $question->id, 'current_points' => 50, 'current_reel_index' => 1]);
        }

        return [$session, $question->id];
    }
}
