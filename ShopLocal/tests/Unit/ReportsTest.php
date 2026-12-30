<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\ShopLocal\tests\Unit;

use Piwik\Plugins\ShopLocal\Reports;

/**
 * @group ShopLocal
 * @group ReportsTest
 * @group Plugins
 */
class ReportsTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @dataProvider getValidCounts
     */
    public function testCountValueAcceptsUnsignedCounts($value, int $expected): void
    {
        $this->assertSame($expected, Reports::countValue($value));
    }

    public static function getValidCounts(): iterable
    {
        yield 'integer' => [42, 42];
        yield 'zero' => [0, 0];
        yield 'numeric string' => ['1234', 1234];
        yield 'whole float from JSON' => [7.0, 7];
        yield 'eighteen digits' => ['999999999999999999', 999999999999999999];
    }

    /**
     * @dataProvider getInvalidCounts
     */
    public function testCountValueRejectsAnythingElse($value): void
    {
        $this->expectException(\UnexpectedValueException::class);
        Reports::countValue($value);
    }

    public static function getInvalidCounts(): iterable
    {
        yield 'null' => [null];
        yield 'negative' => [-1];
        yield 'negative string' => ['-1'];
        yield 'fraction' => [1.5];
        yield 'decimal string' => ['1.0'];
        yield 'infinite' => [INF];
        yield 'nineteen digits' => ['1000000000000000000'];
        yield 'trailing newline' => ["12\n"];
        yield 'boolean' => [true];
        yield 'array' => [[1]];
    }

    public function testParseReadsAnUnsegmentedGa4Total(): void
    {
        $this->assertSame(['sessions' => 120, 'views' => 345], Reports::parse('ga4', self::ga4()));
    }

    /**
     * @dataProvider getRejectedGa4Responses
     */
    public function testParseRejectsSampledOrSegmentedGa4Data(array $data): void
    {
        $this->expectException(\UnexpectedValueException::class);
        Reports::parse('ga4', $data);
    }

    public static function getRejectedGa4Responses(): iterable
    {
        $sampled = self::ga4();
        $sampled['metadata']['samplingMetadatas'] = [['samplesReadCount' => '10']];
        yield 'sampled' => [$sampled];

        $thresholded = self::ga4();
        $thresholded['metadata']['subjectToThresholding'] = true;
        yield 'thresholded' => [$thresholded];

        $segmented = self::ga4();
        $segmented['rows'][0]['dimensionValues'] = [['value' => 'mobile']];
        yield 'segmented' => [$segmented];

        $reordered = self::ga4();
        $reordered['metricHeaders'] = array_reverse($reordered['metricHeaders']);
        yield 'unexpected metric order' => [$reordered];

        $twoRows = self::ga4();
        $twoRows['rows'][] = $twoRows['rows'][0];
        yield 'two rows' => [$twoRows];

        yield 'no rows' => [['rows' => []]];
        yield 'provider error' => [['error' => ['code' => 403], 'rows' => [[]]]];
    }

    public function testParseDerivesSearchConsoleRatios(): void
    {
        $data = ['rows' => [['clicks' => 3, 'impressions' => 400, 'ctr' => 0.0075, 'position' => 7.12345]]];

        $this->assertSame(
            ['clicks' => 3, 'impressions' => 400, 'ctr_percent' => 0.75, 'position' => 7.123],
            Reports::parse('gsc', $data)
        );
    }

    public function testParseLeavesSearchConsoleRatiosEmptyWithoutImpressions(): void
    {
        $data = ['rows' => [['clicks' => 0, 'impressions' => 0, 'position' => 0]]];

        $this->assertSame(
            ['clicks' => 0, 'impressions' => 0, 'ctr_percent' => null, 'position' => null],
            Reports::parse('gsc', $data)
        );
    }

    /**
     * @dataProvider getRejectedSearchConsoleRows
     */
    public function testParseRejectsUnexpectedSearchConsoleRows(string $source, array $row): void
    {
        $this->expectException(\UnexpectedValueException::class);
        Reports::parse($source, ['rows' => [$row]]);
    }

    public static function getRejectedSearchConsoleRows(): iterable
    {
        $row = ['clicks' => 1, 'impressions' => 2, 'position' => 1.5];
        yield 'grouped by query' => ['gsc', $row + ['keys' => ['synthetic query']]];
        yield 'negative position' => ['gsc', ['position' => -1] + $row];
        yield 'missing position' => ['gsc', ['clicks' => 1, 'impressions' => 2]];
        yield 'fractional clicks' => ['gsc', ['clicks' => 1.5] + $row];
        yield 'unknown source' => ['unknown', $row];
    }

    private static function ga4(): array
    {
        return [
            'metricHeaders' => [['name' => 'sessions'], ['name' => 'screenPageViews']],
            'rows' => [['metricValues' => [['value' => '120'], ['value' => '345']]]],
            'rowCount' => 1,
            'metadata' => [],
        ];
    }
}
