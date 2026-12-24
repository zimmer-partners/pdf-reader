<?php

declare(strict_types=1);

namespace PdfReader\Completeness;

use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\RotatedWord;

/**
 * The pages whose text layer the layout reading did not see: pdftotext holds a clear amount of text on them and the
 * layout, together with the text the reader listed as removed on that page and the rotated words it hands on to the
 * structuring, almost none (a scan with an invisible text layer). Measured on the 5499 pages of the four corpora
 * (2026-12-21): ordinary pages hold at least 0.81 of the characters of pdftotext in the layout, scan pages at most
 * 0.015 (a stamp beside the scan); nothing lies between.
 *
 * The text of pdftotext must also read as words: the OCR layer of a scanned map or picture is noise ("^", "•", "-^y,",
 * "<g") and would become paragraphs of rubbish. A page counts only when enough of its characters stand in words
 * (MIN_SHARE_OF_CHARACTERS_IN_WORDS).
 *
 * Page i of the layout (index from 0) is PDF page i + 1 and the i-th text between the form feeds of pdftotext. Only
 * pages of the layout count: pdftotext may run longer when the layout was cut by a limit. Characters are counted
 * without white space.
 *
 * @internal Part of the completeness of the reading, not part of the public API.
 */
final readonly class ScanPages
{
    /**
     * The least text of a page that can be a scan page, in characters without white space: the same amount as the
     * least text of a document in PdfConverter (MIN_TEXT_CHARACTERS, 20).
     */
    private const MIN_CHARACTERS_OF_THE_PLAIN_TEXT = 20;

    /** Below this share of the characters of pdftotext in the layout, the layout did not read the page. */
    private const MAX_SHARE_READ_BY_THE_LAYOUT = 0.1;

    /**
     * The least share of the characters of pdftotext that stand in runs of at least three letters (WORD_PATTERN).
     * Measured on every candidate scan page of the four corpora (2026-12-21): pages of OCR noise (bs-docs 26.0555.01
     * p22, vd-payerne-pv p18, p19, p27, p31) 0.00 to 0.03, real OCR pages 0.25 (a contents page with dot leaders,
     * 26.1546.01 p2) and higher, most 0.42 to 0.9.
     */
    private const MIN_SHARE_OF_CHARACTERS_IN_WORDS = 0.1;

    private const WORD_PATTERN = '/\p{L}{3,}/u';

    private const PAGE_BREAK = "\f";

    /**
     * @param array<int, string> $plainTextsByPdfPage the text of pdftotext of every scan page, by PDF page from 1, ascending
     */
    private function __construct(public array $plainTextsByPdfPage) {}

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * @param string $plainText the text of pdftotext, the pages separated by form feeds
     */
    public static function find(PdfLayout $layout, string $plainText): self
    {
        $plainTexts = explode(self::PAGE_BREAK, str_replace(["\r\n", "\r"], "\n", $plainText));
        $removedCharactersByPdfPage = self::countRemovedCharactersByPdfPage($layout->removedTexts);
        $rotatedWordsByPageIndex = $layout->rotatedWordsOfUprightPages();

        $scanTexts = [];
        foreach ($layout->pages as $pageIndex => $page) {
            $pdfPage = $pageIndex + 1;
            $plainCharacters = self::countCharacters($plainTexts[$pageIndex] ?? '');
            $layoutCharacters = array_sum(array_map(static fn(LayoutLine $line): int => self::countCharacters($line->text), $page->lines))
                + ($removedCharactersByPdfPage[$pdfPage] ?? 0)
                + array_sum(array_map(static fn(RotatedWord $word): int => self::countCharacters($word->text), $rotatedWordsByPageIndex[$pageIndex] ?? []));

            if (self::isUnreadByTheLayout($layoutCharacters, $plainCharacters) && self::readsAsWords($plainTexts[$pageIndex], $plainCharacters)) {
                $scanTexts[$pdfPage] = $plainTexts[$pageIndex];
            }
        }

        return new self($scanTexts);
    }

    /**
     * @return list<int> the PDF pages, from 1, ascending
     */
    public function pdfPages(): array
    {
        return array_keys($this->plainTextsByPdfPage);
    }

    public function isEmpty(): bool
    {
        return $this->plainTextsByPdfPage === [];
    }

    /**
     * @return list<array<int, string>> the runs of consecutive scan pages, each its texts by PDF page
     */
    public function runs(): array
    {
        $runs = [];
        $run = [];
        foreach ($this->plainTextsByPdfPage as $pdfPage => $text) {
            if ($run !== [] && array_key_last($run) !== $pdfPage - 1) {
                $runs[] = $run;
                $run = [];
            }
            $run[$pdfPage] = $text;
        }

        return $run === [] ? $runs : [...$runs, $run];
    }

    private static function isUnreadByTheLayout(int $layoutCharacters, int $plainCharacters): bool
    {
        return $plainCharacters >= self::MIN_CHARACTERS_OF_THE_PLAIN_TEXT
            && $layoutCharacters < self::MAX_SHARE_READ_BY_THE_LAYOUT * $plainCharacters;
    }

    private static function readsAsWords(string $plainText, int $plainCharacters): bool
    {
        preg_match_all(self::WORD_PATTERN, $plainText, $words);
        $characters = array_sum(array_map(mb_strlen(...), $words[0]));

        return $characters >= self::MIN_SHARE_OF_CHARACTERS_IN_WORDS * $plainCharacters;
    }

    /**
     * @param list<RemovedText> $removedTexts
     *
     * @return array<int, int> the characters of the removed texts by PDF page
     */
    private static function countRemovedCharactersByPdfPage(array $removedTexts): array
    {
        $characters = [];
        foreach ($removedTexts as $removedText) {
            $characters[$removedText->pdfPage] = ($characters[$removedText->pdfPage] ?? 0) + self::countCharacters($removedText->text);
        }

        return $characters;
    }

    private static function countCharacters(string $text): int
    {
        return mb_strlen((string) preg_replace('/\s+/u', '', $text));
    }
}
