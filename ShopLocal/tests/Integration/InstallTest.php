<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\ShopLocal\tests\Integration;

use Piwik\Db;
use Piwik\DbHelper;
use Piwik\Plugins\ShopLocal\Catalog;
use Piwik\Plugins\ShopLocal\Collection;
use Piwik\Plugins\ShopLocal\Costs;
use Piwik\Plugins\ShopLocal\Customers;
use Piwik\Plugins\ShopLocal\Inventory;
use Piwik\Plugins\ShopLocal\Journey;
use Piwik\Plugins\ShopLocal\Monitor;
use Piwik\Plugins\ShopLocal\Observations;
use Piwik\Plugins\ShopLocal\Reports;
use Piwik\Plugins\ShopLocal\ShopLocal;
use Piwik\Tests\Framework\TestCase\IntegrationTestCase;

/**
 * @group ShopLocal
 * @group InstallTest
 * @group Plugins
 */
class InstallTest extends IntegrationTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        foreach (self::tables() as $table) {
            Db::query('DROP TABLE IF EXISTS ' . $table);
        }
    }

    public function tearDown(): void
    {
        // Leave the schema in place for the database restore that runs between tests.
        (new ShopLocal())->install();

        parent::tearDown();
    }

    public function testInstallCreatesEveryTableOnACleanDatabase(): void
    {
        (new ShopLocal())->install();

        foreach (self::tables() as $table) {
            $this->assertTrue(DbHelper::tableExists($table), "$table was not created");
        }
        $this->assertContains('metrics', $this->columns(ShopLocal::clarity()));
        $this->assertContains('quantity', $this->columns(ShopLocal::lines()));
        $this->assertContains('current_quantity', $this->columns(ShopLocal::lines()));
        $this->assertContains('imported_at', $this->columns(ShopLocal::table()));
    }

    public function testInstallIsRepeatableAndKeepsImportedRows(): void
    {
        (new ShopLocal())->install();
        Db::query(
            'INSERT INTO ' . ShopLocal::table() . ' (idsite,day,product,currency,orders,net) VALUES (?,?,?,?,?,?)',
            [1, '2026-01-02', 'synthetic-product', 'EUR', 2, 4200]
        );

        (new ShopLocal())->install();

        $row = Db::fetchRow('SELECT orders,net FROM ' . ShopLocal::table() . ' WHERE idsite=1');
        // Cast because PDO and MySQLi return integers differently.
        $this->assertSame([2, 4200], [(int)$row['orders'], (int)$row['net']]);
    }

    private function columns(string $table): array
    {
        return array_column(Db::fetchAll('SHOW COLUMNS FROM ' . $table), 'Field');
    }

    private static function tables(): array
    {
        return [
            ShopLocal::table(), ShopLocal::coverage(), ShopLocal::clarity(), ShopLocal::lines(),
            Reports::table(), Costs::table(), Inventory::table(), Journey::table(), Customers::table(),
            Monitor::table(), Collection::table(), Observations::table(), Observations::batches(), Catalog::table(),
        ];
    }
}
