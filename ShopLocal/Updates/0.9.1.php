<?php

namespace Piwik\Plugins\ShopLocal;

class Updates_0_9_1 extends \Piwik\Updates
{
    public function doUpdate(\Piwik\Updater $updater)
    {
        Customers::install();
    }
}
