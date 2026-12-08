<?php

namespace App\Services\Game;

use App\Models\GameSession;
use App\Models\Leaderboard;
use App\Models\Question;
use App\Models\ScoreEvent;
use App\Models\ThemeQuestion;
use App\Models\User;
use App\Support\GameCatalog;
use RuntimeException;

/**
 * Orchestrates a game session by delegating to the focused services below.
 * This class is the only thing GameController talks to — each concern
 * (reels, questions, badgeboard, themes, score) lives in its own class,
 * so different people can work on a feature without touching this file.
 *
 * @see ReelService        spin / hold / unhold
 * @see QuestionService    picking + tracking used questions
 * @see BadgeboardService  icon activation, vertical/horizontal bonuses
 * @see ThemeService       row-earned theme questions, win condition
 * @see ScoreService       every point change + its audit trail
 */
class GameEngine
{
    public function __construct(
        private ReelService $reels,
        private QuestionService $questions,
        private BadgeboardService $badgeboard,
        private ThemeService $themes,
        private ScoreService $score,
        private BlitzTimer $blitzTimer,
    ) {}

    public function start(User $user, int $level): GameSession
    {
        $level = max(1, min(3, $level));

        $session = GameSession::create([
            'user_id' => $user->id,
            'level_selected' => $level,
            'used_question_ids' => [],
            'used_theme_question_ids' => [],
            'held_reels' => [],
            'used_reels' => [],
            'current_score' => 0,
        ]);

        $this->badgeboard->createEmpty($session);
        $this->score->award($session, config('spin.starting_points'), 'starting_points', null);

        $user->increment('games_played');

        return $session->fresh(['badgeboardState']);
    }

    public function setLevel(GameSession $session, int $level): GameSession
    {
        $this->assertActive($session);

        if ($session->current_question_id || $session->current_theme_question_id) {
            throw new RuntimeException(__('Cannot change level while a question is active.'));
        }

        $session->update(['level_selected' => max(1, min(3, $level))]);

        return $session;
    }

    public function spin(GameSession $session): GameSession
    {
        $this->assertActive($session);

        if ($session->current_question_id || $session->current_theme_question_id) {
            throw new RuntimeException(__('Cannot spin while a question is active.'));
        }

        if ($session->led_krans_pending) {
            throw new RuntimeException(__('Pak eerst je bonus met STOP.'));
        }

        if ($session->bonus_spins_remaining <= 0) {
            $spinCost = config('spin.spin_cost');
            if ($session->current_score < $spinCost) {
                throw new RuntimeException(__('Niet genoeg punten. Een spin kost :cost punten.', ['cost' => $spinCost]));
            }

            $this->score->award($session, -$spinCost, 'spin_cost', null);
        }

        return $this->reels->spin($session);
    }

    public function unhold(GameSession $session, int $reelNumber): GameSession
    {
        $this->assertActive($session);

        if ($session->current_question_id || $session->current_theme_question_id) {
            throw new RuntimeException(__('Cannot unhold while a question is active.'));
        }

        if ($session->led_krans_pending) {
            throw new RuntimeException(__('Pak eerst je bonus met STOP.'));
        }

        return $this->reels->unhold($session, $reelNumber);
    }

    public function hold(GameSession $session, int $reelNumber): array
    {
        $this->assertActive($session);

        if ($session->led_krans_pending) {
            throw new RuntimeException(__('Pak eerst je bonus met STOP.'));
        }

        if ($session->current_theme_question_id) {
            throw new RuntimeException('Beantwoord eerst de actieve themavraag.');
        }

        $result = $this->reels->hold($session, $reelNumber);
        $session->update(['blitz_deadline_ms' => null]);
        $result['timer'] = ($result['question']['type'] ?? null) === 'blitz' ? $this->blitzTimer->state($session) : null;

        return $result;
    }

    /** @return array{time_limit_seconds: int, deadline_at: string|null, remaining_ms: int} */
    public function questionReady(GameSession $session, int $questionId, string $kind): array
    {
        $this->assertActive($session);

        if ($kind === 'theme') {
            if ($session->current_question_id || ! $session->current_theme_id || $session->current_theme_question_id !== $questionId) {
                throw new RuntimeException('That theme question is no longer active.');
            }

            $question = ThemeQuestion::findOrFail($questionId);
        } else {
            if ($session->current_question_id !== $questionId) {
                throw new RuntimeException('That question is no longer active.');
            }

            $question = Question::findOrFail($questionId);
        }

        if ($question->question_type !== 'blitz') {
            throw new RuntimeException('Deze vraag heeft geen blitz-timer.');
        }

        return $this->blitzTimer->start($session);
    }

    public function answer(GameSession $session, int $questionId, mixed $userAnswer): array
    {
        $this->assertActive($session);

        if ($session->current_question_id !== $questionId) {
            throw new RuntimeException(__('That question is no longer active.'));
        }

        $question = Question::findOrFail($questionId);
        $timedOut = $this->blitzTimer->hasExpired($session, $question->question_type);
        $correct = ! $timedOut && AnswerGrader::isCorrect(
            $question->question_type,
            $question->correct_answer,
            $userAnswer,
            $question->hotspot_coords,
        );

        $this->questions->markUsed($session, $question->id);

        $result = [
            'correct' => $correct,
            'timed_out' => $timedOut,
            'points_awarded' => 0,
            'feedback' => $timedOut ? 'Tijd voorbij! '.$question->feedback_wrong : ($correct ? $question->feedback_correct : $question->feedback_wrong),
            'correct_answer' => $correct ? null : $question->correct_answer,
            'badgeboard_update' => null,
            'vertical_bonus' => null,
            'horizontal_bonus' => null,
            'trigger_led_krans' => false,
        ];

        if ($correct) {
            $points = (int) $session->current_points;
            $this->score->award($session, $points, 'question_correct', $question->id);
            $result['points_awarded'] = $points;

            // A badgeboard icon only lights up for three of a kind.
            $matchCount = array_count_values($session->current_reel_result ?? [])[$question->category_id] ?? 0;
            if ($matchCount >= 3) {
                $result['badgeboard_update'] = $this->badgeboard->activateIcon($session, $question->category_id);
                $result['vertical_bonus'] = $this->badgeboard->checkVerticalBonus($session, $question->category_id);
                $completedRow = $this->badgeboard->checkHorizontalBonus($session, $question->category_id);
                if ($completedRow) {
                    $result['horizontal_bonus'] = $this->themes->startRowTheme($session, $completedRow['row']);
                }
            }

            $session->update(['led_krans_pending' => true]);
            $result['trigger_led_krans'] = true;

            // Correctly answering a held reel locks it in place — it will
            // keep showing this symbol on future spins until unheld.
            $this->reels->lockCurrentReel($session);
            $session->increment('round_correct_answers');
        } else {
            // A wrong answer releases the reels, so they spin again next time.
            $this->reels->releaseCurrentReels($session);
        }

        // Right or wrong, this reel can't be held again until the next spin.
        $this->reels->markCurrentReelUsed($session);

        $session->update([
            'current_category_id' => null,
            'current_question_id' => null,
            'current_points' => null,
            'current_reel_index' => null,
            'blitz_deadline_ms' => null,
        ]);

        $result['new_score'] = $session->refresh()->current_score;

        return $result;
    }

    public function skip(GameSession $session): array
    {
        $this->assertActive($session);

        if (! $session->current_question_id) {
            throw new RuntimeException(__('No active question to skip.'));
        }

        $this->questions->markUsed($session, $session->current_question_id);
        $penalty = config('spin.skip_penalty');
        $this->score->award($session, -$penalty, 'penalty_skip', $session->current_question_id);

        $question = $this->questions->pickQuestion($session->current_category_id, $session->level_selected, $session->used_question_ids ?? []);
        $session->update(['current_question_id' => $question->id, 'blitz_deadline_ms' => null]);

        return [
            'penalty' => -$penalty,
            'new_score' => $session->refresh()->current_score,
            'question' => $question->toPublicArray(),
            'timer' => $question->question_type === 'blitz' ? $this->blitzTimer->state($session) : null,
            'points' => $session->current_points,
        ];
    }

    public function reject(GameSession $session): array
    {
        $this->assertActive($session);

        if (! $session->current_question_id) {
            throw new RuntimeException(__('No active question to reject.'));
        }

        $penalty = config('spin.reject_penalty');
        $this->score->award($session, -$penalty, 'penalty_reject', $session->current_question_id);

        // Rejecting only cancels this attempt — the reel stays unheld and
        // available, along with the rest of this spin's other reels.
        $this->reels->releaseCurrentReels($session, canHoldAgain: true);
        $session->update([
            'current_category_id' => null,
            'current_question_id' => null,
            'current_points' => null,
            'current_reel_index' => null,
            'blitz_deadline_ms' => null,
        ]);

        return ['penalty' => -$penalty, 'new_score' => $session->refresh()->current_score];
    }

    public function ledKransStop(GameSession $session, int $index): array
    {
        if (! $session->led_krans_pending) {
            throw new RuntimeException(__('No LED krans bonus is pending.'));
        }

        $segment = GameCatalog::LED_KRANS[$index] ?? GameCatalog::LED_KRANS[0];
        $this->score->award($session, $segment['points'], 'led_bonus', null);
        $session->update(['led_krans_pending' => false]);

        // The winning theme answer still earns one final LED bonus.
        if ($session->is_won) {
            $session->update(['final_score' => $session->current_score]);
            Leaderboard::where('session_id', $session->id)->update(['final_score' => $session->current_score]);
        }

        return [
            'emoji' => $segment['emoji'],
            'points' => $segment['points'],
            'new_score' => $session->refresh()->current_score,
        ];
    }

    public function themeAnswer(GameSession $session, int $questionId, mixed $userAnswer): array
    {
        $this->assertActive($session);

        return $this->themes->answer($session, $questionId, $userAnswer);
    }

    public function checkWin(GameSession $session): array
    {
        return $this->themes->checkWin($session);
    }

    public function state(GameSession $session): array
    {
        $session->loadMissing('badgeboardState');
        $board = $session->badgeboardState;
        $scoreHistory = $session->scoreEvents()
            ->latest('id')
            ->limit(30)
            ->get(['id', 'event_type', 'points_delta', 'cumulative_score', 'timestamp'])
            ->map(fn (ScoreEvent $event): array => [
                'id' => $event->id,
                'event_type' => $event->event_type,
                'points_delta' => $event->points_delta,
                'cumulative_score' => $event->cumulative_score,
                'timestamp' => $event->timestamp->toIso8601String(),
            ]);

        return [
            'session_id' => $session->id,
            'level_selected' => $session->level_selected,
            'current_score' => $session->current_score,
            'spin_cost' => config('spin.spin_cost'),
            'question_points' => config('spin.question_points'),
            'spins_per_round' => config('spin.spins_per_round'),
            'score_history' => $scoreHistory,
            'is_won' => $session->is_won,
            'reels' => $session->current_reel_result,
            'match_type' => $session->current_match_type,
            'held_reels' => $session->held_reels ?? [],
            'round_spins' => $session->round_spins,
            'bonus_spins_remaining' => $session->bonus_spins_remaining,
            'bonus_held_reels' => $this->reels->bonusHeldReels($session),
            'used_reels' => $session->used_reels ?? [],
            'current_category_id' => $session->current_category_id,
            'current_question_id' => $session->current_question_id,
            'current_reel_index' => $session->current_reel_index,
            'current_theme_id' => $session->current_theme_id,
            'current_theme_question_id' => $session->current_theme_question_id,
            'led_krans_pending' => $session->led_krans_pending,
            'theme_credits' => $session->theme_credits,
            'active_question' => $this->activeQuestion($session),
            'badgeboard' => [
                'icon_states' => $board->icon_states,
                'verticals' => [
                    1 => $board->vertical_col1_claimed,
                    2 => $board->vertical_col2_claimed,
                    4 => $board->vertical_col4_claimed,
                    5 => $board->vertical_col5_claimed,
                ],
                'horizontals' => [
                    1 => $board->horizontal_row1_complete,
                    2 => $board->horizontal_row2_complete,
                    3 => $board->horizontal_row3_complete,
                    4 => $board->horizontal_row4_complete,
                ],
            ],
            'themes' => [
                1 => ['active' => $session->theme_duurzaamheid_active, 'checks' => $session->theme_duurzaamheid_checks],
                2 => ['active' => $session->theme_ict_active, 'checks' => $session->theme_ict_checks],
                3 => ['active' => $session->theme_inclusie_active, 'checks' => $session->theme_inclusie_checks],
                4 => ['active' => $session->theme_wereldburger_active, 'checks' => $session->theme_wereldburger_checks],
            ],
        ];
    }

    private function assertActive(GameSession $session): void
    {
        if ($session->is_won) {
            throw new RuntimeException(__('This game session is already won.'));
        }
    }

    /**
     * @return array{kind: 'regular'|'theme', question: array<string, mixed>, points: int, slot: int|null, timer: array<string, mixed>|null}|null
     */
    private function activeQuestion(GameSession $session): ?array
    {
        if ($session->current_question_id) {
            $question = Question::find($session->current_question_id);

            return $question ? [
                'kind' => 'regular',
                'question' => $question->toPublicArray(),
                'points' => (int) $session->current_points,
                'slot' => null,
                'timer' => $question->question_type === 'blitz' ? $this->blitzTimer->state($session) : null,
            ] : null;
        }

        if (! $session->current_theme_question_id || ! $session->current_theme_id) {
            return null;
        }

        $question = ThemeQuestion::find($session->current_theme_question_id);
        $checksColumn = $session->themeChecksColumn($session->current_theme_id);

        return $question ? [
            'kind' => 'theme',
            'question' => $question->toPublicArray(),
            'points' => match ($session->level_selected) {
                3 => 100,
                2 => 75,
                default => 50,
            },
            'slot' => min(3, $session->{$checksColumn} + 1),
            'timer' => $question->question_type === 'blitz' ? $this->blitzTimer->state($session) : null,
        ] : null;
    }
}
