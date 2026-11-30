<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * What a structured document consists of: the number of blocks of every kind and the characters of text. Read from the
 * block lines of BlockLineFormatter.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class DocumentCounts
{
    /** All counts; "blocks" is the sum, so it is no change of its own. */
    public const KINDS = ['blocks', 'headings', 'paragraphs', 'lists', 'tables', 'figures', 'graphics', 'footnotes', 'quoted', 'contents', 'characters'];

    /** The counts that are compared between two states. */
    public const DELTA_KINDS = ['headings', 'paragraphs', 'lists', 'tables', 'figures', 'graphics', 'footnotes', 'quoted', 'contents', 'characters'];

    private const LINE_PATTERN = '/^\[(Q )?([A-Z]+(?:-[A-Z]+)*)(\d*)(?: [^\]]*)?\] ?(.*)$/u';

    /**
     * @param array<string, int> $counts by kind; empty for a document that could not be structured
     */
    public function __construct(
        public array $counts,
        public bool $failed = false,
    ) {}

    /**
     * @param list<string> $lines the lines of a snapshot file of one document
     */
    public static function fromLines(array $lines): self
    {
        if (str_starts_with($lines[0] ?? '', 'FAILED:')) {
            return new self([], true);
        }

        $counts = array_fill_keys(self::KINDS, 0);

        foreach ($lines as $line) {
            if (preg_match(self::LINE_PATTERN, $line, $match) !== 1) {
                continue;
            }

            ++$counts['blocks'];
            $counts['characters'] += mb_strlen($match[4]);

            if ($match[1] !== '') {
                ++$counts['quoted'];
            }

            $kind = match ($match[2]) {
                'H' => 'headings',
                'LI' => 'lists',
                'PARAGRAPH' => 'paragraphs',
                'TABLE' => 'tables',
                'TABLE-OF-CONTENTS' => 'contents',
                'FIGURE-HINT' => 'figures',
                'GRAPHIC-HINT' => 'graphics',
                'FN' => 'footnotes',
                default => null,
            };

            if ($kind !== null) {
                ++$counts[$kind];
            }
        }

        return new self($counts);
    }

    public function count(string $kind): int
    {
        return $this->counts[$kind] ?? 0;
    }
}
