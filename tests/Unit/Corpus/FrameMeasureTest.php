<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\FrameMeasure;
use PdfReader\Corpus\FrameReference;
use PHPUnit\Framework\TestCase;

final class FrameMeasureTest extends TestCase
{
    public function testAPageIsRightWhenTheEdgesAreWithinTheToleranceAndTheFlagsAreEqual(): void
    {
        $score = (new FrameMeasure())->score($this->reference(100, 900, true, true, false), $this->page([114, 886], true, true, false));

        self::assertTrue($score->isRight);
        self::assertSame('114-886 y y n', $score->measured);
    }

    public function testAnEdgeFurtherAwayThanTheToleranceIsWrong(): void
    {
        $measure = new FrameMeasure();

        self::assertTrue($measure->score($this->reference(100, 900, false, false, false), $this->page([115, 900], false, false, false))->isRight);
        self::assertFalse($measure->score($this->reference(100, 900, false, false, false), $this->page([116, 900], false, false, false))->isRight);
        self::assertFalse($measure->score($this->reference(100, 900, false, false, false), $this->page([100, 884], false, false, false))->isRight);
    }

    public function testEveryFlagMustBeEqual(): void
    {
        $measure = new FrameMeasure();
        $reference = $this->reference(100, 900, true, true, true);

        self::assertFalse($measure->score($reference, $this->page([100, 900], false, true, true))->isRight);
        self::assertFalse($measure->score($reference, $this->page([100, 900], true, false, true))->isRight);
        self::assertFalse($measure->score($reference, $this->page([100, 900], true, true, false))->isRight);
    }

    public function testAPageWithoutAFrameMustBeMeasuredWithoutOne(): void
    {
        $measure = new FrameMeasure();
        $none = new FrameReference('doc', 1, null, null, false, false, false, '- n n n', '');

        self::assertTrue($measure->score($none, $this->page(null, false, false, false))->isRight);
        self::assertFalse($measure->score($none, $this->page([100, 900], false, false, false))->isRight);
        self::assertFalse($measure->score($this->reference(100, 900, false, false, false), $this->page(null, false, false, false))->isRight);
    }

    public function testAMissingPageIsWrong(): void
    {
        $score = (new FrameMeasure())->score($this->reference(100, 900, false, false, false), null);

        self::assertFalse($score->isRight);
        self::assertSame('page missing', $score->measured);
    }

    public function testTellsWhichPartsAreRight(): void
    {
        $score = (new FrameMeasure())->score($this->reference(100, 900, true, true, true), $this->page([100, 900], false, true, true));

        self::assertTrue($score->isFrameRight);
        self::assertFalse($score->isHeaderRight);
        self::assertTrue($score->isFooterRight);
        self::assertTrue($score->isFootnotesRight);
    }

    private function reference(int $top, int $bottom, bool $header, bool $footer, bool $footnotes): FrameReference
    {
        return new FrameReference('doc', 1, $top, $bottom, $header, $footer, $footnotes, 'label', '');
    }

    /**
     * @param array{int, int}|null $frame
     *
     * @return array{frame: array{top: int, bottom: int}|null, header: bool, footer: bool, footnotes: bool}
     */
    private function page(?array $frame, bool $header, bool $footer, bool $footnotes): array
    {
        return ['frame' => $frame === null ? null : ['top' => $frame[0], 'bottom' => $frame[1]], 'header' => $header, 'footer' => $footer, 'footnotes' => $footnotes];
    }
}
