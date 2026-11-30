<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * Creates the anchors of the headings of one document: unique, readable, safe in an id attribute.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class AnchorGenerator
{
    private const MAX_SLUG_LENGTH = 60;
    private const TRANSLITERATIONS = ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'â' => 'a', 'ç' => 'c', 'î' => 'i', 'ô' => 'o', 'û' => 'u'];

    /** @var array<string, true> */
    private array $used = [];

    public function anchorFor(string $headingText): string
    {
        $number = HeadingNumber::parse($headingText);
        $base = 'section-' . ($number !== null ? str_replace('.', '-', $number->number) : $this->slug($headingText));

        $anchor = $base;
        $suffix = 2;
        while (isset($this->used[$anchor])) {
            $anchor = $base . '-' . $suffix;
            ++$suffix;
        }

        $this->used[$anchor] = true;

        return $anchor;
    }

    private function slug(string $text): string
    {
        $transliterated = strtr(mb_strtolower($text), self::TRANSLITERATIONS);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $transliterated), '-');
        $slug = rtrim(substr($slug, 0, self::MAX_SLUG_LENGTH), '-');

        return $slug === '' ? 'untitled' : $slug;
    }
}
