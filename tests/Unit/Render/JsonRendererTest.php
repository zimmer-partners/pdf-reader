<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use JsonException;
use PdfReader\Document\Document;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\TextBlock;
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

        self::assertStringContainsString("\n    \"schemaVersion\": 1", $json);
    }

    public function testRefusesTextThatIsNotValidUtf8(): void
    {
        $document = new Document(null, [TextBlock::paragraph("Kaputt \xB1 Text")]);

        $this->expectException(JsonException::class);

        (new JsonRenderer())->renderDocument($document);
    }
}
