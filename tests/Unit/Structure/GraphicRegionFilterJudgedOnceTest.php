<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Layout\VectorRegion;
use PdfReader\Profile\Conventions;
use PdfReader\Structure\AmountText;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\GraphicRegionFilter;
use PdfReader\Structure\StructureDraft;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\TestCase;

/**
 * The regions of a draft are judged by the first stage that asks; every later one finds its answer in the draft.
 */
final class GraphicRegionFilterJudgedOnceTest extends TestCase
{
    private AmountText $amountText;

    protected function setUp(): void
    {
        $this->amountText = new AmountText(new Conventions());
    }

    public function testJudgesTheRegionsOfADraftNobodyHasAsked(): void
    {
        $draft = $this->draftWithARegionOfLabels();

        $judged = GraphicRegionFilter::judgeRegionsUnlessAlreadyJudged($draft, $this->amountText);

        self::assertSame($draft->vectorRegions, $judged->regionsJudgedAsGraphics, 'three labels do not make text of the region');
        self::assertSame(GraphicRegionFilter::withoutRegionsOfText($draft, $this->amountText), $judged->regionsJudgedAsGraphics);
    }

    public function testKeepsTheAnswerADraftCarries(): void
    {
        $draft = $this->draftWithARegionOfLabels()->withRegionsJudgedAsGraphics([]);

        self::assertSame($draft, GraphicRegionFilter::judgeRegionsUnlessAlreadyJudged($draft, $this->amountText));
    }

    private function draftWithARegionOfLabels(): StructureDraft
    {
        $label = static fn(string $text, float $top): FlowItem => FlowItem::ofLine(
            LayoutBuilder::line($text, $top, 8.0, left: 200.0, right: 300.0, height: 7.0),
            0,
            LayoutBuilder::PAGE_HEIGHT,
        );

        return new StructureDraft(
            [$label('Lenkungsausschuss', 457.0), $label('Co-Projektleitung', 543.0), $label('Szenografie', 707.0)],
            [],
            vectorRegions: [new VectorRegion(0, 445.0, 165.0, 804.0, 682.0, 20, LayoutBuilder::PAGE_HEIGHT)],
        );
    }
}
