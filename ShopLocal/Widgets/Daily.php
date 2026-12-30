<?php

namespace Piwik\Plugins\ShopLocal\Widgets;

use Piwik\Widget\WidgetConfig;
use Piwik\Plugins\ShopLocal\Sales;

class Daily extends \Piwik\Widget\Widget
{
    public static function configure(WidgetConfig $config)
    {
        $config->setCategoryId('General_Ecommerce');
        $config->setName('ShopLocal_Daily');
    }

    public function render()
    {
        [$rows,$site,$start,$end,$product] = Sales::read();
        $params = ['module' => 'ShopLocal','idSite' => $site,'period' => 'range','date' => $start . ',' . $end];
        $csv = http_build_query($params + ['action' => 'exportCsv', 'product' => $product]);
        $params['action'] = 'daily';
        return $this->renderTemplate('daily', compact('rows', 'params', 'product', 'csv'));
    }
}
