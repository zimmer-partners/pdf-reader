<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Layout\PageRules;
use PdfReader\Layout\PdfImageListReader;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\RulesShortfall;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Layout\VectorRegionScan;
use PdfReader\Poppler\PdfTextExtractor;
use PdfReader\Poppler\TimeBudget;
use PdfReader\Profile\Conventions;

/**
 * Serves the recorded poppler output of one document of a corpus store as an extractor, so that the real conversion
 * (PdfConverter) runs on a corpus without poppler: the page count of `meta.json`, the layout of `layout.xml` with the
 * drawn rules of the recorded `page-N.svg` and the word boxes of the recorded `words-N.xhtml`, the plain text of `text.txt`, the images of `images.txt` and the vector
 * regions and placed images of the recorded drawings. The PDF argument is ignored. It reads as bin/corpus-structure does,
 * so both read the same layout.
 *
 * @internal Part of the corpus tool (tools/check-reading-report.php), not part of the public API.
 */
final readonly class RecordedPdfTextExtractor implements PdfTextExtractor
{
    public function __construct(private CorpusStore $store, private string $id, private Conventions $conventions = new Conventions()) {}

    public function pageCount(string $pdf, ?TimeBudget $budget = null): int
    {
        $meta = json_decode((string) @file_get_contents($this->store->metaPath($this->id)), true);
        $pages = is_array($meta) ? $meta['pages'] ?? null : null;

        if (!is_int($pages)) {
            throw new TextExtractionFailedException(sprintf('The meta file of %s names no page count.', $this->id));
        }

        return $pages;
    }

    public function extractText(string $pdf, ?TimeBudget $budget = null): string
    {
        $failure = $this->store->textFailureOf($this->id);

        if ($failure !== null) {
            throw new TextExtractionFailedException($failure);
        }

        $text = is_file($this->store->textPath($this->id)) ? @file_get_contents($this->store->textPath($this->id)) : false;

        if ($text === false) {
            throw new TextExtractionFailedException(sprintf('No plain text of %s is recorded.', $this->id));
        }

        return $text;
    }

    public function extractLayout(string $pdf, ?TimeBudget $budget = null): PdfLayout
    {
        $xml = @file_get_contents($this->store->layoutPath($this->id));

        if ($xml === false) {
            throw new TextExtractionFailedException(sprintf('No layout of %s is recorded.', $this->id));
        }

        return (new PopplerXmlLayoutReader($this->conventions))->read($xml, $this->readRecordedRules(...), new RecordedWordBoxes($this->store, $this->id)->read(...));
    }

    public function extractImages(string $pdf, ?TimeBudget $budget = null): array
    {
        $path = $this->store->imagesPath($this->id);

        return is_file($path) ? (new PdfImageListReader())->read((string) file_get_contents($path)) : [];
    }

    public function extractVectorRegions(string $pdf, int $pageCount, TimeBudget $budget): VectorRegionScan
    {
        $regions = [];
        $placedImages = [];
        $drawnGrids = [];

        foreach ($this->store->svgPages($this->id) as $page => $file) {
            $drawing = (new SvgDrawingReader())->readDrawing((string) file_get_contents($file), $page - 1);
            array_push($regions, ...$drawing->regions);
            array_push($placedImages, ...$drawing->placedImages);
            array_push($drawnGrids, ...$drawing->grids);
        }

        return VectorRegionScan::complete($regions, $pageCount, $placedImages, $drawnGrids);
    }

    /**
     * The drawn rules of the recorded drawings of the pages, all or nothing like the extractor.
     *
     * @param non-empty-list<int> $pageIndexes
     *
     * @return array<int, PageRules>|RulesShortfall the rules by page index, or why there are none
     */
    private function readRecordedRules(array $pageIndexes): array|RulesShortfall
    {
        $files = $this->store->svgPages($this->id);
        $rules = [];

        foreach ($pageIndexes as $pageIndex) {
            if (!isset($files[$pageIndex + 1])) {
                return RulesShortfall::onEveryReading('no drawing of page ' . ($pageIndex + 1));
            }

            try {
                $rules[$pageIndex] = (new SvgDrawingReader())->readRuledLines((string) file_get_contents($files[$pageIndex + 1]));
            } catch (TextExtractionFailedException $error) {
                return RulesShortfall::onEveryReading('page ' . ($pageIndex + 1) . ': ' . $error->getMessage());
            }
        }

        return $rules;
    }
}
