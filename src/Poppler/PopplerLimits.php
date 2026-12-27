<?php

declare(strict_types=1);

namespace PdfReader\Poppler;

use InvalidArgumentException;

/**
 * The resource limits of the poppler programs: time in seconds and size of the output in bytes per call. Two limits
 * belong to the reading of the drawings: the number of painted paths of a page and the bytes of path data of one path.
 * The first bounds the images of a page too: a page with more paths is refused, one with too many images is read without
 * them (SvgDrawingReader).
 * The defaults are the limits of release 1.0.0. Every time limit stays bounded by the time budget of a conversion
 * (TimeBudget::limitFor), so a longer limit only helps when the budget allows it. The pdfinfo call gets the shorter of
 * pdfinfoTimeoutSeconds and the time limit of the extractor (PopplerPdfTextExtractor::$timeoutSeconds, which the
 * time budget bounds), so raising pdfinfoTimeoutSeconds above that limit changes nothing.
 *
 * Raise them for large documents (a budget report of 400 pages lists more images than 1 MB holds), lower them on a
 * shared host.
 */
final readonly class PopplerLimits
{
    /**
     * @throws InvalidArgumentException when a limit is not positive
     */
    public function __construct(
        public int $pdfinfoTimeoutSeconds = 20,
        public int $pdfinfoMaxOutputBytes = 100_000,
        public int $pdftotextTimeoutSeconds = 60,
        public int $pdftotextMaxOutputBytes = 8_000_000,
        public int $pdftohtmlTimeoutSeconds = 30,
        public int $pdftohtmlMaxOutputBytes = 10_000_000,
        public int $pdfimagesTimeoutSeconds = 10,
        public int $pdfimagesMaxOutputBytes = 1_000_000,
        public int $pdftocairoPageTimeoutSeconds = 5,
        public int $pdftocairoPageMaxOutputBytes = 8_000_000,
        public int $maxDrawnPathsPerPage = 5000,
        public int $maxPathDataBytes = 1_000_000,
    ) {
        foreach ($this->toArray() as $name => $limit) {
            if ($limit <= 0) {
                throw new InvalidArgumentException(sprintf('The limit %s must be positive.', $name));
            }
        }
    }

    /**
     * @internal Used by the corpus tool, which records the limits next to a recording.
     *
     * @return array<string, int> by the names of the constructor parameters
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /**
     * @internal Used by the corpus tool to apply a --limits file.
     *
     * @param array<array-key, mixed> $changes limits by name, for example read from a JSON file
     *
     * @throws InvalidArgumentException for an unknown name, a value that is no whole number or not positive
     */
    public function withChangedLimits(array $changes): self
    {
        $limits = $this->toArray();

        foreach ($changes as $name => $value) {
            if (!array_key_exists($name, $limits)) {
                throw new InvalidArgumentException(sprintf('There is no limit %s; known: %s.', $name, implode(', ', array_keys($limits))));
            }

            if (!is_int($value)) {
                throw new InvalidArgumentException(sprintf('The limit %s must be a whole number.', $name));
            }

            $limits[$name] = $value;
        }

        return new self(...$limits);
    }
}
