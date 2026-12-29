<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Poppler\PopplerLimits;
use PdfReader\Poppler\ProcessRunner;

/**
 * Proves a change of the parser on many real PDFs: the documents of a manifest are fetched and recorded with poppler once,
 * then structured with two git states and compared.
 *
 *   fetch [ID...] [--limit N] [--max-pages N] [--limits FILE]
 *                                                fetch the PDFs and record them (once per document; --limit counts
 *                                                downloads, recordings, added texts and added word boxes; a recorded document without the text of
 *                                                pdftotext gets it, unless pdftotext failed for it before: its meta.json
 *                                                names the failure (textFailed), delete that key by hand to try again;
 *                                                in the same way it gets the word boxes of its pages with rotated text,
 *                                                noted as wordBoxes, pages that failed as wordBoxesFailed;
 *                                                --max-pages is at most 1000; --limits FILE
 *                                                is a JSON object of PopplerLimits values that replace the recorder's defaults;
 *                                                only the limits of pdfinfo, pdftohtml, pdfimages, pdftocairo and pdftotext,
 *                                                the recorder uses no others and names any other field as an error)
 *   add ID LOCATION [--max-pages N] [--limits FILE]
 *                                                put a document into the manifest and fetch it
 *   run [BASE [HEAD]] [--accept KIND:ID ...] [--profile CLASS] [--bootstrap FILE] [--jobs N]
 *                                                compare two git states (default: latest tag against HEAD), each with its
 *                                                own standard reading, or with the profile of the project that
 *                                                CLASS::profile() returns (a bootstrap file of the state may register
 *                                                its autoloader); what the worker prints is shown for each state;
 *                                                --jobs N structures up to N documents at the same time (1 to 32,
 *                                                default 4), each with a worker of its own; with --jobs 1 one worker
 *                                                per state gets the whole store
 *   diff A B [--accept ...]                      compare two snapshots (names or directories)
 *   show ID [A B]                                the block differences of one document
 *   tables [A [B]] [--tables DIR]                measure the tables of a snapshot against the reference tables (default:
 *                                                head of the last run; two names compare)
 *   columns [A] [--columns FILE]                 measure the columns of a snapshot against the reference of columns (default:
 *                                                tests/Corpus/columns.tsv; head of the last run)
 *   pages [A] [--pages FILE]                     measure the page numbers of a snapshot (its states must have the page number analysis)
 *                                                against the reference of pages (default: tests/Corpus/pages.tsv; head of
 *                                                the last run) and count the header and footer lines left in the text
 *   frames [A] [--frames FILE]                   measure the text frames of a snapshot (its states must have the text frames)
 *                                                against the reference of frames (default: tests/Corpus/frames.tsv; head of
 *                                                the last run): per page the top and bottom edge of the text in per mille of the
 *                                                page height (equal within 15 per mille) and whether a running header, a running
 *                                                footer and footnotes are on the page
 *   cells [A] [--cells FILE]                     measure the tables of text cells (synopses) of a snapshot against the reference
 *                                                of text cell tables (default: tests/Corpus/textcells.tsv; head of the last
 *                                                run): per page the rows and columns of the table and whether every cell starts
 *                                                with the words of the reference; pages that must have no table are checked too
 *   losses [A] [--losses FILE]                   measure what a snapshot leaves out on the reference pages of losses: per
 *                                                page the words out as rotated text or text of a graphic
 *                                                and the words lost without a reason, against the reference (default:
 *                                                losses.tsv beside the manifest; head of the last run)
 *   figures [A] [--figures FILE]                 measure the figure hints of a snapshot against the reference of figures
 *                                                (default: figures.tsv beside the manifest; head of the last run): per
 *                                                page what the figure hint counts, listed when it differs from the
 *                                                reference, the totals per case, and the pages of the reference that
 *                                                could not be measured
 *   grids [A] [--grids FILE] [--touched]         measure the drawn grids of a snapshot (its states must give the layout drawn
 *                                                grids) against the reference of drawn grids (default: grids.tsv beside the
 *                                                manifest; head of the last run): the grids of the reference not found, the
 *                                                tables among them that are no table or one of another size, and the totals
 *                                                per verdict; with --touched instead what the stage of the drawn grids
 *                                                would make of the grids that a table of today touches: per stage of today
 *                                                the same shapes, the others and the half tables, which of the two readings
 *                                                has the rows and columns of the reference, and the grids that differ
 *   words [A [B]] [--document ID]                the word measure of a snapshot (default: head of the last run): per document
 *                                                the words of pdftotext, how many the document lost, removed on purpose, split
 *                                                and holds in surplus, the step that loses most and five suspicious forms, with
 *                                                sums per kind of documents.tsv beside the manifest; two names: the documents
 *                                                that changed; --document: one document with its steps, pages and forms
 *
 * Options of every command: --manifest FILE, --store DIR, --sources FILE, --worker FILE, --project DIR, --corpus NAME
 * (short for --manifest tests/Corpus/NAME/manifest.tsv --store var/corpus-NAME; not together with either).
 *
 * Guardrails (exit code 1): the number of tables or of figure or graphic hints of a document changed, a document lost
 * text, a document cannot be structured any more, a document lost more words of pdftotext than before (words removed on
 * purpose do not count; a document measured in one snapshot only is no violation). A wanted change is accepted for one
 * call: --accept tables:ID (kinds: tables, hints, text, broken, words). The lost words are compared only where both
 * snapshots read a document on the same path with its stages traced: a document whose reading path changed (layout,
 * plain text, no text) or that is not compared for another reason (stages not traced, no text, measure failed) is named
 * after the report. Uncommitted changes are not part of a git state: commit first. Exit
 * code 2: a bad call.
 */
final class CorpusCommand
{
    private const DEFAULT_MANIFEST = 'tests/Corpus/manifest.tsv';
    private const DEFAULT_STORE = 'var/corpus';
    private const DEFAULT_MAX_PAGES = 60;
    private const LIMIT_OF_MAX_PAGES = 1000;
    /** Eight bring little more and take every core of a developer machine. */
    private const DEFAULT_JOBS = 4;
    private const MAX_JOBS = 32;
    private const DEFAULT_TABLES = 'tests/Corpus/tables';
    private const DEFAULT_COLUMNS = 'tests/Corpus/columns.tsv';
    private const DEFAULT_PAGES = 'tests/Corpus/pages.tsv';
    private const DEFAULT_FRAMES = 'tests/Corpus/frames.tsv';
    private const DEFAULT_CELLS = 'tests/Corpus/textcells.tsv';
    private const MAX_CHANGE_LINES_SHOWN = 200;
    private const GLOBAL_OPTIONS = ['manifest', 'store', 'sources', 'worker', 'project', 'corpus'];
    private const CORPUS_NAME_PATTERN = '/^[a-z0-9-]+$/D';
    private const CORPUS_MANIFEST = 'tests/Corpus/%s/manifest.tsv';
    private const CORPUS_STORE = 'var/corpus-%s';
    private const ACCEPT_PATTERN = '/^(tables|hints|text|broken|words):(.+)$/D';
    private const OWN_OPTIONS = [
        'fetch' => ['limit', 'max-pages', 'limits'],
        'add' => ['max-pages', 'limits'],
        'run' => ['accept', 'profile', 'bootstrap', 'jobs'],
        'columns' => ['columns'],
        'pages' => ['pages'],
        'frames' => ['frames'],
        'cells' => ['cells'],
        'losses' => ['losses'],
        'figures' => ['figures'],
        'grids' => ['grids', 'touched'],
        'diff' => ['accept'],
        'show' => [],
        'tables' => ['tables'],
        'words' => ['document'],
    ];
    private const CATALOGUE_FILE = 'documents.tsv';
    private const LOSSES_FILE = 'losses.tsv';
    private const FIGURES_FILE = 'figures.tsv';
    private const GRIDS_FILE = 'grids.tsv';

    /**
     * The recorder factory is a test seam (PdfRecorder is @internal) and not covered by semantic versioning.
     *
     * @param resource                          $output          standard output of the tool
     * @param resource                          $errors          error output of the tool
     * @param (\Closure(int, CorpusStore, PopplerLimits): PdfRecorder)|null $recorderFactory builds the recorder for a page limit and limits; default: poppler
     */
    public function __construct(
        private $output,
        private $errors,
        private readonly ?\Closure $recorderFactory = null,
    ) {}

    /**
     * @param list<string> $arguments the arguments without the name of the script
     *
     * @return int the exit code: 0 clean, 1 guardrail or problems, 2 a bad call
     */
    public function run(array $arguments): int
    {
        try {
            $parsed = ArgumentList::parse($arguments);
            $ownOptions = self::OWN_OPTIONS[$parsed->command] ?? null;

            if ($ownOptions !== null) {
                $parsed->assertOnlyOptions([...self::GLOBAL_OPTIONS, ...$ownOptions]);
            }

            $corpus = $this->checkedCorpusName($parsed);
            $store = new CorpusStore($parsed->option('store') ?? ($corpus === null ? self::DEFAULT_STORE : sprintf(self::CORPUS_STORE, $corpus)));

            return match ($parsed->command) {
                'fetch' => $this->fetch($parsed, $store, $this->manifestPath($parsed), $parsed->words),
                'add' => $this->add($parsed, $store),
                'run' => $this->compareStates($parsed, $store),
                'diff' => $this->diff($parsed, $store),
                'show' => $this->show($parsed, $store),
                'tables' => $this->measureTables($parsed, $store),
                'columns' => $this->measureColumns($parsed, $store),
                'pages' => $this->measurePages($parsed, $store),
                'frames' => $this->measureFrames($parsed, $store),
                'cells' => $this->measureTextCells($parsed, $store),
                'losses' => $this->measureLosses($parsed, $store),
                'figures' => $this->measureFigures($parsed, $store),
                'grids' => $this->measureGrids($parsed, $store),
                'words' => $this->measureWords($parsed, $store),
                default => $this->usage(),
            };
        } catch (\InvalidArgumentException|\RuntimeException $error) {
            $this->error($error->getMessage());

            return 2;
        }
    }

    private function usage(): int
    {
        $this->error('Commands: fetch [ID...] [--limits FILE], add ID LOCATION [--limits FILE], run [BASE [HEAD]] [--accept KIND:ID ...] [--profile CLASS] [--bootstrap FILE] [--jobs N], diff A B, show ID [A B], tables [A [B]] [--tables DIR], columns [A] [--columns FILE], pages [A] [--pages FILE], frames [A] [--frames FILE], cells [A] [--cells FILE], losses [A] [--losses FILE], figures [A] [--figures FILE], grids [A] [--grids FILE] [--touched], words [A [B]] [--document ID]. Options: --manifest, --store, --sources, --worker, --project, --corpus NAME.');

        return 2;
    }

    /**
     * @param list<string> $onlyIds the documents to work on; empty for the whole manifest
     */
    private function fetch(ArgumentList $arguments, CorpusStore $store, string $manifestPath, array $onlyIds = []): int
    {
        $manifest = Manifest::fromFile($manifestPath);
        $limit = $arguments->intOption('limit', PHP_INT_MAX);
        $maxPages = min($arguments->intOption('max-pages', self::DEFAULT_MAX_PAGES), self::LIMIT_OF_MAX_PAGES);
        $fetcher = new PdfFetcher($this->sources($arguments, $manifestPath), $store);
        $limits = $this->recorderLimits($arguments);
        $recorder = ($this->recorderFactory ?? static fn(int $pages, CorpusStore $corpusStore, PopplerLimits $poppler): PdfRecorder => new PopplerRecorder(new ProcessRunner(), $corpusStore, $pages, $poppler))($maxPages, $store, $limits);

        $worked = 0;
        $recorded = 0;
        $textsAdded = 0;
        $searchedForWordBoxes = 0;
        $skipped = 0;
        $problems = 0;
        $manifestChanged = false;

        try {
            foreach ($manifest->entries() as $entry) {
                if ($worked >= $limit) {
                    break;
                }

                if ($onlyIds !== [] && !in_array($entry->id, $onlyIds, true)) {
                    continue;
                }

                $needsRecording = !$store->isRecorded($entry->id, $maxPages);
                $result = $fetcher->fetch($entry);

                if ($result->status === FetchResult::DOWNLOADED) {
                    ++$worked;
                }

                if ($result->status !== FetchResult::PRESENT) {
                    $this->say(sprintf("%-10s %s %s\n", $result->status, $entry->id, $result->detail));
                }

                if ($entry->sha256 === '' && $result->sha256 !== '' && $result->isUsable()) {
                    $manifest = $manifest->with($entry->withSha256($result->sha256));
                    $manifestChanged = true;
                }

                if (!$result->isUsable()) {
                    ++$problems;
                    continue;
                }

                if ($needsRecording) {
                    try {
                        $outcome = $recorder->record($entry->id);
                    } catch (\RuntimeException $error) {
                        $this->say(sprintf("%-10s %s %s\n", 'failed', $entry->id, $error->getMessage()));
                        ++$problems;
                        continue;
                    }

                    $outcome === PdfRecorder::RECORDED ? ++$recorded : ++$skipped;
                    ++$worked;
                    // A recording writes its text itself; when pdftotext failed, its meta file says why.
                    $textFailure = $outcome === PdfRecorder::RECORDED ? $store->textFailureOf($entry->id) : null;

                    if ($textFailure !== null) {
                        $this->say(sprintf("text failed %s %s\n", $entry->id, $textFailure));
                        ++$problems;
                    }

                    // They are part of the recording, so they are not counted on their own.
                    if ($this->needsItsWordBoxes($store, $entry->id) && !$this->tryToRecord($entry->id, $recorder->recordWordBoxes(...))) {
                        ++$problems;
                    }

                    continue;
                }

                $added = $this->addMissingOutputs($recorder, $store, $entry->id);
                $textsAdded += $added['texts'];
                $searchedForWordBoxes += $added['searchedForWordBoxes'];
                $problems += $added['problems'];
                $worked += array_sum($added);
            }
        } finally {
            // Also when the loop stops with an exception: the hashes of the documents loaded so far are not lost.
            if ($manifestChanged) {
                $manifest->writeTo($manifestPath);
            }
        }

        $this->say(sprintf("fetch: %d recorded, %d texts added, %d searched for pages that need word boxes, %d skipped (too many pages), %d problems; %d documents in the manifest\n", $recorded, $textsAdded, $searchedForWordBoxes, $skipped, $problems, count($manifest->entries())));

        return $problems === 0 ? 0 : 1;
    }

    /**
     * Adds to a document recorded before what a recording did not hold then: the text and the word boxes of pdftotext.
     *
     * @return array{texts: int, searchedForWordBoxes: int, problems: int} what was tried, each in one of the numbers
     */
    private function addMissingOutputs(PdfRecorder $recorder, CorpusStore $store, string $id): array
    {
        $added = ['texts' => 0, 'searchedForWordBoxes' => 0, 'problems' => 0];

        if ($this->needsItsText($store, $id)) {
            ++$added[$this->tryToRecord($id, $recorder->recordText(...)) ? 'texts' : 'problems'];
        }

        if ($this->needsItsWordBoxes($store, $id)) {
            ++$added[$this->tryToRecord($id, $recorder->recordWordBoxes(...)) ? 'searchedForWordBoxes' : 'problems'];
        }

        return $added;
    }

    /** A recorded document without the text of pdftotext, unless pdftotext failed for it before (named in its meta file). */
    private function needsItsText(CorpusStore $store, string $id): bool
    {
        return is_file($store->layoutPath($id)) && !is_file($store->textPath($id)) && $store->textFailureOf($id) === null;
    }

    /** A document with a layout whose word boxes were not recorded yet: recorded a moment ago, or before there were any. */
    private function needsItsWordBoxes(CorpusStore $store, string $id): bool
    {
        return is_file($store->layoutPath($id)) && !$store->hasRecordedWordBoxes($id);
    }

    /**
     * Adds an output of poppler to a recorded document.
     *
     * @param \Closure(string): void $record gets the id of the document
     *
     * @return bool false when poppler failed (named on the output)
     */
    private function tryToRecord(string $id, \Closure $record): bool
    {
        try {
            $record($id);
        } catch (\RuntimeException $error) {
            $this->say(sprintf("%-10s %s %s\n", 'failed', $id, $error->getMessage()));

            return false;
        }

        return true;
    }

    /**
     * The limits of the recorder, changed by the JSON object of --limits (only the limits it names).
     *
     * @throws \InvalidArgumentException when the file cannot be read, is no JSON object or names a bad limit
     */
    private function recorderLimits(ArgumentList $arguments): PopplerLimits
    {
        $file = $arguments->option('limits');

        if ($file === null) {
            return PopplerRecorder::defaultLimits();
        }

        $content = is_file($file) ? @file_get_contents($file) : false;

        if ($content === false) {
            throw new \InvalidArgumentException(sprintf('--limits "%s" cannot be read', $file));
        }

        $changes = json_decode($content, true);

        if (!is_array($changes) || array_is_list($changes) && $changes !== []) {
            throw new \InvalidArgumentException(sprintf('--limits "%s" is no JSON object', $file));
        }

        $limits = PopplerRecorder::defaultLimits()->withChangedLimits($changes);

        foreach (array_keys($changes) as $name) {
            if (!self::isALimitOfTheRecorder((string) $name)) {
                throw new \InvalidArgumentException(sprintf('The corpus cannot use the limit %s (the recorder runs pdfinfo, pdftohtml, pdfimages, pdftocairo and pdftotext only, and the worker reads no drawings with limits).', $name));
            }
        }

        return $limits;
    }

    private static function isALimitOfTheRecorder(string $name): bool
    {
        foreach (PopplerRecorder::PROGRAMS as $program) {
            if (str_starts_with($name, $program)) {
                return true;
            }
        }

        return false;
    }

    private function add(ArgumentList $arguments, CorpusStore $store): int
    {
        // A bad --limits stops the call before anything is downloaded or written (fetch reads the limits again).
        $this->recorderLimits($arguments);

        if (count($arguments->words) !== 2) {
            throw new \InvalidArgumentException('Name the document and where its PDF is, e.g. "add contract-1 docs/contract-1.pdf" (a relative path is resolved against the directory of the manifest).');
        }

        [$id, $location] = $arguments->words;

        if (!CorpusStore::isDocumentId($id)) {
            throw new \InvalidArgumentException(CorpusStore::describeInvalidId($id));
        }

        $manifestPath = $this->manifestPath($arguments);
        $manifest = Manifest::fromFile($manifestPath);
        $known = $manifest->find($id);

        if ($known !== null && $known->location !== $location) {
            throw new \InvalidArgumentException(sprintf('"%s" is already in the manifest with the location "%s"; remove its line from the manifest first', $id, $known->location));
        }

        $entry = new ManifestEntry($id, $location, $known === null ? '' : $known->sha256);
        $manifest->with($entry);
        $result = (new PdfFetcher($this->sources($arguments, $manifestPath), $store))->fetch($entry);

        if (!$result->isUsable()) {
            // The manifest stays as it was: a line for a document that cannot be loaded would break every later fetch.
            $this->say(sprintf("%-10s %s %s\n", $result->status, $id, $result->detail));

            return 1;
        }

        $manifest->with($entry->withSha256($result->sha256))->writeTo($manifestPath);
        $this->say(sprintf("added %s %s\n", $id, $location));

        return $this->fetch($arguments, $store, $manifestPath, [$id]);
    }

    private function compareStates(ArgumentList $arguments, CorpusStore $store): int
    {
        $jobs = $this->numberOfJobs($arguments);
        $runner = new ProcessRunner();
        $sources = new SourceTree($runner, $arguments->option('project') ?? '.');
        $worker = $arguments->option('worker') ?? __DIR__ . '/../../bin/corpus-structure';

        if (!is_file($worker)) {
            throw new \InvalidArgumentException(sprintf('--worker "%s" is no file', $worker));
        }

        $run = new CorpusRun($store, $sources, $worker, $arguments->option('profile'), $arguments->option('bootstrap'), $jobs);
        $base = $arguments->words[0] ?? $sources->latestTag();
        $head = $arguments->words[1] ?? 'HEAD';

        $this->say(WordMeasureReport::noticeOfAMissingExtension(extension_loaded('intl')) ?? '');
        $this->say(sprintf("structuring the corpus with %s and %s ...\n", $base, $head));
        [$baseName, $headName] = $run->snapshots([$base, $head], $this->sayMessagesOfTheWorker(...));
        file_put_contents($store->root . '/last-run.txt', $baseName . "\n" . $headName . "\n");

        return $this->compareAndPrint($store->snapshotDirectory($baseName), $store->snapshotDirectory($headName), $arguments);
    }

    /**
     * @throws \InvalidArgumentException when the value is no whole number in the allowed range
     */
    private function numberOfJobs(ArgumentList $arguments): int
    {
        $value = $arguments->option('jobs');

        if ($value === null) {
            return self::DEFAULT_JOBS;
        }

        // Not intOption(): every bad value, whatever is wrong with it, gets the one message that names the range.
        $jobs = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_JOBS]]);

        if ($jobs === false) {
            throw new \InvalidArgumentException(sprintf('Option --jobs needs a whole number from 1 to %d', self::MAX_JOBS));
        }

        return $jobs;
    }

    private function sayMessagesOfTheWorker(string $ref, string $messages): void
    {
        $this->say(sprintf("messages of the worker for %s:\n%s\n", $ref, rtrim($messages)));
    }

    private function diff(ArgumentList $arguments, CorpusStore $store): int
    {
        if (count($arguments->words) !== 2) {
            throw new \InvalidArgumentException('Name two snapshots: "diff A B".');
        }

        return $this->compareAndPrint($this->snapshotDirectory($store, $arguments->words[0]), $this->snapshotDirectory($store, $arguments->words[1]), $arguments);
    }

    private function show(ArgumentList $arguments, CorpusStore $store): int
    {
        $id = $arguments->words[0] ?? throw new \InvalidArgumentException('Name a document: "show ID".');

        if (!CorpusStore::isDocumentId($id)) {
            throw new \InvalidArgumentException(CorpusStore::describeInvalidId($id));
        }

        if (count($arguments->words) >= 3) {
            [$base, $head] = [$arguments->words[1], $arguments->words[2]];
        } else {
            $last = @file($store->root . '/last-run.txt', FILE_IGNORE_NEW_LINES);

            if ($last === false || count($last) < 2) {
                throw new \InvalidArgumentException('There is no run yet; name two snapshots: "show ID A B".');
            }

            [$base, $head] = $last;
        }

        $read = function (string $name) use ($store, $id): array {
            $file = $this->snapshotDirectory($store, $name) . '/' . $id . '.txt';

            if (!is_file($file)) {
                throw new \InvalidArgumentException(sprintf('Snapshot %s has no document %s', $name, $id));
            }

            return file($file, FILE_IGNORE_NEW_LINES) ?: [];
        };
        $changes = LineDiff::changes($read($base), $read($head));

        $this->say(sprintf("%s: %d changed lines between %s and %s\n", $id, count($changes), $base, $head));

        foreach (array_slice($changes, 0, self::MAX_CHANGE_LINES_SHOWN) as $line) {
            $this->say(mb_strimwidth($line, 0, 200, ' ...') . "\n");
        }

        return 0;
    }

    private function measureTables(ArgumentList $arguments, CorpusStore $store): int
    {
        $names = $this->snapshotNamesOrHeadOfTheLastRun($arguments, $store, 'tables');
        $references = ReferenceTableSet::fromDirectory($arguments->option('tables') ?? self::DEFAULT_TABLES);
        $measure = new SnapshotTableScorer();
        $report = new TableMeasureReport();
        $scores = array_map(fn(string $name): array => $measure->scores($this->snapshotDirectory($store, $name), $references), $names);

        $this->say(count($scores) === 1
            ? $report->render($scores[0])
            : $report->renderComparison($names[0], $names[1], $scores[0], $scores[1]));

        return 0;
    }

    private function measureColumns(ArgumentList $arguments, CorpusStore $store): int
    {
        if (count($arguments->words) > 1) {
            throw new \InvalidArgumentException('Name at most one snapshot: "columns [A]".');
        }

        $names = $arguments->words === [] ? $this->snapshotNamesOrHeadOfTheLastRun($arguments, $store, $arguments->command) : $arguments->words;
        $references = ColumnReferenceSet::fromFile($arguments->option('columns') ?? self::DEFAULT_COLUMNS);
        $scorer = new SnapshotColumnScorer();
        $directory = $this->snapshotDirectory($store, $names[0]);
        $report = new ColumnMeasureReport();

        $this->say($report->render($scorer->scores($directory, $references)) . $report->renderUnclearRegions($scorer->countUnclearRegions($directory)));

        return 0;
    }

    private function measurePages(ArgumentList $arguments, CorpusStore $store): int
    {
        if (count($arguments->words) > 1) {
            throw new \InvalidArgumentException('Name at most one snapshot: "pages [A]".');
        }

        $names = $arguments->words === [] ? $this->snapshotNamesOrHeadOfTheLastRun($arguments, $store, $arguments->command) : $arguments->words;
        $references = PageReferenceSet::fromFile($arguments->option('pages') ?? self::DEFAULT_PAGES);
        $scorer = new SnapshotPageScorer();
        $directory = $this->snapshotDirectory($store, $names[0]);
        $report = new PageMeasureReport();

        $this->say($report->render($scorer->scores($directory, $references)) . $report->renderLinesLeft($scorer->countLinesLeft($directory)));

        return 0;
    }

    private function measureFrames(ArgumentList $arguments, CorpusStore $store): int
    {
        if (count($arguments->words) > 1) {
            throw new \InvalidArgumentException('Name at most one snapshot: "frames [A]".');
        }

        $names = $arguments->words === [] ? $this->snapshotNamesOrHeadOfTheLastRun($arguments, $store, $arguments->command) : $arguments->words;
        $references = FrameReferenceSet::fromFile($arguments->option('frames') ?? self::DEFAULT_FRAMES);
        $directory = $this->snapshotDirectory($store, $names[0]);

        $this->say((new FrameMeasureReport())->render((new SnapshotFrameScorer())->scores($directory, $references)));

        return 0;
    }

    private function measureLosses(ArgumentList $arguments, CorpusStore $store): int
    {
        if (count($arguments->words) > 1) {
            throw new \InvalidArgumentException('Name at most one snapshot: "losses [A]".');
        }

        $names = $arguments->words === [] ? $this->snapshotNamesOrHeadOfTheLastRun($arguments, $store, $arguments->command) : $arguments->words;
        $references = LossReferenceSet::fromFile($arguments->option('losses') ?? dirname($this->manifestPath($arguments)) . '/' . self::LOSSES_FILE);
        $directory = $this->snapshotDirectory($store, $names[0]);

        $this->say((new LossMeasureReport())->render((new SnapshotLossScorer())->scores($directory, $references)));

        return 0;
    }

    private function measureFigures(ArgumentList $arguments, CorpusStore $store): int
    {
        if (count($arguments->words) > 1) {
            throw new \InvalidArgumentException('Name at most one snapshot: "figures [A]".');
        }

        $names = $arguments->words === [] ? $this->snapshotNamesOrHeadOfTheLastRun($arguments, $store, $arguments->command) : $arguments->words;
        $references = FigureReferenceSet::fromFile($arguments->option('figures') ?? dirname($this->manifestPath($arguments)) . '/' . self::FIGURES_FILE);
        $directory = $this->snapshotDirectory($store, $names[0]);

        $this->say((new FigureMeasureReport())->render((new SnapshotFigureScorer())->scores($directory, $references)));

        return 0;
    }

    private function measureGrids(ArgumentList $arguments, CorpusStore $store): int
    {
        if (count($arguments->words) > 1) {
            throw new \InvalidArgumentException('Name at most one snapshot: "grids [A]".');
        }

        $names = $arguments->words === [] ? $this->snapshotNamesOrHeadOfTheLastRun($arguments, $store, $arguments->command) : $arguments->words;
        $references = GridReferenceSet::fromFile($arguments->option('grids') ?? dirname($this->manifestPath($arguments)) . '/' . self::GRIDS_FILE);
        $directory = $this->snapshotDirectory($store, $names[0]);

        $scorer = new SnapshotGridScorer();

        $this->say($arguments->hasFlag('touched')
            ? (new TouchedGridReport())->render($scorer->collectTouchedGrids($directory, $references)) . $this->describeMissingComparisons($scorer->listDocumentsWithoutTheComparison($directory))
            : (new GridMeasureReport())->render($scorer->scores($directory, $references)));

        return 0;
    }

    /**
     * @param list<string> $documentIds
     */
    private function describeMissingComparisons(array $documentIds): string
    {
        return $documentIds === [] ? '' : sprintf(
            "%d %s without the comparison (run the corpus from a checkout whose worker writes it): %s\n",
            count($documentIds),
            count($documentIds) === 1 ? 'document' : 'documents',
            implode(', ', $documentIds),
        );
    }

    private function measureTextCells(ArgumentList $arguments, CorpusStore $store): int
    {
        if (count($arguments->words) > 1) {
            throw new \InvalidArgumentException('Name at most one snapshot: "cells [A]".');
        }

        $names = $arguments->words === [] ? $this->snapshotNamesOrHeadOfTheLastRun($arguments, $store, $arguments->command) : $arguments->words;
        $references = TextCellReferenceSet::fromFile($arguments->option('cells') ?? self::DEFAULT_CELLS);
        $directory = $this->snapshotDirectory($store, $names[0]);

        $this->say((new TextCellMeasureReport())->render((new SnapshotTextCellScorer())->scores($directory, $references)));

        return 0;
    }

    private function measureWords(ArgumentList $arguments, CorpusStore $store): int
    {
        $names = $this->snapshotNamesOrHeadOfTheLastRun($arguments, $store, 'words');
        $document = $arguments->option('document');
        $scorer = new SnapshotWordScorer();
        $report = new WordMeasureReport();

        if ($document !== null) {
            if (count($names) !== 1) {
                throw new \InvalidArgumentException('--document shows one document of one snapshot: "words [A] --document ID".');
            }

            $this->say($report->renderDocument($this->wordScoreOf($document, $scorer->scores($this->snapshotDirectory($store, $names[0])), $names[0], $store)));

            return 0;
        }

        $measured = array_map(fn(string $name): array => $scorer->scores($this->snapshotDirectory($store, $name)), $names);

        if (count($measured) === 2) {
            $this->say($report->renderComparison($names[0], $names[1], $measured[0]['scores'], $measured[1]['scores']));

            return 0;
        }

        $manifestPath = $this->manifestPath($arguments);
        [$unavailable, $skipped] = $this->documentsOfTheManifestNotRecorded($store, Manifest::fromFile($manifestPath));
        $notMeasured = [];
        $snapshotDirectory = $this->snapshotDirectory($store, $names[0]);

        foreach ($measured[0]['notMeasured'] as $id) {
            $notMeasured[$id] = $this->reasonWhyNotMeasured($store, $snapshotDirectory, $id);
        }

        $this->say($report->render($measured[0]['scores'], $notMeasured, $this->catalogueBeside($manifestPath), $unavailable, $skipped));

        return 0;
    }

    /**
     * @param array{scores: array<string, WordScore>, notMeasured: list<string>} $measured
     */
    private function wordScoreOf(string $id, array $measured, string $snapshotName, CorpusStore $store): WordScore
    {
        if (!CorpusStore::isDocumentId($id)) {
            throw new \InvalidArgumentException(CorpusStore::describeInvalidId($id));
        }

        foreach ($measured['scores'] as $score) {
            if ($score->id === $id) {
                return $score;
            }
        }

        if (in_array($id, $measured['notMeasured'], true)) {
            throw new \InvalidArgumentException(sprintf('Document %s is not measured in snapshot %s: %s', $id, $snapshotName, $this->reasonWhyNotMeasured($store, $this->snapshotDirectory($store, $snapshotName), $id)));
        }

        throw new \InvalidArgumentException(sprintf('Snapshot %s has no document %s', $snapshotName, $id));
    }

    /**
     * Why a document of a snapshot has no word measure, checked in this order: pdftotext failed when it was recorded, the
     * store has no text of pdftotext, the words file is there but holds no readable word measure, else the snapshot was
     * written without it.
     */
    private function reasonWhyNotMeasured(CorpusStore $store, string $snapshotDirectory, string $id): string
    {
        $textFailure = $store->textFailureOf($id);

        if ($textFailure !== null) {
            return WordMeasureReport::reasonOfAFailedText($textFailure);
        }

        if (!is_file($store->textPath($id))) {
            return WordMeasureReport::NO_TEXT_OF_PDFTOTEXT;
        }

        $wordsFileName = $id . SnapshotWordScorer::WORDS_SUFFIX;
        $json = @file_get_contents($snapshotDirectory . '/' . $wordsFileName);

        if ($json !== false && WordScore::fromJson($id, $json) === null) {
            return WordMeasureReport::reasonOfAnUnreadableWordsFile($wordsFileName);
        }

        return WordMeasureReport::NO_WORD_MEASURE;
    }

    /**
     * @return array{list<string>, list<string>} the documents that are not recorded (not loaded or the recording failed),
     *                                           and those skipped for having more pages than the limit
     */
    private function documentsOfTheManifestNotRecorded(CorpusStore $store, Manifest $manifest): array
    {
        $unavailable = [];
        $skipped = [];

        foreach (array_keys($manifest->entries()) as $id) {
            $id = (string) $id;

            if (is_file($store->layoutPath($id))) {
                continue;
            }

            $meta = json_decode((string) @file_get_contents($store->metaPath($id)), true);

            if (is_array($meta) && isset($meta['skipped'])) {
                $skipped[] = $id;
            } else {
                $unavailable[] = $id;
            }
        }

        return [$unavailable, $skipped];
    }

    private function catalogueBeside(string $manifestPath): DocumentCatalogue
    {
        $file = dirname($manifestPath) . '/' . self::CATALOGUE_FILE;

        return is_file($file) ? DocumentCatalogue::fromFile($file) : DocumentCatalogue::none();
    }

    /**
     * @return list<string> one or two snapshot names: those named, else the head of the last run
     */
    private function snapshotNamesOrHeadOfTheLastRun(ArgumentList $arguments, CorpusStore $store, string $command): array
    {
        if (count($arguments->words) > 2) {
            throw new \InvalidArgumentException(sprintf('Name at most two snapshots: "%s [A [B]]".', $command));
        }

        if ($arguments->words !== []) {
            return $arguments->words;
        }

        $last = @file($store->root . '/last-run.txt', FILE_IGNORE_NEW_LINES);

        if ($last === false || count($last) < 2) {
            throw new \InvalidArgumentException(sprintf('There is no run yet; name a snapshot: "%s A"', $command));
        }

        return [$last[1]];
    }

    private function snapshotDirectory(CorpusStore $store, string $nameOrDirectory): string
    {
        $directory = is_dir($nameOrDirectory) ? $nameOrDirectory : $store->snapshotDirectory($nameOrDirectory);

        if (!is_file($directory . '/summary.tsv')) {
            throw new \InvalidArgumentException(sprintf('No snapshot at %s', $directory));
        }

        return $directory;
    }

    private function compareAndPrint(string $baseDirectory, string $headDirectory, ArgumentList $arguments): int
    {
        $accepted = [];

        foreach ($arguments->optionValues('accept') as $value) {
            $isValid = preg_match(self::ACCEPT_PATTERN, $value, $match) === 1 && CorpusStore::isDocumentId($match[2]);

            if (!$isValid) {
                throw new \InvalidArgumentException(sprintf('--accept needs KIND:ID with a kind of tables, hints, text, broken or words, not "%s"', $value));
            }

            $accepted[$match[1]][] = $match[2];
        }

        $base = SnapshotSummary::load($baseDirectory);
        $head = SnapshotSummary::load($headDirectory);
        $scorer = new SnapshotWordScorer();
        $baseWords = $scorer->scores($baseDirectory)['scores'];
        $headMeasure = $scorer->scores($headDirectory);
        $headWords = $headMeasure['scores'];
        $result = (new SnapshotComparison())->compare($base, $head, $accepted, WordGuardrail::violations($baseWords, $headWords, $headMeasure['notMeasured']));

        $this->say((new SnapshotReport())->render($base, $head, $result));

        foreach (WordGuardrail::pathChanges($baseWords, $headWords) as $change) {
            $this->say('reading path changed: ' . $change . "\n");
        }

        foreach (WordGuardrail::notCompared($baseWords, $headWords) as $document) {
            $this->say('not compared: ' . $document . "\n");
        }

        return $result->isClean() ? 0 : 1;
    }

    private function manifestPath(ArgumentList $arguments): string
    {
        $corpus = $arguments->option('corpus');

        return $arguments->option('manifest') ?? ($corpus === null ? self::DEFAULT_MANIFEST : sprintf(self::CORPUS_MANIFEST, $corpus));
    }

    /**
     * The name of --corpus, checked: a plain name whose manifest exists, given without --manifest and --store.
     *
     * @throws \InvalidArgumentException for a bad name, a corpus without manifest or a conflicting option
     */
    private function checkedCorpusName(ArgumentList $arguments): ?string
    {
        $corpus = $arguments->option('corpus');

        if ($corpus === null) {
            return null;
        }

        foreach (['manifest', 'store'] as $option) {
            if ($arguments->option($option) !== null) {
                throw new \InvalidArgumentException(sprintf('--corpus names the manifest and the store itself; leave out --%s', $option));
            }
        }

        if (preg_match(self::CORPUS_NAME_PATTERN, $corpus) !== 1) {
            throw new \InvalidArgumentException(sprintf('"%s" is no corpus name: use lowercase letters, digits and dashes', $corpus));
        }

        if (!is_file(sprintf(self::CORPUS_MANIFEST, $corpus))) {
            throw new \InvalidArgumentException(sprintf('There is no manifest %s: run the tool in the directory of the project', sprintf(self::CORPUS_MANIFEST, $corpus)));
        }

        return $corpus;
    }

    /**
     * @return list<PdfSource>
     */
    private function sources(ArgumentList $arguments, string $manifestPath): array
    {
        $file = $arguments->option('sources');

        return $file === null ? PdfSourceList::defaults(dirname($manifestPath)) : PdfSourceList::fromFile($file);
    }

    private function say(string $text): void
    {
        fwrite($this->output, $text);
    }

    private function error(string $text): void
    {
        fwrite($this->errors, $text . "\n");
    }
}
