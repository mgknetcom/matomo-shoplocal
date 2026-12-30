<?php

namespace Piwik\Plugins\ShopLocal\Widgets;

use Piwik\Db;
use Piwik\Plugins\ShopLocal\Catalog;
use Piwik\Plugins\ShopLocal\Sales;
use Piwik\Widget\WidgetConfig;

class CatalogHistory extends \Piwik\Widget\Widget
{
    public static function configure(WidgetConfig $config)
    {
        $config->setIsEnabled(Sales::isVisible());
        $config->setCategoryId('General_Ecommerce');
        $config->setName('ShopLocal_Catalog');
    }

    public function render()
    {
        [$site,$start,$end] = Sales::period();
        $items = Db::fetchAll('SELECT captured_utc,product,variant,sku,title,variant_title,
            currency,price,compare_price,stock FROM ' . Catalog::table() .
            ' WHERE idsite=? AND day BETWEEN ? AND ? ORDER BY day DESC,variant LIMIT 500', [$site,$start,$end]);
        return $this->renderTemplate('catalogHistory', compact('items'));
    }
}
