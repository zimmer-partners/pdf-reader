<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;

/**
 * What ParagraphStarts knows of the paragraph that the line above belongs to: where and how its first line was set and
 * the number that it starts with, with the length of the series of numbers ("3", "4", "5") that it goes on.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class OpenParagraph
{
    /** A number of one or two digits and a capital letter at the start of a line: a numbered note or item. */
    private const string NUMBER_START_PATTERN = '/^(\d{1,2}) \p{Lu}/u';

    private function __construct(
        public float $left,
        public string $styleKey,
        public ?int $number,
        public int $seriesLength,
    ) {}

    public static function none(): self
    {
        return new self(0.0, '', null, 0);
    }

    /**
     * @return self the paragraph that this line starts, after $this
     */
    public function startedBy(LayoutLine $line): self
    {
        $number = self::findNumberAtTheStartOf($line);
        $seriesLength = match (true) {
            $number === null => 0,
            $this->isFollowedBy($line) => $this->seriesLength + 1,
            default => 1,
        };

        return new self($line->left, $line->styleKey(), $number, $seriesLength);
    }

    /**
     * Whether the line starts with the number after the one of this paragraph.
     */
    public function isFollowedBy(LayoutLine $line): bool
    {
        $number = self::findNumberAtTheStartOf($line);

        return $this->number !== null && $number === $this->number + 1;
    }

    private static function findNumberAtTheStartOf(LayoutLine $line): ?int
    {
        return preg_match(self::NUMBER_START_PATTERN, $line->text, $matches) === 1 ? (int) $matches[1] : null;
    }
}
