<?php

namespace Piwik\Plugins\ShopLocal;

class Updates_0_10_0 extends \Piwik\Updates
{
    public function doUpdate(\Piwik\Updater $updater)
    {
        Collection::install();
    }
}
