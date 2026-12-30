<?php

namespace Piwik\Plugins\ShopLocal;

class Updates_0_8_0 extends \Piwik\Updates
{
    public function doUpdate(\Piwik\Updater $updater)
    {
        Costs::install();
    }
}
