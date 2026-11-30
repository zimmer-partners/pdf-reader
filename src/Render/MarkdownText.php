<?php

declare(strict_types=1);

namespace PdfReader\Render;

/**
 * Writes plain text for GitHub Flavored Markdown. What it guarantees for text that went through escape() and, per line,
 * protectLineStarts(): no emphasis, code, link, image, table cell, tag, entity or backslash escape comes from the text,
 * and no line starts as a heading, ordered or bullet list item, setext underline, block quote or indented code block.
 * What it does not do: GitHub still turns bare web and e-mail addresses in plain text into links by itself (the
 * formatter writes those as links anyway); an exclamation mark before a link or a colon after a footnote reference
 * depend on the neighbouring pieces, so MarkdownInlineFormatter handles them; a line break inside a table cell must be
 * written as `<br>` by the caller.
 *
 * @internal Helper of the renderers, not part of the public API.
 */
final class MarkdownText
{
    /** Characters that mean something inside a line; escaped wherever they stand. */
    private const ALWAYS_ESCAPED_PATTERN = '/[\\\\`*_\[\]<>|~]/u';

    /** An ampersand starts an entity only before a name or a number and a semicolon. */
    private const ENTITY_START_PATTERN = '/&(?=#?[A-Za-z0-9]+;)/';

    /** A hash starts a heading at the start of a line, and a closing hash of one after a space. */
    private const HASH_AFTER_SPACE_PATTERN = '/(?<![^\s])#/u';

    /** A number with a full stop or parenthesis, then a space or the end: an ordered list marker ("1." but not "2.2.1" or "1.5"). */
    private const ORDERED_MARKER_PATTERN = '/^(\d{1,9})([.)])(?=\s|$)/';

    private const BULLET_OR_UNDERLINE_PATTERN = '/^[-+=]/';

    /** Characters that cannot stand inside a link target in angle brackets. */
    private const TARGET_ENCODING = ['<' => '%3C', '>' => '%3E', '\\' => '%5C', '|' => '%7C', ' ' => '%20', "\n" => '%0A', "\r" => '%0D', "\t" => '%09'];

    /**
     * For the pieces of a line (a text between two links, a table cell). Does not know where a line starts: see
     * protectLineStarts().
     */
    public static function escape(string $text): string
    {
        $escaped = (string) preg_replace(self::ALWAYS_ESCAPED_PATTERN, '\\\\$0', $text);
        $escaped = (string) preg_replace(self::ENTITY_START_PATTERN, '\\\\&', $escaped);

        return (string) preg_replace(self::HASH_AFTER_SPACE_PATTERN, '\\\\#', $escaped);
    }

    /**
     * For a finished line or lines: removes the indentation (four spaces would make a code block) and escapes what
     * would turn a line into a list item or a setext underline.
     */
    public static function protectLineStarts(string $text): string
    {
        $lines = explode("\n", $text);

        foreach ($lines as $position => $line) {
            $line = ltrim($line, " \t");
            $line = (string) preg_replace(self::ORDERED_MARKER_PATTERN, '$1\\\\$2', $line);
            $lines[$position] = (string) preg_replace(self::BULLET_OR_UNDERLINE_PATTERN, '\\\\$0', $line);
        }

        return implode("\n", $lines);
    }

    /**
     * For the target of an inline link written as `[text](<target>)`.
     */
    public static function encodeLinkTarget(string $target): string
    {
        return strtr($target, self::TARGET_ENCODING);
    }
}
