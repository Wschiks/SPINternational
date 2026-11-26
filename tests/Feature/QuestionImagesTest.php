<?php

namespace Tests\Feature;

use App\Models\ThemeQuestion;
use App\Support\QuestionImage;
use Database\Factories\QuestionFactory;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class QuestionImagesTest extends TestCase
{
    public function test_existing_images_are_exposed_as_asset_urls_for_normal_and_theme_questions(): void
    {
        $root = $this->useTemporaryPublicPath();
        File::ensureDirectoryExists($root.'/public/assets/images/fotovragen');
        File::put($root.'/public/assets/images/fotovragen/Ta-1_foto_beren.png', 'image contents');
        $this->app['url']->forceRootUrl('https://spin.example.test');
        $this->app['url']->forceScheme('https');
        $path = '/assets/images/fotovragen/Ta-1_foto_beren.png';
        $question = QuestionFactory::new()->make(['image_path' => $path]);
        $themeQuestion = new ThemeQuestion(['image_path' => $path]);

        $questionData = $question->toPublicArray();
        $themeData = $themeQuestion->toPublicArray();

        $this->assertSame($path, $questionData['image_path']);
        $this->assertSame('https://spin.example.test/assets/images/fotovragen/Ta-1_foto_beren.png', $questionData['image_url']);
        $this->assertSame($questionData['image_url'], $themeData['image_url']);
    }

    #[TestWith([null])]
    #[TestWith(['/assets/images/fotovragen/missing.jpg'])]
    #[TestWith(['../outside.png'])]
    #[TestWith(['/assets/../outside.png'])]
    #[TestWith(['/assets/%2e%2e/outside.png'])]
    #[TestWith(['https://example.test/image.jpg'])]
    #[TestWith(['//example.test/image.jpg'])]
    #[TestWith(['C:\private\image.jpg'])]
    #[TestWith(['/assets/images/file.svg'])]
    public function test_missing_external_and_unsafe_image_paths_have_no_url(?string $path): void
    {
        $this->useTemporaryPublicPath();
        $question = QuestionFactory::new()->make(['image_path' => $path]);

        $this->assertNull($question->toPublicArray()['image_url']);
    }

    public function test_symlinks_cannot_expose_images_outside_the_public_directory(): void
    {
        $root = $this->useTemporaryPublicPath();
        File::put($root.'/outside.png', 'private image');
        $this->assertFalse(QuestionImage::isWithinPublic($root.'/outside.png'));
        if (! @symlink($root.'/outside.png', $root.'/public/linked.png')) {
            $this->markTestSkipped('Creating symlinks is unavailable on this machine.');
        }

        $this->assertNull(QuestionImage::url('/linked.png'));
    }

    public function test_image_paths_with_spaces_are_encoded_in_the_url(): void
    {
        $root = $this->useTemporaryPublicPath();
        File::put($root.'/public/test image.png', 'image contents');
        $this->app['url']->forceRootUrl('https://spin.example.test');
        $this->app['url']->forceScheme('https');

        $this->assertSame('https://spin.example.test/test%20image.png', QuestionImage::url('/test image.png'));
    }

    #[TestWith(['production', false])]
    #[TestWith(['local', true])]
    public function test_hotspot_answers_are_only_exposed_in_local_development(string $environment, bool $visible): void
    {
        $this->app->instance('env', $environment);
        $polygons = [[['x' => 10, 'y' => 10], ['x' => 30, 'y' => 10], ['x' => 30, 'y' => 30]]];
        $question = QuestionFactory::new()->make(['question_type' => 'hotspot', 'hotspot_coords' => $polygons]);
        $themeQuestion = new ThemeQuestion(['question_type' => 'hotspot', 'hotspot_coords' => $polygons]);

        $this->assertSame($visible ? $polygons : null, $question->toPublicArray()['hotspots']);
        $this->assertSame($visible ? $polygons : null, $themeQuestion->toPublicArray()['hotspots']);
    }

    private function useTemporaryPublicPath(): string
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'spin-question-images-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($root.'/public');
        $original = public_path();
        $this->app->usePublicPath($root.'/public');
        $this->beforeApplicationDestroyed(function () use ($root, $original): void {
            $this->app->usePublicPath($original);
            $resolved = realpath($root);
            if ($resolved !== false && str_starts_with($resolved, realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR.'spin-question-images-')) {
                File::deleteDirectory($resolved);
            }
        });

        return $root;
    }
}
