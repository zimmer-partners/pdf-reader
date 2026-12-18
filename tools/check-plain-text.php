#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * The check of the plain text renderer on the corpus: reads the `<id>.json` and `<id>.txt` that tools/render-corpus.php
 * wrote and checks per document that
 *   - no markup of HTML or Markdown is in the plain text (no `<tag>`, no `](`, no `[^n]`),
 *   - the words (runs of letters and digits) of the plain text are those of the document model in the same order: the
 *     title, then per block its text (headings, paragraphs, list markers and items, cells row by row, the entries of a
 *     table of contents, the text of a hint), then the title and the notes of the footnote list. A footnote marker in a
 *     text counts as the renderer writes it (`[label]`, or the bare number where the document has no such footnote).
 *
 *   php tools/check-plain-text.php <directory of render-corpus.php>
 *
 * The exit code is 1 when a document differs.
 */

use PdfReader\Document\BlockKind;
use PdfReader\Document\Document;
use PdfReader\Document\InlineSpan;
use PdfReader\Document\TextBlock;
use PdfReader\Render\FootnoteIndex;
use PdfReader\Render\HintText;
use PdfReader\Render\InlineTokenKind;
use PdfReader\Render\InlineTokens;
use PdfReader\Render\Labels;
use PdfReader\Render\PlainHeadingText;

require __DIR__ . '/../vendor/autoload.php';

$arguments = $_SERVER['argv'] ?? [];

if (count($arguments) !== 2 || !is_dir($arguments[1])) {
    fwrite(STDERR, "Usage: php tools/check-plain-text.php <directory of render-corpus.php>\n");
    exit(2);
}

$directory = rtrim($arguments[1], '/');
$labels = new Labels();
$checked = 0;
$failures = 0;

foreach (glob($directory . '/*.txt') ?: [] as $plainFile) {
    $id = basename($plainFile, '.txt');
    ++$checked;

    foreach (differencesOf((string) file_get_contents($plainFile), documentOf($directory . '/' . $id . '.json'), $labels) as $difference) {
        ++$failures;
        echo $id . ': ' . $difference . "\n";
    }
}

echo $checked . ' documents checked, ' . $failures . " differences\n";
exit($failures === 0 ? 0 : 1);

function documentOf(string $file): ?Document
{
    $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

    return is_array($data) ? Document::fromArray($data) : null;
}

/**
 * @return list<string>
 */
function differencesOf(string $plain, ?Document $document, Labels $labels): array
{
    if ($document === null || str_starts_with($plain, 'FAILED')) {
        return ['the document could not be rendered or read'];
    }

    $differences = [];

    if (preg_match('/<\/?[a-z][^>]*>|\]\(|\[\^\d+\]/', $plain, $markup) === 1) {
        $differences[] = 'markup in the plain text: "' . $markup[0] . '"';
    }

    $expected = wordsOf(textOfModel($document, $labels));
    $actual = wordsOf($plain);

    if ($expected !== $actual) {
        $differences[] = describeFirstDifference($expected, $actual);
    }

    return $differences;
}

/**
 * The text of the document in the order the renderer writes it, with nothing of the format: only what must be there.
 */
function textOfModel(Document $document, Labels $labels): string
{
    $footnotes = FootnoteIndex::byNumber($document->blocks);
    $footnoteLabels = array_map(static fn(TextBlock $footnote): string => (string) $footnote->marker, $footnotes);
    $parts = [PlainHeadingText::of((string) $document->title)];

    foreach ($document->blocks as $block) {
        $parts[] = match ($block->kind) {
            BlockKind::Heading => PlainHeadingText::of($block->text),
            BlockKind::TableOfContents => implode(' ', [PlainHeadingText::of($block->text), ...array_map(static fn($entry): string => PlainHeadingText::of($entry->title), $block->entries)]),
            BlockKind::ListItem => $block->marker . ' ' . withMarkers($block->text, $block->spans, $footnoteLabels),
            BlockKind::Table => implode(' ', array_merge(...array_map(
                static fn($row): array => array_map(static fn($cell): string => withMarkers($cell->text, $cell->spans, $footnoteLabels), $row->cells),
                $block->rows,
            ))),
            BlockKind::FigureHint, BlockKind::GraphicHint => HintText::describe($block, $labels),
            BlockKind::Footnote => '',
            default => withMarkers($block->text, $block->spans, $footnoteLabels),
        };
    }

    if ($footnotes !== []) {
        $parts[] = $labels->footnotes;

        foreach ($footnotes as $footnote) {
            $parts[] = '[' . $footnote->marker . '] ' . withMarkers($footnote->text, $footnote->spans, $footnoteLabels);
        }
    }

    return implode("\n", $parts);
}

/**
 * The text with its footnote markers where the spans put them.
 *
 * @param list<InlineSpan>       $spans
 * @param array<int, string>     $footnoteLabels
 */
function withMarkers(string $text, array $spans, array $footnoteLabels): string
{
    $written = '';

    foreach (InlineTokens::of($text, $spans) as $token) {
        $written .= $token->kind === InlineTokenKind::FootnoteReference
            ? (isset($footnoteLabels[(int) $token->footnoteNumber]) ? '[' . $footnoteLabels[(int) $token->footnoteNumber] . ']' : (string) $token->footnoteNumber)
            : $token->text;
    }

    return $written;
}

/**
 * @return list<string> the words: runs of letters and digits
 */
function wordsOf(string $text): array
{
    preg_match_all('/[\p{L}\p{N}]+/u', $text, $matches);

    return $matches[0];
}

/**
 * @param list<string> $expected
 * @param list<string> $actual
 */
function describeFirstDifference(array $expected, array $actual): string
{
    $position = 0;

    while (isset($expected[$position], $actual[$position]) && $expected[$position] === $actual[$position]) {
        ++$position;
    }

    return sprintf(
        'word %d of %d (model) / %d (plain text) differs: model "%s", plain text "%s"',
        $position + 1,
        count($expected),
        count($actual),
        implode(' ', array_slice($expected, max(0, $position - 2), 6)),
        implode(' ', array_slice($actual, max(0, $position - 2), 6)),
    );
}
