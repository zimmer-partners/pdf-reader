<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use PdfReader\Document\FootnoteMarker;
use PdfReader\Render\LinkDetector;
use PdfReader\Render\MarkdownInlineFormatter;
use PdfReader\Tests\Support\DocumentNumberReferenceLinker;
use PHPUnit\Framework\TestCase;

final class MarkdownInlineFormatterTest extends TestCase
{
    public function testEscapesPlainText(): void
    {
        self::assertSame('a\*b \<c\>', $this->format('a*b <c>'));
    }

    public function testWritesAWebAddressAsALinkWithoutTheFullStop(): void
    {
        self::assertSame(
            'Siehe [https://www.bs.ch/erdbeben](<https://www.bs.ch/erdbeben>).',
            $this->format('Siehe https://www.bs.ch/erdbeben.'),
        );
    }

    public function testAWwwAddressLinksOverHttps(): void
    {
        self::assertSame('[www.bs.ch](<https://www.bs.ch>)', $this->format('www.bs.ch'));
    }

    public function testEscapesTheTextOfALink(): void
    {
        self::assertSame('[https://x.ch/a\_b](<https://x.ch/a_b>)', $this->format('https://x.ch/a_b'));
    }

    public function testWritesAnEmailAddressAndADoi(): void
    {
        self::assertSame('[info@bs.ch](<mailto:info@bs.ch>)', $this->format('info@bs.ch'));
        self::assertSame('doi: [10.1000/abc](<https://doi.org/10.1000/abc>).', $this->format('doi: 10.1000/abc.'));
    }

    public function testAFootnoteMarkerOfAKnownFootnoteBecomesAReference(): void
    {
        self::assertSame('Satz[^1] weiter', $this->format('Satz' . FootnoteMarker::encode(1) . ' weiter', [1 => true]));
    }

    public function testAFootnoteMarkerWithoutFootnoteStaysItsNumber(): void
    {
        self::assertSame('Satz7', $this->format('Satz' . FootnoteMarker::encode(7), [1 => true]));
    }

    public function testWritesProjectReferencesAsLinks(): void
    {
        $formatter = new MarkdownInlineFormatter(new LinkDetector(new DocumentNumberReferenceLinker()), []);

        self::assertSame('Geschäft [23.5123.01](</read/23.5123.01>) steht', $formatter->format('Geschäft 23.5123.01 steht'));
    }

    public function testProtectsTheStartOfTheText(): void
    {
        self::assertSame('1\. Ob die Frage', $this->format('1. Ob die Frage'));
    }

    public function testRemovesLonePlaceholderCharacters(): void
    {
        self::assertSame('ab', $this->format('a' . FootnoteMarker::START . 'b'));
    }

    public function testAnExclamationMarkBeforeALinkDoesNotMakeAnImage(): void
    {
        self::assertSame('Hier\![www.bs.ch](<https://www.bs.ch>)', $this->format('Hier!www.bs.ch'));
    }

    public function testAnExclamationMarkBeforeAFootnoteReferenceDoesNotMakeAnImage(): void
    {
        self::assertSame('Achtung\![^1]', $this->format('Achtung!' . FootnoteMarker::encode(1), [1 => true]));
    }

    public function testAnExclamationMarkAtTheEndStaysPlain(): void
    {
        self::assertSame('Achtung! Ende!', $this->format('Achtung! Ende!'));
    }

    public function testAColonAfterAFootnoteReferenceDoesNotMakeADefinition(): void
    {
        self::assertSame('[^1]\: Quelle', $this->format(FootnoteMarker::encode(1) . ': Quelle', [1 => true]));
    }

    public function testAColonAfterAnUnknownFootnoteMarkerStaysPlain(): void
    {
        self::assertSame('1: Quelle', $this->format(FootnoteMarker::encode(1) . ': Quelle'));
    }

    public function testCarriageReturnsBecomeLineFeeds(): void
    {
        self::assertSame("a\nb\nc", $this->format("a\r\nb\rc"));
    }

    public function testALineThatIsJustAMarkerIsProtected(): void
    {
        self::assertSame("Text\n1\\.", $this->format("Text\n1."));
    }

    public function testAnEmptyTextStaysEmpty(): void
    {
        self::assertSame('', $this->format(''));
    }

    /**
     * @param array<int, true> $footnoteNumbers
     */
    private function format(string $text, array $footnoteNumbers = []): string
    {
        return (new MarkdownInlineFormatter(new LinkDetector(), $footnoteNumbers))->format($text);
    }
}
