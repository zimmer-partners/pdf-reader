<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Loads the reference of frames: a tab separated file with `#` comment lines and one line per page (document id, PDF page,
 * frame, header, footer, footnotes, note). The frame is `top-bottom` in per mille of the page height (the top edge of the
 * text and the bottom edge of the text including its footnotes, not the footer) or `-` for a page without a frame of its
 * own (cover, letter head, picture, a page with little body text: it takes the frame of the document and the edges are
 * not compared); the three flags are `y` or `n`: is there a running header above the frame, a running footer below it, a
 * footnote area under the body text.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class FrameReferenceSet
{
    private const int FIELDS = 7;
    private const string FILE_NAME = 'the reference of frames';
    private const string NUMBER_PATTERN = '/^[1-9]\d*$/D';
    private const string FRAME_PATTERN = '/^(\d{1,4})-(\d{1,4})$/D';
    private const string NO_FRAME = '-';
    private const int MAX_PER_MILLE = 1000;
    private const string BYTE_ORDER_MARK = "\xEF\xBB\xBF";
    private const string LINE_BREAK_PATTERN = '/\r?\n/';

    /**
     * @return list<FrameReference>
     * @throws \InvalidArgumentException when the file cannot be read or a line is malformed (the message names the line)
     */
    public static function fromFile(string $path): array
    {
        $content = is_file($path) ? file_get_contents($path) : false;

        if ($content === false) {
            throw new \InvalidArgumentException(sprintf('%s cannot be read at "%s"', self::FILE_NAME, $path));
        }

        if (str_starts_with($content, self::BYTE_ORDER_MARK)) {
            $content = substr($content, strlen(self::BYTE_ORDER_MARK));
        }

        $references = [];

        foreach (preg_split(self::LINE_BREAK_PATTERN, $content) ?: [] as $index => $line) {
            if ($line !== '' && !str_starts_with($line, '#')) {
                $references[] = self::parseLine($line, $index + 1);
            }
        }

        return $references;
    }

    private static function parseLine(string $line, int $number): FrameReference
    {
        $fields = explode("\t", $line);

        if (count($fields) !== self::FIELDS) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s needs %d fields', $number, self::FILE_NAME, self::FIELDS));
        }

        [$documentId, $page, $frame, $header, $footer, $footnotes, $note] = $fields;

        if (!CorpusStore::isDocumentId($documentId)) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: "%s" is no document id', $number, self::FILE_NAME, $documentId));
        }

        if (preg_match(self::NUMBER_PATTERN, $page) !== 1) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: the page must be a whole number above 0', $number, self::FILE_NAME));
        }

        [$top, $bottom] = self::parseFrame($frame, $number);
        $flags = [self::parseFlag($header, $number), self::parseFlag($footer, $number), self::parseFlag($footnotes, $number)];

        $label = sprintf('%s %s %s %s', $frame, $header, $footer, $footnotes);

        return new FrameReference($documentId, (int) $page, $top, $bottom, $flags[0], $flags[1], $flags[2], $label, $note);
    }

    /**
     * @return array{int|null, int|null}
     */
    private static function parseFrame(string $frame, int $number): array
    {
        if ($frame === self::NO_FRAME) {
            return [null, null];
        }

        if (preg_match(self::FRAME_PATTERN, $frame, $match) !== 1 || (int) $match[2] > self::MAX_PER_MILLE) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: "%s" is not a frame ("top-bottom" in per mille, or "-")', $number, self::FILE_NAME, $frame));
        }

        if ((int) $match[1] >= (int) $match[2]) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: the top must be above the bottom', $number, self::FILE_NAME));
        }

        return [(int) $match[1], (int) $match[2]];
    }

    private static function parseFlag(string $flag, int $number): bool
    {
        if ($flag !== 'y' && $flag !== 'n') {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: "%s" is not y or n', $number, self::FILE_NAME, $flag));
        }

        return $flag === 'y';
    }
}
