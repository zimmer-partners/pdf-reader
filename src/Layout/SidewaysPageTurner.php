<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Makes the page that pdftohtml would have delivered if the text of the sheet were set upright: the rotated words become
 * fragments (TurnedTextBuilder), and the upright text of the sheet keeps its place at the edge (SheetFurniture).
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class SidewaysPageTurner implements SheetTurner
{
    public function turn(DrawnPage $sheet, array $readableUprightFragments, array $rotatedWords): ?TurnedPage
    {
        $turn = SidewaysSheet::findTurn($sheet->page->width, $sheet->page->height, $readableUprightFragments, $rotatedWords);

        if ($turn === null) {
            return null;
        }

        $turnedText = TurnedTextBuilder::build($rotatedWords, $turn, $readableUprightFragments);
        $fragments = [...SheetFurniture::place($readableUprightFragments, $turn, $turnedText->fragments), ...$turnedText->fragments];
        // Later steps rely on an order close to the reading order.
        usort($fragments, static fn(TextFragment $a, TextFragment $b): int => [$a->top, $a->left] <=> [$b->top, $b->left]);
        $texts = array_map(static fn(TextFragment $fragment): string => $fragment->text, $fragments);
        $page = new PageFragments($turn->pageWidth(), $turn->pageHeight(), $fragments);

        return new TurnedPage(new DrawnPage($page, $texts), $turn, $turnedText->wordsLeftOut);
    }
}
