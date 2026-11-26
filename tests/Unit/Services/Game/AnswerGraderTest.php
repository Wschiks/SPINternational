<?php

namespace Tests\Unit\Services\Game;

use App\Services\Game\AnswerGrader;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class AnswerGraderTest extends TestCase
{
    #[TestWith([['x' => 15, 'y' => 15]])]
    #[TestWith([['x' => 75, 'y' => 75]])]
    public function test_accepts_a_point_inside_either_hotspot(array $answer): void
    {
        $hotspots = [$this->square(10, 20), $this->square(70, 80)];

        $correct = AnswerGrader::isCorrect('hotspot', null, $answer, $hotspots);

        $this->assertTrue($correct);
    }

    #[TestWith([['x' => 5, 'y' => 15]])]
    #[TestWith([['x' => 50, 'y' => 50]])]
    #[TestWith([['x' => 80.0001, 'y' => 75]])]
    public function test_rejects_a_point_outside_all_hotspots(array $answer): void
    {
        $hotspots = [$this->square(10, 20), $this->square(70, 80)];

        $correct = AnswerGrader::isCorrect('hotspot', null, $answer, $hotspots);

        $this->assertFalse($correct);
    }

    #[TestWith([['x' => 10, 'y' => 10]])]
    #[TestWith([['x' => 20, 'y' => 20]])]
    #[TestWith([['x' => 20, 'y' => 15]])]
    #[TestWith([['x' => 15, 'y' => 10]])]
    #[TestWith([['x' => 15, 'y' => 15]])]
    public function test_accepts_vertices_and_horizontal_vertical_or_diagonal_edges(array $answer): void
    {
        $triangle = [['x' => 10, 'y' => 10], ['x' => 20, 'y' => 20], ['x' => 20, 'y' => 10]];
        $hotspots = [$triangle];

        $correct = AnswerGrader::isCorrect('hotspot', null, $answer, $hotspots);

        $this->assertTrue($correct);
    }

    public function test_accepts_clockwise_polygons_and_percentage_extremes(): void
    {
        $hotspots = [array_reverse($this->square(0, 100))];

        $correct = AnswerGrader::isCorrect('hotspot', null, ['x' => 100, 'y' => 0], $hotspots);

        $this->assertTrue($correct);
    }

    #[TestWith([['x' => 15, 'y' => 30], true])]
    #[TestWith([['x' => 30, 'y' => 30], false])]
    public function test_follows_a_concave_shape_instead_of_its_bounding_box(array $answer, bool $expected): void
    {
        $hotspots = [[
            ['x' => 10, 'y' => 10], ['x' => 40, 'y' => 10], ['x' => 40, 'y' => 20],
            ['x' => 20, 'y' => 20], ['x' => 20, 'y' => 40], ['x' => 10, 'y' => 40],
        ]];

        $correct = AnswerGrader::isCorrect('hotspot', null, $answer, $hotspots);

        $this->assertSame($expected, $correct);
    }

    #[TestWith([null])]
    #[TestWith(['15,15'])]
    #[TestWith([[]])]
    #[TestWith([['x' => 10]])]
    #[TestWith([['x' => 10, 'y' => null]])]
    #[TestWith([['x' => 'invalid', 'y' => 10]])]
    #[TestWith([['x' => 10, 'y' => true]])]
    #[TestWith([['x' => [], 'y' => 10]])]
    #[TestWith([['x' => -0.01, 'y' => 10]])]
    #[TestWith([['x' => 10, 'y' => 100.01]])]
    #[TestWith([['x' => INF, 'y' => 10]])]
    #[TestWith([['x' => 10, 'y' => NAN]])]
    public function test_rejects_malformed_or_out_of_range_answers(mixed $answer): void
    {
        $hotspots = [$this->square(0, 100)];

        $correct = AnswerGrader::isCorrect('hotspot', null, $answer, $hotspots);

        $this->assertFalse($correct);
    }

    #[TestWith([null])]
    #[TestWith([[]])]
    #[TestWith([[null]])]
    #[TestWith([[['x' => 5, 'y' => 5], ['x' => 15, 'y' => 15]]])]
    #[TestWith([[[['x' => 5, 'y' => 5], ['x' => 15, 'y' => 15]]]])]
    #[TestWith([[[['x' => 5, 'y' => 5], ['x' => 15, 'y' => 15], ['x' => 25, 'y' => 25]]]])]
    #[TestWith([[[['x' => 5, 'y' => 5], ['x' => 5, 'y' => 20], ['x' => 'bad', 'y' => 20]]]])]
    public function test_rejects_missing_invalid_or_degenerate_hotspots(mixed $hotspots): void
    {
        $correct = AnswerGrader::isCorrect('hotspot', null, ['x' => 10, 'y' => 10], $hotspots);

        $this->assertFalse($correct);
    }

    public function test_an_invalid_polygon_does_not_hide_a_later_valid_polygon(): void
    {
        $hotspots = [null, [['x' => false, 'y' => 0], ['x' => 5, 'y' => 0], ['x' => 0, 'y' => 5]], $this->square(10, 20)];

        $correct = AnswerGrader::isCorrect('hotspot', null, ['x' => '15.5', 'y' => '18'], $hotspots);

        $this->assertTrue($correct);
    }

    /**
     * @return list<array{x: int, y: int}>
     */
    private function square(int $minimum, int $maximum): array
    {
        return [
            ['x' => $minimum, 'y' => $minimum],
            ['x' => $maximum, 'y' => $minimum],
            ['x' => $maximum, 'y' => $maximum],
            ['x' => $minimum, 'y' => $maximum],
        ];
    }
}
