<?php

declare(strict_types=1);

namespace PdfReader\Render;

use PdfReader\Document\TextBlock;
use PdfReader\Document\TocEntry;
use PdfReader\Structure\HeadingNumber;

/**
 * Writes the table of contents of the PDF as a navigation with a nested list: a deeper entry opens a list inside the
 * entry before it (a jump of several levels counts as one), a higher entry closes the lists below its level.
 *
 * @internal Helper of the HTML renderer, not part of the public API.
 */
final readonly class HtmlTableOfContentsWriter
{
    public function __construct(
        private string $classPrefix,
        private Labels $labels,
    ) {}

    public function buildNavigationOfEntries(TextBlock $tableOfContents): string
    {
        $nesting = ListNesting::none();
        $lists = '';

        foreach ($tableOfContents->entries as $entry) {
            $nesting = $nesting->afterItemOfLevel($entry->level);
            $lists .= $nesting->hasOpenedList
                ? '<ul><li>'
                : str_repeat('</li></ul>', $nesting->closedListCount) . '</li><li>';
            $lists .= $this->buildEntry($entry);
        }

        $lists .= str_repeat('</li></ul>', count($nesting->openLevels));

        return '<nav class="' . $this->classPrefix . 'toc" aria-label="' . Html::escape($this->labels->tableOfContents) . '"><p class="' . $this->classPrefix . 'toc-title">' . Html::escape($tableOfContents->text) . '</p>' . $lists . '</nav>';
    }

    /**
     * An entry whose heading was found links to its anchor, the others stay plain text. Both have the same inner
     * structure, so that the titles of linked and plain entries line up.
     */
    private function buildEntry(TocEntry $entry): string
    {
        $content = $this->buildNumberAndTitle($entry->title);

        if ($entry->anchor === null) {
            return '<span class="' . $this->classPrefix . 'toc-entry">' . $content . '</span>';
        }

        return '<a class="' . $this->classPrefix . 'toc-entry" href="#' . Html::escape($entry->anchor) . '">' . $content . '</a>';
    }

    /**
     * A leading heading number ("2.2.1", "1.") and the words of the title get a span each: the number stays out of the
     * link underline, and a title of several lines hangs next to the number instead of wrapping under it.
     */
    private function buildNumberAndTitle(string $title): string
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
}
