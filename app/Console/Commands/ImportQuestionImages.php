<?php

namespace App\Console\Commands;

use App\Support\QuestionImage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;
use Throwable;

#[Signature('game:import-question-images {source : Path to the 04-SPIN source folder} {--dry-run : List matches and missing files without copying}')]
#[Description('Import question images from 04-SPIN using the question catalog; never overwrite existing files')]
class ImportQuestionImages extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $source = realpath((string) $this->argument('source'));
        if ($source === false || ! is_dir($source) || ! is_readable($source)) {
            $this->error('Source folder does not exist or is unreadable.');

            return self::FAILURE;
        }

        try {
            $questions = json_decode(File::get(database_path('seeders/data/questions.json')), true, 512, JSON_THROW_ON_ERROR);
            $files = array_values(array_filter(File::allFiles($source), fn (SplFileInfo $file): bool => ! $file->isLink() && $file->isReadable()));
        } catch (Throwable $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }

        $counts = ['ready' => 0, 'copied' => 0, 'present' => 0, 'missing' => 0, 'ambiguous' => 0, 'invalid' => 0];
        $rows = [];
        foreach ($questions as $question) {
            if (empty($question['image_path'])) {
                continue;
            }

            $relative = QuestionImage::relativePath($question['image_path']);
            if ($relative === null || ! str_starts_with($relative, 'assets/images/fotovragen/')) {
                $counts['invalid']++;
                $rows[] = [$question['source_id'], 'INVALID PATH', $question['image_path']];

                continue;
            }

            $destination = public_path($relative);
            if (file_exists($destination) || is_link($destination)) {
                $status = QuestionImage::isWithinPublic($destination) && $this->isValidImage($destination, $relative) ? 'present' : 'invalid';
                $counts[$status]++;
                $rows[] = [$question['source_id'], strtoupper($status), $relative];

                continue;
            }

            $matches = $this->matches($files, $question, basename($relative));
            if (count($matches) !== 1) {
                $status = $matches === [] ? 'missing' : 'ambiguous';
                $counts[$status]++;
                $rows[] = [$question['source_id'], strtoupper($status), $matches === [] ? basename($relative) : implode(', ', $matches)];

                continue;
            }

            if (! $this->isValidImage($matches[0], $relative) || ! $this->destinationIsSafe($destination)) {
                $counts['invalid']++;
                $rows[] = [$question['source_id'], 'INVALID IMAGE OR DESTINATION', $matches[0]];

                continue;
            }

            if ($this->option('dry-run')) {
                $counts['ready']++;
                $rows[] = [$question['source_id'], 'READY', $matches[0]];

                continue;
            }

            try {
                File::ensureDirectoryExists(dirname($destination));
                $copied = QuestionImage::isWithinPublic(dirname($destination)) && $this->copyNewFile($matches[0], $destination);
            } catch (Throwable) {
                $copied = false;
            }

            $counts[$copied ? 'copied' : 'invalid']++;
            $rows[] = [$question['source_id'], $copied ? 'COPIED' : 'COPY FAILED', $relative];
        }

        $this->table(['Question', 'Status', 'File'], $rows);
        $this->line(implode('; ', array_map(fn (string $key, int $count): string => "$key: $count", array_keys($counts), $counts)));

        return $counts['missing'] + $counts['ambiguous'] + $counts['invalid'] === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  array<int, SplFileInfo>  $files
     * @param  array{source_id: string, question_type: string}  $question
     * @return list<string>
     */
    private function matches(array $files, array $question, string $expected): array
    {
        $exact = array_values(array_filter($files, fn (SplFileInfo $file): bool => strcasecmp($file->getFilename(), $expected) === 0));
        if ($exact !== []) {
            return array_map(fn (SplFileInfo $file): string => $file->getPathname(), $exact);
        }

        $types = [$question['question_type']];
        if (preg_match('/^[^_]+_([^_-]+)/', $expected, $parts)) {
            $types[] = $parts[1];
        }
        $typePattern = implode('|', array_map(fn (string $type): string => preg_quote($type, '~'), array_unique($types)));
        $pattern = '~^'.preg_quote($question['source_id'], '~').'[ _-]+(?:'.$typePattern.')(?=[ _.-]|$)~i';
        $matches = array_filter($files, fn (SplFileInfo $file): bool => preg_match($pattern, $file->getFilename()) === 1
            && $this->normalizedExtension($file->getFilename()) === $this->normalizedExtension($expected));

        return array_values(array_map(fn (SplFileInfo $file): string => $file->getPathname(), $matches));
    }

    private function normalizedExtension(string $path): string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return $extension === 'jpeg' ? 'jpg' : $extension;
    }

    private function isValidImage(string $path, string $expected): bool
    {
        $image = @getimagesize($path);
        $mime = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif'];

        return $image !== false && ($image['mime'] ?? null) === ($mime[$this->normalizedExtension($expected)] ?? null);
    }

    private function destinationIsSafe(string $path): bool
    {
        $ancestor = dirname($path);
        while (! file_exists($ancestor) && ! is_link($ancestor)) {
            $parent = dirname($ancestor);
            if ($parent === $ancestor) {
                return false;
            }
            $ancestor = $parent;
        }

        return is_dir($ancestor) && QuestionImage::isWithinPublic($ancestor);
    }

    private function copyNewFile(string $source, string $destination): bool
    {
        $input = @fopen($source, 'rb');
        if ($input === false) {
            return false;
        }
        $output = @fopen($destination, 'xb');
        if ($output === false) {
            fclose($input);

            return false;
        }

        try {
            $copied = stream_copy_to_stream($input, $output) === filesize($source);
        } finally {
            fclose($input);
            fclose($output);
        }
        if (! $copied) {
            unlink($destination);
        }

        return $copied;
    }
}
