<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Document\BlockKind;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Profile\Conventions;

/**
 * The first paragraph of many documents (headings before it do not matter) is the title with the document number on
 * its first line ("Motion betreffend ... nach 23.5123.01 dem Vorbild ..."): it becomes the title, without the number.
 * Anything else leaves the document alone and the page uses the title of the Geschäft.
 *
 * The number and the footnote markers of the title are listed as removed text.
 */
final class TitleExtractor implements OrderedStage
{
    private const MIN_TITLE_LENGTH = 25;
    private const MAX_PARAGRAPH_LENGTH = 300;

    private readonly string $titlePattern;
    private readonly string $anotherNumberPattern;

    public function __construct(Conventions $conventions = new Conventions())
    {
        $number = $conventions->businessNumber();
        $this->titlePattern = '/^(?<title>.+?)\s+(?<numberOfTheTitle>' . $number . ')(?:\s+(?<rest>.+))?$/us';
        $this->anotherNumberPattern = '/^' . $number . '/u';
    }

    /**
     * Needs the first paragraph.
     */
    public function runsAfter(): array
    {
        return [ParagraphBuilder::class];
    }

    public function runsBefore(): array
    {
        return [];
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        $position = $this->positionOfFirstParagraph($draft);
        $first = $position === null ? null : $draft->items[$position]->block;

        if ($first === null || mb_strlen($first->text) > self::MAX_PARAGRAPH_LENGTH) {
            return $draft;
        }

        if (preg_match($this->titlePattern, $first->text, $match) !== 1) {
            return $draft;
        }

        $rest = $match['rest'] ?? '';

        if (preg_match($this->anotherNumberPattern, $rest) === 1) {
            return $draft;
        }

        // The title is plain text in the page head: a footnote marker would show as a stray character there.
        $title = FootnoteMarker::strip(trim($match['title'] . ' ' . $rest));

        if (mb_strlen($title) < self::MIN_TITLE_LENGTH) {
            return $draft;
        }

        $items = $draft->items;
        $pdfPage = $draft->items[$position]->pageIndex + 1;
        unset($items[$position]);

        return $draft
            ->withItems($items)
            ->withTitle($title)
            ->withAddedRemovedTexts([
                new RemovedText($pdfPage, $match['numberOfTheTitle'], RemovalReason::DocumentNumberUnderTheTitle),
                ...StrippedMarkers::ofText($match['title'] . ' ' . $rest, $pdfPage, $this->printedNumbersOfNotes($draft)),
            ]);
    }

    /**
     * @return \Closure(int): string the printed number of the note with a number in the document (the number itself
     *                               when no single note has it)
     */
    private function printedNumbersOfNotes(StructureDraft $draft): \Closure
    {
        $printed = [];

        foreach ($draft->items as $item) {
            $block = $item->block;

            if ($block?->kind === BlockKind::Footnote && $block->number !== null && $block->marker !== null) {
                $printed[$block->number] = $block->marker;
            }
        }

        return static fn(int $number): string => $printed[$number] ?? (string) $number;
    }

    private function positionOfFirstParagraph(StructureDraft $draft): ?int
    {
        foreach ($draft->items as $position => $item) {
            if ($item->block?->kind === BlockKind::Paragraph) {
                return $position;
            }
        }

        return null;
    }
}
