<?php

namespace Piwik\Plugins\ShopLocal;

class Updates_0_4_0 extends \Piwik\Updates
{
    public function doUpdate(\Piwik\Updater $updater)
    {
        ShopLocal::installHistory();
    }
}
