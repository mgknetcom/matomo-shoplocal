<?php

namespace Piwik\Plugins\ShopLocal\Widgets;

use Piwik\Db;
use Piwik\Piwik;
use Piwik\Request;
use Piwik\Plugins\ShopLocal\ShopLocal;
use Piwik\Widget\WidgetConfig;

class ClarityHistory extends \Piwik\Widget\Widget
{
    public static function configure(WidgetConfig $config)
    {
        $config->setCategoryId('General_Visitors');
        $config->setName('ShopLocal_ClarityHistory');
    }

    public function render()
    {
        $site = Request::fromRequest()->getIntegerParameter('idSite');
        Piwik::checkUserHasViewAccess($site);
        $rows = Db::fetchAll('SELECT start_utc,end_utc,status,sessions,metrics FROM ' . ShopLocal::clarity() .
            ' WHERE idsite=? ORDER BY run_day DESC LIMIT 30', [$site]);
        foreach ($rows as &$row) {
            $row['metrics'] = json_decode($row['metrics'] ?? '{}', true);
        }
        unset($row);
        return $this->renderTemplate('clarityHistory', ['history' => $rows]);
    }
}
