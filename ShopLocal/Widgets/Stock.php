<?php

namespace Piwik\Plugins\ShopLocal\Widgets;

use Piwik\Plugins\ShopLocal\Inventory;
use Piwik\Plugins\ShopLocal\Sales;
use Piwik\Widget\WidgetConfig;

class Stock extends \Piwik\Widget\Widget
{
    public static function configure(WidgetConfig $config)
    {
        $config->setIsEnabled(Sales::isVisible());
        $config->setCategoryId('General_Ecommerce');
        $config->setName('ShopLocal_Stock');
    }

    public function render()
    {
        [$site,$start,$end] = Sales::period();
        return $this->renderTemplate('stock', ['history' => Inventory::report($site, $start, $end)]);
    }
}
