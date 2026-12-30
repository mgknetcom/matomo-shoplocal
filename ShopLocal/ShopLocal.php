<?php

namespace Piwik\Plugins\ShopLocal;

use Piwik\Common;
use Piwik\Db;

class ShopLocal extends \Piwik\Plugin
{
    public static function table()
    {
        return Common::prefixTable('shoplocal_daily');
    }

    public function install()
    {
        Db::query('CREATE TABLE IF NOT EXISTS ' . self::table() . ' (
            idsite INT UNSIGNED NOT NULL, day DATE NOT NULL,
            product VARBINARY(64) NOT NULL, currency CHAR(3) NOT NULL,
            orders INT UNSIGNED, net BIGINT, imported_at TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY(idsite,day,product,currency)
        ) ENGINE=InnoDB');
        self::installHistory();
        self::installShopify();
        Reports::install();
        Costs::install();
        Inventory::install();
        Journey::install();
        Customers::install();
        Monitor::install();
        Collection::install();
        Observations::install();
    }

    public static function coverage()
    {
        return Common::prefixTable('shoplocal_coverage');
    }

    public static function clarity()
    {
        return Common::prefixTable('shoplocal_clarity');
    }

    public static function installHistory()
    {
        Db::query('CREATE TABLE IF NOT EXISTS ' . self::coverage() . ' (
            idsite INT UNSIGNED NOT NULL, day DATE NOT NULL, status VARCHAR(16) NOT NULL,
            updated_utc DATETIME NOT NULL, PRIMARY KEY(idsite,day)
        ) ENGINE=InnoDB');
        Db::query('CREATE TABLE IF NOT EXISTS ' . self::clarity() . ' (
            idsite INT UNSIGNED NOT NULL, run_day DATE NOT NULL,
            start_utc DATETIME NOT NULL, end_utc DATETIME NOT NULL,
            status VARCHAR(24) NOT NULL, sessions BIGINT UNSIGNED NULL,
            PRIMARY KEY(idsite,run_day)
        ) ENGINE=InnoDB');
    }

    public static function lines()
    {
        return Common::prefixTable('shoplocal_lines');
    }

    public static function installShopify()
    {
        Db::query('CREATE TABLE IF NOT EXISTS ' . self::lines() . ' (
            idsite INT UNSIGNED NOT NULL, day DATE NOT NULL, order_id VARBINARY(64) NOT NULL,
            line_id VARBINARY(64) NOT NULL, product VARBINARY(64) NOT NULL, variant VARBINARY(64) NOT NULL,
            currency CHAR(3) NOT NULL, gross BIGINT NOT NULL, discount BIGINT NOT NULL, refund BIGINT NOT NULL,
            PRIMARY KEY(idsite,order_id,line_id), KEY site_day(idsite,day)
        ) ENGINE=InnoDB');
    }
}
