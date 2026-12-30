<?php

namespace Piwik\Plugins\ShopLocal;

final class GaDetails
{
    public const SOURCES = ['gaitems','gatraffic','gaevents','galanding','gacampaigns'];

    private const REPORTS = [
        'gaitems' => [['itemId'],['itemsViewed','itemsAddedToCart','itemsCheckedOut','itemsPurchased','itemRevenue']],
        'gatraffic' => [['sessionSource','sessionMedium','sessionDefaultChannelGroup','deviceCategory'],
            ['sessions','engagedSessions','keyEvents','ecommercePurchases']],
        'galanding' => [['landingPage'],['sessions','engagedSessions','keyEvents','ecommercePurchases']],
        'gacampaigns' => [['sessionCampaignId','sessionCampaignName'],['sessions','keyEvents','ecommercePurchases']],
        'gaevents' => [['eventName'],['eventCount','keyEvents']],
    ];

    public static function capture(int $site, string $source, string $day, ?callable $fetch = null): int
    {
        [$dims,$metrics] = self::REPORTS[$source];
        if (!$fetch) {
            $id = Reports::config($site, 'ga4', 'ID');
            $token = Reports::config($site, 'ga4', 'TOKEN');
            if (!ctype_digit($id) || $token === '') {
                throw new \InvalidArgumentException('Missing GA4 configuration');
            }
            $url = "https://analyticsdata.googleapis.com/v1beta/properties/$id:runReport";
            $fetch = static fn($request) => Reports::request($url, $token, $request);
        }
        $request = [
            'dateRanges' => [['startDate' => $day,'endDate' => $day]],
            'dimensions' => array_map(static fn($name)=>['name' => $name], $dims),
            'metrics' => array_map(static fn($name)=>['name' => $name], $metrics),
            'orderBys' => array_map(static fn($name)=>['dimension' => ['dimensionName' => $name]], $dims),
            'limit' => '5000',
        ];
        $stamp = gmdate('Y-m-d H:i:s');
        $rows = [];
        $total = null;
        $context = null;
        do {
            $page = $fetch($request + ['offset' => (string)count($rows)]);
            $meta = $page['metadata'] ?? [];
            $count = Reports::countValue($page['rowCount'] ?? 0);
            $total ??= $count;
            $batch = $page['rows'] ?? [];
            $info = ['currency' => $meta['currencyCode'] ?? null,'timezone' => $meta['timeZone'] ?? null,
                'thresholded' => $meta['subjectToThresholding'] ?? false];
            $context ??= $info;
            if (
                array_column($page['dimensionHeaders'] ?? [], 'name') !== $dims
                || array_column($page['metricHeaders'] ?? [], 'name') !== $metrics
                || $context !== $info || !$info['timezone'] || !$info['currency']
                || !empty($meta['samplingMetadatas']) || !empty($meta['dataLossFromOtherRow'])
                || !empty($meta['schemaRestrictionResponse']['activeMetricRestrictions'])
                || $total !== $count || $total > 50000 || !is_array($batch)
                || (!$batch && ($total || !isset($page['rowCount']) && empty($meta['emptyReason'])))
                || count($rows) + count($batch) > $total
            ) {
                throw new \UnexpectedValueException('Incomplete GA4 detail report');
            }
            foreach ($batch as $row) {
                $values = array_column($row['dimensionValues'], 'value');
                $numbers = array_column($row['metricValues'], 'value');
                $payload = $info + array_combine($dims, $values);
                if (isset($payload['landingPage'])) {
                    $payload['landingPage'] = preg_split('/[?#]/', $payload['landingPage'])[0];
                }
                $key = hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
                if (isset($rows[$key]) || count(array_filter($values, 'is_string')) !== count($dims)) {
                    throw new \UnexpectedValueException('Duplicate or malformed GA4 dimensions');
                }
                foreach (array_combine($metrics, $numbers) as $metric => $value) {
                    if (!is_numeric($value) || !is_finite((float)$value)) {
                        throw new \UnexpectedValueException('Invalid GA4 metric');
                    }
                    $payload[$metric] = in_array($metric, ['itemRevenue','keyEvents'], true)
                        ? (string)$value : Reports::countValue($value);
                }
                $rows[$key] = [$site,$source,$day,$stamp,$key,json_encode($payload, JSON_THROW_ON_ERROR)];
            }
        } while (count($rows) < $total);
        return Observations::replaceBatch($site, $source, $day, $stamp, $rows);
    }
}
