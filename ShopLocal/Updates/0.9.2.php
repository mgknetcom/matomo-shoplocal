<?php

namespace Piwik\Plugins\ShopLocal;

class Updates_0_9_2 extends \Piwik\Updates
{
    public function doUpdate(\Piwik\Updater $updater)
    {
        Monitor::install();
    }
}
