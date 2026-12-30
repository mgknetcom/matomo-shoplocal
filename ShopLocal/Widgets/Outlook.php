<?php

namespace Piwik\Plugins\ShopLocal\Widgets;

use Piwik\Site;
use Piwik\Plugins\ShopLocal\Forecast;
use Piwik\Plugins\ShopLocal\Sales;
use Piwik\Widget\WidgetConfig;

class Outlook extends \Piwik\Widget\Widget
{
    public static function configure(WidgetConfig $config)
    {
        $config->setIsEnabled(Sales::isVisible());
        $config->setCategoryId('General_Ecommerce');
        $config->setName('ShopLocal_Outlook');
    }

    public function render()
    {
        [$site,,$end] = Sales::period();
        $zone = new \DateTimeZone(Site::getTimezoneFor($site));
        $end = min($end, (new \DateTimeImmutable('yesterday', $zone))->format('Y-m-d'));
        return $this->renderTemplate('outlook', Forecast::report($site, $end) + ['end' => $end]);
    }
}
