<?php

namespace Piwik\Plugins\ShopLocal\Widgets;

use Piwik\Plugins\ShopLocal\Customers;
use Piwik\Plugins\ShopLocal\Sales;
use Piwik\Widget\WidgetConfig;

class Cohorts extends \Piwik\Widget\Widget
{
    public static function configure(WidgetConfig $config)
    {
        $config->setIsEnabled(Sales::isVisible());
        $config->setCategoryId('General_Ecommerce');
        $config->setName('ShopLocal_Cohorts');
    }

    public function render()
    {
        [$site,$start,$end] = Sales::period();
        return $this->renderTemplate('cohorts', Customers::report($site, $start, $end));
    }
}
