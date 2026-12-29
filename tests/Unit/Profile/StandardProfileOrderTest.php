<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Profile;

use PdfReader\Profile\Profile;
use PdfReader\Structure\AmountGridTableDetector;
use PdfReader\Structure\DrawnGridTableDetector;
use PdfReader\Structure\ExplainingListDetector;
use PdfReader\Structure\FigureHintInserter;
use PdfReader\Structure\FootnoteExtractor;
use PdfReader\Structure\GroupedAmountListDetector;
use PdfReader\Structure\QuoteDetector;
use PdfReader\Structure\StructureStage;
use PdfReader\Structure\TableOfContentsDetector;
use PdfReader\Structure\TableDetector;
use PdfReader\Structure\TextCellTableDetector;
use PdfReader\Structure\TitleExtractor;
use PdfReader\Structure\VectorFigureStage;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Proves that the constraints the standard stages declare (OrderedStage) are complete: the stages of the standard
 * profile, given in any order, are sorted into the standard order. The only exceptions are the pairs below, whose order
 * does not matter.
 */
final class StandardProfileOrderTest extends TestCase
{
    private const NUMBER_OF_SHUFFLES = 500;

    /**
     * Pairs of stages with no constraint between them, because the order does not change the result. Each pair was
     * proved by a corpus run (bin/corpus-structure) with the two swapped, on the 8 documents of the library corpus and
     * the 166 of bs-docs: the text, tables and pages of every document were identical. The Quote detector was also moved
     * past all six table and graphic stages at once, with the same result; the table of contents detector was moved to
     * right in front of TableDetector, past the five stages between, with the same result. The quote detector and the one of
     * the drawn grids were swapped on the documents of all corpora (2026-12-29), with the same result. Where an order
     * matters, a stage declares it.
     *
     * @var list<array{class-string<StructureStage>, class-string<StructureStage>}>
     */
    private const PAIRS_OF_ANY_ORDER = [
        [QuoteDetector::class, AmountGridTableDetector::class],
        [QuoteDetector::class, TextCellTableDetector::class],
        [QuoteDetector::class, GroupedAmountListDetector::class],
        [QuoteDetector::class, TableDetector::class],
        [QuoteDetector::class, ExplainingListDetector::class],
        [QuoteDetector::class, DrawnGridTableDetector::class],
        [QuoteDetector::class, VectorFigureStage::class],
        [TextCellTableDetector::class, GroupedAmountListDetector::class],
        [FigureHintInserter::class, TitleExtractor::class],
        [FootnoteExtractor::class, TableOfContentsDetector::class],
        [TableOfContentsDetector::class, QuoteDetector::class],
        [TableOfContentsDetector::class, AmountGridTableDetector::class],
        [TableOfContentsDetector::class, TextCellTableDetector::class],
        [TableOfContentsDetector::class, GroupedAmountListDetector::class],
    ];

    public function testTheStandardStagesInTheirOwnOrderStayInThatOrder(): void
    {
        $standard = Profile::standard();

        self::assertSame($standard->stages, Profile::fromUnorderedStages('test', '1', $standard->stages)->stages);
    }

    public function testTheStandardStagesInAnyOrderAreSortedIntoTheStandardOrderExceptWhereTheOrderIsFree(): void
    {
        $standardStages = Profile::standard()->stages;
        $randomizer = new Randomizer(new Mt19937(20261218));
        $freePairs = $this->freePairsByPositions($standardStages);

        for ($shuffle = 0; $shuffle < self::NUMBER_OF_SHUFFLES; ++$shuffle) {
            $sorted = Profile::fromUnorderedStages('test', '1', $randomizer->shuffleArray($standardStages))->stages;
            $positionOfEachStage = array_flip(array_map(static fn(StructureStage $stage): string => $stage::class, $sorted));

            self::assertCount(count($standardStages), $sorted);

            foreach ($standardStages as $first => $firstStage) {
                foreach (array_slice($standardStages, $first + 1, null, true) as $second => $secondStage) {
                    if (isset($freePairs[$first . '-' . $second])) {
                        continue;
                    }

                    self::assertLessThan(
                        $positionOfEachStage[$secondStage::class],
                        $positionOfEachStage[$firstStage::class],
                        sprintf('%s must run before %s (shuffle %d)', $firstStage::class, $secondStage::class, $shuffle),
                    );
                }
            }
        }
    }

    public function testTheListOfPairsOfAnyOrderIsComplete(): void
    {
        $standardStages = Profile::standard()->stages;
        $randomizer = new Randomizer(new Mt19937(20261218));
        $freePairs = $this->freePairsByPositions($standardStages);
        $seenInBothOrders = [];

        for ($shuffle = 0; $shuffle < self::NUMBER_OF_SHUFFLES; ++$shuffle) {
            $sorted = Profile::fromUnorderedStages('test', '1', $randomizer->shuffleArray($standardStages))->stages;
            $positionOfEachStage = array_flip(array_map(static fn(StructureStage $stage): string => $stage::class, $sorted));

            foreach (array_keys($freePairs) as $key) {
                [$first, $second] = array_map(intval(...), explode('-', $key));
                $isInStandardOrder = $positionOfEachStage[$standardStages[$first]::class] < $positionOfEachStage[$standardStages[$second]::class];
                $seenInBothOrders[$key][$isInStandardOrder ? 'standard' : 'reversed'] = true;
            }
        }

        foreach (array_keys($freePairs) as $key) {
            self::assertCount(2, $seenInBothOrders[$key], 'The pair ' . $key . ' is constrained after all: take it off the list.');
        }
    }

    /**
     * @param list<StructureStage> $standardStages
     *
     * @return array<string, true> the positions of the pairs, "first-second" with first < second
     */
    private function freePairsByPositions(array $standardStages): array
    {
        $positions = [];

        foreach ($standardStages as $position => $stage) {
            $positions[$stage::class] = $position;
        }

        $pairs = [];

        foreach (self::PAIRS_OF_ANY_ORDER as [$firstClass, $secondClass]) {
            $pairs[min($positions[$firstClass], $positions[$secondClass]) . '-' . max($positions[$firstClass], $positions[$secondClass])] = true;
        }

        return $pairs;
    }
}
