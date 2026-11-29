<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use InvalidArgumentException;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Render\InlineToken;
use PdfReader\Render\InlineTokenKind;
use PdfReader\Render\LinkDetector;
use PdfReader\Tests\Support\DocumentNumberReferenceLinker;
use PdfReader\Tests\Support\InvalidPatternReferenceLinker;
use PHPUnit\Framework\TestCase;

final class LinkDetectorTest extends TestCase
{
    public function testAPlainTextIsOnePlainToken(): void
    {
        self::assertSame([['plain', 'Ein Satz.', null, null]], $this->describe((new LinkDetector())->splitIntoTokens('Ein Satz.')));
    }

    public function testAnEmptyTextHasNoTokens(): void
    {
        self::assertSame([], (new LinkDetector())->splitIntoTokens(''));
    }

    public function testAWebAddressIsALinkAndTheFullStopStaysText(): void
    {
        self::assertSame(
            [
                ['plain', 'Siehe ', null, null],
                ['link', 'https://www.bs.ch/erdbeben', 'https://www.bs.ch/erdbeben', null],
                ['plain', '.', null, null],
            ],
            $this->describe((new LinkDetector())->splitIntoTokens('Siehe https://www.bs.ch/erdbeben.')),
        );
    }

    public function testAnAddressThatStartsWithWwwLinksOverHttps(): void
    {
        self::assertSame(
            [['link', 'www.bs.ch', 'https://www.bs.ch', null]],
            $this->describe((new LinkDetector())->splitIntoTokens('www.bs.ch')),
        );
    }

    public function testAnEmailAddressLinksToMailto(): void
    {
        self::assertSame(
            [['plain', 'Mail an ', null, null], ['link', 'info@bs.ch', 'mailto:info@bs.ch', null]],
            $this->describe((new LinkDetector())->splitIntoTokens('Mail an info@bs.ch')),
        );
    }

    public function testADoiLinksButTheWordDoiStaysText(): void
    {
        self::assertSame(
            [
                ['plain', 'doi: ', null, null],
                ['link', '10.1000/abc', 'https://doi.org/10.1000/abc', null],
                ['plain', ').', null, null],
            ],
            $this->describe((new LinkDetector())->splitIntoTokens('doi: 10.1000/abc).')),
        );
    }

    public function testAFootnoteMarkerIsATokenWithItsNumber(): void
    {
        self::assertSame(
            [['plain', 'Satz', null, null], ['footnote', '', null, 12], ['plain', ' weiter', null, null]],
            $this->describe((new LinkDetector())->splitIntoTokens('Satz' . FootnoteMarker::encode(12) . ' weiter')),
        );
    }

    public function testLoneMarkerCharactersAreRemovedFromThePlainText(): void
    {
        self::assertSame(
            [['plain', 'ab', null, null]],
            $this->describe((new LinkDetector())->splitIntoTokens('a' . FootnoteMarker::START . 'b')),
        );
    }

    public function testTheReferenceLinkerAddsTheDocumentNumbersAsLinks(): void
    {
        self::assertSame(
            [
                ['plain', 'Geschäft ', null, null],
                ['link', '23.5123.01', '/read/23.5123.01', null],
                ['plain', ' und ', null, null],
                ['link', '23.5123', '/23.5123', null],
            ],
            $this->describe((new LinkDetector(new DocumentNumberReferenceLinker()))->splitIntoTokens('Geschäft 23.5123.01 und 23.5123')),
        );
    }

    public function testWithoutAReferenceLinkerADocumentNumberStaysText(): void
    {
        self::assertSame([['plain', 'Geschäft 23.5123.01', null, null]], $this->describe((new LinkDetector())->splitIntoTokens('Geschäft 23.5123.01')));
    }

    public function testAnAddressWinsOverADocumentNumberInsideIt(): void
    {
        self::assertSame(
            [['link', 'https://x.ch/23.5123.01', 'https://x.ch/23.5123.01', null]],
            $this->describe((new LinkDetector(new DocumentNumberReferenceLinker()))->splitIntoTokens('https://x.ch/23.5123.01')),
        );
    }

    public function testInvalidUtf8GivesPlainTextWithoutMarkers(): void
    {
        $tokens = (new LinkDetector())->splitIntoTokens("a\xB1" . FootnoteMarker::encode(1) . 'b');

        self::assertCount(1, $tokens);
        self::assertSame(InlineTokenKind::PlainText, $tokens[0]->kind);
        self::assertSame("a\xB1b", $tokens[0]->text);
    }

    public function testARealPatternThatDoesNotCompileIsRefusedAtConstruction(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new LinkDetector(new InvalidPatternReferenceLinker('(abc'));
    }

    public function testTheTokenPatternWithTheLinkerOfBsDocsEqualsTheOldPattern(): void
    {
        $oldPattern = '~'
            . '\x{E000}(?<marker>\d+)\x{E001}'
            . '|(?<web>(?:https?://|www\.)[^\s<>"«»„“”‘’‹›\x{E000}\x{E001}]+)'
            . '|(?<doiReference>\bdoi:\s?(?<doi>10\.\d{4,9}/[^\s\x{E000}\x{E001}]+))'
            . '|(?<email>(?<![\w.+-])[\w.+-]+@[\w-]+(?:\.[\w-]+)*\.\p{L}{2,})'
            . '|(?<number>(?<![\w./-])\d{2}\.\d{4}(?:\.\d{2})?(?![\w/-]|\.\d))'
            . '~iu';

        self::assertSame(
            str_replace('(?<number>', '(?<reference>', $oldPattern),
            LinkDetector::buildTokenPattern(new DocumentNumberReferenceLinker()),
        );
    }

    public function testTheCombinedPatternHasTheReferenceAsItsLastAlternative(): void
    {
        $pattern = LinkDetector::buildTokenPattern(new DocumentNumberReferenceLinker());

        self::assertStringEndsWith(')~iu', $pattern);
        self::assertGreaterThan(strpos($pattern, '(?<email>'), strpos($pattern, '(?<reference>'));
        self::assertStringNotContainsString('reference>', str_replace('doiReference', '', LinkDetector::buildTokenPattern(null)));
    }

    /**
     * @param list<InlineToken> $tokens
     *
     * @return list<array{string, string, ?string, ?int}>
     */
    private function describe(array $tokens): array
    {
        return array_map(
            static fn(InlineToken $token): array => [
                match ($token->kind) {
                    InlineTokenKind::PlainText => 'plain',
                    InlineTokenKind::FootnoteReference => 'footnote',
                    InlineTokenKind::Link => 'link',
                },
                $token->text,
                $token->target,
                $token->footnoteNumber,
            ],
            $tokens,
        );
    }
}
