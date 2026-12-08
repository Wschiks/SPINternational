<?php

namespace App\Services\Game;

use App\Models\GameSession;
use App\Support\GameCatalog;
use RuntimeException;

/**
 * Spinning, holding and unholding the 3 reels. Each held reel opens a question for
 * its symbol and stays held on later spins until it is unheld. A double grants 3
 * free attempts at a triple, keeping the matching pair in place.
 */
class ReelService
{
    public function __construct(private QuestionService $questions) {}

    public function spin(GameSession $session): GameSession
    {
        $held = $session->held_reels ?? [];
        $previous = $session->current_reel_result ?? [null, null, null];
        $roundSpins = $session->round_spins;
        $bonusSpins = $session->bonus_spins_remaining;
        $bonusHeld = $this->bonusHeldReels($session);
        $isBonusSpin = $bonusHeld !== [];

        // A bonus spin re-rolls the odd reel for a shot at a triple, so only the
        // pair stays held. Otherwise held reels stay, unless all 3 are held.
        if ($isBonusSpin) {
            $held = array_values(array_intersect($held, $bonusHeld));
            $bonusSpins--;
        } elseif (count($held) === 3) {
            $held = [];
            $roundSpins = 0;
        }

        // Held reels and a bonus pair keep their symbol; the other reels re-roll.
        $keptReels = [...$held, ...$bonusHeld];
        $reels = [];
        for ($i = 1; $i <= 3; $i++) {
            $reels[$i - 1] = in_array($i, $keptReels, true)
                ? $previous[$i - 1]
                : $this->randomCategory();
        }

        $counts = array_count_values($reels);
        $matchType = max($counts) >= 3 ? 'triple' : (max($counts) === 2 ? 'double' : 'none');

        if ($matchType === 'triple') {
            $bonusSpins = 0;
        } elseif (! $isBonusSpin) {
            $bonusSpins = $matchType === 'double' ? 3 : 0;
        }

        $session->update([
            'current_reel_result' => $reels,
            'held_reels' => $held,
            'round_spins' => $roundSpins + 1,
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

        $held = [...($session->held_reels ?? []), $reelNumber];
        $session->update(['held_reels' => $held]);

        $categoryId = $reels[$reelNumber - 1];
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
        return match (true) {
            $matchCount >= 3 => 50,
            $matchCount === 2 => 40,
            default => $level * 10,
        };
    }
}
