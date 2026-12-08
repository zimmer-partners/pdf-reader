<?php

declare(strict_types=1);

namespace PdfReader\Profile;

use InvalidArgumentException;
use PdfReader\Structure\FigureFilter;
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
use PdfReader\Structure\StructureStage;
use PdfReader\Structure\TableBuilder;
use PdfReader\Structure\TableDetector;
use PdfReader\Structure\TableOfContentsDetector;
use PdfReader\Structure\TitleExtractor;
use PdfReader\Structure\VectorFigureStage;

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
    public const STANDARD_VERSION = '2';

    /**
     * @param list<StructureStage> $stages      in the order they run
     * @param Conventions          $conventions the words and patterns the stages were built with; the stages get them
     *                                          at their construction, so a profile with other stages must be built
     *                                          with the same object
     * @param ColumnReading        $columnReading how the layout reader finds text columns; the version of a profile
     *                                          that reads measured columns must say so (see standard())
     * @param PageNumberReading    $pageNumberReading how page numbers and running headers are found: by the numbering
     *                                          scheme of the document (the default) or by pattern (the reading of
     *                                          release 1.0.0, removed in 2.0); the version of a profile that reads
     *                                          by pattern must say so (see standard())
     *
     * @throws InvalidArgumentException when the name or the version is empty or not valid UTF-8
     */
    public function __construct(
        public string $name,
        public string $version,
        public array $stages,
        public Conventions $conventions = new Conventions(),
        public ColumnReading $columnReading = ColumnReading::Splitter,
        public PageNumberReading $pageNumberReading = PageNumberReading::NumberingScheme,
    ) {
        if ($name === '' || $version === '') {
            throw new InvalidArgumentException('A profile needs a name and a version: they are part of the cache key.');
        }

        if (!mb_check_encoding($name, 'UTF-8') || !mb_check_encoding($version, 'UTF-8')) {
            throw new InvalidArgumentException('The name and the version of a profile must be valid UTF-8.');
        }
    }

    /**
     * The chain that was made for the documents of the Grosser Rat Basel-Stadt. Stages that need the geometry of the
     * lines (footnotes, tables and lists) run before ParagraphBuilder, which turns the remaining lines into paragraph
     * blocks without positions. FootnoteExtractor runs before TableDetector and ListDetector, so that a numbered
     * footnote is never taken for a list item and markers inside table cells are numbered; QuoteDetector marks the
     * lines of quoted texts right after it (the notes of a quoted text are gone by then); TableDetector runs before
     * ListDetector, so that the lines of a table never become list items or paragraphs. VectorFigureStage runs after
     * TableDetector, whose tables carry their box (a table decides over the drawing around it), and before ListDetector
     * and ParagraphBuilder, so that the labels of a graphic never become list items or paragraphs. FigureHintInserter
     * needs the finished blocks and their pages (it also places the hints of graphics without text), and TitleExtractor
     * the first paragraph.
     *
     * With other conventions the version is the standard version plus a fingerprint of the conventions, so that cached
     * results of other conventions never mix; measured columns add "+columns-measured" and the old pattern reading of page numbers adds
     * "+page-numbers-pattern" (in this order) for the same reason. The standard reading of page numbers is the
     * numbering scheme: it runs PageNumberRemover in the place of RunningHeaderRemover and ListDetector ranks the
     * indentation of list items per page (a list then runs over the page breaks, where the pages of a document may have
     * alternating margins); with PageNumberReading::Pattern the other chain of release 1.0.0 runs, the other stages stay.
     */
    public static function standard(
        Conventions $conventions = new Conventions(),
        ColumnReading $columnReading = ColumnReading::Splitter,
        PageNumberReading $pageNumberReading = PageNumberReading::NumberingScheme,
    ): self {
        $lineJoiner = new LineJoiner();
        $version = $conventions == new Conventions() ? self::STANDARD_VERSION : self::STANDARD_VERSION . '+' . $conventions->fingerprint();

        if ($columnReading === ColumnReading::Measured) {
            $version .= '+columns-measured';
        }

        if ($pageNumberReading === PageNumberReading::Pattern) {
            $version .= '+page-numbers-pattern';
        }

        return new self(self::STANDARD_NAME, $version, [
            $pageNumberReading === PageNumberReading::NumberingScheme ? new PageNumberRemover($conventions) : new RunningHeaderRemover($conventions),
            new HeadingDetector($conventions),
            new TableOfContentsDetector($conventions),
            new FootnoteExtractor($lineJoiner),
            new QuoteDetector(),
            new TableDetector(new TableBuilder($lineJoiner, $conventions)),
            new VectorFigureStage(),
            new ListDetector(
                $lineJoiner,
                indentationRanking: $pageNumberReading === PageNumberReading::NumberingScheme ? ListIndentationRanking::PerPage : ListIndentationRanking::PerList,
            ),
            new ParagraphBuilder($lineJoiner),
            new FigureHintInserter(new FigureFilter()),
            new TitleExtractor($conventions),
        ], $conventions, $columnReading, $pageNumberReading);
    }

    /**
     * The same stages under another name and version: use it after changing the stages, so that results cached for the
     * old recipe are not taken for results of the new one.
     */
    public function withIdentity(string $name, string $version): self
    {
        return new self($name, $version, $this->stages, $this->conventions, $this->columnReading, $this->pageNumberReading);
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
        return new self($this->name, $this->version, $stages, $this->conventions, $this->columnReading, $this->pageNumberReading);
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
