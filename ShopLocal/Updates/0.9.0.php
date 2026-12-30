<?php

namespace Piwik\Plugins\ShopLocal;

class Updates_0_9_0 extends \Piwik\Updates
{
    public function doUpdate(\Piwik\Updater $updater)
    {
        Inventory::install();
        Journey::install();
    }
}
