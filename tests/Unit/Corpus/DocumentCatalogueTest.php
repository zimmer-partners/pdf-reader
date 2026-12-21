<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\DocumentCatalogue;
use PHPUnit\Framework\TestCase;

final class DocumentCatalogueTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/pdfreader-catalogue-' . bin2hex(random_bytes(4)) . '.tsv';
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function testReadsKindAndLanguageOfEveryDocument(): void
    {
        file_put_contents($this->file, "# id, kind, language, description\nbt-drs\tgovernment-report\tde\tBundestag paper\n\nff-it\tlaw\tit\n");

        $catalogue = DocumentCatalogue::fromFile($this->file);

        self::assertSame('government-report', $catalogue->kindOf('bt-drs'));
        self::assertSame('de', $catalogue->languageOf('bt-drs'));
        self::assertSame('law', $catalogue->kindOf('ff-it'));
        self::assertSame('it', $catalogue->languageOf('ff-it'));
        self::assertTrue($catalogue->hasKinds());
    }

    public function testReadsTheMarkOfADocumentOutOfScope(): void
    {
        file_put_contents($this->file, "un-ar\tlaw\tar\tUN resolution, Arabic\tout\nff-it\tlaw\tit\tFoglio federale\t\nbt\tlaw\tde\n");

        $catalogue = DocumentCatalogue::fromFile($this->file);

        self::assertTrue($catalogue->isOutOfScope('un-ar'));
        self::assertFalse($catalogue->isOutOfScope('ff-it'));
        self::assertFalse($catalogue->isOutOfScope('bt'));
        self::assertFalse($catalogue->isOutOfScope('unknown'));
        self::assertSame('law', $catalogue->kindOf('un-ar'));
    }

    public function testAnUnknownScopeIsRefusedWithItsLine(): void
    {
        file_put_contents($this->file, "a\tlaw\tde\tA law\tmaybe\n");

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('line 1');

        DocumentCatalogue::fromFile($this->file);
    }

    public function testADocumentThatIsNotListedHasNoKind(): void
    {
        file_put_contents($this->file, "a\tlaw\tde\n");

        $catalogue = DocumentCatalogue::fromFile($this->file);

        self::assertNull($catalogue->kindOf('b'));
        self::assertNull($catalogue->languageOf('b'));
    }

    public function testALineWithFewerThanThreeColumnsIsRefusedWithItsNumber(): void
    {
        file_put_contents($this->file, "# comment\na\tlaw\tde\nb\tlaw\n");

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('line 3');

        DocumentCatalogue::fromFile($this->file);
    }

    public function testAFileThatCannotBeReadIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        DocumentCatalogue::fromFile($this->file . '-missing');
    }

    public function testTheEmptyCatalogueKnowsNoDocument(): void
    {
        $catalogue = DocumentCatalogue::none();

        self::assertNull($catalogue->kindOf('a'));
        self::assertFalse($catalogue->hasKinds());
    }
}
