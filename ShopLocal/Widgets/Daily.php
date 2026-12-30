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
        $config->setName('ShopLocal — последни 30 реда');
    }

    public function render()
    {
        $site = \Piwik\Request::fromRequest()->getIntegerParameter('idSite');
        \Piwik\Piwik::checkUserHasViewAccess($site);
        $rows = Db::fetchAll('SELECT day,product,currency,orders,net FROM '.ShopLocal::table().
            ' WHERE idsite=? ORDER BY day DESC,product,currency LIMIT 30', [$site]);
        $html = '<p>Последни налични редове независимо от избрания период. Липсващ ред не означава нула.</p>
            <table class="dataTable"><thead><tr><th>Дата</th><th>Продукт</th><th>Валута</th>
            <th>Поръчки</th><th>Нетно в центове</th></tr></thead><tbody>';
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
