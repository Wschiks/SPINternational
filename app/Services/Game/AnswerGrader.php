<?php

namespace App\Services\Game;

class AnswerGrader
{
    /**
     * @param  mixed  $correctAnswer  Shape depends on $type (see Question::correct_answer / hotspot_coords).
     * @param  mixed  $userAnswer  Raw value submitted by the client.
     */
    public static function isCorrect(string $type, mixed $correctAnswer, mixed $userAnswer, mixed $hotspotCoords = null): bool
    {
        return match ($type) {
            'mc_1goed', 'waar_niet', 'foto', 'blitz', 'zoom' => is_string($userAnswer)
                && strtolower($userAnswer) === strtolower((string) $correctAnswer),

            'mc_2goed', 'mc_3goed' => self::sameSet($correctAnswer, $userAnswer),

            'volgorde' => self::sameSequence($correctAnswer, $userAnswer),

            'matching', 'sleep' => self::samePairs($correctAnswer, $userAnswer),

            'schatting' => self::withinRange($correctAnswer, $userAnswer),

            'invulzin' => self::matchesAny($correctAnswer, $userAnswer),

            'hotspot' => self::insideHotspot($hotspotCoords, $userAnswer),

            default => false,
        };
    }

    private static function sameSet(mixed $correct, mixed $user): bool
    {
        if (! is_array($correct) || ! is_array($user)) {
            return false;
        }
        $c = array_map('strtolower', array_map('strval', $correct));
        $u = array_map('strtolower', array_map('strval', $user));
        sort($c);
        sort($u);

        return $c === $u;
    }

    private static function sameSequence(mixed $correct, mixed $user): bool
    {
        if (! is_array($correct) || ! is_array($user) || count($correct) !== count($user)) {
            return false;
        }

        return array_values(array_map('strval', $correct)) === array_values(array_map('strval', $user));
    }

    private static function samePairs(mixed $correct, mixed $user): bool
    {
        if (! is_array($correct) || ! is_array($user)) {
            return false;
        }

        $normalize = function (array $pairs) {
            $out = [];
            foreach ($pairs as $pair) {
                $from = strtolower((string) ($pair['from'] ?? $pair[0] ?? ''));
                $to = strtolower((string) ($pair['to'] ?? $pair[1] ?? ''));
                $out[] = "$from:$to";
            }
            sort($out);

            return $out;
        };

        return $normalize($correct) === $normalize($user);
    }

    private static function withinRange(mixed $correct, mixed $user): bool
    {
        if (! is_array($correct) || ! isset($correct['min'], $correct['max']) || ! is_numeric($user)) {
            return false;
        }

        return (float) $user >= (float) $correct['min'] && (float) $user <= (float) $correct['max'];
    }

    private static function matchesAny(mixed $correct, mixed $user): bool
    {
        if (! is_array($correct) || ! is_string($user)) {
            return false;
        }
        $u = strtolower(trim($user));

        foreach ($correct as $accepted) {
            if (strtolower(trim((string) $accepted)) === $u) {
                return true;
            }
        }

        return false;
    }

    /** Hotspots are alternative polygons; an answer is one point in image percentages. */
    private static function insideHotspot(mixed $hotspotCoords, mixed $user): bool
    {
        if (! is_array($hotspotCoords) || ! self::isPercentagePoint($user)) {
            return false;
        }

        foreach ($hotspotCoords as $polygon) {
            if (! is_array($polygon) || count($polygon) < 3) {
                continue;
            }

            $vertices = [];
            foreach ($polygon as $point) {
                if (! self::isPercentagePoint($point)) {
                    continue 2;
                }

                $vertices[] = ['x' => (float) $point['x'], 'y' => (float) $point['y']];
            }

            if (self::polygonContainsPoint($vertices, (float) $user['x'], (float) $user['y'])) {
                return true;
            }
        }

        return false;
    }

    private static function isPercentagePoint(mixed $point): bool
    {
        if (! is_array($point)) {
            return false;
        }

        foreach (['x', 'y'] as $axis) {
            if (! isset($point[$axis]) || ! is_numeric($point[$axis])) {
                return false;
            }

            $coordinate = (float) $point[$axis];
            if (! is_finite($coordinate) || $coordinate < 0 || $coordinate > 100) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<array{x: float, y: float}>  $polygon
     */
    private static function polygonContainsPoint(array $polygon, float $x, float $y): bool
    {
        $vertexCount = count($polygon);
        $signedArea = 0.0;
        for ($index = 0; $index < $vertexCount; $index++) {
            $start = $polygon[$index];
            $end = $polygon[($index + 1) % $vertexCount];
            $signedArea += $start['x'] * $end['y'] - $end['x'] * $start['y'];
        }

        if (abs($signedArea) < 1e-8) {
            return false;
        }

        $inside = false;
        for ($index = 0; $index < $vertexCount; $index++) {
            $start = $polygon[$index];
            $end = $polygon[($index + 1) % $vertexCount];
            $crossProduct = ($x - $start['x']) * ($end['y'] - $start['y'])
                - ($y - $start['y']) * ($end['x'] - $start['x']);

            if (abs($crossProduct) < 1e-8
                && $x >= min($start['x'], $end['x']) && $x <= max($start['x'], $end['x'])
                && $y >= min($start['y'], $end['y']) && $y <= max($start['y'], $end['y'])) {
                return true;
            }

            $intersect = (($start['y'] > $y) !== ($end['y'] > $y))
                && ($x < ($end['x'] - $start['x']) * ($y - $start['y']) / ($end['y'] - $start['y']) + $start['x']);

            if ($intersect) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }
}
