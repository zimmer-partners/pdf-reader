<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Profile;

use InvalidArgumentException;
use PdfReader\Document\TableCell;
use PdfReader\Profile\Conventions;
use PdfReader\Profile\Profile;
use PdfReader\Structure\AmountGridTableDetector;
use PdfReader\Structure\DocumentStructurer;
use PdfReader\Structure\DrawnGridHeaderRowOpener;
use PdfReader\Structure\DrawnGridHeadingOpener;
use PdfReader\Structure\DrawnGridHeadingRestorer;
use PdfReader\Structure\DrawnGridTableDetector;
use PdfReader\Structure\ExplainingListDetector;
use PdfReader\Structure\FigureHintInserter;
use PdfReader\Structure\FootnoteExtractor;
use PdfReader\Structure\GroupedAmountListDetector;
use PdfReader\Structure\HeadingDetector;
use PdfReader\Structure\LineJoiner;
use PdfReader\Structure\ListDetector;
use PdfReader\Structure\PageNumberRemover;
use PdfReader\Structure\MarginGlossExtractor;
use PdfReader\Structure\ParagraphBuilder;
use PdfReader\Structure\QuoteDetector;
use PdfReader\Structure\RotatedLabelReader;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\StructureStage;
use PdfReader\Structure\TableDetector;
use PdfReader\Structure\TextCellTableDetector;
use PdfReader\Structure\TableOfContentsDetector;
use PdfReader\Structure\TitleExtractor;
use PdfReader\Structure\VectorFigureStage;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\TestCase;

final class ProfileTest extends TestCase
{
    public function testTheStandardProfileRunsTheStagesInTheDocumentedOrder(): void
    {
        self::assertSame([
            PageNumberRemover::class,
            MarginGlossExtractor::class,
            HeadingDetector::class,
            TableOfContentsDetector::class,
            FootnoteExtractor::class,
            QuoteDetector::class,
            DrawnGridHeaderRowOpener::class,
            AmountGridTableDetector::class,
            TextCellTableDetector::class,
            GroupedAmountListDetector::class,
            TableDetector::class,
            ExplainingListDetector::class,
            DrawnGridHeadingOpener::class,
            DrawnGridTableDetector::class,
            DrawnGridHeadingRestorer::class,
            VectorFigureStage::class,
            RotatedLabelReader::class,
            ListDetector::class,
            ParagraphBuilder::class,
            FigureHintInserter::class,
            TitleExtractor::class,
        ], $this->classNamesOf(Profile::standard()));
    }

    public function testTheStandardProfileReadsTheListThatExplainsTheMarginNumbersAsATable(): void
    {
        $layout = LayoutBuilder::layout([LayoutBuilder::page([
            LayoutBuilder::lineWithRuns([['30 Personalaufwand', 85.0, 300.0], ['-6’302.4', 500.0, 560.0], ['-6’492.8', 700.0, 760.0], ['1', 816.0, 824.0]], 300.0),
            LayoutBuilder::lineWithRuns([['31 Sachaufwand', 85.0, 300.0], ['-1’897.2', 500.0, 560.0], ['-1’719.9', 700.0, 760.0], ['2', 816.0, 824.0]], 319.0),
            LayoutBuilder::lineWithRuns([['42 Entgelte', 85.0, 300.0], ['953.4', 515.0, 560.0], ['955.8', 715.0, 760.0]], 338.0),
            LayoutBuilder::lineWithRuns([['Wichtigste Abweichungen (in 1’000 Franken):', 85.0, 366.0]], 500.0),
            LayoutBuilder::lineWithRuns([['1', 85.0, 93.0], ['-190.4 Die Erhöhung betrifft im Wesentlichen die Bera-', 106.0, 816.0]], 519.0),
            LayoutBuilder::lineWithRuns([['tung für den Datenschutz.', 157.0, 502.0]], 538.0),
            LayoutBuilder::lineWithRuns([['2', 85.0, 93.0], ['+177.3 Für die räumliche Zusammenführung.', 106.0, 816.0]], 557.0),
        ])]);

        $blocks = DocumentStructurer::forProfile(Profile::standard())->structure($layout)->blocks;
        $lastRow = $blocks[array_key_last($blocks)]->rows[1] ?? null;

        self::assertSame(
            ['2', '+177.3', 'Für die räumliche Zusammenführung.'],
            array_map(static fn(TableCell $cell): string => $cell->text, $lastRow->cells ?? []),
        );
    }

    public function testRefusesANameThatIsNotValidUtf8(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Profile("a\xB1", '1', []);
    }

    public function testRefusesAVersionThatIsNotValidUtf8(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Profile('custom', "1\xB1", []);
    }

    public function testRefusesAnIdentityThatIsNotValidUtf8InWithIdentity(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Profile::standard()->withIdentity("a\xB1", '1');
    }

    public function testTheStandardProfileHasItsOwnNameAndVersion(): void
    {
        $profile = Profile::standard();

        self::assertSame('standard', $profile->name);
        self::assertSame('43', $profile->version);
    }

    public function testTheStandardProfileCarriesTheDefaultConventionsAndKeepsItsVersion(): void
    {
        $profile = Profile::standard();

        self::assertSame('43', $profile->version);
        self::assertEquals(new Conventions(), $profile->conventions);
        self::assertSame('43', Profile::standard(new Conventions())->version);
    }

    public function testOtherConventionsGiveTheStandardProfileAVersionOfTheirOwn(): void
    {
        $english = Profile::standard(new Conventions(pageWord: 'Page'));
        $swedish = Profile::standard(new Conventions(pageWord: 'Sida'));

        self::assertStringStartsWith('43+', $english->version);
        self::assertNotSame($english->version, $swedish->version);
        self::assertNotSame(Profile::standard()->version, $english->version);
    }

    public function testEveryChangeOfAProfileKeepsItsConventions(): void
    {
        $conventions = new Conventions(pageWord: 'Page');
        $profile = Profile::standard($conventions);
        $stage = new TitleExtractor();

        foreach ([
            $profile->withIdentity('custom', '2'),
            $profile->withStageReplaced(TitleExtractor::class, $stage),
            $profile->withStageInsertedBefore(TitleExtractor::class, $stage),
            $profile->withStageInsertedAfter(TitleExtractor::class, $stage),
            $profile->withoutStage(TitleExtractor::class),
        ] as $changed) {
            self::assertSame($conventions, $changed->conventions);
        }
    }

    public function testTheStandardProfileRemovesPageNumbersByThePageNumberingScheme(): void
    {
        $conventions = new Conventions(pageWord: 'Page');

        self::assertEquals(new PageNumberRemover(), $this->stageOf(Profile::standard(), PageNumberRemover::class));
        self::assertEquals(new PageNumberRemover($conventions), $this->stageOf(Profile::standard($conventions), PageNumberRemover::class));
    }

    public function testInsertsAStageBeforeAnotherOne(): void
    {
        $profile = $this->profileOfThreeStages()->withStageInsertedBefore(SecondTestStage::class, new ExtraTestStage());

        self::assertSame([FirstTestStage::class, ExtraTestStage::class, SecondTestStage::class, ThirdTestStage::class], $this->classNamesOf($profile));
    }

    public function testInsertsAStageAfterAnotherOne(): void
    {
        $profile = $this->profileOfThreeStages()->withStageInsertedAfter(SecondTestStage::class, new ExtraTestStage());

        self::assertSame([FirstTestStage::class, SecondTestStage::class, ExtraTestStage::class, ThirdTestStage::class], $this->classNamesOf($profile));
    }

    public function testInsertsAStageAfterTheLastOne(): void
    {
        $profile = $this->profileOfThreeStages()->withStageInsertedAfter(ThirdTestStage::class, new ExtraTestStage());

        self::assertSame([FirstTestStage::class, SecondTestStage::class, ThirdTestStage::class, ExtraTestStage::class], $this->classNamesOf($profile));
    }

    public function testReplacesAStage(): void
    {
        $profile = $this->profileOfThreeStages()->withStageReplaced(SecondTestStage::class, new ExtraTestStage());

        self::assertSame([FirstTestStage::class, ExtraTestStage::class, ThirdTestStage::class], $this->classNamesOf($profile));
    }

    public function testRemovesAStage(): void
    {
        $profile = $this->profileOfThreeStages()->withoutStage(SecondTestStage::class);

        self::assertSame([FirstTestStage::class, ThirdTestStage::class], $this->classNamesOf($profile));
    }

    public function testLeavesTheOriginalProfileUnchanged(): void
    {
        $original = $this->profileOfThreeStages();

        $original->withoutStage(SecondTestStage::class);
        $original->withStageInsertedBefore(FirstTestStage::class, new ExtraTestStage());

        self::assertSame([FirstTestStage::class, SecondTestStage::class, ThirdTestStage::class], $this->classNamesOf($original));
    }

    public function testRefusesAStageClassThatIsNotInTheProfile(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('has no stage of class');

        $this->profileOfThreeStages()->withoutStage(ExtraTestStage::class);
    }

    public function testKeepsNameAndVersionWhenTheStagesChange(): void
    {
        $profile = $this->profileOfThreeStages()->withoutStage(SecondTestStage::class);

        self::assertSame('test', $profile->name);
        self::assertSame('7', $profile->version);
    }

    public function testTakesANewNameAndVersionForTheSameStages(): void
    {
        $original = $this->profileOfThreeStages();

        $renamed = $original->withIdentity('minutes', '2');

        self::assertSame('minutes', $renamed->name);
        self::assertSame('2', $renamed->version);
        self::assertSame($this->classNamesOf($original), $this->classNamesOf($renamed));
    }

    public function testRefusesAnEmptyName(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Profile('', '1', []);
    }

    public function testRefusesAnEmptyVersion(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Profile('test', '', []);
    }

    private function profileOfThreeStages(): Profile
    {
        return new Profile('test', '7', [new FirstTestStage(), new SecondTestStage(), new ThirdTestStage()]);
    }

    /**
     * @param class-string<StructureStage> $class
     */
    private function stageOf(Profile $profile, string $class): StructureStage
    {
        foreach ($profile->stages as $stage) {
            if ($stage instanceof $class) {
                return $stage;
            }
        }

        self::fail('No stage of class ' . $class);
    }

    /**
     * @return list<class-string>
     */
    private function classNamesOf(Profile $profile): array
    {
        return array_map(static fn(StructureStage $stage): string => $stage::class, $profile->stages);
    }
}

final class FirstTestStage implements StructureStage
{
    public function apply(StructureDraft $draft): StructureDraft
    {
        return $draft;
    }
}

final class SecondTestStage implements StructureStage
{
    public function apply(StructureDraft $draft): StructureDraft
    {
        return $draft;
    }
}

final class ThirdTestStage implements StructureStage
{
    public function apply(StructureDraft $draft): StructureDraft
    {
        return $draft;
    }
}

final class ExtraTestStage implements StructureStage
{
    public function apply(StructureDraft $draft): StructureDraft
    {
        return $draft;
    }
}
