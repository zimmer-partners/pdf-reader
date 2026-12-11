<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\SnapshotTextCellScorer;
use PdfReader\Corpus\TextCellReference;
use PHPUnit\Framework\TestCase;

final class SnapshotTextCellScorerTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/textcells-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
    }

    public function testScoresTheReferencePagesAgainstTheTableFiles(): void
    {
        file_put_contents($this->directory . '/doc.tables.json', json_encode([['rows' => [
            ['header' => true, 'cells' => ['Geltendes Recht', 'Version Ratschlag']],
            ['header' => false, 'cells' => ['', '1 Der Kanton kann']],
        ]]]));
        $references = [
            new TextCellReference('doc', 1, 2, 2, [['Geltendes Recht', 'Version Ratschlag'], ['', '1 Der Kanton']], '2x2', ''),
            new TextCellReference('doc', 2, 3, 2, [['Geltendes Recht', 'Version Ratschlag'], ['', '1 Der Kanton'], ['2 Es', '2 Es']], '3x2', ''),
            new TextCellReference('doc', 3, null, null, [['Viele hier']], 'no table', ''),
        ];

        $scores = (new SnapshotTextCellScorer())->scores($this->directory, $references);

        self::assertSame([true, false, true], array_map(static fn($score): bool => $score->isRight, $scores));
    }

    public function testADocumentWithoutAnyTableIsScoredAsNoTable(): void
    {
        file_put_contents($this->directory . '/doc.tables.json', '[]');
        file_put_contents($this->directory . '/other.tables.json', '[]');

        $scores = (new SnapshotTextCellScorer())->scores($this->directory, [new TextCellReference('doc', 1, 1, 1, [['x']], '1x1', '')]);

        self::assertSame('no table', $scores[0]->measured);
    }

    public function testASnapshotWithoutTableFilesNamesTheWayToMakeThem(): void
    {
        file_put_contents($this->directory . '/doc.txt', 'x');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('has no table files');

        (new SnapshotTextCellScorer())->scores($this->directory, []);
    }

    public function testAMissingTableFileOfAReferencedDocumentIsNamed(): void
    {
        file_put_contents($this->directory . '/other.tables.json', '[]');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('doc.tables.json is missing in the snapshot');

        (new SnapshotTextCellScorer())->scores($this->directory, [new TextCellReference('doc', 1, null, null, [['x']], 'no table', '')]);
    }
}
