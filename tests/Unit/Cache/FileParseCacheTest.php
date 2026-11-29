<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Cache;

use InvalidArgumentException;
use PdfReader\Cache\CacheKey;
use PdfReader\Cache\FileParseCache;
use PdfReader\Document\Document;
use PdfReader\Document\TextBlock;
use PHPUnit\Framework\TestCase;

final class FileParseCacheTest extends TestCase
{
    private const LIFETIME_IN_SECONDS = 100;
    private const MAX_TOTAL_SIZE_IN_BYTES = 1_000_000;
    private const NOW = 1_800_000_000;

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/pdf-reader-cache-' . uniqid('', true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->directory);
    }

    public function testFindsADocumentThatWasStored(): void
    {
        $cache = $this->createCache();
        $key = $this->createKey('a');
        $document = new Document('Title', [TextBlock::paragraph('Text'), TextBlock::heading('Heading', 1, 'heading')]);

        $cache->storeDocument($key, $document);

        self::assertEquals($document, $cache->findDocument($key));
    }

    public function testFindsNothingForAKeyThatWasNeverStored(): void
    {
        self::assertNull($this->createCache()->findDocument($this->createKey('a')));
    }

    public function testKeepsDocumentsOfDifferentKeysApart(): void
    {
        $cache = $this->createCache();

        $cache->storeDocument($this->createKey('a'), new Document('First', []));
        $cache->storeDocument($this->createKey('b'), new Document('Second', []));

        self::assertSame('First', $cache->findDocument($this->createKey('a'))?->title);
        self::assertSame('Second', $cache->findDocument($this->createKey('b'))?->title);
    }

    public function testReplacesTheDocumentOfAKeyThatIsStoredAgain(): void
    {
        $cache = $this->createCache();
        $key = $this->createKey('a');

        $cache->storeDocument($key, new Document('Old', []));
        $cache->storeDocument($key, new Document('New', []));

        self::assertSame('New', $cache->findDocument($key)?->title);
    }

    public function testForgetsAStoredDocument(): void
    {
        $cache = $this->createCache();
        $key = $this->createKey('a');
        $cache->storeDocument($key, new Document('Title', []));

        $cache->forgetDocument($key);

        self::assertNull($cache->findDocument($key));
    }

    public function testForgettingAKeyThatWasNeverStoredDoesNothing(): void
    {
        $this->createCache()->forgetDocument($this->createKey('a'));

        $this->expectNotToPerformAssertions();
    }

    public function testFindsADocumentThatIsExactlyAsOldAsTheLifetime(): void
    {
        $cache = $this->createCache();
        $key = $this->createKey('a');
        $cache->storeDocument($key, new Document('Title', []));
        touch($this->fileOf($key), self::NOW - self::LIFETIME_IN_SECONDS);

        self::assertNotNull($cache->findDocument($key));
    }

    public function testFindsNothingAndDeletesTheEntryOnceTheLifetimeIsOver(): void
    {
        $cache = $this->createCache();
        $key = $this->createKey('a');
        $cache->storeDocument($key, new Document('Title', []));
        touch($this->fileOf($key), self::NOW - self::LIFETIME_IN_SECONDS - 1);

        self::assertNull($cache->findDocument($key));
        self::assertFileDoesNotExist($this->fileOf($key));
    }

    public function testFindsNothingAndDeletesTheEntryWhenItsContentIsDamaged(): void
    {
        $cache = $this->createCache();
        $key = $this->createKey('a');
        $cache->storeDocument($key, new Document('Title', []));
        file_put_contents($this->fileOf($key), '{"schemaVersion": 1, "title"');

        self::assertNull($cache->findDocument($key));
        self::assertFileDoesNotExist($this->fileOf($key));
    }

    public function testFindsNothingAndDeletesTheEntryWhenItHasAnotherSchemaVersion(): void
    {
        $cache = $this->createCache();
        $key = $this->createKey('a');
        $cache->storeDocument($key, new Document('Title', []));
        file_put_contents($this->fileOf($key), '{"schemaVersion": 999, "title": "Title", "blocks": []}');

        self::assertNull($cache->findDocument($key));
        self::assertFileDoesNotExist($this->fileOf($key));
    }

    public function testLeavesNoTemporaryFilesBehind(): void
    {
        $cache = $this->createCache();

        $cache->storeDocument($this->createKey('a'), new Document('Title', []));

        self::assertSame([$this->createKey('a')->value . '.json'], $this->namesOfFilesInTheDirectory());
    }

    public function testCreatesTheDirectoryWhenItDoesNotExist(): void
    {
        $this->createCache()->storeDocument($this->createKey('a'), new Document('Title', []));

        self::assertDirectoryExists($this->directory);
    }

    public function testReportsAnUnusableDirectoryOnceAndWithoutItsPath(): void
    {
        $blockingFile = tempnam(sys_get_temp_dir(), 'pdf-reader-blocking-');
        self::assertNotFalse($blockingFile);
        $reports = [];
        $cache = new FileParseCache(
            $blockingFile . '/below-a-file',
            self::LIFETIME_IN_SECONDS,
            self::MAX_TOTAL_SIZE_IN_BYTES,
            static fn(): int => self::NOW,
            static function (string $message) use (&$reports): void {
                $reports[] = $message;
            },
        );

        $cache->storeDocument($this->createKey('a'), new Document('Title', []));
        $cache->storeDocument($this->createKey('b'), new Document('Title', []));
        @unlink($blockingFile);

        self::assertCount(1, $reports);
        self::assertStringNotContainsString($blockingFile, $reports[0]);
        self::assertNull($cache->findDocument($this->createKey('a')));
    }

    public function testCountsTheAgeOfAnEntryWithTheClockOfTheCache(): void
    {
        $pastTime = 1_700_000_000;
        $cache = new FileParseCache($this->directory, self::LIFETIME_IN_SECONDS, self::MAX_TOTAL_SIZE_IN_BYTES, static fn(): int => $pastTime);
        $key = $this->createKey('a');

        $cache->storeDocument($key, new Document('Title', []));

        clearstatcache();
        self::assertSame($pastTime, filemtime($this->fileOf($key)));
    }

    public function testStoresAnEntryReadableOnlyForOwnerAndGroup(): void
    {
        $key = $this->createKey('a');

        $this->createCache()->storeDocument($key, new Document('Title', []));

        clearstatcache();
        self::assertSame(0640, fileperms($this->fileOf($key)) & 0777);
    }

    public function testCreatesTheDirectoryForOwnerAndGroupOnly(): void
    {
        $previousUmask = umask(0);

        try {
            $this->createCache()->storeDocument($this->createKey('a'), new Document('Title', []));
        } finally {
            umask($previousUmask);
        }

        clearstatcache();
        self::assertSame(0750, fileperms($this->directory) & 0777);
    }

    public function testReportsADirectoryThatCannotBeWrittenInstead(): void
    {
        if (posix_geteuid() === 0) {
            self::markTestSkipped('The root user can write into any directory.');
        }

        mkdir($this->directory, 0700);
        chmod($this->directory, 0500);
        $reports = [];
        $cache = new FileParseCache(
            $this->directory,
            self::LIFETIME_IN_SECONDS,
            self::MAX_TOTAL_SIZE_IN_BYTES,
            static fn(): int => self::NOW,
            static function (string $message) use (&$reports): void {
                $reports[] = $message;
            },
        );

        try {
            $cache->storeDocument($this->createKey('a'), new Document('Title', []));
        } finally {
            chmod($this->directory, 0700);
        }

        self::assertSame(['cannot write into the cache directory'], $reports);
        self::assertNull($cache->findDocument($this->createKey('a')));
    }

    public function testRefusesALifetimeThatIsNotPositive(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new FileParseCache($this->directory, 0, self::MAX_TOTAL_SIZE_IN_BYTES);
    }

    public function testRefusesASizeLimitThatIsNotPositive(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new FileParseCache($this->directory, self::LIFETIME_IN_SECONDS, 0);
    }

    private function createCache(): FileParseCache
    {
        return new FileParseCache(
            $this->directory,
            self::LIFETIME_IN_SECONDS,
            self::MAX_TOTAL_SIZE_IN_BYTES,
            static fn(): int => self::NOW,
        );
    }

    private function createKey(string $character): CacheKey
    {
        return new CacheKey(str_repeat($character, 64));
    }

    private function fileOf(CacheKey $key): string
    {
        return $this->directory . '/' . $key->value . '.json';
    }

    /**
     * @return list<string>
     */
    private function namesOfFilesInTheDirectory(): array
    {
        return array_values(array_map('basename', glob($this->directory . '/*') ?: []));
    }
}
