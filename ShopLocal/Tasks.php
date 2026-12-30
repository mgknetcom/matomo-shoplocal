<?php

namespace Piwik\Plugins\ShopLocal;

class Tasks extends \Piwik\Plugin\Tasks
{
    public function schedule()
    {
        $this->daily('syncClarity');
    }

    public function syncClarity()
    {
        foreach (\Piwik\Plugins\SitesManager\API::getInstance()->getAllSitesId() as $id) {
            $token = getenv('SHOPLOCAL_CLARITY_TOKEN_' . $id);
            if ($token !== false && $token !== '') {
                Clarity::run((int)$id, static fn() => Clarity::fetch($token));
            }
        }
    }
}
