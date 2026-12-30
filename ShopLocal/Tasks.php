<?php

namespace Piwik\Plugins\ShopLocal;

class Tasks extends \Piwik\Plugin\Tasks
{
    public function schedule()
    {
        $this->daily('syncClarity');
        $this->daily('syncShopify');
        $this->daily('syncReports');
        $this->hourly('refreshAlerts');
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
                    Monitor::mark($id, $day, false);
                    $failed[] = $id . '/' . $day;
                    break;
                }
            }
        }
        if ($failed) {
            throw new \RuntimeException('Shopify refresh stopped for site/date ' . implode(', ', $failed));
        }
    }

    public function syncReports()
    {
        $failed = [];
        foreach (\Piwik\Plugins\SitesManager\API::getInstance()->getAllSitesId() as $id) {
            foreach (Reports::SOURCES as $source) {
                if (Reports::config($id, $source, 'ENABLED') !== '1') {
                    continue;
                }
                $day = gmdate('Y-m-d', strtotime('-4 days'));
                try {
                    Reports::sync($id, $source, $day);
                } catch (\Throwable $e) {
                    $failed[] = $id . '/' . $source . '/' . $day;
                }
            }
        }
        if ($failed) {
            throw new \RuntimeException('Provider refresh failed for ' . implode(', ', $failed));
        }
    }

    public function refreshAlerts()
    {
        foreach (\Piwik\Plugins\SitesManager\API::getInstance()->getAllSitesId() as $id) {
            $zone = new \DateTimeZone(\Piwik\Site::getTimezoneFor($id));
            Monitor::refresh($id, (new \DateTimeImmutable('yesterday', $zone))->format('Y-m-d'));
        }
    }
}
