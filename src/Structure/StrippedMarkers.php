<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Document\BlockKind;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\TocEntry;

/**
 * The entries of the list of removed text for the footnote markers that a heading, a contents entry or the title loses
 * when its markers are stripped: one entry per marker, its printed number on the PDF page of the item.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class StrippedMarkers
{
    /**
     * The markers of a heading or of the entries of a table of contents; none for an item of another kind.
     *
     * @return list<RemovedText>
     */
    public static function ofHeadingOrContents(FlowItem $item): array
    {
        $removed = [];

        foreach (self::textsOfHeadingOrContents($item) as $text) {
            array_push($removed, ...self::ofText($text, $item->pageIndex + 1));
        }

        return $removed;
    }

    /**
     * The texts that can carry markers of a heading (its text) or of a table of contents (the titles of its entries);
     * none for an item of another kind.
     *
     * @return list<string>
     */
    public static function textsOfHeadingOrContents(FlowItem $item): array
    {
        $block = $item->block;

        return match ($block?->kind) {
            BlockKind::Heading => [$block->text],
            BlockKind::TableOfContents => array_map(static fn(TocEntry $entry): string => $entry->title, $block->entries),
            default => [],
        };
    }

    /**
     * @param \Closure(int): string|null $printedNumberOf the printed number of a marker's number, as it is when null
     *
     * @return list<RemovedText>
     */
    public static function ofText(string $text, int $pdfPage, ?\Closure $printedNumberOf = null): array
    {
        $removed = [];

        FootnoteMarker::replace($text, static function (int $number) use (&$removed, $pdfPage, $printedNumberOf): string {
            $printed = $printedNumberOf === null ? (string) $number : $printedNumberOf($number);
            $removedText = RemovedText::tryToList($pdfPage, $printed, RemovalReason::FootnoteMarkerOfAHeading);

            if ($removedText !== null) {
                $removed[] = $removedText;
            }

            return '';
        });

        return $removed;
    }
}
