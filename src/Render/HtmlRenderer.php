<?php

declare(strict_types=1);

namespace PdfReader\Render;

use InvalidArgumentException;
use PdfReader\Document\BlockKind;
use PdfReader\Document\CellAlignment;
use PdfReader\Document\Document;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\PageMarks;
use PdfReader\Document\TextBlock;
use PdfReader\Document\TocEntry;
use PdfReader\Layout\NumericShare;
use PdfReader\Profile\Conventions;
use PdfReader\Structure\AmountText;
use PdfReader\Structure\HeadingNumber;
use PdfReader\Structure\LabelCode;
use PdfReader\Structure\ListMarker;
use PdfReader\Structure\SentenceEnd;

/**
 * Writes the blocks of a document as an HTML fragment (no page frame, no title): headings, paragraphs, quotes, lists,
 * tables, hints at figures and graphics, the table of contents and the footnote list. Moved from the web view of bs-docs.
 */
final readonly class HtmlRenderer implements Renderer
{
    /** A prefix goes into the class attributes unescaped, so only the characters of a plain class name are allowed. */
    private const SAFE_CLASS_PREFIX_PATTERN = '/^[A-Za-z_][A-Za-z0-9_-]*$/D';

    /** A longer text in the first column that ends a sentence is running text, not the label of its row. */
    private const MAX_ROW_LABEL_SENTENCE_LENGTH_IN_CHARACTERS = 80;

    /**
     * A longer text in the first column is running text even without a sentence end (cut by a page break, or a list
     * without punctuation). The longest label of an amount table in the corpora has 119 characters.
     */
    private const MAX_ROW_LABEL_LENGTH_IN_CHARACTERS = 130;

    /** A full-time equivalent ("+3.0 FTE") is a unit of the amounts in a table of positions, besides the currencies. */
    private const FULL_TIME_EQUIVALENT_UNIT = 'FTE';

    /** A line of a cell as a list item: the bullet in front, then the text. */
    private const LEADING_BULLET_PATTERN = '/^\s*' . ListMarker::BULLET . '\s*/u';

    /** An amount with a second one behind it in parentheses: "18'000 CHF (-0.15 FTE)". */
    private const AMOUNT_WITH_PARENTHESES_PATTERN = '/^([^()]+?)\s*\(([^()]+)\)$/u';

    /** A line that stands for no amount in a cell of several amounts. */
    private const DASH_LINE_PATTERN = '/^[\-–—]$/u';

    /**
     * @param ?string $pdfUrl      the address of the original PDF (empty counts as none); hints at figures and graphics link to its pages
     * @param string $classPrefix put before every CSS class; ids are never prefixed
     */
    public function __construct(
        private ?string $pdfUrl = null,
        private string $classPrefix = 'pdf-',
    ) {
        if ($classPrefix !== '' && preg_match(self::SAFE_CLASS_PREFIX_PATTERN, $classPrefix) !== 1) {
            throw new InvalidArgumentException('The class prefix must be empty or start with a letter or underscore and contain only letters, digits, hyphens and underscores.');
        }
    }

    public function renderDocument(Document $document): string
    {
        // The footnotes by their number; of two with the same number (a damaged cache file) the first wins, so ids stay unique.
        $footnotes = [];
        $footnoteLabels = [];
        foreach ($document->blocks as $block) {
            if ($block->kind === BlockKind::Footnote && !isset($footnoteLabels[(int) $block->number])) {
                $footnotes[] = $block;
                $footnoteLabels[(int) $block->number] = (string) $block->marker;
            }
        }
        $formatter = new InlineTextFormatter($this->classPrefix, $footnoteLabels);

        $blocks = '';
        $listItems = [];
        // The rendered level of the latest heading (1 = h2), 0 before the first one.
        $headingLevel = 0;
        // The number of the latest table, so that every table region has a name of its own.
        $tableNumber = 0;

        // Consecutive quoted blocks (paragraphs and list items) stand in one <blockquote>.
        $isInsideAQuote = false;
        $pageMarks = PageMarks::of($document->blocks);

        foreach ($document->blocks as $position => $block) {
            if ($block->quoted !== $isInsideAQuote) {
                $blocks .= $this->renderList($listItems, $formatter) . ($block->quoted ? '<blockquote>' : '</blockquote>');
                $listItems = [];
                $isInsideAQuote = $block->quoted;
            }

            // The page mark of a list item stands before its list, which is written when the list ends.
            $pageMark = isset($pageMarks[$position]) ? '<a id="' . Html::escape(PageMarks::anchorOf($pageMarks[$position])) . '"></a>' : '';

            if ($block->kind === BlockKind::ListItem) {
                $blocks .= $pageMark;
                $listItems[] = $block;
                continue;
            }

            $blocks .= $this->renderList($listItems, $formatter) . $pageMark;
            $listItems = [];

            if ($block->kind === BlockKind::Footnote) {
                continue;
            }

            if ($block->kind === BlockKind::Heading) {
                $headingLevel = min($block->level, $headingLevel + 1);
            }

            if ($block->kind === BlockKind::Table) {
                ++$tableNumber;
            }

            $blocks .= $this->renderTextBlock($block, $headingLevel, $tableNumber, $formatter);
        }

        return $blocks . $this->renderList($listItems, $formatter) . ($isInsideAQuote ? '</blockquote>' : '') . $this->renderFootnotes($footnotes, $formatter);
    }

    /**
     * Headings stay plain text: they are anchors and entries of the table of contents, a link inside would compete.
     *
     * @param int $headingLevel for a heading: its level without skipped levels
     * @param int $tableNumber  for a table: its number in the document, from 1
     */
    private function renderTextBlock(TextBlock $block, int $headingLevel, int $tableNumber, InlineTextFormatter $formatter): string
    {
        return match ($block->kind) {
            BlockKind::Heading => $this->renderHeading($block, $headingLevel),
            BlockKind::TableOfContents => $this->renderTableOfContents($block),
            BlockKind::Paragraph => '<p>' . $formatter->format($block->text, $block->spans) . '</p>',
            BlockKind::Table => $this->renderTable($block, $tableNumber, $formatter),
            BlockKind::FigureHint => $this->renderPdfPlaceholder($block, $this->figureIcon()),
            BlockKind::GraphicHint => $this->renderPdfPlaceholder($block, $this->graphicIcon()),
            BlockKind::ListItem, BlockKind::Footnote => throw new \LogicException('list items and footnotes are rendered as groups'),
        };
    }

    /**
     * A table in a region that scrolls sideways when the table is wider than the text column (the page itself never
     * does); the region is focusable, so it scrolls with the keyboard, too, and named by its number ("Tabelle 2"). The
     * header row goes into <thead>; the first cell of every other row labels it (a row header), unless it is empty.
     * A table of texts (a synopsis, parallel texts in two languages, a box of challenges and measures) has no row headers,
     * see isTableOfAmounts() and hasRunningTextInColumn(). Line breaks in a cell become <br>. Alignment,
     * emphasis and indentation are classes, the look lives in the stylesheet.
     */
    private function renderTable(TextBlock $block, int $tableNumber, InlineTextFormatter $formatter): string
    {
        $head = '';
        $body = '';
        $labelColumn = $this->labelColumn($block->rows);
        $hasRowHeaders = $this->isTableOfAmounts($block->rows) || !$this->hasRunningTextInColumn($block->rows, $labelColumn);

        foreach ($block->rows as $row) {
            $cells = '';
            foreach ($row->cells as $position => $cell) {
                $content = $this->renderCellContent($cell, $formatter);
                $cells .= match (true) {
                    $row->header => '<th scope="col"' . $this->cellClasses($cell) . '>' . $content . '</th>',
                    $hasRowHeaders && $position === $labelColumn && !$cell->isEmpty() => '<th scope="row"' . $this->cellClasses($cell) . '>' . $content . '</th>',
                    default => '<td' . $this->cellClasses($cell) . '>' . $content . '</td>',
                };
            }

            if ($row->header) {
                $head .= '<tr>' . $cells . '</tr>';
            } else {
                $body .= '<tr>' . $cells . '</tr>';
            }
        }

        return '<div class="' . $this->classPrefix . 'table-scroll" role="region" tabindex="0" aria-label="Tabelle ' . $tableNumber . '"><table class="' . $this->classPrefix . 'data-table">'
            . ($head === '' ? '' : '<thead>' . $head . '</thead>')
            . '<tbody>' . $body . '</tbody></table></div>';
    }

    /**
     * The first column of a table of amounts labels the amounts, whatever else stands in it (a paragraph that the table
     * reading took in as a row). A table of amounts: at least 40 % of the filled cells right of the first column, below
     * the header row, are amounts, see isCellOfAmounts().
     *
     * @param list<TableRow> $rows
     */
    private function isTableOfAmounts(array $rows): bool
    {
        $filledCells = 0;
        $numberCells = 0;

        foreach ($rows as $row) {
            foreach ($row->header ? [] : array_slice($row->cells, 1) as $cell) {
                if (!$cell->isEmpty()) {
                    ++$filledCells;
                    $numberCells += $this->isCellOfAmounts($cell->text) ? 1 : 0;
                }
            }
        }

        return $filledCells > 0 && $numberCells / $filledCells >= NumericShare::MIN_SHARE_OF_A_TABLE_OF_AMOUNTS;
    }

    /**
     * The column that labels the rows: the first, or the second when the first holds only account numbers ("30" before
     * "Personalaufwand", empty for a total) and at least one of them, and the second holds words.
     *
     * @param list<TableRow> $rows
     */
    private function labelColumn(array $rows): int
    {
        $numbers = 0;

        foreach ($rows as $row) {
            if ($row->header) {
                continue;
            }

            if (count($row->cells) < 2) {
                return 0;
            }

            $text = $row->cells[0]->text;

            if (($text !== '' && preg_match(LabelCode::WHOLE_PATTERN, $text) !== 1) || preg_match('/\p{L}/u', $row->cells[1]->text) !== 1 && !$row->cells[1]->isEmpty()) {
                return 0;
            }

            $numbers += $text === '' ? 0 : 1;
        }

        return $numbers > 0 ? 1 : 0;
    }

    /**
     * A number without letters, or one amount per line: with a currency word, "Mio." or FTE, as a list item and with a
     * second amount in parentheses or not; a dash may stand on a line of its own. A line with any other word makes the
     * cell text ("Total 6.0 Mio. CHF"). Only the row headers are decided by this, the readers have their own measure.
     */
    private function isCellOfAmounts(string $text): bool
    {
        if (AmountText::isNumberWithoutLetters($text)) {
            return true;
        }

        $conventions = new Conventions();
        $amounts = new AmountText(new Conventions(currencyWords: [...$conventions->currencyWords, self::FULL_TIME_EQUIVALENT_UNIT]));
        $hasAmount = false;

        foreach (explode("\n", $text) as $line) {
            $line = trim((string) preg_replace(self::LEADING_BULLET_PATTERN, '', $line));

            if (preg_match(self::DASH_LINE_PATTERN, $line) === 1) {
                continue;
            }

            $parts = preg_match(self::AMOUNT_WITH_PARENTHESES_PATTERN, $line, $matches) === 1 ? [$matches[1], $matches[2]] : [$line];

            if (array_filter($parts, static fn(string $part): bool => !$amounts->isAmount($part)) !== []) {
                return false;
            }

            $hasAmount = true;
        }

        return $hasAmount;
    }

    /**
     * A row header must be a label. One cell of running text in the first column (header rows apart) shows that the
     * column holds text and no labels: a cell that begins as a list item, a sentence longer than 80 characters or any
     * text longer than 130 characters. A line break alone is no sign of it: a label can carry a short list below it. It is
     * decided for the whole table, so that a column does not mix both.
     *
     * @param list<TableRow> $rows
     */
    private function hasRunningTextInColumn(array $rows, int $column): bool
    {
        foreach ($rows as $row) {
            if (!$row->header && $this->isRunningText($row->cells[$column]->text)) {
                return true;
            }
        }

        return false;
    }

    private function isRunningText(string $text): bool
    {
        $length = mb_strlen($text);

        return str_starts_with($text, ListMarker::BULLET)
            || $length > self::MAX_ROW_LABEL_LENGTH_IN_CHARACTERS
            || ($length > self::MAX_ROW_LABEL_SENTENCE_LENGTH_IN_CHARACTERS && SentenceEnd::isAt($text));
    }

    /**
     * A cell holds its paragraphs and list items on lines of their own; the browser would run bare line breaks together.
     */
    private function renderCellContent(TableCell $cell, InlineTextFormatter $formatter): string
    {
        return str_replace("\n", '<br>', $formatter->format($cell->text, $cell->spans));
    }

    private function cellClasses(TableCell $cell): string
    {
        $classes = array_filter([
            $cell->indent > 0 ? $this->classPrefix . 'indent-' . $cell->indent : '',
            $cell->alignment === CellAlignment::Right ? $this->classPrefix . 'cell-right' : '',
            $cell->bold ? $this->classPrefix . 'cell-bold' : '',
            $cell->italic ? $this->classPrefix . 'cell-italic' : '',
        ], static fn(string $class): bool => $class !== '');

        return $classes === [] ? '' : ' class="' . implode(' ', $classes) . '"';
    }

    /**
     * Where the PDF shows figures (images) or graphics (vector drawings), a grey placeholder with a symbol and a short
     * text stands in the text: "Abbildung im PDF, Seite 17", "3 Grafiken im PDF, Seite 31". The whole area is one link to
     * that page of the PDF (the #page fragment opens it there in the PDF viewers of the browsers); without a PDF address
     * it is a plain span with the same content. Many on one page are not counted.
     *
     * @param string $icon the inline symbol, hidden from screen readers
     */
    private function renderPdfPlaceholder(TextBlock $block, string $icon): string
    {
        $page = (int) $block->pdfPage;
        $text = HintText::describe($block);

        $content = $icon . '<span class="' . $this->classPrefix . 'figure-placeholder-text">' . $text . '</span>';

        if ($this->pdfUrl === null || $this->pdfUrl === '') {
            return '<span class="' . $this->classPrefix . 'figure-placeholder">' . $content . '</span>';
        }

        return '<a class="' . $this->classPrefix . 'figure-placeholder" href="' . Html::escape($this->pdfUrl . '#page=' . $page) . '">' . $content . '</a>';
    }

    /**
     * Consecutive list items as nested lists, built like the table of contents: a deeper item opens a list inside the
     * item before it (a jump of several levels counts as one), a higher item closes the lists below its level. Bullets
     * form a <ul>, numbers and letters an <ol>; when the kind changes on one level, a new list starts. The lists carry
     * role="list" because WebKit drops the list semantics of a list without list-style.
     *
     * @param list<TextBlock> $items
     */
    private function renderList(array $items, InlineTextFormatter $formatter): string
    {
        // The level of the latest item and the tag of each open list, outermost list first.
        $openLists = [];
        $html = '';

        foreach ($items as $item) {
            $tag = $item->marker === ListMarker::BULLET ? 'ul' : 'ol';

            if ($openLists === [] || $item->level > $openLists[array_key_last($openLists)]['level']) {
                $html .= '<' . $tag . ' class="' . $this->classPrefix . 'list" role="list"><li>';
                $openLists[] = ['level' => $item->level, 'tag' => $tag];
            } else {
                while (count($openLists) > 1 && $item->level <= $openLists[count($openLists) - 2]['level']) {
                    $html .= '</li></' . array_pop($openLists)['tag'] . '>';
                }

                $innermost = array_key_last($openLists);

                if ($openLists[$innermost]['tag'] === $tag) {
                    $html .= '</li><li>';
                } else {
                    $html .= '</li></' . $openLists[$innermost]['tag'] . '><' . $tag . ' class="' . $this->classPrefix . 'list" role="list"><li>';
                }

                // A shallower item than the latest one in this list (not shallower than the list above) stays in this
                // list: its level replaces the stored one in place, so that a following deeper item opens a sublist.
                $openLists[$innermost] = ['level' => $item->level, 'tag' => $tag];
            }

            $html .= $this->renderListItemContent($item, $tag, $formatter);
        }

        while ($openLists !== []) {
            $html .= '</li></' . array_pop($openLists)['tag'] . '>';
        }

        return $html;
    }

    /**
     * The marker and the text in two columns for the hanging indent. A bullet is decoration, a number is content.
     */
    private function renderListItemContent(TextBlock $item, string $tag, InlineTextFormatter $formatter): string
    {
        $hidden = $tag === 'ul' ? ' aria-hidden="true"' : '';

        return '<span class="' . $this->classPrefix . 'list-marker"' . $hidden . '>' . Html::escape((string) $item->marker) . '</span>'
            . '<span class="' . $this->classPrefix . 'list-text">' . $formatter->format($item->text, $item->spans) . '</span>';
    }

    /**
     * All footnotes at the end of the text: where a marker leads without JavaScript, what print and copy see. The back
     * link appears only when a marker in the text points to the footnote.
     *
     * @param list<TextBlock> $footnotes
     */
    private function renderFootnotes(array $footnotes, InlineTextFormatter $formatter): string
    {
        if ($footnotes === []) {
            return '';
        }

        $items = '';
        foreach ($footnotes as $footnote) {
            $number = (int) $footnote->number;
            $backLink = $formatter->hasReferenced($number)
                ? ' <a class="' . $this->classPrefix . 'fn-back" href="#fnref-' . $number . '" aria-label="Zurück zum Text">↩</a>'
                : '';

            // The space inside the number keeps "1 Marti" apart when the text is copied or read aloud; the layout ignores it.
            $items .= '<li id="fn-' . $number . '"><span class="' . $this->classPrefix . 'fn-number">' . Html::escape((string) $footnote->marker) . ' </span>'
                . '<span class="' . $this->classPrefix . 'fn-text">' . $formatter->format($footnote->text, $footnote->spans) . $backLink . '</span></li>';
        }

        return '<section class="' . $this->classPrefix . 'footnotes" aria-labelledby="footnotes-title"><h2 id="footnotes-title">Fussnoten</h2>'
            . '<ol class="' . $this->classPrefix . 'footnote-list" role="list">' . $items . '</ol></section>';
    }

    /**
     * The title of the document is the h1, so the chapters of the PDF (level 1) are h2, the deepest level is h5.
     * The level is at most one deeper than the heading before, so that the outline of the page skips no level.
     */
    private function renderHeading(TextBlock $block, int $level): string
    {
        $tag = 'h' . ($level + 1);
        $id = $block->anchor !== null ? ' id="' . Html::escape($block->anchor) . '"' : '';

        return '<' . $tag . $id . '>' . Html::escape($block->text) . '</' . $tag . '>';
    }

    /**
     * The table of contents of the PDF as a nested list: a deeper entry opens a list inside the entry before it (a jump
     * of several levels counts as one), a higher entry closes the lists below its level.
     */
    private function renderTableOfContents(TextBlock $block): string
    {
        // The PDF level of the latest entry in each open list, outermost list first.
        $openListLevels = [];
        $lists = '';

        foreach ($block->entries as $entry) {
            if ($openListLevels === [] || $entry->level > end($openListLevels)) {
                $lists .= '<ul><li>';
                $openListLevels[] = $entry->level;
            } else {
                while (count($openListLevels) > 1 && $entry->level <= $openListLevels[count($openListLevels) - 2]) {
                    $lists .= '</li></ul>';
                    array_pop($openListLevels);
                }

                $lists .= '</li><li>';
                $openListLevels[array_key_last($openListLevels)] = $entry->level;
            }

            $lists .= $this->renderTableOfContentsEntry($entry);
        }

        $lists .= str_repeat('</li></ul>', count($openListLevels));

        return '<nav class="' . $this->classPrefix . 'toc" aria-label="Inhalt"><p class="' . $this->classPrefix . 'toc-title">' . Html::escape($block->text) . '</p>' . $lists . '</nav>';
    }

    /**
     * An entry whose heading was found links to its anchor, the others stay plain text. Both have the same inner
     * structure, so that the titles of linked and plain entries line up.
     */
    private function renderTableOfContentsEntry(TocEntry $entry): string
    {
        $content = $this->renderTableOfContentsTitle($entry->title);

        if ($entry->anchor === null) {
            return '<span class="' . $this->classPrefix . 'toc-entry">' . $content . '</span>';
        }

        return '<a class="' . $this->classPrefix . 'toc-entry" href="#' . Html::escape($entry->anchor) . '">' . $content . '</a>';
    }

    /**
     * A leading heading number ("2.2.1", "1.") and the words of the title get a span each: the number stays out of the
     * link underline, and a title of several lines hangs next to the number instead of wrapping under it.
     */
    private function renderTableOfContentsTitle(string $title): string
    {
        $headingNumber = HeadingNumber::parse($title);

        if ($headingNumber === null) {
            return '<span class="' . $this->classPrefix . 'toc-text">' . Html::escape($title) . '</span>';
        }

        $trimmedTitle = trim($title);
        $numberAsWritten = rtrim(substr($trimmedTitle, 0, strlen($trimmedTitle) - strlen($headingNumber->title)));

        // The space keeps "2.2.1 Title" readable when the text is copied or read aloud; the layout ignores it.
        return '<span class="' . $this->classPrefix . 'toc-number">' . Html::escape($numberAsWritten) . ' </span>'
            . '<span class="' . $this->classPrefix . 'toc-text">' . Html::escape($headingNumber->title) . '</span>';
    }

    /**
     * The picture symbol of the figure placeholder (two paths, no colour: the stylesheet colours it with currentColor, so
     * it follows light and dark mode). The text beside it names the figures, so screen readers skip the symbol.
     */
    private function figureIcon(): string
    {
        return '<svg class="' . $this->classPrefix . 'figure-placeholder-icon" viewBox="0 0 23.018 17.9906" aria-hidden="true" focusable="false">'
            . '<path d="M2.99877 17.2982L19.3652 17.2982C21.1338 17.2982 22.0195 16.31 22.0216 14.4354L16.2197 8.98936C15.7834 8.59041 15.2685 8.3847 14.7468 8.3847C14.2087 8.3847 13.729 8.57795 13.272 8.9769L8.86677 12.9169L7.05551 11.2777C6.6443 10.9122 6.20414 10.721 5.73254 10.721C5.30445 10.721 4.88097 10.8997 4.48222 11.2653L0.765046 14.6321C0.821821 16.4003 1.53933 17.2982 2.99877 17.2982ZM3.06359 17.9906L19.9544 17.9906C22.0008 17.9906 23.018 16.9692 23.018 14.9581L23.018 3.04078C23.018 1.02964 22.0008 0.00824052 19.9544 0.00824052L3.06359 0.00824052C1.02753 0.00824052 0 1.02542 0 3.04078L0 14.9581C0 16.9734 1.02753 17.9906 3.06359 17.9906ZM3.08851 16.4095C2.11324 16.4095 1.57069 15.8877 1.57069 14.8814L1.57069 3.11745C1.57069 2.10078 2.11324 1.58928 3.08851 1.58928L19.9295 1.58928C20.8963 1.58928 21.4473 2.10078 21.4473 3.11745L21.4473 14.8814C21.4473 15.8877 20.8963 16.4095 19.9295 16.4095Z"/>'
            . '<path d="M7.26795 9.09337C8.5265 9.09337 9.56076 8.05911 9.56076 6.7881C9.56076 5.52954 8.5265 4.48283 7.26795 4.48283C5.99693 4.48283 4.96267 5.52954 4.96267 6.7881C4.96267 8.05911 5.99693 9.09337 7.26795 9.09337Z"/>'
            . '</svg>';
    }

    /**
     * The diagram symbol of the graphic placeholder (two boxes joined by an arrow, supplied by the user; one path, no
     * colour, like the picture symbol). Images keep the picture symbol, vector graphics get this one.
     */
    private function graphicIcon(): string
    {
        return '<svg class="' . $this->classPrefix . 'figure-placeholder-icon" viewBox="0 0 20.9875 23.1202" aria-hidden="true" focusable="false">'
            . '<path d="M2.33292 8.20175L18.6546 8.20175C20.1165 8.20175 20.9875 7.34104 20.9875 5.91023L20.9875 2.61614C20.9875 1.17498 20.1165 0.314272 18.6546 0.314272L2.33292 0.314272C0.871064 0.314272 0 1.17498 0 2.61614L0 5.91023C0 7.34104 0.871064 8.20175 2.33292 8.20175ZM2.35784 6.72422C1.81187 6.72422 1.47754 6.38988 1.47754 5.82532L1.47754 2.69071C1.47754 2.13649 1.81187 1.79181 2.35784 1.79181L18.6297 1.79181C19.186 1.79181 19.5204 2.13649 19.5204 2.69071L19.5204 5.82532C19.5204 6.38988 19.186 6.72422 18.6297 6.72422ZM9.78606 10.5234L11.2118 10.5234L11.2118 7.44404L9.78606 7.44404ZM2.33292 17.5019L18.6546 17.5019C20.1165 17.5019 20.9875 16.6412 20.9875 15.2104L20.9875 11.9039C20.9875 10.4752 20.1165 9.61446 18.6546 9.61446L2.33292 9.61446C0.871064 9.61446 0 10.4752 0 11.9039L0 15.2104C0 16.6412 0.871064 17.5019 2.33292 17.5019ZM2.35784 16.0244C1.81187 16.0244 1.47754 15.6797 1.47754 15.1234L1.47754 11.9909C1.47754 11.4346 1.81187 11.0899 2.35784 11.0899L18.6297 11.0899C19.186 11.0899 19.5204 11.4346 19.5204 11.9909L19.5204 15.1234C19.5204 15.6797 19.186 16.0244 18.6297 16.0244ZM9.78395 19.5449C9.78395 19.9408 10.1031 20.2599 10.5093 20.2599C10.8969 20.2599 11.2139 19.9408 11.2139 19.5449L11.2139 16.4624L9.78395 16.4624ZM9.96986 22.8548C10.2727 23.2097 10.7583 23.2076 11.0591 22.8548L13.2901 20.0897C13.7172 19.5526 13.458 18.8496 12.7593 18.8496L8.25929 18.8496C7.55022 18.8496 7.27035 19.5422 7.71814 20.0897Z"/>'
            . '</svg>';
    }
}
