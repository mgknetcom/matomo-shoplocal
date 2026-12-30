<?php
namespace Piwik\Plugins\ShopLocal\Widgets;
use Piwik\Plugins\ShopLocal\ShopLocal;
use Piwik\Widget\WidgetConfig;
use Piwik\Db;

class Daily extends \Piwik\Widget\Widget
{
    public static function configure(WidgetConfig $config)
    {
        $config->setCategoryId('General_Ecommerce');
        $config->setName('ShopLocal — latest 30 rows');
    }

    public function render()
    {
        $site = \Piwik\Request::fromRequest()->getIntegerParameter('idSite');
        \Piwik\Piwik::checkUserHasViewAccess($site);
        $rows = Db::fetchAll('SELECT day,product,currency,orders,net FROM '.ShopLocal::table().
            ' WHERE idsite=? ORDER BY day DESC,product,currency LIMIT 30', [$site]);
        $html = '<p>Latest snapshots across all dates. Missing rows do not imply zero sales.</p>
            <table class="dataTable"><thead><tr><th>Date</th><th>Product</th><th>Currency</th>
            <th>Orders</th><th>Net (minor units)</th></tr></thead><tbody>';
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach ($row as $value) {
                $html .= '<td>'.htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8').'</td>';
            }
            $html .= '</tr>';
        }
        return $html.'</tbody></table>';
    }
}
