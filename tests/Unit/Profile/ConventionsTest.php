<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Profile;

use InvalidArgumentException;
use PdfReader\Profile\Conventions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConventionsTest extends TestCase
{
    public function testTheDefaultsAreTheConstantsOfTheStages(): void
    {
        $conventions = new Conventions();

        self::assertSame(
            '/^(?:Seite\s+)?\d{1,3}(?:\s*(?:\/|von)\s*\d{1,3})?$/u',
            $conventions->pageNumberPattern(),
        );
        self::assertSame(
            '/^Seite\s+\d{1,3}(?:\s*(?:\/|von)\s*\d{1,3})?$/u',
            $conventions->labelledPageNumberPattern(),
        );
        self::assertSame('/^(?:inhalt|inhaltsverzeichnis|verzeichnis)$/iu', $conventions->contentsTitlePattern());
        self::assertSame('Inhalt', $conventions->defaultContentsTitle);
        self::assertSame('\d{2}\.\d{3,5}\.\d{1,3}', $conventions->businessNumberPattern);
    }

    public function testOtherWordsBuildOtherPatterns(): void
    {
        $conventions = new Conventions(pageWord: 'Page', pageOfWords: ['of'], maxPageNumberDigits: 2);

        self::assertSame(1, preg_match($conventions->pageNumberPattern(), 'Page 3 of 7'));
        self::assertSame(0, preg_match($conventions->pageNumberPattern(), 'Seite 3'));
        self::assertSame(1, preg_match($conventions->labelledPageNumberPattern(), 'Page 12'));
        self::assertSame(0, preg_match($conventions->pageNumberPattern(), '123'));
    }

    public function testTheFingerprintTellsConventionsApart(): void
    {
        self::assertSame((new Conventions())->fingerprint(), (new Conventions())->fingerprint());
        self::assertNotSame((new Conventions())->fingerprint(), (new Conventions(pageWord: 'Page'))->fingerprint());
        self::assertMatchesRegularExpression('/^[0-9a-f]{12}$/', (new Conventions())->fingerprint());
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('invalidArguments')]
    public function testRefusesInvalidValues(array $arguments): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Conventions(...$arguments);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidArguments(): iterable
    {
        yield 'empty page word' => [['pageWord' => '']];
        yield 'no of words' => [['pageOfWords' => []]];
        yield 'empty of word' => [['pageOfWords' => ['']]];
        yield 'no digits' => [['maxPageNumberDigits' => 0]];
        yield 'no contents titles' => [['contentsTitles' => []]];
        yield 'empty default title' => [['defaultContentsTitle' => '']];
        yield 'broken business number pattern' => [['businessNumberPattern' => '(\d']];
        yield 'business number pattern that closes the wrapping group' => [['businessNumberPattern' => 'a)|(b']];
        yield 'empty business number pattern' => [['businessNumberPattern' => '']];
        yield 'no separators' => [['thousandsSeparators' => []]];
        yield 'separator of two characters' => [['thousandsSeparators' => ['ab']]];
        yield 'empty currency word' => [['currencyWords' => ['']]];
        yield 'empty million word' => [['millionWord' => '']];
    }
}
