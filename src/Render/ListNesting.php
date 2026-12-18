<?php

declare(strict_types=1);

namespace PdfReader\Render;

/**
 * The lists that stand open after an item of a nested list, for every format that writes nested lists (the lists of the
 * text and the table of contents): a deeper item opens one more list (however many levels it jumps), the same or a
 * shallower item closes the lists that are deeper than it and continues the list at its level. A shallower item than the
 * latest one of its list that is not shallower than the list above stays in its list; its level replaces the stored one,
 * so that a following deeper item opens a sublist.
 *
 * @internal Helper of the renderers, not part of the public API.
 */
final readonly class ListNesting
{
    /**
     * @param list<int> $openLevels         the level of the latest item of each open list, outermost first
     * @param bool      $hasOpenedList      whether the latest item opened a list
     * @param int       $closedListCount    how many lists the latest item closed
     */
    private function __construct(
        public array $openLevels,
        public bool $hasOpenedList,
        public int $closedListCount,
    ) {}

    public static function none(): self
    {
        return new self([], false, 0);
    }

    public function afterItemOfLevel(int $level): self
    {
        $openLevels = $this->openLevels;

        if ($openLevels === [] || $level > $openLevels[array_key_last($openLevels)]) {
            $openLevels[] = $level;

            return new self($openLevels, true, 0);
        }

        $closedListCount = 0;

        while (count($openLevels) > 1 && $level <= $openLevels[count($openLevels) - 2]) {
            array_pop($openLevels);
            ++$closedListCount;
        }

        $openLevels[array_key_last($openLevels)] = $level;

        return new self($openLevels, false, $closedListCount);
    }
}
