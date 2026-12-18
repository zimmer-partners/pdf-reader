<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Cache;

use PdfReader\Cache\CacheKey;
use PdfReader\Cache\CachePurger;
use PdfReader\Cache\FileParseCache;
use PdfReader\Document\Document;
use PHPUnit\Framework\TestCase;

final class CachePurgerTest extends TestCase
{
    private const NOW = 1_800_000_000;

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/pdf-reader-purge-' . uniqid('', true);
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        foreach (array_diff(scandir($this->directory) ?: [], ['.', '..']) as $name) {
            @unlink($this->directory . '/' . $name);
        }
        @rmdir($this->directory);
    }

    public function testRemovesEntriesOfAnotherFormatAndKeepsCurrentOnes(): void
    {
        $this->writeEntry('a', CacheKey::FORMAT_VERSION - 1, 'standard', '1');
        $this->writeEntry('b', CacheKey::FORMAT_VERSION, 'standard', '1');

        $report = (new CachePurger($this->directory))->purgeOutdated(CacheKey::FORMAT_VERSION);

        self::assertSame(1, $report->numberOfRemovedEntries);
        self::assertSame(1, $report->numberOfKeptEntries);
        self::assertGreaterThan(0, $report->removedSizeInBytes);
        self::assertGreaterThan(0, $report->keptSizeInBytes);
        self::assertFileDoesNotExist($this->file('a'));
        self::assertFileExists($this->file('b'));
    }

    public function testRemovesEntriesWithoutHeaderAndWithAnotherSchemaVersionAndDamagedOnes(): void
    {
        file_put_contents($this->file('a'), '{"schemaVersion": 2, "title": null, "blocks": []}');
        $this->writeEntry('b', CacheKey::FORMAT_VERSION, 'standard', '1', ['schemaVersion' => 1]);
        file_put_contents($this->file('c'), '{"cache": ');

        $report = (new CachePurger($this->directory))->purgeOutdated(CacheKey::FORMAT_VERSION);

        self::assertSame(3, $report->numberOfRemovedEntries);
        self::assertSame(0, $report->numberOfKeptEntries);
    }

    public function testOutdatedProfileVersionsAreOnlyKnownWhenTheProjectNamesThem(): void
    {
        $this->writeEntry('a', CacheKey::FORMAT_VERSION, 'standard', '1');
        $this->writeEntry('b', CacheKey::FORMAT_VERSION, 'standard', '2');
        $this->writeEntry('c', CacheKey::FORMAT_VERSION, 'other', '7');
        $this->writeEntry('d', CacheKey::FORMAT_VERSION, null, null);
        $purger = new CachePurger($this->directory);

        $withoutProfiles = $purger->purgeOutdated(CacheKey::FORMAT_VERSION);
        self::assertSame(0, $withoutProfiles->numberOfRemovedEntries);
        self::assertSame(4, $withoutProfiles->numberOfKeptEntries);

        $report = $purger->purgeOutdated(CacheKey::FORMAT_VERSION, ['standard' => '2']);
        self::assertSame(1, $report->numberOfRemovedEntries);
        self::assertFileDoesNotExist($this->file('a'));
        self::assertFileExists($this->file('b'));
        self::assertFileExists($this->file('c'));
        self::assertFileExists($this->file('d'));
    }

    public function testLeavesForeignFilesTemporaryFilesAndLinksAlone(): void
    {
        file_put_contents($this->directory . '/notes.txt', 'x');
        file_put_contents($this->directory . '/tmpAbC123', 'x');
        file_put_contents($this->directory . '/' . str_repeat('a', 64) . '.txt', 'x');
        file_put_contents($this->directory . '/' . str_repeat('A', 64) . '.json', 'x');
        file_put_contents($this->directory . '/target.json', 'x');
        symlink($this->directory . '/target.json', $this->file('b'));
        mkdir($this->file('c'));

        $report = (new CachePurger($this->directory))->purgeOutdated(CacheKey::FORMAT_VERSION);

        self::assertSame(0, $report->numberOfRemovedEntries);
        self::assertSame(0, $report->numberOfKeptEntries);
        self::assertFileExists($this->directory . '/notes.txt');
        self::assertFileExists($this->directory . '/tmpAbC123');
        self::assertFileExists($this->directory . '/' . str_repeat('a', 64) . '.txt');
        self::assertFileExists($this->directory . '/' . str_repeat('A', 64) . '.json');
        self::assertTrue(is_link($this->file('b')));
        self::assertDirectoryExists($this->file('c'));

        unlink($this->file('b'));
        rmdir($this->file('c'));
        unlink($this->directory . '/target.json');
    }

    public function testAMissingDirectoryIsAnEmptyCache(): void
    {
        $report = (new CachePurger($this->directory . '/missing'))->purgeOutdated(CacheKey::FORMAT_VERSION);

        self::assertSame(0, $report->numberOfRemovedEntries + $report->numberOfKeptEntries);
    }

    public function testAnEntryThatVanishesBetweenTheListingAndTheReadIsIgnored(): void
    {
        $this->writeEntry('a', CacheKey::FORMAT_VERSION - 1, 'standard', '1');
        // A dangling regular name cannot be simulated by a race; a directory entry that is gone before the read behaves
        // the same as a file that cannot be read: it counts nothing.
        $this->writeEntry('b', CacheKey::FORMAT_VERSION - 1, 'standard', '1');
        chmod($this->file('b'), 0000);

        $report = (new CachePurger($this->directory))->purgeOutdated(CacheKey::FORMAT_VERSION);

        chmod($this->file('b'), 0600);
        self::assertSame(1, $report->numberOfRemovedEntries);
        self::assertFileDoesNotExist($this->file('a'));
    }

    public function testAProfileMayHaveSeveralCurrentVersions(): void
    {
        $this->writeEntry('a', CacheKey::FORMAT_VERSION, 'standard', '32');
        $this->writeEntry('b', CacheKey::FORMAT_VERSION, 'standard', '32+abc');
        $this->writeEntry('c', CacheKey::FORMAT_VERSION, 'standard', '31');

        $report = (new CachePurger($this->directory))->purgeOutdated(CacheKey::FORMAT_VERSION, ['standard' => ['32', '32+abc']]);

        self::assertSame(1, $report->numberOfRemovedEntries);
        self::assertFileExists($this->file('a'));
        self::assertFileExists($this->file('b'));
        self::assertFileDoesNotExist($this->file('c'));
    }

    public function testNeverDeletesTheEntryItIsToldToKeep(): void
    {
        $this->writeEntry('a', CacheKey::FORMAT_VERSION - 1, 'standard', '1');
        $this->writeEntry('b', CacheKey::FORMAT_VERSION - 1, 'standard', '1');

        $report = (new CachePurger($this->directory))->purgeOutdated(CacheKey::FORMAT_VERSION, [], $this->file('a'));

        self::assertSame(1, $report->numberOfRemovedEntries);
        self::assertSame(1, $report->numberOfKeptEntries);
        self::assertFileExists($this->file('a'));
        self::assertFileDoesNotExist($this->file('b'));
    }

    public function testTheSizeLimitNeverDeletesTheEntryJustWrittenWhenTheProjectNamesItsProfileByNameOnly(): void
    {
        // A project with its own conventions has the version "32+<fingerprint>" under the name "standard" and names the
        // plain standard version: the entries it writes are "outdated" by that map and must still survive the sweep.
        $this->writeEntry('a', CacheKey::FORMAT_VERSION, 'standard', '32+abc');
        touch($this->file('a'), self::NOW - 10);
        $limit = (int) filesize($this->file('a')) + 50;
        $cache = new FileParseCache($this->directory, 100, $limit, static fn(): int => self::NOW, null, ['standard' => '32']);

        $cache->storeDocument(new CacheKey(str_repeat('c', 64), 'standard', '32+abc'), new Document('New', []));

        self::assertFileExists($this->file('c'));
        self::assertNotNull($cache->findDocument(new CacheKey(str_repeat('c', 64), 'standard', '32+abc')));
    }

    public function testJudgesAnEntryByItsHeaderAloneWithoutDecodingTheBody(): void
    {
        $header = '{"cache":{"formatVersion":%d,"profileName":"standard","profileVersion":"1"},"schemaVersion":2,"title":null,"blocks":[ this is no json';
        file_put_contents($this->file('a'), sprintf($header, CacheKey::FORMAT_VERSION));
        file_put_contents($this->file('b'), sprintf($header, CacheKey::FORMAT_VERSION - 1));

        $report = (new CachePurger($this->directory))->purgeOutdated(CacheKey::FORMAT_VERSION);

        self::assertSame(1, $report->numberOfRemovedEntries);
        self::assertFileExists($this->file('a'));
        self::assertFileDoesNotExist($this->file('b'));
    }

    public function testReadsOnlyAShortPrefixOfAnEntry(): void
    {
        $this->writeEntry('a', CacheKey::FORMAT_VERSION, 'standard', '1');
        file_put_contents($this->file('a'), str_repeat('x', 5_000_000), FILE_APPEND);

        $report = (new CachePurger($this->directory))->purgeOutdated(CacheKey::FORMAT_VERSION);

        self::assertSame(1, $report->numberOfKeptEntries);
        self::assertGreaterThan(5_000_000, $report->keptSizeInBytes);
    }

    public function testTheCacheWritesTheHeaderWithTheKeysProfile(): void
    {
        $cache = new FileParseCache($this->directory, 100, 1_000_000, static fn(): int => self::NOW);
        $key = new CacheKey(str_repeat('c', 64), 'standard', '5');

        $cache->storeDocument($key, new Document('T', []));
        $data = json_decode((string) file_get_contents($this->file('c')), true);

        self::assertSame(
            ['formatVersion' => CacheKey::FORMAT_VERSION, 'profileName' => 'standard', 'profileVersion' => '5'],
            $data['cache'],
        );
        self::assertSame(2, $data['schemaVersion']);
        self::assertNotNull($cache->findDocument($key));
    }

    public function testAnEntryOfThePreviousReleaseWithoutHeaderIsAMissAndGoes(): void
    {
        $cache = new FileParseCache($this->directory, 100, 1_000_000, static fn(): int => self::NOW);
        $key = new CacheKey(str_repeat('d', 64));
        file_put_contents($this->file('d'), (string) json_encode((new Document('Old', []))->toArray()));
        touch($this->file('d'), self::NOW);

        self::assertNull($cache->findDocument($key));
        self::assertFileDoesNotExist($this->file('d'));
    }

    public function testTheSizeLimitPurgesOutdatedEntriesBeforeItEvictsUsableOnes(): void
    {
        $this->writeEntry('a', CacheKey::FORMAT_VERSION, 'standard', '1');
        touch($this->file('a'), self::NOW - 50);
        $this->writeEntry('b', CacheKey::FORMAT_VERSION - 1, 'standard', '1');
        touch($this->file('b'), self::NOW - 10);
        $limit = (int) filesize($this->file('a')) + (int) filesize($this->file('b')) + 50;
        $cache = new FileParseCache($this->directory, 100, $limit, static fn(): int => self::NOW);

        // The new entry does not fit beside both; the outdated, younger "b" goes before the usable, older "a".
        $cache->storeDocument(new CacheKey(str_repeat('c', 64), 'standard', '1'), new Document('New', []));

        self::assertFileExists($this->file('a'));
        self::assertFileDoesNotExist($this->file('b'));
        self::assertFileExists($this->file('c'));
    }

    public function testTheSizeLimitUsesTheCurrentProfilesTheProjectNamed(): void
    {
        $this->writeEntry('a', CacheKey::FORMAT_VERSION, 'standard', '1');
        touch($this->file('a'), self::NOW - 10);
        $this->writeEntry('b', CacheKey::FORMAT_VERSION, 'standard', '2');
        touch($this->file('b'), self::NOW - 50);
        $limit = (int) filesize($this->file('a')) + (int) filesize($this->file('b')) + 50;
        $cache = new FileParseCache($this->directory, 100, $limit, static fn(): int => self::NOW, null, ['standard' => '2']);

        $cache->storeDocument(new CacheKey(str_repeat('c', 64), 'standard', '2'), new Document('New', []));

        self::assertFileDoesNotExist($this->file('a'));
        self::assertFileExists($this->file('b'));
    }

    public function testNothingIsPurgedWhileTheCacheIsWithinItsLimit(): void
    {
        $this->writeEntry('a', CacheKey::FORMAT_VERSION - 1, 'standard', '1');
        touch($this->file('a'), self::NOW - 10);
        $cache = new FileParseCache($this->directory, 100, 1_000_000, static fn(): int => self::NOW);

        $cache->storeDocument(new CacheKey(str_repeat('c', 64)), new Document('New', []));

        self::assertFileExists($this->file('a'));
    }

    /**
     * @param array<string, mixed> $override
     */
    private function writeEntry(string $character, int $format, ?string $profile, ?string $version, array $override = []): void
    {
        $data = [
            'cache' => ['formatVersion' => $format, 'profileName' => $profile, 'profileVersion' => $version],
            ...(new Document('T', []))->toArray(),
            ...$override,
        ];
        file_put_contents($this->file($character), (string) json_encode($data));
        touch($this->file($character), self::NOW);
    }

    private function file(string $character): string
    {
        return $this->directory . '/' . str_repeat($character, 64) . '.json';
    }
}
