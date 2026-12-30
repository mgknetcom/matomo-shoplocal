<?php

namespace Piwik\Plugins\ShopLocal\Widgets;

use Piwik\Db;
use Piwik\Plugins\ShopLocal\Observations;
use Piwik\Plugins\ShopLocal\Collection;
use Piwik\Plugins\ShopLocal\Catalog;
use Piwik\Piwik;
use Piwik\Request;
use Piwik\Site;
use Piwik\Plugins\ShopLocal\ShopLocal;
use Piwik\Widget\WidgetConfig;

class Sources extends \Piwik\Widget\Widget
{
    public static function configure(WidgetConfig $config)
    {
        $site = Request::fromRequest()->getIntegerParameter('idSite', 0);
        $config->setIsEnabled($site > 0 && Piwik::isUserHasAdminAccess($site));
        $config->setCategoryId('ShopLocal_Reports');
        $config->setSubcategoryId('ShopLocal_Sources');
        $config->setIsWide();
        $config->setName('ShopLocal_Sources');
    }

    public function render()
    {
        $site = Request::fromRequest()->getIntegerParameter('idSite');
        Piwik::checkUserHasAdminAccess($site);
        $row = Db::fetchRow('SELECT COUNT(*) AS snapshots, COUNT(DISTINCT day) AS days,
            MAX(day) AS latest, MAX(imported_at) AS refreshed FROM ' . ShopLocal::table() .
            ' WHERE idsite=?', [$site]);
        $runs = Db::fetchAll('SELECT source,status,attempted_utc,success_utc FROM ' . Collection::table() .
            ' WHERE idsite=?', [$site]);
        $latest = array_column($runs, null, 'source');
        $gaps = Collection::gaps($site, new \DateTimeImmutable('now', new \DateTimeZone(Site::getTimezoneFor($site))));
        $sources = [];
        foreach (Collection::SOURCES as $name) {
            $sources[$name] = $latest[$name] ?? [];
            $success = $latest[$name]['success_utc'] ?? null;
            $sources[$name]['stale'] = $success && strtotime($success . ' UTC') < time() - 172800;
            $sources[$name]['missing'] = implode(', ', $gaps[$name] ?? []);
        }
        $catalog = Db::fetchRow('SELECT MAX(captured_utc) AS captured,COUNT(*) AS variants FROM ' . Catalog::table() .
            ' WHERE idsite=? AND day=(SELECT MAX(day) FROM ' . Catalog::table() . ' WHERE idsite=?)', [$site,$site]);
        $batches = Db::fetchAll('SELECT source,day,records FROM ' . Observations::batches() .
            ' WHERE idsite=? ORDER BY day DESC,source LIMIT 28', [$site]);
        return $this->renderTemplate('sources', compact('sources', 'catalog', 'batches') + ['summary' => $row]);
    }
}
