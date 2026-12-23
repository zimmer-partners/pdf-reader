<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Poppler\PopplerLimits;
use PdfReader\Poppler\ProcessRunner;

/**
 * Runs the poppler programs once for a PDF of the corpus and writes their raw output: the layout (`pdftohtml -xml`), the
 * list of images (`pdfimages -list`), the plain text (`pdftotext`) and the drawing of every page (`pdftocairo -svg`), with the limits per call that
 * the library uses. The layout is written last: a document counts as recorded when it is there. Every git state reads these
 * files with its own readers, so a change of a reader is part of what the comparison shows. A failing pdftotext does not
 * fail the recording: the text is left out and `meta.json` names the failure (`textFailed`), since the text only serves
 * the word measure. The word boxes of the pages with rotated text (`pdftotext -bbox-layout`) are recorded in a step of
 * their own, because the layout says which pages have some.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class PopplerRecorder implements PdfRecorder
{
    /** The poppler programs the recorder runs; each must be installed. */
    public const PROGRAMS = ['pdfinfo', 'pdftohtml', 'pdfimages', 'pdftocairo', 'pdftotext'];

    private const LAYOUT_TIMEOUT_SECONDS = 60;

    private readonly PopplerLimits $limits;

    public function __construct(
        private readonly ProcessRunner $runner,
        private readonly CorpusStore $store,
        private readonly int $maxPages = 60,
        ?PopplerLimits $limits = null,
    ) {
        $this->limits = $limits ?? self::defaultLimits();
    }

    /**
     * The limits of the library, but 60 seconds for the layout: recording runs once per document and has no visitor waiting.
     */
    public static function defaultLimits(): PopplerLimits
    {
        return new PopplerLimits(pdftohtmlTimeoutSeconds: self::LAYOUT_TIMEOUT_SECONDS);
    }

    /**
     * @return self::RECORDED|self::SKIPPED
     *
     * @throws TextExtractionFailedException when pdfinfo, pdftohtml or pdfimages fail
     */
    public function record(string $id): string
    {
        $this->assertTheProgramsAreInstalled();

        $pdf = $this->store->pdfPath($id);
        $directory = $this->store->recordingDirectory($id);
        $this->store->makeDirectory($directory);
        @unlink($this->store->layoutPath($id));
        // They belong to the old layout; the new meta file no longer names them, so `fetch` records them anew.
        $this->removeWordBoxes($id);

        $pages = $this->pageCount($pdf);

        if ($pages > $this->maxPages) {
            $this->writeMeta($id, ['skipped' => sprintf('%d pages, more than %d', $pages, $this->maxPages), 'maxPages' => $this->maxPages]);

            return self::SKIPPED;
        }

        $layout = $this->runner->run(['pdftohtml', '-xml', '-i', '-stdout', $pdf], '', $this->limits->pdftohtmlTimeoutSeconds, $this->limits->pdftohtmlMaxOutputBytes);
        $images = $this->runner->run(['pdfimages', '-list', $pdf], '', $this->limits->pdfimagesTimeoutSeconds, $this->limits->pdfimagesMaxOutputBytes);
        $failedPages = [];

        foreach ($this->store->svgPages($id) as $file) {
            @unlink($file);
        }

        for ($page = 1; $page <= $pages; ++$page) {
            try {
                $svg = $this->runner->run(['pdftocairo', '-svg', '-f', (string) $page, '-l', (string) $page, $pdf, '-'], '', $this->limits->pdftocairoPageTimeoutSeconds, $this->limits->pdftocairoPageMaxOutputBytes);
                $this->store->writeFile($this->store->svgPath($id, $page), $svg);
            } catch (TextExtractionFailedException) {
                $failedPages[] = $page;
            }
        }

        $this->store->writeFile($this->store->imagesPath($id), $images);
        $facts = ['pages' => $pages, 'failedDrawings' => $failedPages, 'limits' => $this->limits->toArray()];

        try {
            $this->writeText($id);
        } catch (TextExtractionFailedException $error) {
            @unlink($this->store->textPath($id));
            $facts['textFailed'] = $error->getMessage();
        }

        $this->writeMeta($id, $facts);
        $this->store->writeFile($this->store->layoutPath($id), $layout);

        return self::RECORDED;
    }

    /**
     * Adds the text to a document recorded before and names the poppler version of the text in its `meta.json`
     * (`textPoppler`, it may differ from the version of the recording) and removes a failure named there before. When
     * pdftotext fails, the failure is named there instead (`textFailed`), so `fetch` does not try it again. A missing or
     * unreadable meta file is left alone.
     *
     * @throws TextExtractionFailedException when pdftotext fails
     */
    public function recordText(string $id): void
    {
        $this->assertTheProgramsAreInstalled();

        try {
            $this->writeText($id);
        } catch (TextExtractionFailedException $error) {
            $this->changeMeta($id, ['textFailed' => $error->getMessage()]);

            throw $error;
        }

        $this->changeMeta($id, ['textPoppler' => self::popplerVersion(), 'textFailed' => null]);
    }

    /**
     * Writes one file per page that needs word boxes and notes in the `meta.json` that this was done (`wordBoxes`) and with
     * which poppler version (`wordBoxesPoppler`, it may differ from the version of the recording), so `fetch` does it
     * once. A page that pdftotext fails for gets no file and is named there (`wordBoxesFailed`). A missing or unreadable
     * meta file is written anew with these notes only, else every `fetch` would record the word boxes again.
     */
    public function recordWordBoxes(string $id): void
    {
        $this->assertTheProgramsAreInstalled();
        $this->removeWordBoxes($id);
        $failures = [];

        foreach (NarrowFragments::readPages((string) file_get_contents($this->store->layoutPath($id))) as $pageIndex => $page) {
            if ($page->fragments === []) {
                continue;
            }

            try {
                $this->writeWordBoxes($id, $pageIndex + 1);
            } catch (TextExtractionFailedException $error) {
                $failures[] = sprintf('page %d: %s', $pageIndex + 1, $error->getMessage());
            }
        }

        $this->writeChangedMeta($id, $this->readMeta($id) ?? [], [
            'wordBoxes' => true,
            'wordBoxesPoppler' => self::popplerVersion(),
            'wordBoxesFailed' => $failures === [] ? null : $failures,
        ]);

        if ($failures !== []) {
            throw new TextExtractionFailedException('no word boxes of ' . implode(', ', $failures));
        }
    }

    /**
     * The version of the poppler programs, from `pdftohtml -v` (which writes it to the error output), e.g. "26.10.0".
     */
    public static function popplerVersion(): string
    {
        $output = (string) shell_exec('pdftohtml -v 2>&1');

        return preg_match('/version\s+(\d+(?:\.\d+)+)/', $output, $match) === 1 ? $match[1] : 'unknown';
    }

    private function assertTheProgramsAreInstalled(): void
    {
        foreach (self::PROGRAMS as $program) {
            $isInstalled = false;

            foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
                if ($directory !== '' && is_executable($directory . '/' . $program)) {
                    $isInstalled = true;
                    break;
                }
            }

            if (!$isInstalled) {
                throw new TextExtractionFailedException($program . ' is not installed');
            }
        }
    }

    private function pageCount(string $pdf): int
    {
        $report = $this->runner->run(['pdfinfo', $pdf], '', $this->limits->pdfinfoTimeoutSeconds, $this->limits->pdfinfoMaxOutputBytes);

        if (preg_match('/^Pages:\s+(\d+)/m', $report, $match) !== 1) {
            throw new TextExtractionFailedException('pdfinfo did not report a page count');
        }

        return (int) $match[1];
    }

    /**
     * @throws TextExtractionFailedException when pdftotext fails
     */
    private function writeText(string $id): void
    {
        $text = $this->runner->run(['pdftotext', '-enc', 'UTF-8', $this->store->pdfPath($id), '-'], '', $this->limits->pdftotextTimeoutSeconds, $this->limits->pdftotextMaxOutputBytes);
        $this->store->writeFile($this->store->textPath($id), $text);
    }

    /**
     * @param int $page counted from 1
     *
     * @throws TextExtractionFailedException when pdftotext fails
     */
    private function writeWordBoxes(string $id, int $page): void
    {
        $xhtml = $this->runner->run(
            ['pdftotext', '-bbox-layout', '-enc', 'UTF-8', '-f', (string) $page, '-l', (string) $page, $this->store->pdfPath($id), '-'],
            '',
            $this->limits->pdftotextTimeoutSeconds,
            $this->limits->pdftotextMaxOutputBytes,
        );
        $this->store->writeFile($this->store->wordBoxesPath($id, $page), $xhtml);
    }

    private function removeWordBoxes(string $id): void
    {
        foreach ($this->store->wordBoxesPages($id) as $file) {
            @unlink($file);
        }
    }

    /**
     * Sets the given fields of the meta file of a document (a null value removes the field); a missing or unreadable meta
     * file is left alone.
     *
     * @param array<string, mixed> $changes
     */
    private function changeMeta(string $id, array $changes): void
    {
        $meta = $this->readMeta($id);

        if ($meta !== null) {
            $this->writeChangedMeta($id, $meta, $changes);
        }
    }

    /**
     * @return array<mixed>|null null when the meta file is missing or holds no JSON object with a field
     */
    private function readMeta(string $id): ?array
    {
        $path = $this->store->metaPath($id);
        $content = is_file($path) ? @file_get_contents($path) : false;
        $meta = $content === false ? null : json_decode($content, true);

        return is_array($meta) && !array_is_list($meta) ? $meta : null;
    }

    /**
     * @param array<mixed>         $meta
     * @param array<string, mixed> $changes a null value removes the field
     */
    private function writeChangedMeta(string $id, array $meta, array $changes): void
    {
        $changedMeta = array_filter([...$meta, ...$changes], static fn(mixed $value): bool => $value !== null);
        $this->store->writeFile($this->store->metaPath($id), json_encode($changedMeta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    }

    /**
     * @param array<string, mixed> $facts
     */
    private function writeMeta(string $id, array $facts): void
    {
        $this->store->writeFile(
            $this->store->metaPath($id),
            json_encode(['poppler' => self::popplerVersion(), 'recorded' => date('c')] + $facts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",
        );
    }
}
