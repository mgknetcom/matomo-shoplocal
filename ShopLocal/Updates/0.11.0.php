<?php

namespace Piwik\Plugins\ShopLocal;

class Updates_0_11_0 extends \Piwik\Updates
{
    public function doUpdate(\Piwik\Updater $updater)
    {
        Observations::install();
    }
}
