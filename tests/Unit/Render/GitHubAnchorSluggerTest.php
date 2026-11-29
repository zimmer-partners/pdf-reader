<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use PdfReader\Render\GitHubAnchorSlugger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GitHubAnchorSluggerTest extends TestCase
{
    #[DataProvider('provideHeadings')]
    public function testMakesTheAnchorGitHubMakes(string $heading, string $expected): void
    {
        self::assertSame($expected, (new GitHubAnchorSlugger())->buildSlug($heading));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideHeadings(): iterable
    {
        yield 'lower case' => ['Ausgangslage', 'ausgangslage'];
        yield 'a number with a full stop' => ['2.1 Ausgangslage', '21-ausgangslage'];
        yield 'a chapter number' => ['1. Begehren', '1-begehren'];
        yield 'umlauts stay' => ['Übersicht über Ärzte', 'übersicht-über-ärzte'];
        yield 'punctuation goes, the spaces around it stay' => ['Übersicht & Ziele', 'übersicht--ziele'];
        yield 'hyphen and underscore stay' => ['a_b-c', 'a_b-c'];
        yield 'parentheses go' => ['Fussnoten (alt)', 'fussnoten-alt'];
        yield 'outer spaces go' => ['  Ziele  ', 'ziele'];
        yield 'nothing is left' => ['§§', ''];
    }

    public function testCountsRepeatedHeadingsLikeGitHub(): void
    {
        $slugger = new GitHubAnchorSlugger();

        self::assertSame('ziele', $slugger->buildSlug('Ziele'));
        self::assertSame('ziele-1', $slugger->buildSlug('Ziele'));
        self::assertSame('ziele-2', $slugger->buildSlug('ziele'));
        self::assertSame('anderes', $slugger->buildSlug('Anderes'));
    }

    public function testAnEmptySlugIsNotCounted(): void
    {
        $slugger = new GitHubAnchorSlugger();

        self::assertSame('', $slugger->buildSlug('§'));
        self::assertSame('', $slugger->buildSlug('§'));
    }
}
