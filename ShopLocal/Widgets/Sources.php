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
        $config->setName('ShopLocal — import status');
    }

    public function render()
    {
        $site = Request::fromRequest()->getIntegerParameter('idSite');
        Piwik::checkUserHasViewAccess($site);
        $row = Db::fetchRow('SELECT COUNT(*) AS snapshots, COUNT(DISTINCT day) AS days,
            MAX(day) AS latest, MAX(imported_at) AS refreshed FROM '.ShopLocal::table().
            ' WHERE idsite=?', [$site]);
        if (!$row['snapshots']) {
            return '<p>No local snapshots yet. Import daily rows with shoplocal:import.</p>';
        }
        return sprintf(
            '<h3>Local JSON import</h3><p>%d snapshots across %d distinct dates.</p>
            <p>Latest sales date: %s<br>Last write (UTC): %s</p>
            <p>Snapshot counts do not establish complete daily coverage.</p>',
            $row['snapshots'], $row['days'], htmlspecialchars($row['latest']),
            htmlspecialchars($row['refreshed'] ?? 'Unknown')
        );
    }
}
