<?php

namespace Piwik\Plugins\ShopLocal;

class Tasks extends \Piwik\Plugin\Tasks
{
    public function schedule()
    {
        $this->daily('syncClarity');
        $this->daily('syncShopify');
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

    public function syncShopify()
    {
        $failed = [];
        foreach (\Piwik\Plugins\SitesManager\API::getInstance()->getAllSitesId() as $id) {
            if (!(new MeasurableSettings($id))->syncShopify->getValue()) {
                continue;
            }
            $zone = new \DateTimeZone(\Piwik\Site::getTimezoneFor($id));
            $today = new \DateTimeImmutable('today', $zone);
            for ($offset = 1; $offset <= 3; $offset++) {
                $day = $today->modify("-$offset days")->format('Y-m-d');
                try {
                    Shopify::replace($id, $day, ShopifyApi::download($id, $day));
                } catch (\Throwable $e) {
                    $failed[] = $id . '/' . $day;
                    break;
                }
            }
        }
        if ($failed) {
            throw new \RuntimeException('Shopify refresh stopped for site/date ' . implode(', ', $failed));
        }
    }
}
