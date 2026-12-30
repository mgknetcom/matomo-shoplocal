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
        Db::query('CREATE TABLE IF NOT EXISTS '.self::table().' (
            idsite INT UNSIGNED NOT NULL, day DATE NOT NULL,
            product VARBINARY(64) NOT NULL, currency CHAR(3) NOT NULL,
            orders INT UNSIGNED, net BIGINT, imported_at TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY(idsite,day,product,currency)
        ) ENGINE=InnoDB');
    }
}
