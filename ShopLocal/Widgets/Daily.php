<?php

namespace Piwik\Plugins\ShopLocal\Widgets;

use Piwik\Piwik;
use Piwik\Request;
use Piwik\Widget\WidgetConfig;
use Piwik\Plugins\ShopLocal\Sales;

class Daily extends \Piwik\Widget\Widget
{
    public static function configure(WidgetConfig $config)
    {
        $site = Request::fromRequest()->getIntegerParameter('idSite', 0);
        $config->setIsEnabled($site > 0 && Piwik::isUserHasAdminAccess($site));
        $config->setCategoryId('ShopLocal_Reports');
        $config->setSubcategoryId('ShopLocal_Daily');
        $config->setIsWide();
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
