<?php

declare(strict_types=1);

namespace PdfReader\Document;

use InvalidArgumentException;

/**
 * A piece of a text with a meaning: a link, or a footnote marker. Offsets count characters (code points) of the plain
 * text of its block or cell, `end` is exclusive. A footnote marker is zero-width (`start == end`): the text holds no
 * digit for it and `target` is the number of the footnote. The spans of one text never overlap.
 */
final readonly class InlineSpan
{
    /**
     * @throws InvalidArgumentException when the range is negative or `end` lies before `start`, a footnote marker has
     *                                  a width or no whole number from 1 as target, or a link or a page reference has no width or no target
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

        return !($kind->isLink() || $kind === InlineSpanKind::Page) || ($end > $start && $target !== null && $target !== '');
    }

    /**
     * @param list<self> $spans
     */
    public static function areValidFor(string $text, array $spans): bool
    {
        $length = mb_strlen($text);
        $previousEnd = 0;

        foreach ($spans as $span) {
            if ($span->start < $previousEnd || $span->end > $length) {
                return false;
            }
            $previousEnd = $span->end;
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
