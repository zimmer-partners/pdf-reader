#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * The smoke check of the plain text renderer on the corpus: reads the `<id>.md` and `<id>.txt` that tools/render-corpus.php
 * wrote and checks per document that
 *   - the plain text is not empty where the Markdown has text,
 *   - no markup of the Markdown or HTML is left in it (no `<tag>`, no `](`, no `[^n]`),
 *   - no word is lost: the letters and digits of the plain text equal those of the Markdown without its markup (link
 *     targets, page anchors, tags, escapes, footnote markers) and without what only the plain text writes (the title
 *     under its `=` line, the title of the footnote list).
 *
 *   php tools/check-plain-text.php <directory of render-corpus.php>
 *
 * The exit code is 1 when a document differs.
 */

$arguments = $_SERVER['argv'] ?? [];

if (count($arguments) !== 2 || !is_dir($arguments[1])) {
    fwrite(STDERR, "Usage: php tools/check-plain-text.php <directory of render-corpus.php>\n");
    exit(2);
}

$directory = rtrim($arguments[1], '/');
$checked = 0;
$failures = 0;

foreach (glob($directory . '/*.txt') ?: [] as $plainFile) {
    $id = basename($plainFile, '.txt');
    $markdownFile = $directory . '/' . $id . '.md';
    $plain = (string) file_get_contents($plainFile);
    $markdown = (string) file_get_contents($markdownFile);
    ++$checked;

    foreach (differencesOf($plain, $markdown) as $difference) {
        ++$failures;
        echo $id . ': ' . $difference . "\n";
    }
}

echo $checked . ' documents checked, ' . $failures . " differences\n";
exit($failures === 0 ? 0 : 1);

/**
 * @return list<string>
 */
function differencesOf(string $plain, string $markdown): array
{
    $differences = [];

    if (str_starts_with($plain, 'FAILED') || str_starts_with($markdown, 'FAILED')) {
        return ['the document could not be rendered'];
    }

    if (trim($plain) === '' && trim($markdown) !== '') {
        return ['plain text is empty, Markdown is not'];
    }

    if (preg_match('/<\/?[a-z][^>]*>|\]\(|\[\^\d+\]/', $plain) === 1) {
        $differences[] = 'markup in the plain text: ' . substr((string) preg_replace('/\s+/', ' ', $plain), (int) strpos($plain, '<'), 40);
    }

    $missing = countCharacters(lettersOf(markdownWithoutMarkup($markdown)), lettersOf(plainWithoutItsOwnWords($plain)));

    if ($missing['lost'] !== '' || $missing['added'] !== '') {
        $differences[] = 'letters and digits differ: lost "' . $missing['lost'] . '", added "' . $missing['added'] . '"';
    }

    return $differences;
}

function markdownWithoutMarkup(string $markdown): string
{
    $text = (string) preg_replace('/<a id="[^"]*"><\/a>|<\/?(?:br|em|strong)>/', '', $markdown);
    $text = (string) preg_replace('/\]\((?:<[^>]*>|#[^)]*)\)/', ']', $text);
    $text = (string) preg_replace('/\[\^\d+\]:?/', '', $text);

    return (string) preg_replace('/\\\\(.)/su', '$1', $text);
}

function plainWithoutItsOwnWords(string $plain): string
{
    $text = (string) preg_replace('/\A[^\n]*\n=+\n/u', '', $plain);
    $text = (string) preg_replace('/\nFussnoten\n-{9}\n/u', "\n", $text);

    return (string) preg_replace('/\[\d{1,3}\)?\]/u', '', $text);
}

/**
 * @return list<string> the letters and digits, sorted
 */
function lettersOf(string $text): array
{
    preg_match_all('/[\p{L}\p{N}]/u', $text, $matches);
    sort($matches[0]);

    return $matches[0];
}

/**
 * @param list<string> $expected
 * @param list<string> $actual
 *
 * @return array{lost: string, added: string} the characters only one side has (up to 40 each)
 */
function countCharacters(array $expected, array $actual): array
{
    $lost = array_count_values($expected);
    $added = [];

    foreach ($actual as $character) {
        if (($lost[$character] ?? 0) > 0) {
            --$lost[$character];
        } else {
            $added[$character] = ($added[$character] ?? 0) + 1;
        }
    }

    return ['lost' => describeCounts(array_filter($lost)), 'added' => describeCounts($added)];
}

/**
 * @param array<int|string, int> $counts
 */
function describeCounts(array $counts): string
{
    $parts = [];

    foreach ($counts as $character => $count) {
        $parts[] = $character . '×' . $count;
    }

    return substr(implode(' ', $parts), 0, 80);
}
