<?php

declare(strict_types=1);

namespace PdfReader\Render;

use PdfReader\Document\TextBlock;
use PdfReader\Structure\ListMarker;

/**
 * Writes consecutive list items as nested HTML lists, built like the table of contents: a deeper item opens a list inside
 * the item before it (a jump of several levels counts as one), a higher item closes the lists below its level. Bullets
 * form a <ul>, numbers and letters an <ol>; when the kind changes on one level, a new list starts. The lists carry
 * role="list" because WebKit drops the list semantics of a list without list-style.
 *
 * @internal Helper of the HTML renderer, not part of the public API.
 */
final readonly class HtmlListWriter
{
    public function __construct(private string $classPrefix) {}

    /**
     * @param non-empty-list<TextBlock> $items
     */
    public function buildNestedListsOfItems(array $items, InlineTextFormatter $formatter): string
    {
        $nesting = ListNesting::none();
        // The tag of each open list, outermost list first.
        $openTags = [];
        $html = '';

        foreach ($items as $item) {
            $tag = $item->marker === ListMarker::BULLET ? 'ul' : 'ol';
            $nesting = $nesting->afterItemOfLevel($item->level);

            if ($nesting->hasOpenedList) {
                $openTags[] = $tag;
                $html .= $this->buildListOpening($tag);
            } else {
                $stillOpenCount = count($openTags) - $nesting->closedListCount;
                $html .= $this->buildClosingOfLists(array_slice($openTags, $stillOpenCount));
                $openTags = array_slice($openTags, 0, $stillOpenCount);
                $html .= $this->buildContinuationOfList((string) array_pop($openTags), $tag);
                // The tag of the list at the item's level is that of the item from now on.
                $openTags[] = $tag;
            }

            $html .= $this->buildMarkerAndText($item, $tag, $formatter);
        }

        return $html . $this->buildClosingOfLists($openTags);
    }

    /**
     * The next item of the list at its level; a list of another kind replaces it.
     */
    private function buildContinuationOfList(string $openTag, string $tag): string
    {
        return $openTag === $tag ? '</li><li>' : '</li></' . $openTag . '>' . $this->buildListOpening($tag);
    }

    private function buildListOpening(string $tag): string
    {
        return '<' . $tag . ' class="' . $this->classPrefix . 'list" role="list"><li>';
    }

    /**
     * @param list<string> $openTags the tags of the lists to close, outermost first
     */
    private function buildClosingOfLists(array $openTags): string
    {
        $html = '';

        while ($openTags !== []) {
            $html .= '</li></' . array_pop($openTags) . '>';
        }

        return $html;
    }

    /**
     * The marker and the text in two columns for the hanging indent. A bullet is decoration, a number is content.
     */
    private function buildMarkerAndText(TextBlock $item, string $tag, InlineTextFormatter $formatter): string
    {
        $hidden = $tag === 'ul' ? ' aria-hidden="true"' : '';

        return '<span class="' . $this->classPrefix . 'list-marker"' . $hidden . '>' . Html::escape((string) $item->marker) . '</span>'
            . '<span class="' . $this->classPrefix . 'list-text">' . $formatter->format($item->text, $item->spans) . '</span>';
    }
}
