<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\WordBoxReader;
use PdfReader\Layout\WordBoxScan;
use PdfReader\Layout\WordBoxShortfall;

/**
 * Answers the layout reader with the recorded word boxes of one document (`words-<page>.xhtml`), so that a corpus run
 * needs no poppler. The worker of the corpus comparison loads this file against old git states: ask
 * isUnderstoodByTheLayoutReader() before read(), because an old state has no classes for the answer.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class RecordedWordBoxes
{
    /** The word boxes are the third argument of the layout reader: layout, drawn rules, word boxes. */
    private const int PARAMETERS_OF_A_READER_WITH_WORD_BOXES = 3;

    public function __construct(private CorpusStore $store, private string $id) {}

    /**
     * Whether the layout reader of the loaded git state asks for word boxes.
     */
    public static function isUnderstoodByTheLayoutReader(): bool
    {
        return new \ReflectionMethod(PopplerXmlLayoutReader::class, 'read')->getNumberOfParameters() >= self::PARAMETERS_OF_A_READER_WITH_WORD_BOXES;
    }

    /**
     * A page without a readable recording is a shortfall that every reading of the store repeats.
     *
     * @param list<int> $pageIndexes the pages from 0
     */
    public function read(array $pageIndexes): WordBoxScan
    {
        $reader = new WordBoxReader();
        $boxes = [];
        $shortfalls = [];

        foreach ($pageIndexes as $pageIndex) {
            $path = $this->store->wordBoxesPath($this->id, $pageIndex + 1);
            $xhtml = is_file($path) ? @file_get_contents($path) : false;

            if ($xhtml === false) {
                $shortfalls[$pageIndex] = WordBoxShortfall::onEveryReading(sprintf('no word boxes of page %d are recorded', $pageIndex + 1));

                continue;
            }

            $boxesOfThePage = $reader->readPages($xhtml, $pageIndex)[$pageIndex] ?? null;

            if ($boxesOfThePage === null) {
                $shortfalls[$pageIndex] = WordBoxShortfall::onEveryReading(sprintf('the recorded word boxes of page %d cannot be read', $pageIndex + 1));
            } else {
                $boxes[$pageIndex] = $boxesOfThePage;
            }
        }

        return new WordBoxScan($boxes, $shortfalls);
    }

    /**
     * One line when the layout was read without the word boxes of some pages, so that a store that was not fetched again
     * is noticed; empty when no page lacks them. A layout of an old git state names no such pages.
     *
     * @param object{wordBoxShortfalls?: array<int, WordBoxShortfall>} $layout the PdfLayout of the git state
     */
    public static function noticeOfMissingPages(string $id, object $layout): string
    {
        $pageNumbers = array_map(static fn(int $pageIndex): int => $pageIndex + 1, array_keys($layout->wordBoxShortfalls ?? []));

        return $pageNumbers === []
            ? ''
            : sprintf("%s: no readable word boxes are recorded for page %s, read without them (see fetch)\n", $id, implode(', ', $pageNumbers));
    }
}
