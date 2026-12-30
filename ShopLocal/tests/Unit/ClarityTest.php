<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\ShopLocal\tests\Unit;

use Piwik\Plugins\ShopLocal\Clarity;

/**
 * @group ShopLocal
 * @group ClarityTest
 * @group Plugins
 */
class ClarityTest extends \PHPUnit\Framework\TestCase
{
    public function testParseReturnsTrafficTotalAndApprovedAggregates(): void
    {
        $json = json_encode([
            ['metricName' => 'Traffic', 'information' => [[
                'totalSessionCount' => '42', 'totalBotSessionCount' => '3', 'distinctUserCount' => '30',
                'url' => 'https://synthetic.invalid/private-path',
            ]]],
            ['metricName' => 'Scroll Depth', 'information' => [['averageScrollDepth' => '55.25']]],
            ['metricName' => 'Popular Pages', 'information' => [
                ['url' => 'https://synthetic.invalid/', 'visitsCount' => '9'],
            ]],
        ]);

        $this->assertSame(
            ['received', 42, [
                'Traffic' => ['totalSessionCount' => '42', 'totalBotSessionCount' => '3', 'distinctUserCount' => '30'],
                'ScrollDepth' => ['averageScrollDepth' => '55.25'],
            ]],
            Clarity::parse($json)
        );
    }

    public function testParseAcceptsIntegerSessionCounts(): void
    {
        $json = json_encode([['metricName' => 'Traffic', 'information' => [['totalSessionCount' => 0]]]]);

        $this->assertSame(0, Clarity::parse($json)[1]);
    }

    public function testParseFlagsPossiblyTruncatedExports(): void
    {
        $rows = array_fill(0, 1000, ['url' => 'https://synthetic.invalid/']);
        $json = json_encode([
            ['metricName' => 'Traffic', 'information' => [['totalSessionCount' => '5']]],
            ['metricName' => 'Popular Pages', 'information' => $rows],
        ]);

        $this->assertSame(['possibly_truncated', null], Clarity::parse($json));
    }

    /**
     * @dataProvider getRejectedExports
     */
    public function testParseRejectsAmbiguousOrMissingTraffic(string $json): void
    {
        $this->expectException(\UnexpectedValueException::class);
        Clarity::parse($json);
    }

    public static function getRejectedExports(): iterable
    {
        $traffic = ['metricName' => 'Traffic', 'information' => [['totalSessionCount' => '5']]];
        yield 'not a list' => ['"Traffic"'];
        yield 'missing traffic' => [json_encode([['metricName' => 'Scroll Depth', 'information' => []]])];
        yield 'traffic twice' => [json_encode([$traffic, $traffic])];
        yield 'segmented traffic' => [json_encode([
            ['metricName' => 'Traffic', 'information' => [['totalSessionCount' => '5'], ['totalSessionCount' => '6']]],
        ])];
        yield 'fractional sessions' => [json_encode([
            ['metricName' => 'Traffic', 'information' => [['totalSessionCount' => '5.5']]],
        ])];
        yield 'missing information' => [json_encode([['metricName' => 'Traffic']])];
    }

    public function testParseRejectsMalformedJson(): void
    {
        $this->expectException(\JsonException::class);
        Clarity::parse('{');
    }
}
