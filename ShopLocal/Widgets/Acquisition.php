<?php

namespace Piwik\Plugins\ShopLocal\Widgets;

use Piwik\Db;
use Piwik\Piwik;
use Piwik\Request;
use Piwik\Plugins\ShopLocal\Reports;
use Piwik\Plugins\ShopLocal\Sales;
use Piwik\Widget\WidgetConfig;

class Acquisition extends \Piwik\Widget\Widget
{
    public static function configure(WidgetConfig $config)
    {
        $config->setIsEnabled(Sales::isVisible());
        $config->setCategoryId('General_Visitors');
        $config->setName('ShopLocal_Acquisition');
    }

    public function render()
    {
        $site = Request::fromRequest()->getIntegerParameter('idSite');
        Piwik::checkUserHasAdminAccess($site);
        $reports = Db::fetchAll('SELECT source,day,metrics,status FROM ' . Reports::table() .
            ' WHERE idsite=? ORDER BY day DESC,source LIMIT 60', [$site]);
        foreach ($reports as &$row) {
            $row['values'] = $row['status'] === 'received' ? json_decode($row['metrics'], true) : [];
        }
        unset($row);
        return $this->renderTemplate('acquisition', compact('reports'));
    }
}
