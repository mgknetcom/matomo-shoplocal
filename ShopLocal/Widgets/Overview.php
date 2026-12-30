<?php

namespace Piwik\Plugins\ShopLocal\Widgets;

use Piwik\Db;
use Piwik\Site;
use Piwik\Plugins\ShopLocal\Monitor;
use Piwik\Plugins\ShopLocal\Sales;
use Piwik\Plugins\ShopLocal\Customers;
use Piwik\Plugins\ShopLocal\ShopLocal;
use Piwik\Widget\WidgetConfig;

class Overview extends \Piwik\Widget\Widget
{
    public static function configure(WidgetConfig $config)
    {
        $config->setIsEnabled(Sales::isVisible());
        $config->setCategoryId('General_Ecommerce');
        $config->setName('ShopLocal_Overview');
    }

    public function render()
    {
        [$site,,$end] = Sales::period();
        $zone = new \DateTimeZone(Site::getTimezoneFor($site));
        $end = min($end, (new \DateTimeImmutable('yesterday', $zone))->format('Y-m-d'));
        $summary = Monitor::summary($site, $end);
        $summary['buyers'] = Db::fetchAll(
            'SELECT currency, COUNT(*) AS linked, SUM(orders>1) AS returning_count
            FROM (SELECT s.currency,c.customer_key,COUNT(DISTINCT s.order_id) AS orders FROM ' . ShopLocal::lines() .
            ' s JOIN ' . Customers::table() . ' c ON c.idsite=s.idsite AND c.order_id=s.order_id
            WHERE s.idsite=? AND s.day BETWEEN ? AND ? GROUP BY s.currency,c.customer_key) linked GROUP BY currency',
            [$site,$summary['week'],$end]
        );
        $summary['links'] = [];
        foreach (
            ['daily' => 'Daily','margin' => 'Margin','stock' => 'Stock','outlook' => 'Outlook',
            'cohorts' => 'Cohorts','acquisition' => 'Acquisition','productJourney' => 'Journey'] as $action => $label
        ) {
            $summary['links'][$label] = http_build_query([
                'module' => 'ShopLocal','action' => $action,'idSite' => $site,
                'period' => 'range','date' => $summary['week'] . ',' . $end,
            ]);
        }
        $summary['active'] = Db::fetchAll('SELECT signal_key,opened,checked,details FROM ' .
            Monitor::table() . ' WHERE idsite=? ORDER BY signal_key', [$site]);
        return $this->renderTemplate('overview', $summary);
    }
}
