<?php

declare(strict_types=1);

namespace PdfReader\Render;

use PdfReader\Document\TextBlock;

/**
 * A run of blocks that a renderer writes as one unit: a single block, or the consecutive items of one list.
 *
 * @internal Helper of the renderers, not part of the public API.
 */
final readonly class BlockGroup
{
    /**
     * @param non-empty-list<TextBlock> $blocks
     * @param list<string>              $pageAnchors the anchors (without markup) of the printed pages that the blocks open, in order
     */
    public function __construct(
        public array $blocks,
        public bool $isList,
        public bool $isQuoted,
        public array $pageAnchors,
    ) {}
}
