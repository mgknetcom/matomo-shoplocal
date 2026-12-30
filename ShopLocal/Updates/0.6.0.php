<?php

namespace Piwik\Plugins\ShopLocal;

class Updates_0_6_0 extends \Piwik\Updates
{
    public function doUpdate(\Piwik\Updater $updater)
    {
        Reports::install();
    }
}
