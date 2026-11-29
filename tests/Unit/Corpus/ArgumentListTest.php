<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\ArgumentList;
use PHPUnit\Framework\TestCase;

final class ArgumentListTest extends TestCase
{
    public function testSplitsTheCommandTheWordsAndTheOptions(): void
    {
        $arguments = ArgumentList::parse(['run', '2.6.2', 'HEAD', '--accept', 'tables:26.1326.01', '--accept=hints:26.5151.02', '--limit', '5']);

        self::assertSame('run', $arguments->command);
        self::assertSame(['2.6.2', 'HEAD'], $arguments->words);
        self::assertSame(['tables:26.1326.01', 'hints:26.5151.02'], $arguments->optionValues('accept'));
        self::assertSame(5, $arguments->intOption('limit', 60));
        self::assertSame(60, $arguments->intOption('max-pages', 60));
        self::assertNull($arguments->option('missing'));
        self::assertSame([], $arguments->optionValues('missing'));
    }

    public function testTheLastValueOfAnOptionWins(): void
    {
        self::assertSame('b', ArgumentList::parse(['fetch', '--name', 'a', '--name=b'])->option('name'));
    }

    public function testAStringOptionFallsBackToItsDefault(): void
    {
        $arguments = ArgumentList::parse(['run', '--manifest', 'corpus.tsv']);

        self::assertSame('corpus.tsv', $arguments->stringOption('manifest', 'other.tsv'));
        self::assertSame('var/corpus', $arguments->stringOption('store', 'var/corpus'));
        self::assertNull($arguments->stringOption('store'));
    }

    public function testAnOptionValueThatLooksLikeAnOptionIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('--manifest needs a value');

        ArgumentList::parse(['fetch', '--manifest', '--store', 'var']);
    }

    public function testABareDoubleDashEndsTheOptions(): void
    {
        $arguments = ArgumentList::parse(['show', '--store', 'x', '--', '--odd-id', '--limit']);

        self::assertSame(['--odd-id', '--limit'], $arguments->words);
        self::assertSame(['store'], $arguments->optionNames());
    }

    public function testRefusesAnOptionThatIsNotOnTheList(): void
    {
        $arguments = ArgumentList::parse(['fetch', '--limit', '3', '--limt', '5']);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown option --limt');

        $arguments->assertOnlyOptions(['limit', 'max-pages']);
    }

    public function testAcceptsOptionsThatAreOnTheList(): void
    {
        ArgumentList::parse(['fetch', '--limit', '3'])->assertOnlyOptions(['limit', 'store']);

        self::addToAssertionCount(1);
    }

    public function testNoArgumentsMeanNoCommand(): void
    {
        self::assertSame('', ArgumentList::parse([])->command);
    }

    public function testAnOptionWithoutAValueIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ArgumentList::parse(['fetch', '--limit']);
    }

    public function testANonNumericIntegerOptionIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ArgumentList::parse(['fetch', '--limit', 'viele'])->intOption('limit', 1);
    }
}
