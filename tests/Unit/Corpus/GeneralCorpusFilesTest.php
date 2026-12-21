<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\DocumentCatalogue;
use PdfReader\Corpus\Manifest;
use PHPUnit\Framework\TestCase;

/**
 * The files of the general corpus (`tests/Corpus/general/`) agree with each other: the manifest and the catalogue of
 * documents name the same ids, every document has a known kind and a checksum, and the four languages of the reading
 * each have a legal or government text.
 */
final class GeneralCorpusFilesTest extends TestCase
{
    private const DIRECTORY = __DIR__ . '/../../Corpus/general';

    private const KINDS = ['law', 'government-report', 'official-journal', 'minutes', 'academic', 'annual-report', 'form', 'slides', 'letter-cv', 'scan', 'other'];

    private const LEGAL_AND_GOVERNMENT_KINDS = ['law', 'government-report', 'official-journal', 'minutes'];

    private const LANGUAGES_OF_THE_READING = ['de', 'fr', 'it', 'en'];

    public function testTheManifestAndTheCatalogueNameTheSameDocuments(): void
    {
        $manifestIds = array_map(static fn($entry): string => $entry->id, $this->manifest()->entries());
        $catalogueIds = array_keys($this->catalogue());
        sort($manifestIds);
        sort($catalogueIds);

        self::assertSame($manifestIds, $catalogueIds);
    }

    public function testEveryDocumentHasAKnownKind(): void
    {
        foreach ($this->catalogue() as $id => $document) {
            self::assertContains($document['kind'], self::KINDS, $id);
        }
    }

    public function testEveryDocumentOfTheManifestHasAChecksum(): void
    {
        foreach ($this->manifest()->entries() as $entry) {
            self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $entry->sha256, $entry->id);
        }
    }

    public function testEveryLanguageOfTheReadingHasALegalOrGovernmentText(): void
    {
        $languages = [];

        foreach ($this->catalogue() as $document) {
            if (in_array($document['kind'], self::LEGAL_AND_GOVERNMENT_KINDS, true)) {
                $languages[$document['language']] = true;
            }
        }

        foreach (self::LANGUAGES_OF_THE_READING as $language) {
            self::assertArrayHasKey($language, $languages, $language);
        }
    }

    public function testTheDocumentsInScriptsOtherThanLatinAreOutOfScope(): void
    {
        $catalogue = DocumentCatalogue::fromFile(self::DIRECTORY . '/documents.tsv');

        self::assertTrue($catalogue->isOutOfScope('un-ar'));
        self::assertTrue($catalogue->isOutOfScope('un-ru'));
        self::assertFalse($catalogue->isOutOfScope('un-hrc'));
    }

    private function manifest(): Manifest
    {
        return Manifest::fromFile(self::DIRECTORY . '/manifest.tsv');
    }

    /** @return array<string, array{kind: string, language: string}> id => kind and language, from documents.tsv */
    private function catalogue(): array
    {
        $documents = [];

        foreach (file(self::DIRECTORY . '/documents.tsv', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            if (str_starts_with($line, '#')) {
                continue;
            }

            $fields = explode("\t", $line);
            self::assertGreaterThanOrEqual(3, count($fields), $line);
            self::assertArrayNotHasKey($fields[0], $documents, 'twice: ' . $fields[0]);
            $documents[$fields[0]] = ['kind' => $fields[1], 'language' => $fields[2]];
        }

        return $documents;
    }
}
