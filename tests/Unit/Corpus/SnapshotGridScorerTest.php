<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\GridReference;
use PdfReader\Corpus\GridScore;
use PdfReader\Corpus\SnapshotGridScorer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SnapshotGridScorerTest extends TestCase
{
    private const array TABLE_OF_TODAY = ['stage' => 'TableDetector', 'rows' => 3, 'columns' => 2];

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/grids-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
    }

    public function testFindsTheGridAtTheBoxOfTheReference(): void
    {
        $this->writeGrids('doc', [$this->grid(4, [10, 20, 110, 220], self::TABLE_OF_TODAY)]);

        [$score] = $this->scores([$this->reference('doc', 4)]);

        self::assertTrue($score->isMeasured);
        self::assertTrue($score->isFound());
        self::assertSame(self::TABLE_OF_TODAY, $score->tableOfToday);
    }

    /**
     * @return iterable<string, array{list<float>, bool}>
     */
    public static function boxes(): iterable
    {
        yield 'every side 3 pt off' => [[13.0, 17.0, 113.0, 217.0], true];
        yield 'left side further off' => [[13.1, 20.0, 110.0, 220.0], false];
        yield 'top side further off' => [[10.0, 16.9, 110.0, 220.0], false];
        yield 'right side further off' => [[10.0, 20.0, 113.1, 220.0], false];
        yield 'bottom side further off' => [[10.0, 20.0, 110.0, 223.1], false];
    }

    /**
     * @param list<float> $box
     */
    #[DataProvider('boxes')]
    public function testAGridIsTheSameWhenEverySideDiffersByThreePointsAtMost(array $box, bool $isFound): void
    {
        $this->writeGrids('doc', [$this->grid(4, $box)]);

        [$score] = $this->scores([$this->reference('doc', 4)]);

        self::assertSame($isFound, $score->isFound());
    }

    public function testAGridOfAnotherPageIsNotTheOne(): void
    {
        $this->writeGrids('doc', [$this->grid(5, [10, 20, 110, 220])]);

        [$score] = $this->scores([$this->reference('doc', 4)]);

        self::assertTrue($score->isMeasured);
        self::assertFalse($score->isFound());
        self::assertNull($score->tableOfToday);
    }

    public function testTakesTheNearestGridWithinTheTolerance(): void
    {
        $further = ['stage' => 'TableDetector', 'rows' => 9, 'columns' => 9];
        $this->writeGrids('doc', [$this->grid(4, [12, 20, 110, 220], $further), $this->grid(4, [11, 20, 110, 220], self::TABLE_OF_TODAY)]);

        [$score] = $this->scores([$this->reference('doc', 4)]);

        self::assertSame(self::TABLE_OF_TODAY, $score->tableOfToday);
    }

    public function testAMeasuredGridIsTakenByOneReferenceOnly(): void
    {
        $this->writeGrids('doc', [$this->grid(4, [10, 20, 110, 220])]);

        [$first, $second] = $this->scores([$this->reference('doc', 4), $this->reference('doc', 4)]);

        self::assertTrue($first->isFound());
        self::assertFalse($second->isFound());
    }

    public function testEachOfTwoGridsOfAPageGoesToItsReference(): void
    {
        $other = ['stage' => 'TableDetector', 'rows' => 9, 'columns' => 9];
        $this->writeGrids('doc', [$this->grid(4, [10, 300, 110, 400], $other), $this->grid(4, [10, 20, 110, 220], self::TABLE_OF_TODAY)]);

        [$upper, $lower] = $this->scores([$this->reference('doc', 4), $this->reference('doc', 4, [10.0, 300.0, 110.0, 400.0])]);

        self::assertSame(self::TABLE_OF_TODAY, $upper->tableOfToday);
        self::assertSame($other, $lower->tableOfToday);
    }

    public function testAGridThatCouldNotBeComparedIsFoundAndCountedApart(): void
    {
        $this->writeGrids('doc', [[...$this->grid(4, [10, 20, 110, 220]), 'isNotComparable' => true]]);

        [$score] = $this->scores([$this->reference('doc', 4)]);

        self::assertTrue($score->isFound());
        self::assertFalse($score->isComparable);
        self::assertNull($score->tableOfToday);
    }

    public function testReadsTheTableAndTheRefusalOfTheStageForDrawnGrids(): void
    {
        $table = ['rows' => 10, 'columns' => 4, 'spannedCells' => 3];
        $this->writeGrids('doc', [
            [...$this->grid(4, [10, 20, 110, 220]), 'refusal' => null, 'table' => $table],
            [...$this->grid(5, [10, 20, 110, 220]), 'refusal' => 'Spread'],
        ]);

        [$taken, $left] = $this->scores([$this->reference('doc', 4), $this->reference('doc', 5)]);

        self::assertSame([$table, null], [$taken->tableOfTheGrid, $taken->refusal]);
        self::assertSame([null, 'Spread'], [$left->tableOfTheGrid, $left->refusal]);
    }

    public function testCollectsTheGridsThatATableOfTodayTouchesWithTheirReference(): void
    {
        $wouldBe = ['rows' => 4, 'columns' => 2, 'spannedCells' => 0, 'sameWords' => true, 'wordsOnlyInTheGrid' => [], 'wordsOnlyInTheTables' => []];
        $this->writeGrids('doc', [
            [...$this->grid(4, [10, 300, 110, 400], self::TABLE_OF_TODAY), 'isHalfATable' => true, 'tableCount' => 2, 'wouldBeRefusal' => 'Spread'],
            [...$this->grid(4, [10, 21, 110, 220], self::TABLE_OF_TODAY), 'isHalfATable' => false, 'tableCount' => 1, 'wouldBe' => $wouldBe],
            $this->grid(5, [10, 20, 110, 220]),
        ]);
        $this->writeGrids('older', [$this->grid(1, [10, 20, 110, 220], self::TABLE_OF_TODAY)]);
        $reference = $this->reference('doc', 4);

        [$left, $taken] = $grids = (new SnapshotGridScorer())->collectTouchedGrids($this->directory, [$this->reference('other', 4), $reference]);

        self::assertCount(2, $grids);
        self::assertSame([null, true, null, 'Spread'], [$left->reference, $left->isHalfATable, $left->wouldBe, $left->refusal]);
        self::assertSame([$reference, false, $wouldBe, null], [$taken->reference, $taken->isHalfATable, $taken->wouldBe, $taken->refusal]);
        self::assertSame(['doc', 4, self::TABLE_OF_TODAY], [$taken->documentId, $taken->pdfPage, $taken->tableOfToday]);
        self::assertSame([[2, false], [1, false]], [[$left->tableCount, $left->hasTextInTheTableOfThePageBefore], [$taken->tableCount, $taken->hasTextInTheTableOfThePageBefore]]);
    }

    public function testCollectsAGridWithoutATableWhoseTextStandsInTheTableOfThePageBefore(): void
    {
        $wouldBe = ['rows' => 1, 'columns' => 2, 'spannedCells' => 0, 'sameWords' => false, 'wordsOnlyInTheGrid' => ['a'], 'wordsOnlyInTheTables' => []];
        $this->writeGrids('doc', [
            [...$this->grid(4, [10, 20, 110, 220]), 'isHalfATable' => false, 'tableCount' => 0, 'hasTextInTheTableOfThePageBefore' => true, 'wouldBe' => $wouldBe],
        ]);

        [$grid] = (new SnapshotGridScorer())->collectTouchedGrids($this->directory, []);

        self::assertSame([null, 0, true], [$grid->tableOfToday, $grid->tableCount, $grid->hasTextInTheTableOfThePageBefore]);
    }

    public function testNamesTheDocumentsWithTouchedGridsButWithoutTheComparison(): void
    {
        $this->writeGrids('compared', [[...$this->grid(4, [10, 20, 110, 220], self::TABLE_OF_TODAY), 'isHalfATable' => true, 'tableCount' => 1]]);
        $this->writeGrids('older', [$this->grid(1, [10, 20, 110, 220]), $this->grid(2, [10, 20, 110, 220], self::TABLE_OF_TODAY)]);
        $this->writeGrids('untouched', [$this->grid(1, [10, 20, 110, 220])]);

        self::assertSame(['older'], (new SnapshotGridScorer())->listDocumentsWithoutTheComparison($this->directory));
    }

    public function testOfTwoReferencesAtOneGridTheFirstTakesIt(): void
    {
        $this->writeGrids('doc', [
            [...$this->grid(4, [10, 20, 110, 220], self::TABLE_OF_TODAY), 'isHalfATable' => true, 'tableCount' => 1],
            [...$this->grid(4, [12, 22, 112, 222], self::TABLE_OF_TODAY), 'isHalfATable' => true, 'tableCount' => 1],
        ]);
        $references = [$this->reference('doc', 4), $this->reference('doc', 4, [10.5, 20.0, 110.0, 220.0])];

        $grids = (new SnapshotGridScorer())->collectTouchedGrids($this->directory, $references);

        self::assertSame($references, array_column($grids, 'reference'));
    }

    public function testADocumentWithoutAGridFileIsNotMeasured(): void
    {
        [$score] = $this->scores([$this->reference('doc', 4)]);

        self::assertFalse($score->isMeasured);
        self::assertFalse($score->isFound());
    }

    public function testAGridFileThatIsNoJsonIsNotMeasured(): void
    {
        file_put_contents($this->directory . '/doc.grids.json', 'no json');

        [$score] = $this->scores([$this->reference('doc', 4)]);

        self::assertFalse($score->isMeasured);
    }

    /**
     * @param array{float, float, float, float} $box
     */
    private function reference(string $id, int $page, array $box = [10.0, 20.0, 110.0, 220.0]): GridReference
    {
        return new GridReference($id, $page, $box, 'table', 3, 2, '');
    }

    /**
     * @param list<int|float>                                       $box
     * @param array{stage: string, rows: int, columns: int}|null $table
     *
     * @return array<string, mixed>
     */
    private function grid(int $page, array $box, ?array $table = null): array
    {
        return ['page' => $page, 'box' => $box, 'rows' => 3, 'columns' => 2, 'enclosedCells' => 6, 'tableOfToday' => $table];
    }

    /**
     * @param list<GridReference> $references
     *
     * @return list<GridScore>
     */
    private function scores(array $references): array
    {
        return (new SnapshotGridScorer())->scores($this->directory, $references);
    }

    /**
     * @param list<array<string, mixed>> $grids
     */
    private function writeGrids(string $id, array $grids): void
    {
        file_put_contents($this->directory . '/' . $id . '.grids.json', json_encode($grids, JSON_THROW_ON_ERROR));
    }
}
