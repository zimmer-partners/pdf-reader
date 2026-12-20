<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Completeness;

use PdfReader\Completeness\WordSplitter;
use PHPUnit\Framework\TestCase;

final class WordSplitterTest extends TestCase
{
    public function testSplitsAtEverythingThatIsNoLetterOrDigit(): void
    {
        self::assertSame(['Art', '12', 'Abs', '3', 'DSG'], WordSplitter::wordsOf('Art. 12 Abs. 3 DSG'));
    }

    public function testAHyphenSeparatesWords(): void
    {
        self::assertSame(['Aus', 'schuss'], WordSplitter::wordsOf("Aus-\nschuss"));
    }

    public function testLigaturesAndRaisedDigitsAreTheirPlainForms(): void
    {
        self::assertSame(['finden', 'm2'], WordSplitter::wordsOf("\u{FB01}nden m\u{00B2}"));
    }

    public function testASoftHyphenIsNoSeparator(): void
    {
        self::assertSame(['Ausschuss'], WordSplitter::wordsOf("Aus\u{00AD}schuss"));
    }

    public function testADecomposedAccentBelongsToItsLetter(): void
    {
        self::assertSame(["f\u{00FC}r"], WordSplitter::wordsOf("fu\u{0308}r"));
    }

    public function testALooseAccentCutsTheWord(): void
    {
        // "f¨ur": U+00A8 becomes a space and a combining mark, the mark at the start of "ur" is dropped.
        self::assertSame(['f', 'ur'], WordSplitter::wordsOf("f\u{00A8}ur"));
    }

    public function testALooseCircumflexOrCaronCutsTheWord(): void
    {
        // U+02C6 and U+02C7 are letters without a decomposition, so they are treated like the other loose accents.
        self::assertSame(['H', 'otel'], WordSplitter::wordsOf("H\u{02C6}otel"));
        self::assertSame(['H', 'otel'], WordSplitter::wordsOf("H\u{02C7}otel"));
    }

    public function testKeepsCase(): void
    {
        self::assertSame(['Der', 'der'], WordSplitter::wordsOf('Der der'));
    }

    public function testInvalidUtf8GivesTheReadableWords(): void
    {
        self::assertSame(['abc', 'def'], WordSplitter::wordsOf("abc \xFF def"));
    }

    public function testInvalidUtf8SeparatesWordsWhateverTheSubstituteCharacter(): void
    {
        $previous = mb_substitute_character();
        mb_substitute_character('none');

        try {
            self::assertSame(['abc', 'def'], WordSplitter::wordsOf("abc\xFFdef"));
        } finally {
            mb_substitute_character($previous);
        }
    }

    public function testAnEmptyTextHasNoWords(): void
    {
        self::assertSame([], WordSplitter::wordsOf(" .,\n– "));
    }

    public function testAMarkAtTheStartOfTheTextIsDropped(): void
    {
        self::assertSame(['ab'], WordSplitter::wordsOf("\u{0308}ab"));
    }

    public function testTheBaseFormHasNoAccents(): void
    {
        self::assertSame('fur', WordSplitter::baseFormOf("f\u{00FC}r"));
        self::assertSame('Zurich', WordSplitter::baseFormOf("Z\u{00FC}rich"));
    }

    public function testTheBaseFormOfAWordWithoutAccentsIsTheWord(): void
    {
        self::assertSame('Rat', WordSplitter::baseFormOf('Rat'));
    }

    /** In a process of its own: a pattern compiled before with the JIT would ignore the limit. */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    public function testAFailingSplitIsAnErrorNotAnEmptyText(): void
    {
        $jit = (string) ini_get('pcre.jit');
        $backtrackLimit = (string) ini_get('pcre.backtrack_limit');
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '1');

        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('could not split a text into words');

            WordSplitter::wordsOf('Der Rat tagt');
        } finally {
            ini_set('pcre.jit', $jit);
            ini_set('pcre.backtrack_limit', $backtrackLimit);
        }
    }
}
