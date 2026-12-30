<?php

declare(strict_types=1);

namespace PdfReader\Profile;

use InvalidArgumentException;
use PdfReader\Structure\AmountText;
use PdfReader\Structure\DrawnGridHeaderRowOpener;
use PdfReader\Structure\DrawnGridHeadingOpener;
use PdfReader\Structure\DrawnGridHeadingRestorer;
use PdfReader\Structure\DrawnGridTableDetector;
use PdfReader\Structure\ExplainingListDetector;
use PdfReader\Structure\ExplainingListFinder;
use PdfReader\Structure\FigureFilter;
use PdfReader\Structure\FigureHintInserter;
use PdfReader\Structure\FootnoteExtractor;
use PdfReader\Structure\GroupedAmountListDetector;
use PdfReader\Structure\GroupedAmountListFinder;
use PdfReader\Structure\HeadingDetector;
use PdfReader\Structure\LineJoiner;
use PdfReader\Structure\ListDetector;
use PdfReader\Structure\MarginGlossExtractor;
use PdfReader\Structure\PageNumberRemover;
use PdfReader\Structure\ParagraphBuilder;
use PdfReader\Structure\QuoteDetector;
use PdfReader\Structure\RotatedLabelReader;
use PdfReader\Structure\StructureStage;
use PdfReader\Structure\TableBuilder;
use PdfReader\Structure\TableDetector;
use PdfReader\Structure\TextCellRegionFinder;
use PdfReader\Structure\TextCellRows;
use PdfReader\Structure\TextCellTableDetector;
use PdfReader\Structure\TableOfContentsDetector;
use PdfReader\Structure\TitleExtractor;
use PdfReader\Structure\VectorFigureStage;
use PdfReader\Structure\AmountGridRows;
use PdfReader\Structure\AmountGridTableDetector;

/**
 * The recipe for one type of PDF: the stages that turn its lines into blocks, in the order they run. The order is
 * knowledge of the profile's author, because the stages depend on each other (see standard()).
 *
 * The stages are shared between the profiles derived from this one and between parse calls, so a stage keeps no state
 * between calls.
 *
 * The name and the version are part of the key of cached results. Whoever changes the stages of a profile gives it
 * another version (or, for a different recipe, another name), see withIdentity().
 */
final readonly class Profile
{
    public const STANDARD_NAME = 'standard';
    public const STANDARD_VERSION = '43';

    /**
     * @param list<StructureStage> $stages      in the order they run
     * @param Conventions          $conventions the words and patterns the stages were built with; the stages get them
     *                                          at their construction, so a profile with other stages must be built
     *                                          with the same object
     *
     * @throws InvalidArgumentException when the name or the version is empty or not valid UTF-8
     */
    public function __construct(
        public string $name,
        public string $version,
        public array $stages,
        public Conventions $conventions = new Conventions(),
    ) {
        if ($name === '' || $version === '') {
            throw new InvalidArgumentException('A profile needs a name and a version: they are part of the cache key.');
        }

        if (!mb_check_encoding($name, 'UTF-8') || !mb_check_encoding($version, 'UTF-8')) {
            throw new InvalidArgumentException('The name and the version of a profile must be valid UTF-8.');
        }
    }

    /**
     * A profile of stages in any order: the stages that say where they belong (OrderedStage) are sorted by their
     * constraints. The result is the valid order that is smallest by the given positions: at each step, of all stages whose
     * predecessors are placed, the one given first goes next. Stages that wait for nobody keep their given order, but a
     * stage without constraints is tied to no neighbour: when B, given after A, must run before A, a plain stage given
     * between A and B ends up before A (and before B), because only A waits. Stages that are no OrderedStage have no constraint and only their given position.
     *
     * @param list<StructureStage> $stages
     *
     * @throws InvalidArgumentException when the name or the version is empty or not valid UTF-8, when a constraint names no
     *                                  stage class, or when the constraints contradict each other (the message names the
     *                                  stages of the cycle)
     */
    public static function fromUnorderedStages(string $name, string $version, array $stages, Conventions $conventions = new Conventions()): self
    {
        return new self($name, $version, StageOrder::sort($stages), $conventions);
    }

    /**
     * The chain that was made for the documents of the Grosser Rat Basel-Stadt. Stages that need the geometry of the
     * lines (footnotes, tables and lists) run before ParagraphBuilder, which turns the remaining lines into paragraph
     * blocks without positions. FootnoteExtractor runs before TableDetector and ListDetector, so that a numbered
     * footnote is never taken for a list item and markers inside table cells are numbered; QuoteDetector marks the
     * lines of quoted texts right after it (the notes of a quoted text are gone by then); AmountGridTableDetector reads the
     * complete drawn grids of tables of amounts, whose lines give the cells; TextCellTableDetector reads the
     * regions of text cells that the column analysis found (a synopsis) as tables before TableDetector sees
     * their lines, and so does GroupedAmountListDetector with the grouped lists of amounts; TableDetector runs before
     * ListDetector, so that the lines of a table never become list items or paragraphs. ExplainingListDetector runs
     * after TableDetector, because it reads the margin numbers of the finished tables. DrawnGridTableDetector runs after
     * all of these: it makes tables of the drawn grids with text that they left. Right before it DrawnGridHeadingOpener gives
     * it the lines of the headings in the cells, and DrawnGridHeadingRestorer makes those that went into no table headings
     * again. The other table stages see such lines only where a table of theirs gets its header row by them and stays the
     * same otherwise: DrawnGridHeaderRowOpener tries that out with these stages before they run. VectorFigureStage runs after
     * the stages that make tables, which carry their box (a table decides over the drawing around it), and before ListDetector
     * and ParagraphBuilder, so that the labels of a graphic never become list items or paragraphs. RotatedLabelReader runs
     * right after it: it needs the finished tables and the graphics to tell a turned label that is read from one that stays
     * out, and it places its notes between the lines before lists and paragraphs are built. FigureHintInserter
     * needs the finished blocks and their pages (it also places the hints of graphics without text), and TitleExtractor
     * the first paragraph.
     *
     * With other conventions the version is the standard version plus a fingerprint of the conventions, so that cached
     * results of other conventions never mix. PageNumberRemover removes page numbers and running
     * headers by the page numbering scheme of the document, and ListDetector ranks the indentation of list items per
     * page (a list then runs over the page breaks, where the pages of a document may have alternating margins).
     * MarginGlossExtractor takes the glosses in the right margin out of the lines they were woven into, before any stage
     * reads the lines.
     */
    public static function standard(Conventions $conventions = new Conventions()): self
    {
        $lineJoiner = new LineJoiner();
        $version = $conventions == new Conventions() ? self::STANDARD_VERSION : self::STANDARD_VERSION . '+' . $conventions->fingerprint();
        $tableStages = [
            new AmountGridTableDetector(new AmountGridRows(new AmountText($conventions), $lineJoiner)),
            new TextCellTableDetector(new TextCellRegionFinder(new TextCellRows($lineJoiner))),
            new GroupedAmountListDetector(new GroupedAmountListFinder(new AmountText($conventions))),
            new TableDetector(new TableBuilder($lineJoiner, $conventions)),
            new ExplainingListDetector(new ExplainingListFinder(new AmountText($conventions))),
        ];

        return new self(self::STANDARD_NAME, $version, [
            new PageNumberRemover($conventions),
            new MarginGlossExtractor($lineJoiner),
            new HeadingDetector($conventions),
            new TableOfContentsDetector($conventions),
            new FootnoteExtractor($lineJoiner),
            new QuoteDetector(),
            new DrawnGridHeaderRowOpener($tableStages),
            ...$tableStages,
            new DrawnGridHeadingOpener(),
            new DrawnGridTableDetector(new AmountText($conventions)),
            new DrawnGridHeadingRestorer($lineJoiner),
            new VectorFigureStage($conventions),
            new RotatedLabelReader($lineJoiner),
            new ListDetector($lineJoiner),
            new ParagraphBuilder($lineJoiner),
            new FigureHintInserter(new FigureFilter()),
            new TitleExtractor($conventions),
        ], $conventions);
    }

    /**
     * The same stages under another name and version: use it after changing the stages, so that results cached for the
     * old recipe are not taken for results of the new one.
     */
    public function withIdentity(string $name, string $version): self
    {
        return new self($name, $version, $this->stages, $this->conventions);
    }

    /**
     * @param class-string<StructureStage> $stageClass the first stage of this class (or a subclass) marks the place
     *
     * @throws InvalidArgumentException when the profile has no stage of that class
     */
    public function withStageInsertedBefore(string $stageClass, StructureStage $newStage): self
    {
        $position = $this->findPositionOfStage($stageClass);

        return $this->withStages([...array_slice($this->stages, 0, $position), $newStage, ...array_slice($this->stages, $position)]);
    }

    /**
     * @param class-string<StructureStage> $stageClass the first stage of this class (or a subclass) marks the place
     *
     * @throws InvalidArgumentException when the profile has no stage of that class
     */
    public function withStageInsertedAfter(string $stageClass, StructureStage $newStage): self
    {
        $position = $this->findPositionOfStage($stageClass) + 1;

        return $this->withStages([...array_slice($this->stages, 0, $position), $newStage, ...array_slice($this->stages, $position)]);
    }

    /**
     * Adds a stage at the place its constraints demand (OrderedStage): behind the last stage it runs after or, when it
     * runs after none, before the first stage it runs before (the end when its constraints name no stage of this profile).
     * The constraints of the stages already in the profile that name the new stage count, too. The other stages keep their
     * order, also where it does not follow their own constraints.
     *
     * @throws InvalidArgumentException when the stage declares no constraint and no stage of the profile names it, or the
     *                                  constraints cannot all hold
     */
    public function withStageOrdered(StructureStage $newStage): self
    {
        $position = StageOrder::findPositionFor($newStage, $this->stages);

        return $this->withStages([...array_slice($this->stages, 0, $position), $newStage, ...array_slice($this->stages, $position)]);
    }

    /**
     * @param class-string<StructureStage> $stageClass the first stage of this class (or a subclass) is replaced
     *
     * @throws InvalidArgumentException when the profile has no stage of that class
     */
    public function withStageReplaced(string $stageClass, StructureStage $newStage): self
    {
        $position = $this->findPositionOfStage($stageClass);

        return $this->withStages([...array_slice($this->stages, 0, $position), $newStage, ...array_slice($this->stages, $position + 1)]);
    }

    /**
     * @param class-string<StructureStage> $stageClass the first stage of this class (or a subclass) is removed
     *
     * @throws InvalidArgumentException when the profile has no stage of that class
     */
    public function withoutStage(string $stageClass): self
    {
        $position = $this->findPositionOfStage($stageClass);

        return $this->withStages([...array_slice($this->stages, 0, $position), ...array_slice($this->stages, $position + 1)]);
    }

    /**
     * @param list<StructureStage> $stages
     */
    private function withStages(array $stages): self
    {
        return new self($this->name, $this->version, $stages, $this->conventions);
    }

    /**
     * @param class-string<StructureStage> $stageClass
     */
    private function findPositionOfStage(string $stageClass): int
    {
        foreach ($this->stages as $position => $stage) {
            if ($stage instanceof $stageClass) {
                return $position;
            }
        }

        throw new InvalidArgumentException(sprintf('The profile "%s" has no stage of class %s.', $this->name, $stageClass));
    }
}
