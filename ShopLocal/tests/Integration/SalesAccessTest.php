<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\ShopLocal\tests\Integration;

use Piwik\NoAccessException;
use Piwik\Plugins\ShopLocal\Sales;
use Piwik\Tests\Framework\Fixture;
use Piwik\Tests\Framework\Mock\FakeAccess;
use Piwik\Tests\Framework\TestCase\IntegrationTestCase;

/**
 * Sales are site-admin data: view access to a site, or admin access to another site, is not enough.
 *
 * @group ShopLocal
 * @group SalesAccessTest
 * @group Plugins
 */
class SalesAccessTest extends IntegrationTestCase
{
    private $site;
    private $otherSite;
    private $get;

    public function setUp(): void
    {
        parent::setUp();

        FakeAccess::clearAccess(true);
        $this->site = (int)Fixture::createWebsite('2026-01-01 00:00:00');
        $this->otherSite = (int)Fixture::createWebsite('2026-01-01 00:00:00');
        $this->get = $_GET;
        $_GET = ['idSite' => (string)$this->site, 'period' => 'day', 'date' => '2026-01-02'];
    }

    public function tearDown(): void
    {
        $_GET = $this->get;
        FakeAccess::clearAccess();

        parent::tearDown();
    }

    public function testSiteAdminSeesSalesForTheRequestedDay(): void
    {
        FakeAccess::clearAccess(false, [$this->site], [$this->site], 'synthetic-admin');

        $this->assertTrue(Sales::isVisible());
        $this->assertSame([$this->site, '2026-01-02', '2026-01-02', 1], Sales::period());
    }

    public function testSuperUserSeesSales(): void
    {
        FakeAccess::clearAccess(true);

        $this->assertTrue(Sales::isVisible());
        $this->assertSame($this->site, Sales::period()[0]);
    }

    /**
     * @dataProvider getDeniedAccess
     */
    public function testSalesAreDeniedWithoutAdminAccessToTheSite(string $who): void
    {
        if ($who === 'view') {
            FakeAccess::clearAccess(false, [], [$this->site], 'synthetic-viewer');
        } elseif ($who === 'admin of another site') {
            FakeAccess::clearAccess(false, [$this->otherSite], [$this->otherSite], 'synthetic-other-admin');
        } else {
            FakeAccess::clearAccess(false, [], [], 'anonymous');
        }

        $this->assertFalse(Sales::isVisible());
        $this->expectException(NoAccessException::class);
        Sales::period();
    }

    public static function getDeniedAccess(): iterable
    {
        yield 'view access' => ['view'];
        yield 'admin of another site' => ['admin of another site'];
        yield 'anonymous' => ['anonymous'];
    }

    public function testSalesAreHiddenWhenNoSiteIsRequested(): void
    {
        FakeAccess::clearAccess(true);
        $_GET = [];

        $this->assertFalse(Sales::isVisible());
    }

    public function testPeriodRejectsRangesLongerThanAYear(): void
    {
        FakeAccess::clearAccess(true);
        $_GET = ['idSite' => (string)$this->site, 'period' => 'range', 'date' => '2025-01-01,2026-01-02'];

        $this->expectException(\InvalidArgumentException::class);
        Sales::period();
    }

    public function provideContainerConfig(): array
    {
        return ['Piwik\Access' => new FakeAccess()];
    }
}
