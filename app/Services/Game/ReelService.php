<?php

namespace App\Services\Game;

use App\Models\GameSession;
use App\Support\GameCatalog;
use RuntimeException;

/**
 * Spinning, holding and unholding the 3 reels. A round is a few spins (see
 * config/spin.php): held reels stay in place for the rest of the round, and the
 * first spin after it resets every reel. A pair grants free attempts at a triple,
 * keeping the pair in place, and the round ends after them. The assist gives the
 * open reel a bigger chance to complete a pair that is in place.
 */
class ReelService
{
    public function __construct(private QuestionService $questions) {}

    public function spin(GameSession $session): GameSession
    {
        $held = $session->held_reels ?? [];
        $previous = $session->current_reel_result ?? [null, null, null];
        $roundSpins = $session->round_spins;
        $roundCorrectAnswers = $session->round_correct_answers;
        $bonusSpins = $session->bonus_spins_remaining;
        $bonusHeld = $this->bonusHeldReels($session);
        $isBonusSpin = $bonusHeld !== [];

        // A bonus spin re-rolls the odd reel for a shot at a triple, so only the
        // pair stays held. After a full round (or with all 3 held) everything resets.
        if ($isBonusSpin) {
            $held = array_values(array_intersect($held, $bonusHeld));
            $bonusSpins--;
        } elseif (count($held) === 3 || $roundSpins >= config('spin.spins_per_round')) {
            $held = [];
            $roundSpins = 0;
            $roundCorrectAnswers = 0;
        }

        // Held reels and a bonus pair keep their symbol; the other reels re-roll.
        $keptReels = array_values(array_unique([...$held, ...$bonusHeld]));
        $assistSymbol = $this->pairSymbol($previous, $keptReels);
        $assistChance = $this->assistChance($roundCorrectAnswers);

        $reels = [];
        for ($i = 1; $i <= 3; $i++) {
            $reels[$i - 1] = match (true) {
                in_array($i, $keptReels, true) => $previous[$i - 1],
                $assistSymbol !== null && $this->assistHits($assistChance) => $assistSymbol,
                default => $this->randomCategory(),
            };
        }

        $counts = array_count_values($reels);
        $matchType = max($counts) >= 3 ? 'triple' : (max($counts) === 2 ? 'double' : 'none');

        if ($matchType === 'triple') {
            $bonusSpins = 0;
        } elseif (! $isBonusSpin) {
            $bonusSpins = $matchType === 'double' ? config('spin.free_spins_after_pair') : 0;
        }

        $roundSpins++;

        // The round ends after the free spins: the next spin starts a new one.
        if ($isBonusSpin && $bonusSpins === 0) {
            $roundSpins = max($roundSpins, config('spin.spins_per_round'));
        }

        $session->update([
            'current_reel_result' => $reels,
            'held_reels' => $held,
            'round_spins' => $roundSpins,
            'round_correct_answers' => $roundCorrectAnswers,
            'bonus_spins_remaining' => $bonusSpins,
            'used_reels' => [],
            'current_match_type' => $matchType,
            'current_category_id' => null,
            'current_question_id' => null,
            'current_points' => null,
            'current_reel_index' => null,
        ]);

        return $session;
    }

    /**
     * The chance (0-100) that the assist completes a pair that is in place,
     * from the assist settings in config/spin.php.
     */
    public function assistChance(int $roundCorrectAnswers): int
    {
        $general = config('spin.assist.general');
        if ($general !== null && $general !== '') {
            return $this->stepsToPercent((int) $general);
        }

        $advanced = config('spin.assist.advanced');
        $chance = $this->stepsToPercent($advanced['base'])
            + $this->stepsToPercent($advanced['per_correct_answer']) * $roundCorrectAnswers;

        return min($chance, $this->stepsToPercent($advanced['max']));
    }

    /** Settings use steps of 5%: 0 = 0%, 20 = 100%. */
    private function stepsToPercent(int $steps): int
    {
        return max(0, min(20, $steps)) * 5;
    }

    /**
     * The symbol two of the kept reels share, or null when they don't form a pair.
     *
     * @param  array<int, int|null>  $reels
     * @param  list<int>  $keptReels
     */
    private function pairSymbol(array $reels, array $keptReels): ?int
    {
        $symbols = array_map(fn (int $reel): ?int => $reels[$reel - 1] ?? null, $keptReels);
        $counts = array_count_values(array_filter($symbols, fn (?int $symbol): bool => $symbol !== null));

        foreach ($counts as $symbol => $count) {
            if ($count >= 2) {
                return $symbol;
            }
        }

        return null;
    }

    protected function assistHits(int $chance): bool
    {
        return $chance > 0 && random_int(1, 100) <= $chance;
    }

    /** @return list<int> One-based positions reserved for the next bonus spin. */
    public function bonusHeldReels(GameSession $session): array
    {
        if ($session->bonus_spins_remaining <= 0) {
            return [];
        }

        $reels = $session->current_reel_result ?? [];
        $counts = array_count_values($reels);
        $held = [];
        foreach ($reels as $index => $categoryId) {
            if ($counts[$categoryId] === 2) {
                $held[] = $index + 1;
            }
        }

        return $held;
    }

    protected function randomCategory(): int
    {
        return array_rand(GameCatalog::CATEGORIES);
    }

    public function unhold(GameSession $session, int $reelNumber): GameSession
    {
        $held = array_values(array_diff($session->held_reels ?? [], [$reelNumber]));
        $session->update(['held_reels' => $held]);

        return $session;
    }

    /**
     * @return array{question: array<string, mixed>|null, points: int|null, match_type: string|null}
     */
    public function hold(GameSession $session, int $reelNumber): array
    {
        $reels = $session->current_reel_result;
        if (! $reels || $reelNumber < 1 || $reelNumber > 3) {
            throw new RuntimeException(__('No active spin to hold.'));
        }
        if ($session->current_question_id) {
            throw new RuntimeException(__('A question is already in progress.'));
        }
        if (in_array($reelNumber, $session->held_reels ?? [], true)) {
            throw new RuntimeException(__('That reel is already held.'));
        }
        if (in_array($reelNumber, $session->used_reels ?? [], true)) {
            throw new RuntimeException(__('Deze rol heb je deze spin al gebruikt.'));
        }

        $categoryId = $reels[$reelNumber - 1];

        // Every free reel with the same symbol is held with it, for one question.
        $group = array_values(array_filter(
            [1, 2, 3],
            fn (int $reel): bool => $reels[$reel - 1] === $categoryId
                && ! in_array($reel, $session->held_reels ?? [], true)
                && ! in_array($reel, $session->used_reels ?? [], true),
        ));
        $session->update([
            'held_reels' => array_values(array_unique([...($session->held_reels ?? []), ...$group])),
            'used_reels' => array_values(array_unique([...($session->used_reels ?? []), ...$group])),
        ]);

        $matchCount = array_count_values($reels)[$categoryId];
        $points = $this->pointsForMatch($matchCount, $session->level_selected);

        $question = $this->questions->pickQuestion($categoryId, $session->level_selected, $session->used_question_ids ?? []);

        $session->update([
            'current_category_id' => $categoryId,
            'current_question_id' => $question->id,
            'current_points' => $points,
            'current_reel_index' => $reelNumber,
        ]);

        return [
            'question' => $question->toPublicArray(),
            'points' => $points,
            'match_type' => $session->current_match_type,
        ];
    }

    /**
     * Releases the reels held for the current question. REJECT also frees
     * them to be held again this spin; a wrong answer keeps them used.
     */
    public function releaseCurrentReels(GameSession $session, bool $canHoldAgain = false): void
    {
        $group = $this->currentReelGroup($session);

        $session->update([
            'held_reels' => array_values(array_diff($session->held_reels ?? [], $group)),
            'used_reels' => $canHoldAgain ? array_values(array_diff($session->used_reels ?? [], $group)) : ($session->used_reels ?? []),
        ]);
    }

    /**
     * The reels held together for the current question: the ones showing its
     * symbol that were taken this spin (reels held in earlier spins stay out).
     *
     * @return list<int>
     */
    private function currentReelGroup(GameSession $session): array
    {
        $reels = $session->current_reel_result ?? [];

        return array_values(array_filter(
            $session->used_reels ?? [],
            fn (int $reel): bool => ($reels[$reel - 1] ?? null) === $session->current_category_id,
        ));
    }

    /** Marks a held reel as permanently locked after a correct answer. */
    public function lockCurrentReel(GameSession $session): void
    {
        if (! $session->current_reel_index) {
            return;
        }

        $held = $session->held_reels ?? [];
        $held[] = $session->current_reel_index;
        $session->update(['held_reels' => array_values(array_unique($held))]);
    }

    /** Marks the current reel as answered, so it can't be held again this spin. */
    public function markCurrentReelUsed(GameSession $session): void
    {
        if (! $session->current_reel_index) {
            return;
        }

        $used = $session->used_reels ?? [];
        $used[] = $session->current_reel_index;
        $session->update(['used_reels' => array_values(array_unique($used))]);
    }

    public function pointsForMatch(int $matchCount, int $level): int
    {
        $points = config('spin.question_points');

        return match (true) {
            $matchCount >= 3 => $points['triple'],
            $matchCount === 2 => $points['pair'],
            default => $points['single_level_'.max(1, min(3, $level))],
        };
    }
}
