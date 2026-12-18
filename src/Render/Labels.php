<?php

declare(strict_types=1);

namespace PdfReader\Render;

use InvalidArgumentException;

/**
 * The fixed texts that the renderers write besides the text of the document: the title of the footnote list, the
 * accessible names of tables, footnote references and links, and the words of the hints at figures and graphics. The
 * defaults are German, the language of the documents of the Grosser Rat Basel-Stadt; `english()` is the English set.
 *
 * A text with a number is a template: `{number}` stands for the number of the table, `{label}` for the footnote number
 * as printed, `{subject}` for the noun of a hint ("3 Abbildungen") and `{page}` for the page of the PDF. A text is
 * plain text (the renderers escape it for their format), one line and valid UTF-8; nothing in it is a pattern.
 */
final readonly class Labels
{
    private const NUMBER_PLACEHOLDER = '{number}';
    private const LABEL_PLACEHOLDER = '{label}';
    private const SUBJECT_PLACEHOLDER = '{subject}';
    private const PAGE_PLACEHOLDER = '{page}';

    /**
     * @param string $footnotes         the title of the list of footnotes at the end
     * @param string $backToText        the accessible name of the link from a footnote back to its marker
     * @param string $tableOfContents   the accessible name of the table of contents
     * @param string $table             the accessible name of a table, with `{number}`
     * @param string $footnoteReference the accessible name of a footnote marker in the text, with `{label}`
     * @param string $figureSingular    one figure (an image) in a hint
     * @param string $figurePlural      several figures; written after their number ("3 Abbildungen") or alone for many
     * @param string $graphicSingular   one graphic (a vector drawing) in a hint
     * @param string $graphicPlural     several graphics
     * @param string $hintAtPdfPage     the text of a hint, with `{subject}` and `{page}`
     *
     * @throws InvalidArgumentException when a text is empty, not valid UTF-8, has a line break or lacks its placeholder
     */
    public function __construct(
        public string $footnotes = 'Fussnoten',
        public string $backToText = 'Zurück zum Text',
        public string $tableOfContents = 'Inhalt',
        public string $table = 'Tabelle {number}',
        public string $footnoteReference = 'Fussnote {label}',
        public string $figureSingular = 'Abbildung',
        public string $figurePlural = 'Abbildungen',
        public string $graphicSingular = 'Grafik',
        public string $graphicPlural = 'Grafiken',
        public string $hintAtPdfPage = '{subject} im PDF, Seite {page}',
    ) {
        foreach (get_object_vars($this) as $name => $text) {
            $this->check(self::isOneLineOfUtf8($text), $name);
        }

        $this->check(str_contains($table, self::NUMBER_PLACEHOLDER), 'table');
        $this->check(str_contains($footnoteReference, self::LABEL_PLACEHOLDER), 'footnoteReference');
        $this->check(str_contains($hintAtPdfPage, self::SUBJECT_PLACEHOLDER) && str_contains($hintAtPdfPage, self::PAGE_PLACEHOLDER), 'hintAtPdfPage');
    }

    public static function german(): self
    {
        return new self();
    }

    public static function english(): self
    {
        return new self(
            footnotes: 'Footnotes',
            backToText: 'Back to the text',
            tableOfContents: 'Contents',
            table: 'Table {number}',
            footnoteReference: 'Footnote {label}',
            figureSingular: 'Figure',
            figurePlural: 'Figures',
            graphicSingular: 'Graphic',
            graphicPlural: 'Graphics',
            hintAtPdfPage: '{subject} in PDF, page {page}',
        );
    }

    public function nameTable(int $number): string
    {
        return str_replace(self::NUMBER_PLACEHOLDER, (string) $number, $this->table);
    }

    public function nameFootnoteReference(string $label): string
    {
        return str_replace(self::LABEL_PLACEHOLDER, $label, $this->footnoteReference);
    }

    public function nameHintAtPdfPage(string $subject, int $page): string
    {
        return strtr($this->hintAtPdfPage, [self::SUBJECT_PLACEHOLDER => $subject, self::PAGE_PLACEHOLDER => (string) $page]);
    }

    private static function isOneLineOfUtf8(string $text): bool
    {
        return $text !== '' && mb_check_encoding($text, 'UTF-8') && preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u', $text) !== 1;
    }

    private function check(bool $isValid, string $parameter): void
    {
        if (!$isValid) {
            throw new InvalidArgumentException(sprintf('The label "%s" is empty or invalid.', $parameter));
        }
    }
}
