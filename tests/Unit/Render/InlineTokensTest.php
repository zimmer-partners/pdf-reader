<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use PdfReader\Document\InlineSpan;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Render\InlineToken;
use PdfReader\Render\InlineTokenKind;
use PdfReader\Render\InlineTokens;
use PHPUnit\Framework\TestCase;

final class InlineTokensTest extends TestCase
{
    public function testGapsAndSpansBecomeTokens(): void
    {
        $text = 'Siehe https://www.bs.ch. Ende';
        $spans = [
            new InlineSpan(6, 23, InlineSpanKind::Url, 'https://www.bs.ch'),
            new InlineSpan(29, 29, InlineSpanKind::Footnote, '2'),
        ];

        $tokens = InlineTokens::of($text, $spans);

        self::assertSame(
            [InlineTokenKind::PlainText, InlineTokenKind::Link, InlineTokenKind::PlainText, InlineTokenKind::FootnoteReference],
            array_map(static fn(InlineToken $token): InlineTokenKind => $token->kind, $tokens),
        );
        self::assertSame('Siehe ', $tokens[0]->text);
        self::assertSame('https://www.bs.ch', $tokens[1]->text);
        self::assertSame('https://www.bs.ch', $tokens[1]->target);
        self::assertSame('. Ende', $tokens[2]->text);
        self::assertSame(2, $tokens[3]->footnoteNumber);
    }

    public function testOffsetsCountCharacters(): void
    {
        $tokens = InlineTokens::of('Grüße fett www.bs.ch', [
            new InlineSpan(6, 10, InlineSpanKind::Bold),
            new InlineSpan(11, 20, InlineSpanKind::Url, 'https://www.bs.ch'),
        ]);

        self::assertCount(4, $tokens);
        self::assertSame('Grüße ', $tokens[0]->text);
        self::assertTrue($tokens[1]->bold);
        self::assertSame('fett', $tokens[1]->text);
        self::assertFalse($tokens[2]->hasStyle());
        self::assertSame('www.bs.ch', $tokens[3]->text);
    }

    public function testTextWithoutSpansIsOnePlainTokenAndEmptyTextHasNone(): void
    {
        self::assertCount(1, InlineTokens::of("a\xFF", []));
        self::assertSame([], InlineTokens::of('', []));
    }

    public function testAFootnoteMarkerOfAnEmptyTextIsKept(): void
    {
        $tokens = InlineTokens::of('', [new InlineSpan(0, 0, InlineSpanKind::Footnote, '1')]);

        self::assertCount(1, $tokens);
        self::assertSame(1, $tokens[0]->footnoteNumber);
    }

    public function testAPageSpanIsALinkToTheAnchorOfThePage(): void
    {
        $tokens = InlineTokens::of('Siehe Seite 16.', [new InlineSpan(6, 14, InlineSpanKind::Page, '16')]);

        self::assertSame('#p-16', $tokens[1]->target);
        self::assertSame('Seite 16', $tokens[1]->text);
    }
}
