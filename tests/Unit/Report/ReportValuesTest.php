<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Report;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Report\FallbackCause;
use PdfReader\Report\ReadingPath;
use PdfReader\Report\UncheckedCause;
use PHPUnit\Framework\TestCase;

/**
 * The string values of the report are public: a project stores them and compares them. They change only in a major
 * version, and the README names every reason of the list of removed text with its kind.
 */
final class ReportValuesTest extends TestCase
{
    private const README = __DIR__ . '/../../../README.md';

    /** A row of the table of reasons in the README: | `reason` | rightly or loss | text | */
    private const REASON_ROW_PATTERN = '/^\| `([a-z-]+)` \| (rightly|loss) \|/m';

    public function testThePathsKeepTheirValues(): void
    {
        self::assertSame(['layout', 'plain-text'], array_column(ReadingPath::cases(), 'value'));
    }

    public function testTheFallbackCausesKeepTheirValues(): void
    {
        self::assertSame(['layout-not-read', 'structuring-failed', 'too-little-text-in-the-layout'], array_column(FallbackCause::cases(), 'value'));
    }

    public function testTheUncheckedCausesKeepTheirValues(): void
    {
        self::assertSame(
            ['intl-missing', 'plain-text-not-read', 'no-time-left', 'not-enough-memory', 'check-failed'],
            array_column(UncheckedCause::cases(), 'value'),
        );
    }

    public function testTheReadmeNamesEveryReasonWithItsKind(): void
    {
        $readme = file_get_contents(self::README);
        self::assertNotFalse($readme);
        preg_match_all(self::REASON_ROW_PATTERN, $readme, $rows, PREG_SET_ORDER);
        $kindByReason = [];

        foreach ($rows as [, $reason, $kind]) {
            $kindByReason[$reason] = $kind;
        }

        $expected = [];

        foreach (RemovalReason::cases() as $reason) {
            $expected[$reason->value] = $reason->isLoss() ? 'loss' : 'rightly';
        }

        ksort($kindByReason);
        ksort($expected);
        self::assertSame($expected, $kindByReason);
    }
}
