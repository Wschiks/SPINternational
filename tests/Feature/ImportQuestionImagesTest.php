<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ImportQuestionImagesTest extends TestCase
{
    private const IMAGE = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aHCsAAAAASUVORK5CYII=';

    public function test_dry_run_reports_a_case_insensitive_match_without_writing_files(): void
    {
        $root = $this->useTemporaryCatalog();
        $this->writeImage($root.'/source/nested/TA-1_FOTO_BEREN.PNG');

        $this->artisan('game:import-question-images', ['source' => $root.'/source', '--dry-run' => true])
            ->expectsOutputToContain('ready: 1')
            ->assertExitCode(0);

        $this->assertDirectoryDoesNotExist($root.'/public/assets');
        $this->assertFileExists($root.'/source/nested/TA-1_FOTO_BEREN.PNG');
    }

    public function test_import_copies_a_unique_source_id_and_type_match_to_the_catalog_path(): void
    {
        $root = $this->useTemporaryCatalog();
        $source = $root.'/source/04-SPIN/Ta-1 - foto - beren original.png';
        $this->writeImage($source);

        $this->artisan('game:import-question-images', ['source' => $root.'/source'])
            ->expectsOutputToContain('copied: 1')
            ->assertExitCode(0);

        $this->assertSame(File::get($source), File::get($root.'/public/assets/images/fotovragen/Ta-1_foto_beren.png'));
        $this->assertFileExists($source);
    }

    public function test_exact_filenames_take_precedence_over_other_source_id_matches(): void
    {
        $root = $this->useTemporaryCatalog();
        $this->writeImage($root.'/source/Ta-1_foto_other.png');
        $this->writeImage($root.'/source/Ta-1_foto_beren.png');

        $this->artisan('game:import-question-images', ['source' => $root.'/source'])
            ->expectsOutputToContain('copied: 1')
            ->assertExitCode(0);

        $this->assertFileExists($root.'/public/assets/images/fotovragen/Ta-1_foto_beren.png');
    }

    public function test_ambiguous_images_are_reported_without_selecting_a_file(): void
    {
        $root = $this->useTemporaryCatalog();
        $this->writeImage($root.'/source/first/Ta-1_foto_beren.png');
        $this->writeImage($root.'/source/second/Ta-1_foto_beren.png');

        $this->artisan('game:import-question-images', ['source' => $root.'/source'])
            ->expectsOutputToContain('ambiguous: 1')
            ->assertExitCode(1);

        $this->assertDirectoryDoesNotExist($root.'/public/assets');
    }

    public function test_missing_images_are_listed_and_produce_a_failure_exit_code(): void
    {
        $root = $this->useTemporaryCatalog();

        $this->artisan('game:import-question-images', ['source' => $root.'/source'])
            ->expectsOutputToContain('missing: 1')
            ->assertExitCode(1);

        $this->assertDirectoryDoesNotExist($root.'/public/assets');
    }

    public function test_existing_images_are_preserved_even_when_the_source_differs(): void
    {
        $root = $this->useTemporaryCatalog();
        $destination = $root.'/public/assets/images/fotovragen/Ta-1_foto_beren.png';
        $this->writeImage($destination);
        $original = File::get($destination);
        File::put($root.'/source/Ta-1_foto_beren.png', 'a different source');

        $this->artisan('game:import-question-images', ['source' => $root.'/source'])
            ->expectsOutputToContain('present: 1')
            ->assertExitCode(0);

        $this->assertSame($original, File::get($destination));
    }

    public function test_non_image_files_are_rejected_without_copying(): void
    {
        $root = $this->useTemporaryCatalog();
        File::put($root.'/source/Ta-1_foto_beren.png', '<?php echo "not an image";');

        $this->artisan('game:import-question-images', ['source' => $root.'/source'])
            ->expectsOutputToContain('invalid: 1')
            ->assertExitCode(1);

        $this->assertDirectoryDoesNotExist($root.'/public/assets');
    }

    public function test_catalog_paths_cannot_escape_the_public_directory(): void
    {
        $root = $this->useTemporaryCatalog('/assets/images/fotovragen/../../../../outside.png');
        $this->writeImage($root.'/source/outside.png');

        $this->artisan('game:import-question-images', ['source' => $root.'/source'])
            ->expectsOutputToContain('invalid: 1')
            ->assertExitCode(1);

        $this->assertFileDoesNotExist($root.'/outside.png');
        $this->assertDirectoryDoesNotExist($root.'/public/assets');
    }

    public function test_missing_source_folders_are_rejected(): void
    {
        $root = $this->useTemporaryCatalog();

        $this->artisan('game:import-question-images', ['source' => $root.'/absent'])
            ->expectsOutputToContain('Source folder does not exist')
            ->assertExitCode(1);
    }

    public function test_symbolic_link_destinations_cannot_write_outside_public(): void
    {
        $root = $this->useTemporaryCatalog();
        $this->writeImage($root.'/source/Ta-1_foto_beren.png');
        File::ensureDirectoryExists($root.'/outside');
        if (! @symlink($root.'/outside', $root.'/public/assets')) {
            $this->markTestSkipped('Creating symlinks is unavailable on this machine.');
        }

        $this->artisan('game:import-question-images', ['source' => $root.'/source'])
            ->expectsOutputToContain('invalid: 1')
            ->assertExitCode(1);

        $this->assertDirectoryDoesNotExist($root.'/outside/images');
    }

    private function writeImage(string $path): void
    {
        File::ensureDirectoryExists(dirname($path));
        File::put($path, base64_decode(self::IMAGE));
    }

    private function useTemporaryCatalog(string $imagePath = '/assets/images/fotovragen/Ta-1_foto_beren.png'): string
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'spin-image-import-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($root.'/source');
        File::ensureDirectoryExists($root.'/public');
        File::ensureDirectoryExists($root.'/database/seeders/data');
        File::put($root.'/database/seeders/data/questions.json', json_encode([
            ['source_id' => 'Ta-1', 'question_type' => 'foto', 'image_path' => $imagePath],
        ], JSON_THROW_ON_ERROR));
        $originalPublic = public_path();
        $originalDatabase = database_path();
        $this->app->usePublicPath($root.'/public');
        $this->app->useDatabasePath($root.'/database');
        $this->beforeApplicationDestroyed(function () use ($root, $originalPublic, $originalDatabase): void {
            $this->app->usePublicPath($originalPublic);
            $this->app->useDatabasePath($originalDatabase);
            $resolved = realpath($root);
            if ($resolved !== false && str_starts_with($resolved, realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR.'spin-image-import-')) {
                File::deleteDirectory($resolved);
            }
        });

        return $root;
    }
}
