<?php

declare(strict_types=1);

namespace PdfReader\Document;

use InvalidArgumentException;

/**
 * A piece of a text with a meaning: a link, a footnote marker, or bold or italic part of a cell. Offsets count characters (code points) of the plain
 * text of its block or cell, `end` is exclusive. A footnote marker is zero-width (`start == end`): the text holds no
 * digit for it and `target` is the number of the footnote. Spans do not overlap partly; bold and italic spans may contain links and footnote markers and lie inside links.
 */
final readonly class InlineSpan
{
    /**
     * @throws InvalidArgumentException when the range is negative or `end` lies before `start`, a footnote marker has
     *                                  a width or no whole number from 1 as target, or a link or a page reference has no width or no target, or bold or italic has no width or has a target
     */
    public function __construct(
        public int $start,
        public int $end,
        public InlineSpanKind $kind,
        public ?string $target = null,
    ) {
        if (!self::isValidShape($start, $end, $kind, $target)) {
            throw new InvalidArgumentException(sprintf('The span %s from %d to %d with target %s is not valid.', $kind->value, $start, $end, var_export($target, true)));
        }
    }

    /**
     * @return array{start: int, end: int, kind: string, target: ?string}
     */
    public function toArray(): array
    {
        return ['start' => $this->start, 'end' => $this->end, 'kind' => $this->kind->value, 'target' => $this->target];
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        $kind = is_string($data['kind'] ?? null) ? InlineSpanKind::tryFrom($data['kind']) : null;
        $target = $data['target'] ?? null;

        if ($kind === null || !is_int($data['start'] ?? null) || !is_int($data['end'] ?? null) || !($target === null || is_string($target))) {
            return null;
        }

        if (!self::isValidShape($data['start'], $data['end'], $kind, $target)) {
            return null;
        }

        return new self($data['start'], $data['end'], $kind, $target);
    }

    /** The range, and for a footnote marker (zero-width, a whole number from 1) and a link (not empty, with a target) what the renderers rely on. */
    private static function isValidShape(int $start, int $end, InlineSpanKind $kind, ?string $target): bool
    {
        if ($start < 0 || $end < $start) {
            return false;
        }

        if ($kind === InlineSpanKind::Footnote) {
            return $start === $end && $target !== null && preg_match('/^[1-9]\d{0,17}$/', $target) === 1;
        }

        if ($kind->isEmphasis()) {
            return $end > $start && $target === null;
        }

        return !($kind->isLink() || $kind === InlineSpanKind::Page) || ($end > $start && $target !== null && $target !== '');
    }

    /**
     * Spans are listed by start, the longer first. A span may lie inside the one before it only when one of the two is
     * bold or italic (a link or a footnote marker inside emphasis, emphasis inside a link); every other nesting and
     * every partial overlap is invalid.
     *
     * @param list<self> $spans
     */
    public static function areValidFor(string $text, array $spans): bool
    {
        $length = mb_strlen($text);
        $lastStart = 0;
        /** @var list<self> $open the spans that contain the position of the next one */
        $open = [];

        foreach ($spans as $span) {
            if ($span->start < $lastStart || $span->end > $length) {
                return false;
            }
            $lastStart = $span->start;

            while ($open !== [] && $open[array_key_last($open)]->end <= $span->start) {
                array_pop($open);
            }

            // Against every span that is still open: a footnote marker inside bold inside a link is inside the link too.
            foreach ($open as $outer) {
                if ($span->end > $outer->end || !($outer->kind->isEmphasis() || $span->kind->isEmphasis())) {
                    return false;
                }
            }

            $open[] = $span;
        }

        return true;
    }

    /**
     * @param mixed $data the `spans` entry of raw data
     *
     * @return list<self>|null null when it is not a list of valid spans for the text
     */
    public static function listFromArray(mixed $data, string $text): ?array
    {
        if (!is_array($data) || !array_is_list($data)) {
            return null;
        }

        $spans = [];
        foreach ($data as $spanData) {
            $span = is_array($spanData) ? self::fromArray($spanData) : null;

            if ($span === null) {
                return null;
            }
            $spans[] = $span;
        }

        return self::areValidFor($text, $spans) ? $spans : null;
    }
}
