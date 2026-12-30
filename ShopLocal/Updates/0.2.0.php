<?php

namespace Piwik\Plugins\ShopLocal;

class Updates_0_2_0 extends \Piwik\Updates
{
    public function doUpdate(\Piwik\Updater $updater)
    {
        \Piwik\Db::query('ALTER TABLE ' . ShopLocal::table() . '
            ADD COLUMN IF NOT EXISTS imported_at TIMESTAMP NULL DEFAULT NULL');
    }
}
