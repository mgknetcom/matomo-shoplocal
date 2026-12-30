<?php

namespace Piwik\Plugins\ShopLocal\Widgets;

use Piwik\Plugins\ShopLocal\Costs;
use Piwik\Plugins\ShopLocal\Sales;
use Piwik\Widget\WidgetConfig;

class Margin extends \Piwik\Widget\Widget
{
    public static function configure(WidgetConfig $config)
    {
        $config->setIsEnabled(Sales::isVisible());
        $config->setCategoryId('General_Ecommerce');
        $config->setName('ShopLocal_Margin');
    }

    public function render()
    {
        [$site,$start,$end] = Sales::period();
        $margins = Costs::report($site, $start, $end);
        foreach ($margins as &$row) {
            $row['rate'] = $row['contribution'] !== null && $row['net'] > 0
                ? number_format(100 * $row['contribution'] / $row['net'], 2, '.', '') . '%'
                : null;
        }
        unset($row);
        return $this->renderTemplate('margin', compact('margins'));
    }
}
