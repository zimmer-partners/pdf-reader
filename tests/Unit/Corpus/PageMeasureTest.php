<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\PageMeasure;
use PdfReader\Corpus\PageReference;
use PHPUnit\Framework\TestCase;

final class PageMeasureTest extends TestCase
{
    public function testANumberIsRightWhenTheSchemeFoundThatNumber(): void
    {
        $score = (new PageMeasure())->score($this->reference(PageReference::NUMBER, [5]), ['numbers' => [5], 'linesLeft' => []]);

        self::assertSame('5', $score->measured);
        self::assertTrue($score->isRight);
    }

    public function testAWrongNumberIsWrong(): void
    {
        self::assertFalse((new PageMeasure())->score($this->reference(PageReference::NUMBER, [5]), ['numbers' => [6], 'linesLeft' => []])->isRight);
    }

    public function testNoNumberIsRightForAPageWithoutOne(): void
    {
        $measure = new PageMeasure();

        self::assertTrue($measure->score($this->reference(PageReference::NONE, []), ['numbers' => [], 'linesLeft' => []])->isRight);
        self::assertSame('-', $measure->score($this->reference(PageReference::NONE, []), ['numbers' => [], 'linesLeft' => []])->measured);
        self::assertFalse($measure->score($this->reference(PageReference::NONE, []), ['numbers' => [9], 'linesLeft' => []])->isRight);
    }

    public function testASpreadNeedsBothNumbers(): void
    {
        $measure = new PageMeasure();
        $reference = $this->reference(PageReference::SPREAD, [12, 13]);

        self::assertTrue($measure->score($reference, ['numbers' => [12, 13], 'linesLeft' => []])->isRight);
        self::assertSame('12+13', $measure->score($reference, ['numbers' => [12, 13], 'linesLeft' => []])->measured);
        self::assertFalse($measure->score($reference, ['numbers' => [13], 'linesLeft' => []])->isRight);
    }

    public function testASpreadHalfWithoutNumberExpectsNoNumberOnThatHalf(): void
    {
        $measure = new PageMeasure();
        $onRight = $this->reference(PageReference::SPREAD, [null, 1], '-+1');

        $score = $measure->score($onRight, ['numbers' => [1], 'sides' => [1], 'linesLeft' => []]);
        self::assertTrue($score->isRight);
        self::assertSame('-+1', $score->measured);
        self::assertFalse($measure->score($onRight, ['numbers' => [1], 'sides' => [0], 'linesLeft' => []])->isRight);
        self::assertFalse($measure->score($onRight, ['numbers' => [7, 1], 'sides' => [0, 1], 'linesLeft' => []])->isRight);

        $onLeft = $this->reference(PageReference::SPREAD, [2, null], '2+-');
        self::assertTrue($measure->score($onLeft, ['numbers' => [2], 'sides' => [0], 'linesLeft' => []])->isRight);
        self::assertFalse($measure->score($onLeft, ['numbers' => [2], 'sides' => [1], 'linesLeft' => []])->isRight);
    }

    public function testASpreadWithoutNumbersOnBothHalvesReadsAsTwoDashes(): void
    {
        $score = (new PageMeasure())->score($this->reference(PageReference::SPREAD, [null, null], '-+-'), ['numbers' => [], 'sides' => [], 'linesLeft' => []]);

        self::assertTrue($score->isRight);
        self::assertSame('-+-', $score->measured);
    }

    public function testAMissingPageIsWrong(): void
    {
        $score = (new PageMeasure())->score($this->reference(PageReference::NUMBER, [5]), null);

        self::assertSame('page missing', $score->measured);
        self::assertFalse($score->isRight);
    }

    /**
     * @param list<int|null> $numbers
     */
    private function reference(string $kind, array $numbers, ?string $label = null): PageReference
    {
        return new PageReference('doc', 1, $kind, $numbers, $label ?? ($numbers === [] ? '-' : implode('+', $numbers)), '');
    }
}
