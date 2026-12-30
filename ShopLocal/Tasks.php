<?php

namespace Piwik\Plugins\ShopLocal;

class Tasks extends \Piwik\Plugin\Tasks
{
    public function schedule()
    {
        $this->daily('syncCatalog');
        $this->daily('syncObservations');
        $this->daily('syncClarity');
        $this->daily('syncShopify');
        $this->daily('syncReports');
        $this->daily('syncFiles');
        $this->hourly('refreshAlerts');
    }

    private function runSources(array $sources): void
    {
        $failed = [];
        foreach (\Piwik\Plugins\SitesManager\API::getInstance()->getAllSitesId() as $id) {
            foreach ($sources as $source) {
                $status = Collection::collect($id, $source);
                if (!in_array($status, ['received','already_received','disabled','busy'], true)) {
                    $failed[] = $id . '/' . $source . '/' . $status;
                }
            }
        }
        if ($failed) {
            throw new \RuntimeException('ShopLocal collection: ' . implode(', ', $failed));
        }
    }

    public function syncObservations()
    {
        $this->runSources(Observations::SOURCES);
    }

    public function syncCatalog()
    {
        $this->runSources(['catalog']);
    }

    public function syncClarity()
    {
        $this->runSources(['clarity', ...array_keys(Clarity::GROUPS)]);
    }

    public function syncShopify()
    {
        $this->runSources(['shopify']);
    }

    public function syncFiles()
    {
        $this->runSources(LocalFeed::SOURCES);
    }

    public function syncReports()
    {
        $this->runSources([...Reports::SOURCES, ...Collection::DETAILS]);
    }

    public function refreshAlerts()
    {
        foreach (\Piwik\Plugins\SitesManager\API::getInstance()->getAllSitesId() as $id) {
            $zone = new \DateTimeZone(\Piwik\Site::getTimezoneFor($id));
            Monitor::refresh($id, (new \DateTimeImmutable('yesterday', $zone))->format('Y-m-d'));
        }
    }
}
