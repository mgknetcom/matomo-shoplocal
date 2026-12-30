<?php

namespace Piwik\Plugins\ShopLocal;

final class SearchDetails
{
    public const SOURCES = ['gscqueries','gscpages','gscpairs','gscmarkets'];
    private const GROUPS = [
        'gscqueries' => ['query'],'gscpages' => ['page'],'gscpairs' => ['query','page'],
        'gscmarkets' => ['country','device'],
    ];

    public static function capture(int $site, string $source, string $day, ?callable $fetch = null): int
    {
        $dims = self::GROUPS[$source];
        if (!$fetch) {
            $id = Reports::config($site, 'gsc', 'ID');
            if (!preg_match('#^(sc-domain:|https?://)#', $id)) {
                throw new \InvalidArgumentException('Invalid Search Console property');
            }
            $url = 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode($id) . '/searchAnalytics/query';
            $token = Reports::config($site, 'gsc', 'TOKEN');
            $fetch = static fn($request) => Reports::request($url, $token, $request);
        }
        $stamp = gmdate('Y-m-d H:i:s');
        $rows = [];
        do {
            $page = $fetch(['startDate' => $day,'endDate' => $day,'type' => 'web','dataState' => 'final',
                'dimensions' => $dims,'rowLimit' => 5000,'startRow' => count($rows)]);
            $batch = $page['rows'] ?? [];
            if (
                isset($page['error']) || !is_array($batch) || count($batch) > 5000
                || (!isset($page['rows']) && empty($page['responseAggregationType']))
            ) {
                throw new \UnexpectedValueException('Invalid search page');
            }
            foreach ($batch as $row) {
                $keys = $row['keys'];
                $key = hash('sha256', json_encode($keys, JSON_THROW_ON_ERROR));
                if (isset($rows[$key]) || count(array_filter($keys, 'is_string')) !== count($dims)) {
                    throw new \UnexpectedValueException('Invalid search dimensions');
                }
                $data = array_combine($dims, $keys);
                if (isset($data['page'])) {
                    $url = parse_url($data['page']);
                    if (empty($url['host']) || !in_array($url['scheme'] ?? '', ['https','http'], true)) {
                        throw new \UnexpectedValueException('Invalid search URL');
                    }
                    $data['page'] = $url['scheme'] . '://' . $url['host'] . ($url['path'] ?? '');
                }
                foreach (['clicks','impressions'] as $name) {
                    $data[$name] = Reports::countValue($row[$name] ?? null);
                }
                foreach (['ctr','position'] as $name) {
                    $value = $row[$name] ?? null;
                    if (
                        !is_numeric($value) || !is_finite((float)$value) || $value < 0
                        || ($name === 'ctr' && $value > 1)
                    ) {
                        throw new \UnexpectedValueException('Invalid search metric');
                    }
                    $data[$name] = $value;
                }
                $rows[$key] = [$site,$source,$day,$stamp,$key,json_encode($data, JSON_THROW_ON_ERROR)];
            }
        } while (count($batch) === 5000 && count($rows) < 50000);
        return Observations::replaceBatch($site, $source, $day, $stamp, $rows);
    }
}
