<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Document;

use PdfReader\Document\Document;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PHPUnit\Framework\TestCase;

final class DocumentTest extends TestCase
{
    public function testSurvivesAJsonRoundTrip(): void
    {
        $document = $this->documentWithEveryKindOfSimpleBlock();

        $restored = Document::fromArray($this->sendThroughJson($document->toArray()));

        self::assertEquals($document, $restored);
    }

    public function testKeepsAMissingTitleInTheRoundTrip(): void
    {
        $document = new Document(null, [TextBlock::paragraph('Text')]);

        $restored = Document::fromArray($document->toArray());

        self::assertNull($restored?->title);
        self::assertEquals($document, $restored);
    }

    public function testWritesTheSchemaVersionIntoTheRawData(): void
    {
        $data = (new Document('Titel', []))->toArray();

        self::assertSame(1, $data['schemaVersion']);
        self::assertSame(Document::SCHEMA_VERSION, $data['schemaVersion']);
    }

    public function testRefusesRawDataOfAnotherSchemaVersion(): void
    {
        $data = (new Document('Titel', []))->toArray();
        $data['schemaVersion'] = Document::SCHEMA_VERSION + 1;

        self::assertNull(Document::fromArray($data));
    }

    public function testRefusesRawDataWithoutASchemaVersion(): void
    {
        $data = (new Document('Titel', []))->toArray();
        unset($data['schemaVersion']);

        self::assertNull(Document::fromArray($data));
    }

    public function testRefusesRawDataWithADamagedBlock(): void
    {
        $data = (new Document('Titel', []))->toArray();
        $data['blocks'] = [['kind' => 'nonsense', 'text' => 'x']];

        self::assertNull(Document::fromArray($data));
    }

    public function testRefusesRawDataWhoseBlocksAreNotAList(): void
    {
        $data = (new Document('Titel', []))->toArray();
        $data['blocks'] = ['first' => TextBlock::paragraph('Text')->toArray()];

        self::assertNull(Document::fromArray($data));
    }

    public function testRefusesRawDataWithABlockThatIsNotAnArray(): void
    {
        $data = (new Document('Titel', []))->toArray();
        $data['blocks'] = ['just text'];

        self::assertNull(Document::fromArray($data));
    }

    public function testRefusesRawDataWithATitleThatIsNotText(): void
    {
        $data = (new Document('Titel', []))->toArray();
        $data['title'] = 42;

        self::assertNull(Document::fromArray($data));
    }

    private function documentWithEveryKindOfSimpleBlock(): Document
    {
        return new Document('Motion', [
            TextBlock::heading('1 Einleitung', 1, 'section-1'),
            TextBlock::paragraph('Ein Absatz.'),
            TextBlock::table([new TableRow([new TableCell('A'), new TableCell('B')], true)]),
            TextBlock::figureHint(3, 2),
        ]);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<mixed>
     */
    private function sendThroughJson(array $data): array
    {
        return json_decode(json_encode($data, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    }
}
