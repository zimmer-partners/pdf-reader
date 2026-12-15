<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Document;

use InvalidArgumentException;
use PdfReader\Document\CellValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CellValueTest extends TestCase
{
    public function testItWritesItsNumberAndUnit(): void
    {
        self::assertSame(['number' => 1234, 'unit' => null], (new CellValue(1234, null))->toArray());
    }

    public function testItRoundTripsIntsFloatsAndUnits(): void
    {
        foreach ([new CellValue(1234), new CellValue(12.5, '%'), new CellValue(-3, 'Mio. CHF')] as $value) {
            self::assertEquals($value, CellValue::fromArray(json_decode(json_encode($value->toArray(), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR)));
        }
    }

    /** @param array<mixed> $data */
    #[DataProvider('damagedValues')]
    public function testRefusesDamagedData(array $data): void
    {
        self::assertNull(CellValue::fromArray($data));
    }

    /** @return array<string, array{array<mixed>}> */
    public static function damagedValues(): array
    {
        return [
            'number as string' => [['number' => '12', 'unit' => null]],
            'unit as number' => [['number' => 12, 'unit' => 5]],
            'number missing' => [['unit' => null]],
            'not a number' => [['number' => NAN, 'unit' => null]],
            'infinite' => [['number' => INF, 'unit' => null]],
            'empty unit' => [['number' => 1, 'unit' => '']],
        ];
    }

    public function testTheConstructorRefusesNonFiniteNumbersAndEmptyUnits(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new CellValue(NAN);
    }

    public function testTheConstructorRefusesAnEmptyUnit(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new CellValue(1, '');
    }
}
