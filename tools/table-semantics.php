#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * The table proof of the corpus: structures the recorded poppler output with the classes of ONE source tree and
 * writes `<id>.tables.txt` per document: per table block `T <pdfPage> rowHeader=<n|-> kinds=<k,k,..>` and per row
 * `H` (header) or `B` (body) with its cells separated by ` | `; `{value}`, `[colspan]` and `[rows rowspan]` follow a cell
 * text where present.
 *
 *   php tools/table-semantics.php <source root> <corpus directory> <output directory>
 *
 * The source root holds `src/` (for example `git archive HEAD src | tar -x -C <directory>`, or `.` for the working tree).
 */

use PdfReader\Corpus\CorpusStore;
use PdfReader\Corpus\RecordedDrawings;
use PdfReader\Corpus\RecordedWordBoxes;
use PdfReader\Document\BlockKind;
use PdfReader\Document\ColumnKind;
use PdfReader\Document\Document;
use PdfReader\Document\TableCell;
use PdfReader\Layout\PdfImageListReader;
use PdfReader\Layout\PageRules;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\RulesShortfall;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Profile\Profile;
use PdfReader\Structure\DocumentStructurer;

$arguments = $_SERVER['argv'] ?? [];

if (count($arguments) !== 4) {
    fwrite(STDERR, "Usage: php tools/table-semantics.php <source root> <corpus directory> <output directory>\n");
    exit(2);
}

[, $sourceRoot, $corpusRoot, $outputDirectory] = $arguments;

spl_autoload_register(static function (string $class) use ($sourceRoot): void {
    if (str_starts_with($class, 'PdfReader\\')) {
        $file = $sourceRoot . '/src/' . str_replace('\\', '/', substr($class, strlen('PdfReader\\'))) . '.php';

        if (is_file($file)) {
            require $file;
        }
    }
});

require __DIR__ . '/../src/Corpus/CorpusStore.php';
require __DIR__ . '/../src/Corpus/RecordedWordBoxes.php';
require __DIR__ . '/../src/Corpus/RecordedDrawings.php';

$store = new CorpusStore($corpusRoot);

if (!is_dir($outputDirectory)) {
    mkdir($outputDirectory, 0700, true);
}

$profile = Profile::standard();

foreach ($store->recordedIds() as $id) {
    try {
        $text = dumpTables(structure($store, $id, $profile));
    } catch (\Throwable $error) {
        $text = 'FAILED: ' . $error::class . ': ' . str_replace(["\r", "\n"], ' ', $error->getMessage()) . "\n";
    }

    file_put_contents($outputDirectory . '/' . $id . '.tables.txt', $text);
}

function dumpTables(Document $document): string
{
    $text = '';

    foreach ($document->blocks as $block) {
        if ($block->kind !== BlockKind::Table) {
            continue;
        }

        $kinds = array_map(static fn(ColumnKind $kind): string => $kind->value, $block->columnKinds);
        $text .= 'T ' . ($block->pdfPage ?? '-') . ' rowHeader=' . ($block->rowHeaderColumn ?? '-') . ' kinds=' . implode(',', $kinds) . "\n";

        foreach ($block->rows as $row) {
            $cells = array_map(static fn(TableCell $cell): string => str_replace("\n", '\\n', $cell->text)
                . ($cell->value === null ? '' : '{' . $cell->value->number . ($cell->value->unit === null ? '' : ' ' . $cell->value->unit) . '}')
                . ($cell->colspan > 1 ? '[' . $cell->colspan . ']' : '')
                . rowspanMark($cell), $row->cells);
            $text .= ($row->header ? 'H' : 'B') . ' ' . implode(' | ', $cells) . "\n";
        }
    }

    return $text;
}

/**
 * Read from the raw data, because the source tree may be older than the rowspan.
 */
function rowspanMark(TableCell $cell): string
{
    $rowspan = $cell->toArray()['rowspan'] ?? 1;

    return is_int($rowspan) && $rowspan > 1 ? '[rows ' . $rowspan . ']' : '';
}

function structure(CorpusStore $store, string $id, Profile $profile): Document
{
    $layoutXml = (string) file_get_contents($store->layoutPath($id));
    $recordedWordBoxes = RecordedWordBoxes::isUnderstoodByTheLayoutReader() ? [(new RecordedWordBoxes($store, $id))->read(...)] : [];
    // A git state that does not read rules ignores the second argument.
    $layout = (new PopplerXmlLayoutReader())->read($layoutXml, static fn(array $pageIndexes): array|RulesShortfall => readRecordedRules($store, $id, $pageIndexes), ...$recordedWordBoxes);
    fwrite(STDERR, RecordedWordBoxes::noticeOfMissingPages($id, $layout));
    $images = is_file($store->imagesPath($id)) ? (new PdfImageListReader())->read((string) file_get_contents($store->imagesPath($id))) : [];
    return DocumentStructurer::forProfile($profile)->structure((new RecordedDrawings($store, $id))->addTo($layout->withImages($images)));
}

/**
 * The drawn rules of the recorded drawings of the pages, all or nothing like the extractor.
 *
 * @param non-empty-list<int> $pageIndexes
 *
 * @return array<int, PageRules>|RulesShortfall the rules by page index, or why there are none
 */
function readRecordedRules(CorpusStore $store, string $id, array $pageIndexes): array|RulesShortfall
{
    $files = $store->svgPages($id);
    $rules = [];

    foreach ($pageIndexes as $pageIndex) {
        if (!isset($files[$pageIndex + 1])) {
            return RulesShortfall::onEveryReading('no drawing of page ' . ($pageIndex + 1));
        }

        try {
            $rules[$pageIndex] = (new SvgDrawingReader())->readRuledLines((string) file_get_contents($files[$pageIndex + 1]));
        } catch (\PdfReader\Exception\TextExtractionFailedException $error) {
            return RulesShortfall::onEveryReading('page ' . ($pageIndex + 1) . ': ' . $error->getMessage());
        }
    }

    return $rules;
}
