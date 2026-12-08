<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Cache;

use InvalidArgumentException;
use PdfReader\Cache\CacheKey;
use PdfReader\Exception\PdfFileNotReadableException;
use PdfReader\Profile\ColumnReading;
use PdfReader\Profile\PageNumberReading;
use PdfReader\Profile\Profile;
use PdfReader\Structure\HeadingDetector;
use PdfReader\Structure\RunningHeaderRemover;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CacheKeyTest extends TestCase
{
    /** @var list<string> */
    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            @unlink($file);
        }
    }

    public function testMakesTheSameKeyForTheSameFileContentAndTheSameProfile(): void
    {
        $firstFile = $this->createFileWithContent('pdf content');
        $secondFile = $this->createFileWithContent('pdf content');

        $firstKey = CacheKey::forPdfFileAndProfile($firstFile, Profile::standard());
        $secondKey = CacheKey::forPdfFileAndProfile($secondFile, Profile::standard());

        self::assertSame($firstKey->value, $secondKey->value);
    }

    public function testMakesTheSameKeyFromThePdfBytesAsFromAFileWithTheSameBytes(): void
    {
        $file = $this->createFileWithContent('pdf content');

        $keyFromFile = CacheKey::forPdfFileAndProfile($file, Profile::standard());
        $keyFromBytes = CacheKey::forPdfAndProfile('pdf content', Profile::standard());

        self::assertSame($keyFromFile->value, $keyFromBytes->value);
    }

    public function testMakesAnotherKeyFromOtherPdfBytes(): void
    {
        $firstKey = CacheKey::forPdfAndProfile('first content', Profile::standard());
        $secondKey = CacheKey::forPdfAndProfile('second content', Profile::standard());

        self::assertNotSame($firstKey->value, $secondKey->value);
    }

    public function testMakesAnotherKeyWhenOnlyTheColumnReadingOfTheProfileDiffers(): void
    {
        $splitter = new Profile('test', '1', [new HeadingDetector()]);
        $measured = new Profile('test', '1', [new HeadingDetector()], columnReading: ColumnReading::Measured);

        self::assertNotSame(CacheKey::forPdfAndProfile('pdf', $splitter)->value, CacheKey::forPdfAndProfile('pdf', $measured)->value);
        self::assertSame(
            CacheKey::forPdfAndProfile('pdf', $measured)->value,
            CacheKey::forPdfAndProfile('pdf', new Profile('test', '1', [new HeadingDetector()], columnReading: ColumnReading::Measured))->value,
        );
    }

    public function testTheKeyOfTheSplitterReadingStaysTheSameAsBeforeTheColumnReadingExisted(): void
    {
        $profile = new Profile('test', '1', [new HeadingDetector()]);
        $parts = json_encode([CacheKey::FORMAT_VERSION, hash('sha256', 'pdf'), 'test', '1', [HeadingDetector::class]], JSON_THROW_ON_ERROR);

        self::assertSame(hash('sha256', $parts), CacheKey::forPdfAndProfile('pdf', $profile)->value);
    }

    public function testMakesAnotherKeyWhenOnlyThePageNumberReadingOfTheProfileDiffers(): void
    {
        $pattern = new Profile('test', '1', [new HeadingDetector()]);
        $scheme = new Profile('test', '1', [new HeadingDetector()], pageNumberReading: PageNumberReading::NumberingScheme);
        $schemeAndMeasured = new Profile('test', '1', [new HeadingDetector()], columnReading: ColumnReading::Measured, pageNumberReading: PageNumberReading::NumberingScheme);
        $measured = new Profile('test', '1', [new HeadingDetector()], columnReading: ColumnReading::Measured);

        $keys = array_map(static fn(Profile $profile): string => CacheKey::forPdfAndProfile('pdf', $profile)->value, [$pattern, $scheme, $measured, $schemeAndMeasured]);

        self::assertCount(4, array_unique($keys));
    }

    public function testTheKeyOfThePatternReadingStaysTheSameAsBeforeThePageNumberReadingExisted(): void
    {
        $parts = json_encode([CacheKey::FORMAT_VERSION, hash('sha256', 'pdf'), 'test', '1', [HeadingDetector::class]], JSON_THROW_ON_ERROR);
        $measuredParts = json_encode([CacheKey::FORMAT_VERSION, hash('sha256', 'pdf'), 'test', '1', [HeadingDetector::class], 'measured'], JSON_THROW_ON_ERROR);

        self::assertSame(hash('sha256', $parts), CacheKey::forPdfAndProfile('pdf', new Profile('test', '1', [new HeadingDetector()], pageNumberReading: PageNumberReading::Pattern))->value);
        self::assertSame(hash('sha256', $measuredParts), CacheKey::forPdfAndProfile('pdf', new Profile('test', '1', [new HeadingDetector()], columnReading: ColumnReading::Measured))->value);
    }

    public function testMakesAnotherKeyFromPdfBytesWhenTheProfileVersionChanges(): void
    {
        $profile = Profile::standard();

        $firstKey = CacheKey::forPdfAndProfile('pdf content', $profile);
        $secondKey = CacheKey::forPdfAndProfile('pdf content', $profile->withIdentity($profile->name, '2'));

        self::assertNotSame($firstKey->value, $secondKey->value);
    }

    public function testMakesAKeyThatIsSafeAsAFileName(): void
    {
        $key = CacheKey::forPdfFileAndProfile($this->createFileWithContent('pdf content'), Profile::standard());

        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/D', $key->value);
    }

    public function testMakesAnotherKeyWhenTheFileContentChanges(): void
    {
        $profile = Profile::standard();

        $firstKey = CacheKey::forPdfFileAndProfile($this->createFileWithContent('first content'), $profile);
        $secondKey = CacheKey::forPdfFileAndProfile($this->createFileWithContent('second content'), $profile);

        self::assertNotSame($firstKey->value, $secondKey->value);
    }

    public function testMakesAnotherKeyWhenTheProfileVersionChanges(): void
    {
        $file = $this->createFileWithContent('pdf content');
        $profile = Profile::standard();

        $firstKey = CacheKey::forPdfFileAndProfile($file, $profile);
        $secondKey = CacheKey::forPdfFileAndProfile($file, $profile->withIdentity($profile->name, '2'));

        self::assertNotSame($firstKey->value, $secondKey->value);
    }

    public function testMakesAnotherKeyWhenTheProfileNameChanges(): void
    {
        $file = $this->createFileWithContent('pdf content');
        $profile = Profile::standard();

        $firstKey = CacheKey::forPdfFileAndProfile($file, $profile);
        $secondKey = CacheKey::forPdfFileAndProfile($file, $profile->withIdentity('other', $profile->version));

        self::assertNotSame($firstKey->value, $secondKey->value);
    }

    public function testMakesAnotherKeyWhenAStageIsRemovedAndKeepsNameAndVersion(): void
    {
        $file = $this->createFileWithContent('pdf content');
        $profile = Profile::standard();

        $firstKey = CacheKey::forPdfFileAndProfile($file, $profile);
        $secondKey = CacheKey::forPdfFileAndProfile($file, $profile->withoutStage(HeadingDetector::class));

        self::assertNotSame($firstKey->value, $secondKey->value);
    }

    public function testMakesAnotherKeyWhenTheStagesRunInAnotherOrder(): void
    {
        $file = $this->createFileWithContent('pdf content');
        $headingFirst = new Profile('custom', '1', [new HeadingDetector(), new RunningHeaderRemover()]);
        $headerFirst = new Profile('custom', '1', [new RunningHeaderRemover(), new HeadingDetector()]);

        $firstKey = CacheKey::forPdfFileAndProfile($file, $headingFirst);
        $secondKey = CacheKey::forPdfFileAndProfile($file, $headerFirst);

        self::assertNotSame($firstKey->value, $secondKey->value);
    }

    public function testRefusesAFileThatDoesNotExist(): void
    {
        $this->expectException(PdfFileNotReadableException::class);

        CacheKey::forPdfFileAndProfile(sys_get_temp_dir() . '/pdf-reader-missing-' . uniqid(), Profile::standard());
    }

    public function testRefusesAValueThatIsNotAHashAsFileName(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CacheKey('../outside');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideValuesThatAreNoHash(): array
    {
        $hash = str_repeat('a', 64);

        return [
            'newline at the end' => [$hash . "\n"],
            'path after the hash' => [$hash . '/../x'],
            'path before the hash' => ['../' . $hash],
            'uppercase' => [strtoupper($hash)],
            'too short' => [str_repeat('a', 63)],
            'too long' => [str_repeat('a', 65)],
        ];
    }

    #[DataProvider('provideValuesThatAreNoHash')]
    public function testRefusesEveryValueThatIsNoHash(string $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CacheKey($value);
    }

    public function testKeepsAValidHashUnchanged(): void
    {
        $hash = str_repeat('0123456789abcdef', 4);

        self::assertSame($hash, (new CacheKey($hash))->value);
    }

    public function testRefusesADirectoryAsPdfFile(): void
    {
        $this->expectException(PdfFileNotReadableException::class);

        CacheKey::forPdfFileAndProfile(sys_get_temp_dir(), Profile::standard());
    }

    private function createFileWithContent(string $content): string
    {
        $file = tempnam(sys_get_temp_dir(), 'pdf-reader-key-');
        self::assertNotFalse($file);
        file_put_contents($file, $content);
        $this->temporaryFiles[] = $file;

        return $file;
    }
}
