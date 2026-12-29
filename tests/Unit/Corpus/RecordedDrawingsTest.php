<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\CorpusStore;
use PdfReader\Corpus\RecordedDrawings;
use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\LayoutPage;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\PlacedImage;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Layout\VectorRegion;
use PHPUnit\Framework\TestCase;

final class RecordedDrawingsTest extends TestCase
{
    private const ID = 'gr-24.1391.01';

    /** A page that places one image of 941 by 189 pixels. */
    private const DRAWING_WITH_AN_IMAGE_FIXTURE = __DIR__ . '/../../fixtures/svg/gr-24.1391.01-page-9.svg';

    /** A page with a graphic. */
    private const DRAWING_WITH_A_GRAPHIC_FIXTURE = __DIR__ . '/../../fixtures/svg/anfrage-24.5111.02-page-2.svg';

    /** A page with a full grid of 28 rows and 6 columns. */
    private const DRAWING_WITH_A_GRID_FIXTURE = __DIR__ . '/../../fixtures/svg/ag-zofingen-er-page-15.svg';

    private string $root;

    private CorpusStore $store;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/pdf-reader-drawings-' . bin2hex(random_bytes(6));
        $this->store = new CorpusStore($this->root);
        $this->store->writeFile($this->store->svgPath(self::ID, 1), (string) file_get_contents(self::DRAWING_WITH_AN_IMAGE_FIXTURE));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->store->recordingDirectory(self::ID) . '/*') ?: [] as $file) {
            unlink($file);
        }

        foreach ([$this->store->recordingDirectory(self::ID), $this->root . '/poppler', $this->root] as $directory) {
            rmdir($directory);
        }
    }

    public function testAddsTheRegionsAndThePlacedImages(): void
    {
        $this->recordAGraphicAsPage2();

        $layout = $this->recordedDrawings()->addTo(new PdfLayout([new LayoutPage(1262.0, []), new LayoutPage(1262.0, [])]));

        self::assertInstanceOf(PdfLayout::class, $layout);
        self::assertSame([[0, 941, 189]], array_map(static fn(PlacedImage $image): array => [$image->pageIndex, $image->widthPixels, $image->heightPixels], $layout->placedImages));
        self::assertEquals($this->regionsOfBothPages(), $layout->vectorRegions);
    }

    public function testAddsTheDrawnGrids(): void
    {
        $this->store->writeFile($this->store->svgPath(self::ID, 2), (string) file_get_contents(self::DRAWING_WITH_A_GRID_FIXTURE));

        $layout = $this->recordedDrawings()->addTo(new PdfLayout([new LayoutPage(1262.0, []), new LayoutPage(1262.0, [])]));

        self::assertInstanceOf(PdfLayout::class, $layout);
        self::assertSame([0, 1], array_map(static fn(DrawnGrid $grid): int => $grid->pageIndex, $layout->drawnGrids));
        self::assertCount(28 * 6, $layout->drawnGrids[1]->cells);
    }

    public function testAddsTheRegionsAndThePlacedImagesToALayoutThatKnowsNoDrawnGrids(): void
    {
        $this->recordAGraphicAsPage2();
        $layoutOfAnOlderState = new class {
            /** @var list<VectorRegion> */
            public array $vectorRegions = [];

            /** @var list<PlacedImage> */
            public array $placedImages = [];

            /** @param list<VectorRegion> $vectorRegions */
            public function withVectorRegions(array $vectorRegions): self
            {
                $this->vectorRegions = $vectorRegions;

                return $this;
            }

            /** @param list<PlacedImage> $placedImages */
            public function withPlacedImages(array $placedImages): self
            {
                $this->placedImages = $placedImages;

                return $this;
            }
        };

        $layout = $this->recordedDrawings()->addTo($layoutOfAnOlderState);

        self::assertInstanceOf($layoutOfAnOlderState::class, $layout);
        self::assertEquals($this->regionsOfBothPages(), $layout->vectorRegions);
        self::assertCount(1, $layout->placedImages);
    }

    public function testAddsTheRegionsAloneToALayoutThatKnowsNoPlacedImages(): void
    {
        $this->recordAGraphicAsPage2();
        $layoutOfAnOlderState = new class {
            /** @var list<VectorRegion> */
            public array $vectorRegions = [];

            /** @param list<VectorRegion> $vectorRegions */
            public function withVectorRegions(array $vectorRegions): self
            {
                $changed = new self();
                $changed->vectorRegions = $vectorRegions;

                return $changed;
            }
        };

        $layout = $this->recordedDrawings()->addTo($layoutOfAnOlderState);

        self::assertInstanceOf($layoutOfAnOlderState::class, $layout);
        self::assertEquals($this->regionsOfBothPages(), $layout->vectorRegions);
    }

    public function testADrawingThatCannotBeReadFails(): void
    {
        $this->store->writeFile($this->store->svgPath(self::ID, 1), 'this is no drawing');

        $this->expectException(TextExtractionFailedException::class);

        $this->recordedDrawings()->addTo(new PdfLayout([new LayoutPage(1262.0, [])]));
    }

    private function recordAGraphicAsPage2(): void
    {
        $this->store->writeFile($this->store->svgPath(self::ID, 2), (string) file_get_contents(self::DRAWING_WITH_A_GRAPHIC_FIXTURE));
    }

    /**
     * @return non-empty-list<VectorRegion>
     */
    private function regionsOfBothPages(): array
    {
        $reader = new SvgDrawingReader();
        $regions = [
            ...$reader->read((string) file_get_contents(self::DRAWING_WITH_AN_IMAGE_FIXTURE), 0),
            ...$reader->read((string) file_get_contents(self::DRAWING_WITH_A_GRAPHIC_FIXTURE), 1),
        ];
        self::assertNotEmpty($regions, 'without a region the test would prove nothing');

        return $regions;
    }

    private function recordedDrawings(): RecordedDrawings
    {
        return new RecordedDrawings($this->store, self::ID);
    }
}
