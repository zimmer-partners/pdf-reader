#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * The render proof of the corpus: structures the recorded poppler output of the corpus with the classes of ONE source
 * tree and writes `<id>.html` and `<id>.md` per document, so the output of two git states can be compared with `diff -rq`.
 *
 *   php tools/render-corpus.php <source root> <corpus directory> <output directory>
 *
 * A state with the PlainTextRenderer also gets `<id>.txt`, and every document its raw data `<id>.json` (tools/check-plain-text.php
 * checks the text against it).
 *
 * The source root holds `src/` (for example `git archive 3.1.0 src | tar -x -C <directory>`). The reading is the one of
 * bin/corpus-structure. Document numbers ("23.5123.01") are linked to `/read/<number>`: a state before the spans gets
 * a ReferenceLinker for that, a newer state the same pattern through the conventions of its profile. Scan pages get the
 * plain text of the recorded `text.txt` as in PdfConverter (states that have ScanPageInsertion); the layout path only:
 * where the layout without the scan pages holds too little text (PdfConverter reads the plain path then), the document
 * of the whole layout is rendered, as before scan pages were read. A state whose layout reader asks for word boxes gets the
 * recorded ones.
 */

use PdfReader\Completeness\ScanPages;
use PdfReader\Corpus\CorpusStore;
use PdfReader\Corpus\RecordedWordBoxes;
use PdfReader\Document\Document;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\PdfImageListReader;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\PageRules;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\RulesShortfall;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Profile\Conventions;
use PdfReader\Profile\Profile;
use PdfReader\Render\Renderer;
use PdfReader\Structure\DocumentStructurer;
use PdfReader\Structure\InlineSpanBuilder;
use PdfReader\Structure\ScanPageInsertion;
use PdfReader\Structure\TextReflower;

$arguments = $_SERVER['argv'] ?? [];

if (count($arguments) !== 4) {
    fwrite(STDERR, "Usage: php tools/render-corpus.php <source root> <corpus directory> <output directory>\n");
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

const DOCUMENT_NUMBER_PATTERN = '(?<![\w.\/-])\d{2}\.\d{4}\.\d{2}(?![\w\/-]|\.\d)';

/** The least text, without whitespace, that is a document: the same as PdfConverter::MIN_TEXT_CHARACTERS. */
const MIN_TEXT_CHARACTERS = 20;

$store = new CorpusStore($corpusRoot);

if (!is_dir($outputDirectory)) {
    mkdir($outputDirectory, 0700, true);
}

$hasReferenceLinker = interface_exists('PdfReader\Render\ReferenceLinker');
$linker = $hasReferenceLinker ? documentNumberLinker() : null;
// A state before the spans takes the linker in its renderers, a newer one in the conventions of its profile.
$htmlRenderer = rendererOf('PdfReader\\Render\\HtmlRenderer', $linker);
$markdownRenderer = rendererOf('PdfReader\\Render\\MarkdownRenderer', $linker);
$plainTextRenderer = class_exists('PdfReader\\Render\\PlainTextRenderer') ? new \PdfReader\Render\PlainTextRenderer() : null;
$profile = $hasReferenceLinker
    ? Profile::standard()
    : Profile::standard(new Conventions(referencePattern: DOCUMENT_NUMBER_PATTERN, referenceUrlTemplate: '/read/{number}'));

foreach ($store->recordedIds() as $id) {
    try {
        $document = structure($store, $id, $profile);
        $html = $htmlRenderer->renderDocument($document);
        $markdown = $markdownRenderer->renderDocument($document);
        $plainText = $plainTextRenderer?->renderDocument($document);
        $json = (new \PdfReader\Render\JsonRenderer())->renderDocument($document);
    } catch (\Throwable $error) {
        $html = 'FAILED: ' . $error::class . ': ' . str_replace(["\r", "\n"], ' ', $error->getMessage()) . "\n";
        $markdown = $html;
        $plainText = $plainTextRenderer === null ? null : $html;
        $json = $html;
    }

    file_put_contents($outputDirectory . '/' . $id . '.html', $html);
    file_put_contents($outputDirectory . '/' . $id . '.md', $markdown);
    file_put_contents($outputDirectory . '/' . $id . '.json', $json);

    if ($plainText !== null) {
        file_put_contents($outputDirectory . '/' . $id . '.txt', $plainText);
    }
}

/**
 * A renderer of the class: a state before the spans takes the linker as its first argument.
 */
function rendererOf(string $class, ?object $linker): Renderer
{
    $renderer = $linker === null ? new $class() : new $class($linker);

    if (!$renderer instanceof Renderer) {
        throw new \LogicException($class . ' is no renderer.');
    }

    return $renderer;
}

/**
 * The linker of a state that still has the interface (made at run time, the interface is gone from this checkout).
 */
function documentNumberLinker(): object
{
    $pattern = var_export(DOCUMENT_NUMBER_PATTERN, true);

    return eval(
        'return new class implements \PdfReader\Render\ReferenceLinker {'
        . 'public function providePatternOfReferences(): string { return ' . $pattern . '; }'
        . 'public function buildLinkTargetForReference(string $reference): string { return \'/read/\' . rawurlencode($reference); }'
        . '};'
    );
}

function structure(CorpusStore $store, string $id, Profile $profile): Document
{
    $layoutXml = (string) file_get_contents($store->layoutPath($id));
    $recordedWordBoxes = RecordedWordBoxes::isUnderstoodByTheLayoutReader() ? [(new RecordedWordBoxes($store, $id))->read(...)] : [];
    // A git state that does not read rules ignores the second argument.
    $layout = (new PopplerXmlLayoutReader())->read($layoutXml, static fn(array $pageIndexes): array|RulesShortfall => readRecordedRules($store, $id, $pageIndexes), ...$recordedWordBoxes);
    fwrite(STDERR, RecordedWordBoxes::noticeOfMissingPages($id, $layout));
    $images = is_file($store->imagesPath($id)) ? (new PdfImageListReader())->read((string) file_get_contents($store->imagesPath($id))) : [];
    $regions = [];

    foreach ($store->svgPages($id) as $page => $file) {
        array_push($regions, ...(new SvgDrawingReader())->read((string) file_get_contents($file), $page - 1));
    }

    $layout = $layout->withImages($images)->withVectorRegions($regions);

    if (!class_exists(ScanPageInsertion::class)) {
        return DocumentStructurer::forProfile($profile)->structure($layout);
    }

    $scanPages = scanPagesOf($store, $id, $layout);

    if ($scanPages->isEmpty()) {
        return DocumentStructurer::forProfile($profile)->structure($layout);
    }

    $document = DocumentStructurer::forProfile($profile)->structure($layout->withoutTheContentOfPages($scanPages->pdfPages()));

    if (!hasEnoughText($document)) {
        // PdfConverter reads such a document on the plain path as a whole; this tool renders the layout path only, so it
        // shows the document of the whole layout, as before scan pages were read.
        return DocumentStructurer::forProfile($profile)->structure($layout);
    }

    $insertion = new ScanPageInsertion(new TextReflower(conventions: $profile->conventions), new InlineSpanBuilder($profile->conventions));

    return $insertion->insertInto($document, $scanPages)->document;
}

/** Whether the document holds the least text of a document, as PdfConverter counts it (20 characters without space). */
function hasEnoughText(Document $document): bool
{
    $text = implode(' ', array_map(static fn(TextBlock $block): string => $block->readableText(), $document->blocks));

    return mb_strlen((string) preg_replace('/[\s\f]+/u', '', $text)) >= MIN_TEXT_CHARACTERS;
}

/**
 * The scan pages of a document as PdfConverter finds them (an invalid byte of the text becomes a question mark, as
 * there); none when the text of pdftotext is not recorded.
 */
function scanPagesOf(CorpusStore $store, string $id, PdfLayout $layout): ScanPages
{
    $text = is_file($store->textPath($id)) ? @file_get_contents($store->textPath($id)) : false;

    return $text === false ? ScanPages::none() : ScanPages::find($layout, mb_scrub($text, 'UTF-8'));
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
