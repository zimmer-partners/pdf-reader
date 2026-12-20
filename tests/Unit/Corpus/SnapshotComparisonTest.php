<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\DocumentCounts;
use PdfReader\Corpus\SnapshotComparison;
use PdfReader\Corpus\SnapshotSummary;
use PdfReader\Corpus\Violation;
use PHPUnit\Framework\TestCase;

final class SnapshotComparisonTest extends TestCase
{
    public function testNothingChangedMeansNoChangesAndNoViolations(): void
    {
        $summary = new SnapshotSummary(['26.5151.02' => $this->counts(['paragraphs' => 5])]);

        $result = (new SnapshotComparison())->compare($summary, $summary);

        self::assertSame(1, $result->unchanged);
        self::assertSame([], $result->changes);
        self::assertSame([], $result->violations);
    }

    public function testListsTheChangedCountsWithTheirSign(): void
    {
        $base = new SnapshotSummary(['26.5151.02' => $this->counts(['headings' => 3, 'footnotes' => 0, 'characters' => 1000])]);
        $head = new SnapshotSummary(['26.5151.02' => $this->counts(['headings' => 7, 'footnotes' => 13, 'characters' => 1000])]);

        $result = (new SnapshotComparison())->compare($base, $head);

        self::assertSame(0, $result->unchanged);
        self::assertSame('26.5151.02', $result->changes[0]->id);
        self::assertSame(['headings' => 4, 'footnotes' => 13], $result->changes[0]->deltas);
        self::assertSame([], $result->violations, 'headings and footnotes are no guardrail');
    }

    public function testAFurtherViolationIsReportedAndCanBeAccepted(): void
    {
        $summary = new SnapshotSummary(['a' => $this->counts(['paragraphs' => 5])]);
        $further = [new Violation('words', 'a', 'lost words 5 -> 9 (worst step: reading)')];

        $reported = (new SnapshotComparison())->compare($summary, $summary, [], $further);
        $accepted = (new SnapshotComparison())->compare($summary, $summary, ['words' => ['a']], $further);

        self::assertSame($further, $reported->violations);
        self::assertSame([[], 1], [$accepted->violations, $accepted->accepted]);
    }

    public function testAChangedNumberOfTablesIsAViolation(): void
    {
        $result = (new SnapshotComparison())->compare(
            new SnapshotSummary(['26.1326.01' => $this->counts(['tables' => 3])]),
            new SnapshotSummary(['26.1326.01' => $this->counts(['tables' => 2])]),
        );

        self::assertSame('tables', $result->violations[0]->kind);
        self::assertSame('26.1326.01', $result->violations[0]->id);
        self::assertSame('tables 3 -> 2', $result->violations[0]->detail);
    }

    public function testAChangedNumberOfFigureOrGraphicHintsIsAViolation(): void
    {
        $result = (new SnapshotComparison())->compare(
            new SnapshotSummary(['25.0711.01' => $this->counts(['figures' => 9, 'graphics' => 3])]),
            new SnapshotSummary(['25.0711.01' => $this->counts(['figures' => 9, 'graphics' => 1])]),
        );

        self::assertSame('hints', $result->violations[0]->kind);
        self::assertSame('graphic hints 3 -> 1', $result->violations[0]->detail);
    }

    public function testLosingTextIsAViolationOnlyAboveBothLimits(): void
    {
        $compare = static fn(int $before, int $after): array => (new SnapshotComparison())->compare(
            new SnapshotSummary(['a.1000.01' => new DocumentCounts(['blocks' => 1, 'characters' => $before])]),
            new SnapshotSummary(['a.1000.01' => new DocumentCounts(['blocks' => 1, 'characters' => $after])]),
        )->violations;

        self::assertSame([], $compare(1000, 850), '150 characters are under the limit');
        self::assertSame([], $compare(10000, 9750), '250 characters are 2.5 %');
        self::assertSame([], $compare(1000, 1500), 'more text is no violation');
        self::assertSame('text', $compare(1000, 700)[0]->kind);
        self::assertSame('text 1000 -> 700 characters (-30.0 %)', $compare(1000, 700)[0]->detail);
    }

    public function testADocumentThatCannotBeStructuredAnyMoreIsBroken(): void
    {
        $result = (new SnapshotComparison())->compare(
            new SnapshotSummary(['22.5123.03' => $this->counts(['paragraphs' => 5]), '23.5123.03' => $this->counts(['paragraphs' => 5])]),
            new SnapshotSummary(['22.5123.03' => new DocumentCounts([], true), '23.5123.03' => new DocumentCounts(['blocks' => 0])]),
        );

        self::assertSame(['broken', 'broken'], array_map(static fn($violation): string => $violation->kind, $result->violations));
        self::assertSame(['cannot be structured', 'no blocks left'], array_map(static fn($violation): string => $violation->detail, $result->violations));
    }

    public function testAFailedDocumentThatStaysFailedIsUnchangedAndOneThatWorksAgainIsNoViolation(): void
    {
        $result = (new SnapshotComparison())->compare(
            new SnapshotSummary(['22.5123.03' => new DocumentCounts([], true), '23.5123.03' => new DocumentCounts([], true)]),
            new SnapshotSummary(['22.5123.03' => new DocumentCounts([], true), '23.5123.03' => $this->counts(['paragraphs' => 4])]),
        );

        self::assertSame(1, $result->unchanged);
        self::assertSame([], $result->violations);
        self::assertSame('23.5123.03', $result->changes[0]->id);
    }

    public function testDocumentsThatAreOnlyOnOneSide(): void
    {
        $result = (new SnapshotComparison())->compare(
            new SnapshotSummary(['22.5123.03' => $this->counts([]), '23.5123.03' => $this->counts([])]),
            new SnapshotSummary(['23.5123.03' => $this->counts([]), '24.5311.02' => $this->counts([])]),
        );

        self::assertSame(['24.5311.02'], $result->onlyInHead);
        self::assertSame('broken', $result->violations[0]->kind);
        self::assertSame('missing in the head snapshot', $result->violations[0]->detail);
    }

    public function testAcceptsAKindForOneDocumentOnly(): void
    {
        $base = new SnapshotSummary(['26.1326.01' => $this->counts(['tables' => 3]), '25.0711.01' => $this->counts(['tables' => 4])]);
        $head = new SnapshotSummary(['26.1326.01' => $this->counts(['tables' => 2]), '25.0711.01' => $this->counts(['tables' => 5])]);

        $result = (new SnapshotComparison())->compare($base, $head, ['tables' => ['26.1326.01']]);

        self::assertSame(['25.0711.01'], array_map(static fn($violation): string => $violation->id, $result->violations));
        self::assertSame(1, $result->accepted);
    }

    /**
     * @param array<string, int> $overrides
     */
    private function counts(array $overrides): DocumentCounts
    {
        $counts = array_fill_keys(DocumentCounts::KINDS, 0);
        $counts['blocks'] = 10;

        return new DocumentCounts($overrides + $counts);
    }
}
