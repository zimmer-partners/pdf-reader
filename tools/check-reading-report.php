#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * The proof of the reading report on a corpus: runs the real conversion (PdfConverter with the recorded poppler output
 * of the store, with its word boxes, RecordedPdfTextExtractor) for every recorded document and compares its report with the words file of a
 * snapshot of bin/corpus (`<snapshot directory>/<id>.words.json`):
 *   - the path (layout or plain text; a document without text gives no report),
 *   - words, found (found + joined + split of the words file), removed rightly (onPurpose), lost with reason by reason
 *     (lossWithReason), lost without reason (lost) and the lost words without reason by page (lostCountByPage).
 * It prints one line per difference and a summary `<n> documents, <m> differ`, then the time of ReadingCheck::check() and the report
 * per document (median, 95th percentile, maximum) and its share of the conversion. The recorded extractor reads files,
 * so the conversion time here holds no poppler time (meta.json does not record it): the share is of the conversion
 * without poppler.
 *
 *   php tools/check-reading-report.php <store> <snapshot directory>
 *
 * The exit code is 1 when a document differs.
 */

use PdfReader\Corpus\CorpusStore;
use PdfReader\Corpus\RecordedPdfTextExtractor;
use PdfReader\Corpus\WordScore;
use PdfReader\Corpus\WordsJsonFormatter;
use PdfReader\Exception\NoTextException;
use PdfReader\PdfConverter;
use PdfReader\Poppler\TimeBudget;
use PdfReader\Profile\Profile;
use PdfReader\ReaderSettings;
use PdfReader\Report\ReadingCheck;
use PdfReader\Report\ReadingPath;
use PdfReader\Report\ReadingReport;

require __DIR__ . '/../vendor/autoload.php';

/** The budget of one conversion: the recorded extractor costs no poppler time, only structuring and the check. */
const CONVERSION_BUDGET_IN_SECONDS = 3600;

const NANOSECONDS_PER_SECOND = 1_000_000_000;

const PERCENTILE_95 = 0.95;

$arguments = $_SERVER['argv'] ?? [];

if (count($arguments) !== 3 || !is_dir($arguments[1]) || !is_dir($arguments[2])) {
    fwrite(STDERR, "Usage: php tools/check-reading-report.php <store> <snapshot directory>\n");
    exit(2);
}

[, $storeRoot, $snapshotDirectory] = $arguments;
$store = new CorpusStore(rtrim($storeRoot, '/'));
$profile = Profile::standard();
$lastCheck = new TimeOfTheLastCheck();
// The check starts with its question for intl and ends right before the reading reporter gets the report (only the
// building of the report lies between), so these two seams time it without a subclass.
$timedCheck = new ReadingCheck(isIntlLoaded: static function () use ($lastCheck): bool {
    $lastCheck->start();

    return extension_loaded('intl');
});

$checked = 0;
$differing = 0;
$times = [];

foreach ($store->recordedIds() as $id) {
    $wordsFile = rtrim($snapshotDirectory, '/') . '/' . $id . '.words.json';

    if (!is_file($wordsFile)) {
        continue;
    }

    $score = WordScore::fromJson($id, (string) file_get_contents($wordsFile));

    if ($score === null) {
        echo "$id: the words file cannot be read\n";
        ++$differing;
        continue;
    }

    $reports = [];
    $settings = new ReaderSettings(readingReporter: static function (ReadingReport $report) use (&$reports, $lastCheck): void {
        $lastCheck->stop();
        $reports[] = $report;
    });
    $extractor = new RecordedPdfTextExtractor($store, $id, $profile->conventions);
    $converter = new PdfConverter($profile, $extractor, $settings, null, $timedCheck);
    $start = hrtime(true);

    try {
        $converter->convert('', $extractor->pageCount(''), TimeBudget::startingNow(CONVERSION_BUDGET_IN_SECONDS));
        $failure = null;
    } catch (NoTextException) {
        $failure = WordsJsonFormatter::PATH_NO_TEXT;
    } catch (\Throwable $error) {
        $failure = 'conversion failed: ' . $error::class . ': ' . $error->getMessage();
    }

    $conversionSeconds = (hrtime(true) - $start) / NANOSECONDS_PER_SECOND;
    ++$checked;

    $secondsOfTheCheck = $lastCheck->takeSeconds();

    if ($secondsOfTheCheck !== null) {
        $times[$id] = ['check' => $secondsOfTheCheck, 'share' => $conversionSeconds > 0 ? $secondsOfTheCheck / $conversionSeconds : 0.0];
    }

    $differences = differencesOfTheReport($score, $reports, $failure);

    foreach ($differences as $difference) {
        echo "$id: $difference\n";
    }

    if ($differences !== []) {
        ++$differing;
    }
}

printf("%d documents, %d differ\n", $checked, $differing);
printTimes($times);

exit($differing === 0 ? 0 : 1);

/**
 * @param list<ReadingReport> $reports
 *
 * @return list<string>
 */
function differencesOfTheReport(WordScore $score, array $reports, ?string $failure): array
{
    if ($score->path === WordsJsonFormatter::PATH_NO_TEXT || $failure !== null) {
        return $score->path === $failure && $reports === [] ? [] : [sprintf('words file path %s, conversion %s', $score->path, $failure ?? 'produced a document')];
    }

    if (count($reports) !== 1) {
        return [sprintf('%d reports instead of one', count($reports))];
    }

    $report = $reports[0];
    $expectedPath = $score->path === WordsJsonFormatter::PATH_PLAIN ? ReadingPath::PlainText : ReadingPath::Layout;
    $check = $report->wordCheck;

    if ($report->path !== $expectedPath || $check === null) {
        return [sprintf('path %s (words file %s), unchecked: %s', $report->path->value, $score->path, $report->uncheckedCause->value ?? '-')];
    }

    $lossWithReason = $score->lossWithReason;
    ksort($lossWithReason);
    $reportedLossWithReason = $check->lostWithReason;
    ksort($reportedLossWithReason);
    $reportedPages = [];

    foreach ($check->pagesWithLoss as $page) {
        if ($page->lostWithoutReason > 0) {
            $reportedPages[$page->pdfPage] = $page->lostWithoutReason;
        }
    }

    $pairs = [
        'words' => [$score->words, $check->words],
        'found' => [$score->found + $score->joined + $score->split, $check->found],
        'removed rightly' => [$score->onPurpose, $check->removedRightly],
        'lost with reason' => [$lossWithReason, $reportedLossWithReason],
        'lost without reason' => [$score->lost, $check->lostWithoutReason],
        'lost without reason by page' => [$score->lostCountByPage, $reportedPages],
    ];
    $differences = [];

    foreach ($pairs as $name => [$expected, $reported]) {
        if ($expected != $reported) {
            $differences[] = sprintf('%s: words file %s, report %s', $name, json_encode($expected), json_encode($reported));
        }
    }

    return $differences;
}

/**
 * @param array<string, array{check: float, share: float}> $times the seconds of the check and its share of the conversion,
 *                                                                by document
 */
function printTimes(array $times): void
{
    $checkSeconds = array_column($times, 'check');
    $shares = array_column($times, 'share');

    if ($checkSeconds === [] || $shares === []) {
        echo "no check was timed\n";

        return;
    }

    sort($checkSeconds);
    sort($shares);
    uasort($times, static fn(array $a, array $b): int => $b['check'] <=> $a['check']);

    printf(
        "check: median %.3f s, 95th percentile %.3f s, maximum %.3f s (%s)\n",
        percentile($checkSeconds, 0.5),
        percentile($checkSeconds, PERCENTILE_95),
        max($checkSeconds),
        (string) array_key_first($times),
    );
    printf(
        "share of the conversion without poppler: median %.1f %%, 95th percentile %.1f %%, maximum %.1f %%\n",
        100 * percentile($shares, 0.5),
        100 * percentile($shares, PERCENTILE_95),
        100 * max($shares),
    );
}

/**
 * The value at the share of a sorted list (nearest rank).
 *
 * @param non-empty-list<float> $sortedValues
 */
function percentile(array $sortedValues, float $share): float
{
    $index = max(0, (int) ceil($share * count($sortedValues)) - 1);

    return $sortedValues[$index];
}

/** The time of the last check of a conversion, taken once. */
final class TimeOfTheLastCheck
{
    private ?float $seconds = null;

    private ?int $startedAt = null;

    public function start(): void
    {
        $this->startedAt = hrtime(true);
    }

    public function stop(): void
    {
        if ($this->startedAt !== null) {
            $this->seconds = (hrtime(true) - $this->startedAt) / NANOSECONDS_PER_SECOND;
            $this->startedAt = null;
        }
    }

    /** The seconds of the check since the last call; null when no check ran. */
    public function takeSeconds(): ?float
    {
        $seconds = $this->seconds;
        $this->seconds = null;

        return $seconds;
    }
}
