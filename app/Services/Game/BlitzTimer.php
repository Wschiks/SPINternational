<?php

namespace App\Services\Game;

use App\Models\GameSession;
use Carbon\CarbonImmutable;
use RuntimeException;

class BlitzTimer
{
    private const SECONDS = 10;

    /** @return array{time_limit_seconds: int, deadline_at: string|null, remaining_ms: int} */
    public function start(GameSession $session): array
    {
        if ($session->blitz_deadline_ms === null) {
            $session->update(['blitz_deadline_ms' => now()->getTimestampMs() + self::SECONDS * 1000]);
        }

        return $this->state($session);
    }

    /** @return array{time_limit_seconds: int, deadline_at: string|null, remaining_ms: int} */
    public function state(GameSession $session): array
    {
        $deadline = $session->blitz_deadline_ms;

        return [
            'time_limit_seconds' => self::SECONDS,
            'deadline_at' => $deadline === null ? null : CarbonImmutable::createFromTimestampMs($deadline)->toISOString(),
            'remaining_ms' => $deadline === null ? self::SECONDS * 1000 : max(0, $deadline - now()->getTimestampMs()),
        ];
    }

    public function hasExpired(GameSession $session, string $questionType): bool
    {
        if ($questionType !== 'blitz') {
            return false;
        }

        if ($session->blitz_deadline_ms === null) {
            throw new RuntimeException('Start eerst de blitz-timer nadat de afbeelding geladen is.');
        }

        return now()->getTimestampMs() >= $session->blitz_deadline_ms;
    }
}
