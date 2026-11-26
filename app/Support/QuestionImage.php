<?php

namespace App\Support;

class QuestionImage
{
    public static function relativePath(?string $path): ?string
    {
        if (! $path || str_starts_with($path, '//') || preg_match('~[\\\\:?#%\x00-\x1f]~', $path)) {
            return null;
        }

        $relative = ltrim($path, '/');
        $segments = explode('/', $relative);
        if (array_intersect(['', '.', '..'], $segments) || ! in_array(strtolower(pathinfo($relative, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif'], true)) {
            return null;
        }

        return $relative;
    }

    public static function isWithinPublic(string $path): bool
    {
        $root = realpath(public_path());
        $resolved = realpath($path);
        if ($root === false || $resolved === false) {
            return false;
        }

        $root = str_replace('\\', '/', $root);
        $resolved = str_replace('\\', '/', $resolved);
        if (PHP_OS_FAMILY === 'Windows') {
            $root = strtolower($root);
            $resolved = strtolower($resolved);
        }

        return $resolved === $root || str_starts_with($resolved, rtrim($root, '/').'/');
    }

    public static function url(?string $path): ?string
    {
        $relative = self::relativePath($path);
        if ($relative === null) {
            return null;
        }

        $file = public_path($relative);
        if (! is_file($file) || ! is_readable($file) || ! self::isWithinPublic($file)) {
            return null;
        }

        return asset(implode('/', array_map('rawurlencode', explode('/', $relative))));
    }
}
