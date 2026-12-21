<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Completeness\WordBag;
use PdfReader\Corpus\StepFold;
use PHPUnit\Framework\TestCase;

final class StepFoldTest extends TestCase
{
    public function testADocumentIsListedWhenALaterStateCarriesItsRemovedText(): void
    {
        $steps = new StepFold(WordBag::fromTexts([1 => 'Der Rat 1']));

        $steps->add(['name' => 'reading', 'words' => WordBag::fromTexts([1 => 'Der Rat 1'])]);
        self::assertFalse($steps->isListed);
        $steps->add(['name' => 'PageNumberRemover', 'words' => WordBag::fromTexts([1 => 'Der Rat']), 'removed' => [
            ['page' => 1, 'text' => '1', 'reason' => 'page-number', 'isLoss' => false],
        ]]);

        self::assertTrue($steps->isListed);
        self::assertSame([
            ['name' => 'reading', 'lost' => 0, 'surplus' => 0, 'onPurpose' => 0, 'withReason' => 0],
            ['name' => 'PageNumberRemover', 'lost' => 0, 'surplus' => 0, 'onPurpose' => 1, 'withReason' => 0],
        ], $steps->rows());
        self::assertSame([['page' => 1, 'text' => '1', 'reason' => 'page-number', 'isLoss' => false]], $steps->entries);
        self::assertSame(1, $steps->wordsRemovedOnPurpose->total());
        self::assertSame(2, $steps->lastWords->total());
    }

    public function testADocumentWithoutRemovedTextHasThePlainRows(): void
    {
        $steps = new StepFold(WordBag::fromTexts([1 => 'Der Rat 1']));

        $steps->add(['name' => 'PageNumberRemover', 'words' => WordBag::fromTexts([1 => 'Der Rat'])]);

        self::assertFalse($steps->isListed);
        self::assertSame([['name' => 'PageNumberRemover', 'lost' => 1, 'surplus' => 0]], $steps->rows());
    }

    public function testAStageThatMovesAWordFarFromItsPageLosesIt(): void
    {
        $steps = new StepFold(WordBag::fromTexts([2 => 'Das Haus', 40 => 'Ende']));

        $steps->add(['name' => 'reading', 'words' => WordBag::fromTexts([2 => 'Das Haus', 40 => 'Ende'])]);
        $steps->add(['name' => 'TableDetector', 'words' => WordBag::fromTexts([2 => 'Das', 40 => 'Ende Haus'])]);

        self::assertSame(['name' => 'TableDetector', 'lost' => 1, 'surplus' => 1], $steps->rows()[1]);
    }

    public function testAWordCutIntoLettersIsNotReconciledByALetterOfAFarPage(): void
    {
        // Point 7 of the open points: "Rast" spaced out on page 1 needs the "s" that "Berg s" takes; the "s" of page 9 is too far.
        $steps = new StepFold(WordBag::fromTexts([1 => 'Bergs Rast']));

        $steps->add(['name' => 'reading', 'words' => WordBag::fromTexts([1 => 'Berg s R a t', 9 => 's'])]);

        self::assertSame(1, $steps->rows()[0]['lost']);
    }
}
