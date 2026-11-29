<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use PdfReader\Render\MarkdownText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MarkdownTextTest extends TestCase
{
    #[DataProvider('provideInlineTexts')]
    public function testEscapesWhatWouldBecomeMarkdownInsideALine(string $text, string $expected): void
    {
        self::assertSame($expected, MarkdownText::escape($text));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideInlineTexts(): iterable
    {
        yield 'plain text stays' => ['Ein Satz, mit Komma.', 'Ein Satz, mit Komma.'];
        yield 'emphasis and code' => ['a*b_c`d', 'a\*b\_c\`d'];
        yield 'brackets, angle brackets, pipe, tilde' => ['[1] <b> | ~x~', '\[1\] \<b\> \| \~x\~'];
        yield 'backslash' => ['a\\b', 'a\\\\b'];
        yield 'an entity is not decoded' => ['Müller &amp; Co & Sohn', 'Müller \&amp; Co & Sohn'];
        yield 'a number entity' => ['&#169;', '\&#169;'];
        yield 'hash after a space or at the start' => ['#1 Nr. #5', '\#1 Nr. \#5'];
        yield 'hash inside a word stays' => ['C# und a#b', 'C# und a#b'];
        yield 'hash after a line feed' => ["a\n#b", "a\n\\#b"];
    }

    #[DataProvider('provideLines')]
    public function testProtectsTheStartOfEveryLine(string $text, string $expected): void
    {
        self::assertSame($expected, MarkdownText::protectLineStarts($text));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideLines(): iterable
    {
        yield 'an ordered list marker' => ['1. Ob die Frage', '1\. Ob die Frage'];
        yield 'a marker with a parenthesis' => ['12) Frage', '12\) Frage'];
        yield 'a heading number is no marker' => ['2.2.1 Titel', '2.2.1 Titel'];
        yield 'a decimal number is no marker' => ['1.5 Mio. Franken', '1.5 Mio. Franken'];
        yield 'a number in the middle' => ['Ab 1. Mai', 'Ab 1. Mai'];
        yield 'a line that is just a marker' => ['1.', '1\\.'];
        yield 'a bullet marker' => ['- eins', '\- eins'];
        yield 'a plus' => ['+ eins', '\+ eins'];
        yield 'a setext underline' => ['===', '\==='];
        yield 'indentation would make code' => ['    eingerückt', 'eingerückt'];
        yield 'every line of several' => ["a\n1. b\n- c", "a\n1\\. b\n\\- c"];
    }

    #[DataProvider('provideTargets')]
    public function testEncodesTheCharactersThatBreakALinkTarget(string $target, string $expected): void
    {
        self::assertSame($expected, MarkdownText::encodeLinkTarget($target));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideTargets(): iterable
    {
        yield 'a normal address stays' => ['https://www.bs.ch/a_(b)?x=1#y', 'https://www.bs.ch/a_(b)?x=1#y'];
        yield 'a relative path stays' => ['/read/23.5123.01', '/read/23.5123.01'];
        yield 'a space and angle brackets' => ['https://x.ch/a b<c>', 'https://x.ch/a%20b%3Cc%3E'];
        yield 'a pipe would end a table cell' => ['https://x.ch/a|b', 'https://x.ch/a%7Cb'];
        yield 'a backslash and line breaks' => ["a\\b\r\nc\td", 'a%5Cb%0D%0Ac%09d'];
    }
}
