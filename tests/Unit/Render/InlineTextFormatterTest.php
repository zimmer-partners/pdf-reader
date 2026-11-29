<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use PdfReader\Document\FootnoteMarker;
use PdfReader\Render\InlineTextFormatter;
use PdfReader\Render\LinkDetector;
use PdfReader\Tests\Support\DocumentNumberReferenceLinker;
use PdfReader\Tests\Support\InvalidPatternReferenceLinker;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InlineTextFormatterTest extends TestCase
{
    public function testEscapesHostileInput(): void
    {
        self::assertSame(
            '&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt; &amp; &#039;mehr&#039;',
            $this->format('<script>alert("x")</script> & \'mehr\''),
        );
    }

    public function testLinksAWebAddressWithoutTheFullStopAfterIt(): void
    {
        self::assertSame(
            'Siehe <a href="https://www.bs.ch/erdbeben">https://www.bs.ch/erdbeben</a>.',
            $this->format('Siehe https://www.bs.ch/erdbeben.'),
        );
    }

    public function testLinksAnAddressThatStartsWithWwwOverHttps(): void
    {
        self::assertSame('Unter <a href="https://www.bs.ch">www.bs.ch</a>, dort', $this->format('Unter www.bs.ch, dort'));
    }

    public function testLeavesTheClosingParenthesisOfTheSentenceOutsideTheLink(): void
    {
        self::assertSame('(siehe <a href="http://www.bs.ch">http://www.bs.ch</a>)', $this->format('(siehe http://www.bs.ch)'));
        self::assertSame(
            '<a href="https://de.wikipedia.org/wiki/Basel_(Stadt)">https://de.wikipedia.org/wiki/Basel_(Stadt)</a>.',
            $this->format('https://de.wikipedia.org/wiki/Basel_(Stadt).'),
        );
    }

    public function testKeepsGuillemetsAndSemicolonsOutsideTheLink(): void
    {
        self::assertSame('«<a href="https://www.bs.ch">https://www.bs.ch</a>»;', $this->format('«https://www.bs.ch»;'));
    }

    public function testEscapesTheAmpersandInsideAnAddress(): void
    {
        self::assertSame(
            '<a href="https://www.bs.ch/suche?q=a&amp;b=c">https://www.bs.ch/suche?q=a&amp;b=c</a>',
            $this->format('https://www.bs.ch/suche?q=a&b=c'),
        );
    }

    public function testLinksAnEmailAddress(): void
    {
        self::assertSame('Kontakt: <a href="mailto:info@bs.ch">info@bs.ch</a>.', $this->format('Kontakt: info@bs.ch.'));
    }

    public function testLinksADoiReferenceToDoiOrg(): void
    {
        self::assertSame(
            'Zürich, doi: <a href="https://doi.org/10.3929/ethz-b-000417933">10.3929/ethz-b-000417933</a> – und darin zitierte Quellen.',
            $this->format('Zürich, doi: 10.3929/ethz-b-000417933 – und darin zitierte Quellen.'),
        );
        self::assertSame(
            'DOI:<a href="https://doi.org/10.1186/s40561-022-00212-3">10.1186/s40561-022-00212-3</a>.',
            $this->format('DOI:10.1186/s40561-022-00212-3.'),
        );
    }

    public function testADoiAddressStaysOneLink(): void
    {
        self::assertSame(
            '<a href="https://doi.org/10.3929/ethz-b-000417933">https://doi.org/10.3929/ethz-b-000417933</a>',
            $this->format('https://doi.org/10.3929/ethz-b-000417933'),
        );
    }

    public function testLinksADocumentNumberToItsWebViewAndABusinessNumberToTheBusiness(): void
    {
        self::assertSame(
            'Vgl. <a href="/read/23.5123.01">23.5123.01</a> und das Geschäft (<a href="/15.5030">15.5030</a>).',
            $this->format('Vgl. 23.5123.01 und das Geschäft (15.5030).'),
        );
    }

    #[DataProvider('textsWithoutDocumentNumbers')]
    public function testLeavesNumbersThatAreNoDocumentNumbersAlone(string $text): void
    {
        self::assertSame(htmlspecialchars($text, ENT_QUOTES), $this->format($text));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function textsWithoutDocumentNumbers(): iterable
    {
        yield 'version' => ['Version 2025.10 ist aktuell'];
        yield 'date' => ['am 12.03.2024 beschlossen'];
        yield 'decimal' => ['ein Anteil von 1.5 Prozent'];
        yield 'three digits before the dot' => ['Nummer 123.4567'];
        yield 'five digits after the dot' => ['Nummer 23.51234'];
        yield 'three digit suffix' => ['Nummer 23.5123.101'];
        yield 'DOI without prefix' => ['Quelle 10.3929/abc'];
        yield 'time' => ['gegen 01.45 Uhr'];
    }

    public function testANumberInsideAnAddressIsNotLinkedTwice(): void
    {
        $html = $this->format('https://grosserrat.bs.ch/dokumente/23.5123.01 und info.23.5123@bs.ch');

        self::assertSame(2, substr_count($html, '<a '));
        self::assertStringNotContainsString('/read/', $html);
    }

    public function testTurnsAFootnoteMarkerIntoARaisedLink(): void
    {
        $formatter = new InlineTextFormatter('', new DocumentNumberReferenceLinker(), [1 => '1', 2 => '1']);

        self::assertSame(
            'Studien<sup><a class="fn-ref" id="fnref-1" href="#fn-1" aria-label="Fussnote 1">1</a></sup> liegen',
            $formatter->format('Studien' . FootnoteMarker::encode(1) . ' liegen'),
        );
        self::assertSame(
            'eingestuft<sup><a class="fn-ref" id="fnref-2" href="#fn-2" aria-label="Fussnote 1">1</a></sup>.',
            $formatter->format('eingestuft' . FootnoteMarker::encode(2) . '.'),
            'the link shows the number as printed and points to the footnote of the document',
        );
        self::assertTrue($formatter->hasReferenced(1));
    }

    public function testOnlyTheFirstMarkerOfAFootnoteCarriesTheAnchor(): void
    {
        $formatter = new InlineTextFormatter('', new DocumentNumberReferenceLinker(), [1 => '1']);
        $formatter->format('Erste' . FootnoteMarker::encode(1));

        self::assertSame('Zweite<sup><a class="fn-ref" href="#fn-1" aria-label="Fussnote 1">1</a></sup>', $formatter->format('Zweite' . FootnoteMarker::encode(1)));
    }

    public function testAMarkerWithoutFootnoteShowsItsNumber(): void
    {
        $formatter = new InlineTextFormatter('', new DocumentNumberReferenceLinker());

        self::assertSame('m3 Wasser', $formatter->format('m' . FootnoteMarker::encode(3) . ' Wasser'));
        self::assertFalse($formatter->hasReferenced(3));
    }

    public function testAFootnoteMarkerRightAfterAWebAddressStaysOutsideTheLink(): void
    {
        $formatter = new InlineTextFormatter('', new DocumentNumberReferenceLinker(), [1 => '1']);

        self::assertSame(
            'Siehe <a href="https://www.bs.ch">www.bs.ch</a><sup><a class="fn-ref" id="fnref-1" href="#fn-1" aria-label="Fussnote 1">1</a></sup>.',
            $formatter->format('Siehe www.bs.ch' . FootnoteMarker::encode(1) . '.'),
        );
    }

    public function testAFootnoteMarkerRightAfterADoiStaysOutsideTheLink(): void
    {
        $formatter = new InlineTextFormatter('', new DocumentNumberReferenceLinker(), [1 => '1']);

        self::assertSame(
            'doi: <a href="https://doi.org/10.3929/ethz-b-000417933">10.3929/ethz-b-000417933</a><sup><a class="fn-ref" id="fnref-1" href="#fn-1" aria-label="Fussnote 1">1</a></sup> und',
            $formatter->format('doi: 10.3929/ethz-b-000417933' . FootnoteMarker::encode(1) . ' und'),
        );
    }

    #[DataProvider('addressesInTypographicQuotes')]
    public function testKeepsTypographicQuotesOutsideTheLink(string $text, string $expectedHtml): void
    {
        self::assertSame($expectedHtml, $this->format($text));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function addressesInTypographicQuotes(): iterable
    {
        yield 'German double quotes' => ['„https://bs.ch/x“', '„<a href="https://bs.ch/x">https://bs.ch/x</a>“'];
        yield 'English double quotes' => ['“https://bs.ch/x”', '“<a href="https://bs.ch/x">https://bs.ch/x</a>”'];
        yield 'single quotes' => ['‘www.a.ch’', '‘<a href="https://www.a.ch">www.a.ch</a>’'];
        yield 'single guillemets' => ['‹www.a.ch›', '‹<a href="https://www.a.ch">www.a.ch</a>›'];
        yield 'DOI in quotes' => ['„doi: 10.1234/abc“', '„doi: <a href="https://doi.org/10.1234/abc">10.1234/abc</a>“'];
    }

    public function testRemovesPlaceholderCharactersThatAreNoMarker(): void
    {
        self::assertSame('abc', $this->format("a\u{E000}b\u{E001}c"));
        self::assertSame('a1b', $this->format("a\u{E000}1b"));
    }

    public function testAQuoteEndsAWebAddressSoNoAttributeCanBeInjected(): void
    {
        self::assertSame(
            '<a href="https://x">https://x</a>&quot; onmouseover=&quot;alert(1)',
            $this->format('https://x" onmouseover="alert(1)'),
        );
        self::assertSame(
            '<a href="https://x/&#039;onmouseover=&#039;alert(1)&#039;">https://x/&#039;onmouseover=&#039;alert(1)&#039;</a>',
            $this->format("https://x/'onmouseover='alert(1)'"),
        );
    }

    public function testAnAngleBracketEndsAWebAddress(): void
    {
        self::assertSame(
            '<a href="https://x">https://x</a>&lt;script&gt;alert(1)&lt;/script&gt;',
            $this->format('https://x<script>alert(1)</script>'),
        );
    }

    #[DataProvider('textsWithOtherSchemes')]
    public function testLinksNoOtherScheme(string $text): void
    {
        self::assertStringNotContainsString('<a ', $this->format($text));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function textsWithOtherSchemes(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'data' => ['data:text/html;base64,PHNjcmlwdD4='];
        yield 'vbscript' => ['vbscript:msgbox(1)'];
        yield 'file' => ['file:///etc/passwd'];
    }

    public function testADoiWithMarkupIsEscapedInTargetAndText(): void
    {
        self::assertSame(
            'doi: <a href="https://doi.org/10.1234/&quot;&gt;&lt;b&gt;x">10.1234/&quot;&gt;&lt;b&gt;x</a>',
            $this->format('doi: 10.1234/"><b>x'),
        );
    }

    public function testFallsBackToEscapedTextForInvalidUtf8(): void
    {
        self::assertSame("a \u{FFFD} &lt;b&gt;", $this->format("a \xC3 <b>"));
    }

    public function testTheFallbackForInvalidUtf8DropsMarkersAndPlaceholderCharacters(): void
    {
        self::assertSame("a \u{FFFD} &lt;b&gt;", $this->format("a \xC3" . FootnoteMarker::encode(1) . " <b>\u{E001}"));
    }

    #[DataProvider('pathologicalTexts')]
    public function testFormatsLongAndRepetitiveTextQuickly(string $text): void
    {
        // Without the JIT compiler a pattern that retries at every position shows its real cost; a host may run without it.
        $jitSetting = ini_set('pcre.jit', '0');

        try {
            $start = microtime(true);
            $html = $this->format($text);
        } finally {
            ini_set('pcre.jit', (string) $jitSetting);
        }

        self::assertNotSame('', $html);
        self::assertLessThan(1.0, microtime(true) - $start);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pathologicalTexts(): iterable
    {
        yield 'letters without an at sign' => [str_repeat('a', 100_000)];
        yield 'dotted words without an at sign' => [str_repeat('a.', 50_000)];
        yield 'at signs without a top level domain' => [str_repeat('a@b.1', 20_000)];
        yield 'digits and dots' => [str_repeat('12.3456.', 20_000)];
        yield 'one endless address' => ['https://' . str_repeat('a.)', 30_000)];
        yield 'many markers' => [str_repeat(FootnoteMarker::encode(1) . ' ', 20_000)];
    }

    public function testWithoutALinkerANumberStaysPlainText(): void
    {
        self::assertSame('Vgl. 23.5123.01 und 15.5030.', (new InlineTextFormatter(''))->format('Vgl. 23.5123.01 und 15.5030.'));
    }

    public function testWithoutALinkerOtherLinksStillWork(): void
    {
        self::assertSame('<a href="https://www.bs.ch">www.bs.ch</a> 23.5123.01', (new InlineTextFormatter(''))->format('www.bs.ch 23.5123.01'));
    }

    public function testAClassPrefixOnlyChangesTheClassOfTheFootnoteLink(): void
    {
        $formatter = new InlineTextFormatter('pdf-', null, [1 => '1']);

        self::assertSame(
            'Studien<sup><a class="pdf-fn-ref" id="fnref-1" href="#fn-1" aria-label="Fussnote 1">1</a></sup>',
            $formatter->format('Studien' . FootnoteMarker::encode(1)),
        );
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

    public function testTheTokenPatternWithoutALinkerHasNoReferenceAlternative(): void
    {
        self::assertStringNotContainsString('reference>', str_replace('doiReference', '', LinkDetector::buildTokenPattern(null)));
    }

    #[DataProvider('patternsThatDoNotCompile')]
    public function testRefusesAReferencePatternThatDoesNotCompile(string $pattern): void
    {
        $this->expectException(InvalidArgumentException::class);

        new InlineTextFormatter('', new InvalidPatternReferenceLinker($pattern));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function patternsThatDoNotCompile(): iterable
    {
        yield 'unescaped delimiter' => ['a~b'];
        yield 'unbalanced parenthesis' => ['(abc'];
        yield 'reserved group name' => ['(?<web>x)'];
    }

    public function testANumberInsideAnEmailAddressIsNotLinkedTwice(): void
    {
        self::assertSame('Mail <a href="mailto:23.5123@bs.ch">23.5123@bs.ch</a>', $this->format('Mail 23.5123@bs.ch'));
    }

    private function format(string $text): string
    {
        return (new InlineTextFormatter('', new DocumentNumberReferenceLinker()))->format($text);
    }
}
