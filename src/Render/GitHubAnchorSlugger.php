<?php

declare(strict_types=1);

namespace PdfReader\Render;

/**
 * Makes the anchors that GitHub gives to headings, in the order of the headings of one document: lower case, letters,
 * digits, hyphens, underscores and spaces stay, everything else goes, spaces become hyphens, and a repeated anchor gets
 * -1, -2, ... One instance serves one document.
 *
 * @internal Helper of the renderers, not part of the public API.
 */
final class GitHubAnchorSlugger
{
    private const REMOVED_CHARACTERS_PATTERN = '/[^\p{L}\p{M}\p{N}_ -]/u';

    /** @var array<string, true> */
    private array $usedSlugs = [];

    /**
     * @return string the anchor without the hash; empty when nothing is left of the text (such a heading cannot be linked)
     */
    public function buildSlug(string $headingText): string
    {
        $slug = str_replace(' ', '-', (string) preg_replace(self::REMOVED_CHARACTERS_PATTERN, '', mb_strtolower(trim($headingText))));

        if ($slug === '') {
            return '';
        }

        $candidate = $slug;
        for ($repetition = 1; isset($this->usedSlugs[$candidate]); ++$repetition) {
            $candidate = $slug . '-' . $repetition;
        }

        $this->usedSlugs[$candidate] = true;

        return $candidate;
    }
}
