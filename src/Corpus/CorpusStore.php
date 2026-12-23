<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Where the corpus keeps its files: the paths below its root (default `var/corpus/`), and nothing else. Document ids and snapshot
 * names are checked, so no path can leave the directory.
 *
 * pdf/<id>.pdf, poppler/<id>/{layout.xml,images.txt,text.txt,page-<n>.svg,words-<n>.xhtml,meta.json}, snapshots/<name>/
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class CorpusStore
{
    private const ID_PATTERN = '/^[a-z0-9][a-z0-9._-]{0,79}$/D';
    private const NAME_PATTERN = '/^[A-Za-z0-9._-]+$/D';

    public function __construct(public string $root) {}

    public function pdfPath(string $id): string
    {
        return $this->root . '/pdf/' . self::checkedId($id) . '.pdf';
    }

    public function recordingDirectory(string $id): string
    {
        return $this->root . '/poppler/' . self::checkedId($id);
    }

    public function layoutPath(string $id): string
    {
        return $this->recordingDirectory($id) . '/layout.xml';
    }

    public function imagesPath(string $id): string
    {
        return $this->recordingDirectory($id) . '/images.txt';
    }

    /** The plain text of pdftotext, pages separated by form feeds. */
    public function textPath(string $id): string
    {
        return $this->recordingDirectory($id) . '/text.txt';
    }

    public function metaPath(string $id): string
    {
        return $this->recordingDirectory($id) . '/meta.json';
    }

    public function svgPath(string $id, int $page): string
    {
        return $this->recordingDirectory($id) . '/page-' . $page . '.svg';
    }

    /** The word boxes that pdftotext writes for a page (from 1) with text that pdftohtml makes far too narrow. */
    public function wordBoxesPath(string $id, int $page): string
    {
        return $this->recordingDirectory($id) . '/words-' . $page . '.xhtml';
    }

    public function snapshotDirectory(string $name): string
    {
        if (preg_match(self::NAME_PATTERN, $name) !== 1 || $name === '.' || $name === '..') {
            throw new \InvalidArgumentException(sprintf('"%s" is no snapshot name', $name));
        }

        return $this->root . '/snapshots/' . $name;
    }

    /**
     * @return list<string> the documents whose poppler output is complete (the layout is written last), in natural order
     */
    public function recordedIds(): array
    {
        $ids = [];

        foreach (glob($this->root . '/poppler/*/layout.xml') ?: [] as $file) {
            $id = basename(dirname($file));

            if (self::isDocumentId($id)) {
                $ids[] = $id;
            }
        }

        usort($ids, strnatcmp(...));

        return $ids;
    }

    /**
     * @return array<int, string> page number (from 1) => path of the drawing, in page order
     */
    public function svgPages(string $id): array
    {
        return $this->recordedPages($id, 'page', 'svg');
    }

    /**
     * @return array<int, string> page number (from 1) => path of its word boxes, in page order
     */
    public function wordBoxesPages(string $id): array
    {
        return $this->recordedPages($id, 'words', 'xhtml');
    }

    /**
     * @return list<string>
     */
    public function snapshotNames(): array
    {
        $names = array_map('basename', glob($this->root . '/snapshots/*', GLOB_ONLYDIR) ?: []);
        sort($names);

        return $names;
    }

    public static function isDocumentId(string $text): bool
    {
        return preg_match(self::ID_PATTERN, $text) === 1 && !str_contains($text, '..');
    }

    /**
     * The message for a text that is no document id. Ids are lowercase only: two ids that differ in case would be one
     * file on a case-insensitive file system.
     */
    public static function describeInvalidId(string $text): string
    {
        $hint = strtolower($text) !== $text && self::isDocumentId(strtolower($text)) ? ' (ids are lowercase)' : '';

        return sprintf('"%s" is no document id%s: use lowercase letters, digits, dot, dash and underscore, at most 80 characters, starting with a letter or digit, no ".."', $text, $hint);
    }

    /**
     * A document is recorded when its layout is there (it is written last), or when it was skipped for having more pages
     * than the limit asked for now. Meta without a layout is an interrupted recording and counts as not recorded.
     */
    public function isRecorded(string $id, int $maxPages): bool
    {
        if (is_file($this->layoutPath($id))) {
            return true;
        }

        $meta = $this->readMeta($id);

        return isset($meta['skipped']) && is_int($meta['maxPages'] ?? null) && $meta['maxPages'] >= $maxPages;
    }

    /**
     * Why pdftotext failed for a document, as its `meta.json` names it (`textFailed`); null when it names no failure or
     * there is no readable meta file.
     */
    public function textFailureOf(string $id): ?string
    {
        $failure = $this->readMeta($id)['textFailed'] ?? null;

        return is_string($failure) ? $failure : null;
    }

    /**
     * Whether the word boxes of a document were recorded (`wordBoxes` of its `meta.json`), also when no page needs them or
     * pdftotext failed for some.
     */
    public function hasRecordedWordBoxes(string $id): bool
    {
        return ($this->readMeta($id)['wordBoxes'] ?? null) === true;
    }

    /**
     * @return array<mixed> empty when there is no readable meta file
     */
    private function readMeta(string $id): array
    {
        $meta = json_decode((string) @file_get_contents($this->metaPath($id)), true);

        return is_array($meta) ? $meta : [];
    }

    /**
     * Writes through a temporary file and renames it: a process that is killed leaves no half file under the final name.
     */
    public function writeFile(string $path, string $content): void
    {
        $this->makeDirectory(dirname($path));
        $temporary = $path . '.part';
        file_put_contents($temporary, $content);
        rename($temporary, $path);
    }

    public function makeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            mkdir($path, 0700, true);
        }
    }

    /**
     * @return array<int, string> page number (from 1) => path of its file `<prefix>-<page>.<extension>`, in page order
     */
    private function recordedPages(string $id, string $prefix, string $extension): array
    {
        $pages = [];

        foreach (glob($this->recordingDirectory($id) . '/' . $prefix . '-*.' . $extension) ?: [] as $file) {
            if (preg_match('/-(\d+)\.' . $extension . '$/', $file, $match) === 1) {
                $pages[(int) $match[1]] = $file;
            }
        }

        ksort($pages);

        return $pages;
    }

    private static function checkedId(string $id): string
    {
        if (!self::isDocumentId($id)) {
            throw new \InvalidArgumentException(self::describeInvalidId($id));
        }

        return $id;
    }
}
