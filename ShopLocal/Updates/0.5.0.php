<?php

namespace Piwik\Plugins\ShopLocal;

class Updates_0_5_0 extends \Piwik\Updates
{
    public function doUpdate(\Piwik\Updater $updater)
    {
        ShopLocal::installShopify();
    }
}
