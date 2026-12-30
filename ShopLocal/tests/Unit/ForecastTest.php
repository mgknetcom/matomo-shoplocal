<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\ShopLocal\tests\Unit;

use Piwik\Plugins\ShopLocal\Forecast;

/**
 * @group ShopLocal
 * @group ForecastTest
 * @group Plugins
 */
class ForecastTest extends \PHPUnit\Framework\TestCase
{
    public function testEstimateWithholdsValuesWhenHistoryIsIncomplete(): void
    {
        $segments = Forecast::estimate($this->histories(), false);

        $this->assertCount(1, $segments);
        $this->assertSame('EUR', $segments[0]['currency']);
        $this->assertSame('SingleRecent', $segments[0]['label']);
        $this->assertSame([30, 20, 10], [$segments[0]['buyers'], $segments[0]['train'], $segments[0]['test']]);
        $this->assertNull($segments[0]['value']);
        $this->assertNull($segments[0]['risk']);
    }

    public function testEstimateBacktestsCompleteHistory(): void
    {
        $segments = Forecast::estimate($this->histories(), true);

        // Train buyers spend 100 in the following 90 days, test buyers 70: mean error 30, pooled value 90.
        $this->assertSame(30.0, $segments[0]['error']);
        $this->assertSame(0.0, $segments[0]['gap']);
        $this->assertSame(90.0, $segments[0]['value']);
        $this->assertSame('0%', $segments[0]['risk']);
    }

    public function testEstimateNeedsEnoughBuyersInEachWindow(): void
    {
        $histories = array_slice($this->histories(), 0, 25, true);

        $this->assertNull(Forecast::estimate($histories, true)[0]['value']);
    }

    public function testEstimateSkipsBuyersWithoutCurrentOrders(): void
    {
        $this->assertSame([], Forecast::estimate(['EUR:old' => [$this->order(300, 10)]], true));
    }

    /**
     * Ages are days before the report end date. The windows start 180, 90 and 0 days back.
     */
    private function histories(): array
    {
        $histories = [];
        for ($i = 0; $i < 20; $i++) {
            $histories["EUR:train$i"] = [$this->order(185, 10), $this->order(150, 100), $this->order(5, 10)];
        }
        for ($i = 0; $i < 10; $i++) {
            $histories["EUR:test$i"] = [$this->order(95, 10), $this->order(60, 50), $this->order(2, 20)];
        }
        return $histories;
    }

    private function order(int $age, int $amount): array
    {
        return ['currency' => 'EUR', 'age' => $age, 'amount' => $amount];
    }
}
