<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\Document;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\InlineSpan;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Document\TocEntry;
use PdfReader\Profile\Conventions;

/**
 * Turns text with footnote marker placeholders into plain text and spans: footnote markers (zero-width), web
 * addresses, e-mail addresses, DOI references and the project references of the conventions. The text is read in one
 * pass with one combined pattern, so the order of the matches is the same for every output format and spans never
 * overlap. Headings and tables of contents have no spans; their markers are removed.
 *
 * @internal Runs at the end of both pipelines, not part of the public API.
 */
final readonly class InlineSpanBuilder
{
    /**
     * Alternatives are tried left to right at every position, so a web address, DOI or e-mail address is taken as a whole
     * before a project reference inside it could match.
     *
     * Web addresses and DOIs end before a footnote marker (an address directly followed by a marker) and a web address
     * also before a typographic quote.
     *
     * A project reference such as a document number is no fixed alternative: it comes only from the conventions. The
     * reference pattern and then the rules are added as the last alternatives, so that the addresses above win where
     * they overlap.
     *
     * An e-mail address starts only where no character of its local part precedes it. Otherwise the pattern would scan
     * the rest of every word again from each of its characters, which costs seconds on long texts without the PCRE JIT.
     */
    private const FIXED_ALTERNATIVES = [
        '\x{E000}(?<marker>\d+)\x{E001}',
        '(?<web>(?:https?://|www\.)[^\s<>"«»„“”‘’‹›\x{E000}\x{E001}]+)',
        '(?<doiReference>\bdoi:\s?(?<doi>10\.\d{4,9}/[^\s\x{E000}\x{E001}]+))',
        '(?<email>(?<![\w.+-])[\w.+-]+@[\w-]+(?:\.[\w-]+)*\.\p{L}{2,})',
    ];

    /** Characters that end a sentence, a parenthesis or a quote and are not part of an address. */
    private const TRAILING_PUNCTUATION = ['.', ',', ';', ':', ')', '»', '!', '?', '“', '”', '‘', '’', '‹', '›', '„'];

    private string $pattern;

    public function __construct(private Conventions $conventions = new Conventions())
    {
        $alternatives = self::FIXED_ALTERNATIVES;

        if ($conventions->referencePattern !== null) {
            $alternatives[] = '(?<reference>' . $conventions->referencePattern . ')';
        }

        foreach ($conventions->referenceRules as $index => $rule) {
            $alternatives[] = '(?<_rule' . $index . '>' . $rule->pattern . ')';
        }

        // J: rules may use the same names for groups of their own.
        $this->pattern = '~' . implode('|', $alternatives) . '~iuJ';
    }

    /**
     * @return array{string, list<InlineSpan>} the plain text and its spans
     */
    public function split(string $text): array
    {
        $matchCount = preg_match_all($this->pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);

        // Invalid UTF-8 or a hit resource limit: the text stays plain, without markers.
        if ($matchCount === false) {
            return [FootnoteMarker::withoutLoneCharacters(FootnoteMarker::strip($text)), []];
        }

        $plain = '';
        $length = 0;
        $spans = [];
        $position = 0;

        foreach ($matches as $match) {
            [$matched, $offset] = $match[0];
            $before = FootnoteMarker::withoutLoneCharacters(substr($text, $position, $offset - $position));
            $plain .= $before;
            $length += mb_strlen($before);

            $position = $offset + strlen((string) $matched);
            [$shown, $span, $rest] = $this->readMatch($match, $length);
            $rest = FootnoteMarker::withoutLoneCharacters($rest);

            // The length is kept, not measured again: measuring the text so far at every match would cost quadratic time.
            $plain .= $shown . $rest;
            $length += mb_strlen($shown) + mb_strlen($rest);

            if ($span !== null) {
                $spans[] = $span;
            }
        }

        return [$plain . FootnoteMarker::withoutLoneCharacters(substr($text, $position)), $spans];
    }

    public function document(Document $document): Document
    {
        return new Document($document->title, array_map($this->block(...), $document->blocks));
    }

    public function block(TextBlock $block): TextBlock
    {
        return match ($block->kind) {
            BlockKind::Heading => $this->withTextAndSpans($block, $this->withoutMarkers($block->text), [], $block->entries),
            BlockKind::TableOfContents => $this->withTextAndSpans(
                $block,
                $this->withoutMarkers($block->text),
                [],
                array_map(fn(TocEntry $entry): TocEntry => new TocEntry($this->withoutMarkers($entry->title), $entry->level, $entry->anchor), $block->entries),
            ),
            BlockKind::Paragraph, BlockKind::ListItem, BlockKind::Footnote, BlockKind::Custom => $this->withSplitText($block),
            BlockKind::Table => $this->withRows($block),
            default => $block,
        };
    }

    public function cell(TableCell $cell): TableCell
    {
        [$text, $spans] = $this->split($cell->text);
        $spans = $this->withEmphasis($spans, $this->emphasisSpansOf($cell), $text);

        return new TableCell($text, $cell->alignment, $cell->bold, $cell->italic, $cell->indent, $spans, $cell->colspan, $cell->value, $cell->rowspan);
    }

    /**
     * The bold and italic spans of a cell, moved from the offsets of its text with marker placeholders to the plain text.
     *
     * @return list<InlineSpan>
     */
    private function emphasisSpansOf(TableCell $cell): array
    {
        $emphasis = [];

        foreach ($cell->spans as $span) {
            if (!$span->kind->isEmphasis()) {
                continue;
            }

            $start = $this->plainLength(mb_substr($cell->text, 0, $span->start));
            $end = $this->plainLength(mb_substr($cell->text, 0, $span->end));

            if ($end > $start) {
                $emphasis[] = new InlineSpan($start, $end, $span->kind);
            }
        }

        return $emphasis;
    }

    private function plainLength(string $text): int
    {
        // Exactly what split() keeps: a marker is removed alone, the ", " of a list of markers stays in the text.
        return mb_strlen(FootnoteMarker::withoutLoneCharacters((string) preg_replace('/\x{E000}\d+\x{E001}/u', '', $text)));
    }

    /**
     * The spans of a cell with its emphasis: an emphasis span that partly overlaps a link is cut at the edges of the
     * link, so every span nests or stands apart. Ordered by start, the longer first.
     *
     * @param list<InlineSpan> $spans    footnote markers and links
     * @param list<InlineSpan> $emphasis
     *
     * @return list<InlineSpan>
     */
    private function withEmphasis(array $spans, array $emphasis, string $text): array
    {
        if ($emphasis === []) {
            return $spans;
        }

        $all = $spans;

        foreach ($emphasis as $span) {
            $points = [];

            foreach ($spans as $other) {
                $overlaps = $other->end > $other->start && $other->start < $span->end && $other->end > $span->start;
                $nested = ($other->start <= $span->start && $other->end >= $span->end) || ($span->start <= $other->start && $span->end >= $other->end);

                if (!$overlaps || $nested) {
                    continue;
                }

                foreach ([$other->start, $other->end] as $point) {
                    if ($point > $span->start && $point < $span->end) {
                        $points[] = $point;
                    }
                }
            }

            $points = array_values(array_unique($points));
            sort($points);
            $from = $span->start;

            foreach ([...$points, $span->end] as $point) {
                $all[] = new InlineSpan($from, $point, $span->kind);
                $from = $point;
            }
        }

        usort($all, static fn(InlineSpan $first, InlineSpan $second): int => [$first->start, $second->end] <=> [$second->start, $first->end]);

        // Never let emphasis make a cell invalid: without it the cell is as before.
        return InlineSpan::areValidFor($text, $all) ? $all : $spans;
    }

    /**
     * @param array<int|string, array{?string, int}> $match
     *
     * @return array{string, ?InlineSpan, string} the shown text, its span and the punctuation that follows it as plain text
     */
    private function readMatch(array $match, int $length): array
    {
        if ($match['marker'][0] !== null) {
            return ['', new InlineSpan($length, $length, InlineSpanKind::Footnote, (string) (int) $match['marker'][0]), ''];
        }

        if ($match['web'][0] !== null) {
            [$address, $rest] = $this->withoutTrailingPunctuation($match['web'][0]);
            $target = str_starts_with(strtolower($address), 'www.') ? 'https://' . $address : $address;

            return [$address, $this->spanOver($length, $address, InlineSpanKind::Url, $target), $rest];
        }

        if ($match['doiReference'][0] !== null) {
            $doiText = (string) $match['doi'][0];
            $prefix = FootnoteMarker::withoutLoneCharacters(substr($match['doiReference'][0], 0, -strlen($doiText)));
            [$doi, $rest] = $this->withoutTrailingPunctuation($doiText);

            return [$prefix . $doi, $this->spanOver($length + mb_strlen($prefix), $doi, InlineSpanKind::Doi, 'https://doi.org/' . $doi), $rest];
        }

        if ($match['email'][0] !== null) {
            return [$match['email'][0], $this->spanOver($length, $match['email'][0], InlineSpanKind::Email, 'mailto:' . $match['email'][0]), ''];
        }

        [$reference, $template] = $this->referenceOf($match);

        return [$reference, $this->spanOver($length, $reference, InlineSpanKind::Reference, str_replace('{number}', rawurlencode($reference), $template)), ''];
    }

    /**
     * @param array<int|string, array{?string, int}> $match a match of no other alternative
     *
     * @return array{string, string} the reference and the URL template of the alternative that matched
     */
    private function referenceOf(array $match): array
    {
        foreach ($this->conventions->referenceRules as $index => $rule) {
            if ($match['_rule' . $index][0] !== null) {
                return [$match['_rule' . $index][0], $rule->urlTemplate];
            }
        }

        return [(string) $match['reference'][0], (string) $this->conventions->referenceUrlTemplate];
    }

    private function spanOver(int $start, string $shown, InlineSpanKind $kind, string $target): InlineSpan
    {
        return new InlineSpan($start, $start + mb_strlen($shown), $kind, $target);
    }

    /**
     * @return array{string, string} the address and the punctuation that followed it in the sentence
     */
    private function withoutTrailingPunctuation(string $candidate): array
    {
        $address = $candidate;

        while ($address !== '') {
            $last = mb_substr($address, -1);

            // A closing parenthesis that closes one inside the address belongs to it ("Basel_(Stadt)").
            $closesOwnParenthesis = $last === ')' && substr_count($address, '(') >= substr_count($address, ')');

            if ($closesOwnParenthesis || !in_array($last, self::TRAILING_PUNCTUATION, true)) {
                break;
            }

            $address = mb_substr($address, 0, -1);
        }

        return [$address, substr($candidate, strlen($address))];
    }

    private function withoutMarkers(string $text): string
    {
        return FootnoteMarker::withoutLoneCharacters(FootnoteMarker::strip($text));
    }

    private function withSplitText(TextBlock $block): TextBlock
    {
        [$text, $spans] = $this->split($block->text);

        return $this->withTextAndSpans($block, $text, $spans, $block->entries);
    }

    private function withRows(TextBlock $block): TextBlock
    {
        $rows = array_map(
            fn(TableRow $row): TableRow => new TableRow(array_map($this->cell(...), $row->cells), $row->header),
            $block->rows,
        );

        return new TextBlock($block->kind, $block->text, $block->level, $block->anchor, $block->entries, $block->marker, $block->number, $rows, $block->count, $block->quoted, $block->spans, $block->pdfPage, $block->printedPage, $block->rowHeaderColumn, $block->columnKinds, $block->customKind, $block->meta);
    }

    /**
     * @param list<InlineSpan> $spans
     * @param list<TocEntry>   $entries
     */
    private function withTextAndSpans(TextBlock $block, string $text, array $spans, array $entries): TextBlock
    {
        return new TextBlock($block->kind, $text, $block->level, $block->anchor, $entries, $block->marker, $block->number, $block->rows, $block->count, $block->quoted, $spans, $block->pdfPage, $block->printedPage, $block->rowHeaderColumn, $block->columnKinds, $block->customKind, $block->meta);
    }
}
