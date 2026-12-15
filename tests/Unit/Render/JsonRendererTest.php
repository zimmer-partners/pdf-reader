<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use JsonException;
use PdfReader\Document\CellAlignment;
use PdfReader\Document\Document;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Structure\TableSemantics;
use PdfReader\Render\JsonRenderer;
use PdfReader\Render\Renderer;
use PHPUnit\Framework\TestCase;

final class JsonRendererTest extends TestCase
{
    public function testIsAnOutputPlugin(): void
    {
        self::assertInstanceOf(Renderer::class, new JsonRenderer());
    }

    public function testWritesTheRawDataOfTheDocument(): void
    {
        $document = new Document('Motion', [
            TextBlock::heading('1 Einleitung', 1, 'section-1'),
            TextBlock::paragraph('Ein Absatz mit Fussnote' . FootnoteMarker::encode(1) . '.'),
            TextBlock::figureHint(2, 1),
        ]);

        $json = (new JsonRenderer())->renderDocument($document);

        self::assertSame($document->toArray(), json_decode($json, true, 512, JSON_THROW_ON_ERROR));
    }

    public function testWritesTheTableSemantics(): void
    {
        $right = CellAlignment::Right;
        $table = TextBlock::table([
            new TableRow([new TableCell(''), new TableCell('Rechnung'), new TableCell('')], header: true),
            new TableRow([new TableCell(''), new TableCell('2024', $right), new TableCell('2025', $right)], header: true),
            new TableRow([new TableCell('Ertrag'), new TableCell("1'200", $right), new TableCell('1\'300', $right)]),
            new TableRow([new TableCell('Total'), new TableCell('–', $right), new TableCell('5', $right)]),
        ]);
        $json = (new JsonRenderer())->renderDocument(new Document(null, [(new TableSemantics())->block($table)]));

        self::assertStringContainsString('"rowHeaderColumn":0', $json);
        self::assertStringContainsString('"columnKinds"', $json);
        self::assertStringContainsString('"colspan":2', $json);
        self::assertStringContainsString('"value"', $json);
    }

    public function testWritesUnicodeAndSlashesUnescaped(): void
    {
        $document = new Document(null, [TextBlock::paragraph('Grosser Rat – Bericht, siehe https://example.org/a/b')]);

        $json = (new JsonRenderer())->renderDocument($document);

        self::assertStringContainsString('Grosser Rat – Bericht', $json);
        self::assertStringContainsString('https://example.org/a/b', $json);
    }

    public function testWritesOneLineByDefault(): void
    {
        $json = (new JsonRenderer())->renderDocument(new Document('Titel', [TextBlock::paragraph('Text')]));

        self::assertStringNotContainsString("\n", $json);
    }

    public function testIndentsTheOutputWhenAsked(): void
    {
        $json = (new JsonRenderer(shouldIndent: true))->renderDocument(new Document('Titel', []));

        self::assertStringContainsString("\n    \"schemaVersion\": 2", $json);
    }

    public function testRefusesTextThatIsNotValidUtf8(): void
    {
        $document = new Document(null, [TextBlock::paragraph("Kaputt \xB1 Text")]);

        $this->expectException(JsonException::class);

        (new JsonRenderer())->renderDocument($document);
    }
}
