#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * The proof of the rotated words on a corpus: for every recorded document it takes the word boxes of each page that holds
 * a far too narrow fragment, the recorded ones or else those that pdftotext writes now, matches both (RotatedTextMatcher) and prints numbers per page and in all.
 * No text of a document is printed, so it can run on private documents.
 *
 *   php tools/rotated-words.php <store> [--document ID]
 *
 * The columns, where a line is a line of pdftotext that runs up or down:
 *   fragments    fragments without a width or with one far too small for their letters
 *   joined       fragments with a width that hold several rotated lines
 *   words        rotated words, `lost` of them made of a fragment because pdftotext has no word for it
 *   styled       words with a style, by where it comes from: `in` a fragment that starts in the word, `before` one that
 *                runs into it, `near` the nearest of the line; `none` are the words of lines without a fragment
 *   agree        words of `in` and `before` whose text and the text of that fragment hold one another: the match is right
 *   left, right  lines by the direction they are turned to
 *   against      lines of several words whose base line lies on the other side than their direction says
 *   missed       words of pdftotext in lines of several words above each other without a rotated word
 *   tall         lines of one word of three or more characters, at least as tall as 1.5 times their width, taken for
 *                upright: a rotated word without a fragment would be among them
 *   upright, outside, unplaced, squeezed  the fragments that belong to no rotated line
 */

use PdfReader\Corpus\CorpusStore;
use PdfReader\Corpus\NarrowFragments;
use PdfReader\Layout\WordBoxReader;
use PdfReader\Tools\RotatedWordCount;

require __DIR__ . '/../vendor/autoload.php';

const TIME_LIMIT_PER_PAGE_IN_SECONDS = 60;
const MAX_OUTPUT_BYTES_PER_PAGE = 8_000_000;

$arguments = array_slice($_SERVER['argv'] ?? [], 1);
$isForOneDocument = count($arguments) === 3 && $arguments[1] === '--document';

if ((count($arguments) !== 1 && !$isForOneDocument) || !is_dir($arguments[0])) {
    fwrite(STDERR, "Usage: php tools/rotated-words.php <store> [--document ID]\n");
    exit(2);
}

$store = new CorpusStore(rtrim($arguments[0], '/'));
$countOfTheStore = new RotatedWordCount();
$pagesWithoutBoxes = 0;

echo 'document page ' . implode(' ', RotatedWordCount::NAMES) . "\n";

foreach ($isForOneDocument ? [$arguments[2]] : $store->recordedIds() as $id) {
    $countOfTheDocument = new RotatedWordCount();

    foreach (NarrowFragments::readPages((string) file_get_contents($store->layoutPath($id))) as $pageIndex => $page) {
        if ($page->fragments === []) {
            continue;
        }

        $boxes = new WordBoxReader()->readPages(readWordBoxes($store, $id, $pageIndex + 1), $pageIndex)[$pageIndex] ?? null;

        if ($boxes === null) {
            ++$pagesWithoutBoxes;
            printf("%s %d no word boxes\n", $id, $pageIndex + 1);

            continue;
        }

        $countOfThePage = RotatedWordCount::ofPage($boxes, $page);
        $countOfTheDocument = $countOfTheDocument->plus($countOfThePage);
        printf("%s %d %s\n", $id, $pageIndex + 1, $countOfThePage->toText());
    }

    if ($countOfTheDocument->numbers['fragments'] > 0) {
        printf("%s all %s\n", $id, $countOfTheDocument->toText());
        $countOfTheStore = $countOfTheStore->plus($countOfTheDocument);
    }
}

printf("store all %s\n%d pages without word boxes\n", $countOfTheStore->toText(), $pagesWithoutBoxes);

function readWordBoxes(CorpusStore $store, string $id, int $pageNumber): string
{
    $recording = $store->wordBoxesPath($id, $pageNumber);

    if (is_file($recording)) {
        return (string) file_get_contents($recording);
    }

    $page = (string) $pageNumber;

    try {
        return new \PdfReader\Poppler\ProcessRunner()->run(
            ['pdftotext', '-bbox-layout', '-enc', 'UTF-8', '-f', $page, '-l', $page, $store->pdfPath($id), '-'],
            '',
            TIME_LIMIT_PER_PAGE_IN_SECONDS,
            MAX_OUTPUT_BYTES_PER_PAGE,
        );
    } catch (\PdfReader\Exception\TextExtractionFailedException $error) {
        fwrite(STDERR, $error->getMessage() . "\n");

        return '';
    }
}
