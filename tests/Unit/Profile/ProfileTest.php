<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Profile;

use InvalidArgumentException;
use PdfReader\Profile\ColumnReading;
use PdfReader\Profile\Conventions;
use PdfReader\Profile\PageNumberReading;
use PdfReader\Profile\Profile;
use PdfReader\Structure\FigureHintInserter;
use PdfReader\Structure\FootnoteExtractor;
use PdfReader\Structure\HeadingDetector;
use PdfReader\Structure\LineJoiner;
use PdfReader\Structure\ListDetector;
use PdfReader\Structure\ListIndentationRanking;
use PdfReader\Structure\PageNumberRemover;
use PdfReader\Structure\ParagraphBuilder;
use PdfReader\Structure\QuoteDetector;
use PdfReader\Structure\RunningHeaderRemover;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\StructureStage;
use PdfReader\Structure\TableDetector;
use PdfReader\Structure\TableOfContentsDetector;
use PdfReader\Structure\TitleExtractor;
use PdfReader\Structure\VectorFigureStage;
use PHPUnit\Framework\TestCase;

final class ProfileTest extends TestCase
{
    public function testTheStandardProfileRunsTheStagesInTheDocumentedOrder(): void
    {
        self::assertSame([
            PageNumberRemover::class,
            HeadingDetector::class,
            TableOfContentsDetector::class,
            FootnoteExtractor::class,
            QuoteDetector::class,
            TableDetector::class,
            VectorFigureStage::class,
            ListDetector::class,
            ParagraphBuilder::class,
            FigureHintInserter::class,
            TitleExtractor::class,
        ], $this->classNamesOf(Profile::standard()));
    }

    public function testTheNumberingSchemeReadingReplacesOnlyTheRunningHeaderStage(): void
    {
        $pattern = $this->classNamesOf(Profile::standard(pageNumberReading: PageNumberReading::Pattern));
        $scheme = $this->classNamesOf(Profile::standard());

        self::assertSame(PageNumberRemover::class, $scheme[0]);
        self::assertSame(array_slice($pattern, 1), array_slice($scheme, 1));
    }

    public function testOnlyTheNumberingSchemeReadingRanksTheIndentationOfListsPerPage(): void
    {
        self::assertEquals(new ListDetector(new LineJoiner()), $this->stageOf(Profile::standard(pageNumberReading: PageNumberReading::Pattern), ListDetector::class));
        self::assertEquals(
            new ListDetector(new LineJoiner(), ListIndentationRanking::PerPage),
            $this->stageOf(Profile::standard(), ListDetector::class),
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
        self::assertSame('2', $profile->version);
    }

    public function testTheStandardProfileCarriesTheDefaultConventionsAndKeepsItsVersion(): void
    {
        $profile = Profile::standard();

        self::assertSame('2', $profile->version);
        self::assertEquals(new Conventions(), $profile->conventions);
        self::assertSame('2', Profile::standard(new Conventions())->version);
    }

    public function testOtherConventionsGiveTheStandardProfileAVersionOfTheirOwn(): void
    {
        $english = Profile::standard(new Conventions(pageWord: 'Page'));
        $swedish = Profile::standard(new Conventions(pageWord: 'Sida'));

        self::assertStringStartsWith('2+', $english->version);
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

    public function testTheStandardProfileReadsColumnsWithTheSplitterAndKeepsItsVersion(): void
    {
        $profile = Profile::standard();

        self::assertSame(ColumnReading::Splitter, $profile->columnReading);
        self::assertSame('2', $profile->version);
        self::assertSame(ColumnReading::Splitter, (new Profile('test', '1', []))->columnReading);
    }

    public function testMeasuredColumnsGiveTheStandardProfileAVersionOfItsOwn(): void
    {
        self::assertSame('2+columns-measured', Profile::standard(columnReading: ColumnReading::Measured)->version);
    }

    public function testMeasuredColumnsAndOtherConventionsJoinTheirVersionParts(): void
    {
        $conventions = new Conventions(pageWord: 'Page');

        self::assertSame(
            '2+' . $conventions->fingerprint() . '+columns-measured',
            Profile::standard($conventions, ColumnReading::Measured)->version,
        );
    }

    public function testEveryChangeOfAProfileKeepsItsColumnReading(): void
    {
        $profile = Profile::standard(columnReading: ColumnReading::Measured);
        $stage = new TitleExtractor();

        foreach ([
            $profile->withIdentity('custom', '2'),
            $profile->withStageReplaced(TitleExtractor::class, $stage),
            $profile->withStageInsertedBefore(TitleExtractor::class, $stage),
            $profile->withStageInsertedAfter(TitleExtractor::class, $stage),
            $profile->withoutStage(TitleExtractor::class),
        ] as $changed) {
            self::assertSame(ColumnReading::Measured, $changed->columnReading);
        }
    }

    public function testTheStandardProfileReadsPageNumbersByTheNumberingScheme(): void
    {
        $profile = Profile::standard();

        self::assertSame(PageNumberReading::NumberingScheme, $profile->pageNumberReading);
        self::assertSame('2', $profile->version);
        self::assertSame(PageNumberReading::NumberingScheme, (new Profile('test', '1', []))->pageNumberReading);
    }

    public function testTheOldPatternReadingGivesTheStandardProfileAVersionOfItsOwn(): void
    {
        self::assertSame('2+page-numbers-pattern', Profile::standard(pageNumberReading: PageNumberReading::Pattern)->version);
    }

    public function testTheVersionPartsOfColumnsConventionsAndPageNumbersAreJoinedInOneOrder(): void
    {
        $conventions = new Conventions(pageWord: 'Page');

        self::assertSame(
            '2+columns-measured+page-numbers-pattern',
            Profile::standard(columnReading: ColumnReading::Measured, pageNumberReading: PageNumberReading::Pattern)->version,
        );
        self::assertSame(
            '2+' . $conventions->fingerprint() . '+columns-measured+page-numbers-pattern',
            Profile::standard($conventions, ColumnReading::Measured, PageNumberReading::Pattern)->version,
        );
    }

    public function testEveryChangeOfAProfileKeepsItsPageNumberReading(): void
    {
        $profile = Profile::standard(pageNumberReading: PageNumberReading::Pattern);
        $stage = new TitleExtractor();

        foreach ([
            $profile->withIdentity('custom', '2'),
            $profile->withStageReplaced(TitleExtractor::class, $stage),
            $profile->withStageInsertedBefore(TitleExtractor::class, $stage),
            $profile->withStageInsertedAfter(TitleExtractor::class, $stage),
            $profile->withoutStage(TitleExtractor::class),
        ] as $changed) {
            self::assertSame(PageNumberReading::Pattern, $changed->pageNumberReading);
        }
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
