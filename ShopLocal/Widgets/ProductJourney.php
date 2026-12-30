<?php

namespace Piwik\Plugins\ShopLocal\Widgets;

use Piwik\Plugins\ShopLocal\Journey;
use Piwik\Plugins\ShopLocal\Sales;
use Piwik\Request;
use Piwik\Widget\WidgetConfig;

class ProductJourney extends \Piwik\Widget\Widget
{
    public static function configure(WidgetConfig $config)
    {
        $config->setIsEnabled(Sales::isVisible());
        $config->setCategoryId('General_Ecommerce');
        $config->setName('ShopLocal_Journey');
    }

    public function render()
    {
        [$site,$start,$end,$days] = Sales::period();
        $request = Request::fromRequest();
        $product = $request->getStringParameter('product', '');
        $strict = $request->getStringParameter('strict', '000');
        $report = $product === '' ? null : Journey::report($site, $start, $end, $product, $strict);
        $params = compact('site', 'start', 'end', 'days', 'product', 'strict', 'report');
        return $this->renderTemplate('productJourney', $params);
    }
}
