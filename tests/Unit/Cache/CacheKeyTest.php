<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Cache;

use InvalidArgumentException;
use PdfReader\Cache\CacheKey;
use PdfReader\Exception\PdfFileNotReadableException;
use PdfReader\Profile\Profile;
use PdfReader\Structure\HeadingDetector;
use PdfReader\Structure\RunningHeaderRemover;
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

    private function createFileWithContent(string $content): string
    {
        $file = tempnam(sys_get_temp_dir(), 'pdf-reader-key-');
        self::assertNotFalse($file);
        file_put_contents($file, $content);
        $this->temporaryFiles[] = $file;

        return $file;
    }
}
