<?php

namespace Piwik\Plugins\ShopLocal\Widgets;

use Piwik\Db;
use Piwik\Piwik;
use Piwik\Request;
use Piwik\Plugins\ShopLocal\ShopLocal;
use Piwik\Widget\WidgetConfig;

class Sources extends \Piwik\Widget\Widget
{
    public static function configure(WidgetConfig $config)
    {
        $config->setCategoryId('General_Ecommerce');
        $config->setName('ShopLocal_Sources');
    }

    public function render()
    {
        $site = Request::fromRequest()->getIntegerParameter('idSite');
        Piwik::checkUserHasAdminAccess($site);
        $row = Db::fetchRow('SELECT COUNT(*) AS snapshots, COUNT(DISTINCT day) AS days,
            MAX(day) AS latest, MAX(imported_at) AS refreshed FROM ' . ShopLocal::table() .
            ' WHERE idsite=?', [$site]);
        return $this->renderTemplate('sources', ['summary' => $row]);
    }
}
