<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Completeness\WordComparison;
use PdfReader\Corpus\StageTrace;
use PdfReader\Corpus\StateWords;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Profile\Profile;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\StructureStage;
use PHPUnit\Framework\TestCase;

final class StageTraceTest extends TestCase
{
    public function testGivesTheWordsAfterEveryStageUnderTheShortNameOfItsClass(): void
    {
        $draft = new StructureDraft([$this->item('eins'), $this->item('zwei'), $this->item('drei')], []);

        $trace = StageTrace::run($draft, [new DropsTheFirstItem(), new KeepsTheDraft()]);

        self::assertSame(['DropsTheFirstItem', 'KeepsTheDraft'], array_column($trace, 'name'));
        self::assertSame(2, $trace[0]['words']->total());
        self::assertSame(0, $trace[0]['words']->countOf('eins'));
        self::assertSame(2, $trace[1]['words']->total());
    }

    public function testTwoStagesOfOneClassAreNumbered(): void
    {
        $draft = new StructureDraft([$this->item('eins')], []);

        $trace = StageTrace::run($draft, [new KeepsTheDraft(), new DropsTheFirstItem(), new KeepsTheDraft()]);

        self::assertSame(['KeepsTheDraft', 'DropsTheFirstItem', 'KeepsTheDraft#2'], array_column($trace, 'name'));
    }

    public function testAnAnonymousStageIsNamedAnonymous(): void
    {
        $stage = new class implements StructureStage {
            public function apply(StructureDraft $draft): StructureDraft
            {
                return $draft;
            }
        };

        $trace = StageTrace::run(new StructureDraft([], []), [$stage, $stage]);

        self::assertSame(['anonymous', 'anonymous#2'], array_column($trace, 'name'));
    }

    public function testAStageWithoutApplyIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        StageTrace::run(new StructureDraft([], []), [new \stdClass()]);
    }

    /**
     * Pages 11 and 12 of the Ratschlag 25.0711.01 of the Grosser Rat Basel-Stadt: the page number remover takes the
     * lines "Seite 11/16" and "Seite 12/16" and nothing else, so the words lost by the first stage are their words.
     */
    public function testThePageNumberRemoverLosesExactlyThePageNumbersOfARealDocument(): void
    {
        $layout = (new PopplerXmlLayoutReader())->read((string) file_get_contents(__DIR__ . '/../../fixtures/layout/ratschlag-25.0711.01-pages-11-12.xml'));

        $trace = StageTrace::run(StructureDraft::fromLayout($layout), Profile::standard()->stages);
        $difference = (new WordComparison())->compare(StateWords::ofLayout($layout), $trace[0]['words']);

        self::assertSame('PageNumberRemover', $trace[0]['name']);
        self::assertCount(\count(Profile::standard()->stages), $trace);
        self::assertSame(6, $difference->lost);
        self::assertEquals([1 => ['Seite' => 1, '11' => 1, '16' => 1], 2 => ['Seite' => 1, '12' => 1, '16' => 1]], $difference->lostByPage);
    }

    public function testEveryStageNamesTheRemovedTextsItAppended(): void
    {
        $draft = new StructureDraft([$this->item('eins')], [], removedTexts: [new RemovedText(1, 'Kopf', RemovalReason::RunningHeaderOrFooter)]);

        $trace = StageTrace::run($draft, [new RemovesTwoTexts(), new KeepsTheDraft()]);

        self::assertSame([
            ['page' => 1, 'text' => '1', 'reason' => 'page-number', 'isLoss' => false],
            ['page' => 2, 'text' => 'Achse', 'reason' => 'text-of-a-graphic', 'isLoss' => true],
        ], $trace[0]['removed'] ?? null);
        self::assertSame([], $trace[1]['removed'] ?? null);
    }

    public function testAStageThatReplacesTheListOfRemovedTextIsRefused(): void
    {
        $draft = new StructureDraft([$this->item('eins')], [], removedTexts: [new RemovedText(1, 'Kopf', RemovalReason::RunningHeaderOrFooter)]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('ReplacesTheRemovedTexts');

        StageTrace::run($draft, [new ReplacesTheRemovedTexts()]);
    }

    public function testADraftWithoutAListOfRemovedTextGivesNoKeyRemoved(): void
    {
        $draft = new class {
            /** @var list<object> */
            public array $items = [];
        };
        $stage = new class {
            public function apply(object $draft): object
            {
                return $draft;
            }
        };

        $trace = StageTrace::run($draft, [$stage]);

        self::assertArrayNotHasKey('removed', $trace[0]);
    }

    private function item(string $text): FlowItem
    {
        return FlowItem::ofLine(new LayoutLine($text, 10.0, false, 100.0, 50.0, 400.0, 12.0), 0, 800.0);
    }
}

final class DropsTheFirstItem implements StructureStage
{
    public function apply(StructureDraft $draft): StructureDraft
    {
        return $draft->withItems(\array_slice($draft->items, 1));
    }
}

final class KeepsTheDraft implements StructureStage
{
    public function apply(StructureDraft $draft): StructureDraft
    {
        return $draft;
    }
}

final class RemovesTwoTexts implements StructureStage
{
    public function apply(StructureDraft $draft): StructureDraft
    {
        return $draft->withAddedRemovedTexts([
            new RemovedText(1, '1', RemovalReason::PageNumber),
            new RemovedText(2, 'Achse', RemovalReason::TextOfAGraphic),
        ]);
    }
}

final class ReplacesTheRemovedTexts implements StructureStage
{
    public function apply(StructureDraft $draft): StructureDraft
    {
        return new StructureDraft($draft->items, $draft->outline, removedTexts: [new RemovedText(1, 'Kopf', RemovalReason::RunningHeaderOrFooter)]);
    }
}
