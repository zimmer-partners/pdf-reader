<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\SnapshotColumnScorer;
use PHPUnit\Framework\TestCase;

final class SnapshotColumnScorerTest extends TestCase
{
    public function testCountsTheUnclearRegionsOfEveryPageOfEveryDocument(): void
    {
        $directory = sys_get_temp_dir() . '/columns-' . bin2hex(random_bytes(4));
        mkdir($directory);
        file_put_contents($directory . '/doc-b.columns.json', $this->json([['single'], ['unclear', 'unclear']]));
        file_put_contents($directory . '/doc-a.columns.json', $this->json([['table', 'single']]));
        file_put_contents($directory . '/doc-b.txt', 'ignored');

        try {
            self::assertSame(['doc-a' => 0, 'doc-b' => 2], (new SnapshotColumnScorer())->countUnclearRegions($directory));
        } finally {
            array_map(unlink(...), glob($directory . '/*') ?: []);
            rmdir($directory);
        }
    }

    /**
     * @param list<list<string>> $kindsByPage
     */
    private function json(array $kindsByPage): string
    {
        $pages = [];

        foreach ($kindsByPage as $index => $kinds) {
            $pages[] = [
                'page' => $index + 1,
                'splitterColumns' => 1,
                'regions' => array_map(static fn(string $kind): array => ['top' => 0.0, 'bottom' => 1.0, 'kind' => $kind, 'half' => null, 'columns' => [[0.0, 1.0]]], $kinds),
            ];
        }

        return json_encode(['pages' => $pages], JSON_THROW_ON_ERROR);
    }
}
