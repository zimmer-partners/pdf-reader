<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;

/**
 * The entry of the list of removed text for a flow item that a stage takes out of the flow: the text the item holds (the
 * text of its line, else the readable text of its block) on the PDF page of the item. For a block that is what
 * `TextBlock::readableText()` gives: a table of contents only its title, a list item without its marker. The stages that
 * use it remove almost only lines.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class RemovedFlowItem
{
    /**
     * Null for an item without a visible character (RemovedText::tryToList): the list never makes a conversion fail.
     */
    public static function of(FlowItem $item, RemovalReason $reason): ?RemovedText
    {
        $text = $item->line->text ?? $item->block?->readableText();

        return $text === null ? null : RemovedText::tryToList($item->pageIndex + 1, $text, $reason);
    }
}
