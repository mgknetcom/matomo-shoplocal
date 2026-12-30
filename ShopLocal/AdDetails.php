<?php

namespace Piwik\Plugins\ShopLocal;

final class AdDetails
{
    public const SOURCES = ['metacampaigns','metaads','gcampaigns','gads'];

    public static function provider(string $source): string
    {
        return str_starts_with($source, 'meta') ? 'meta' : 'googleads';
    }

    private static function number($value): string
    {
        if (!is_numeric($value) || !is_finite((float)$value)) {
            throw new \UnexpectedValueException('Invalid conversion metric');
        }
        return (string)$value;
    }

    public static function capture(int $site, string $source, string $day, ?callable $fetch = null): int
    {
        $provider = self::provider($source);
        $meta = $provider === 'meta';
        $level = str_ends_with($source, 'campaigns') ? 'campaign' : 'ad';
        $id = Reports::config($site, $provider, 'ID');
        $token = Reports::config($site, $provider, 'TOKEN');
        $fetch ??= static fn($cursor) => Ads::download($site, $provider, $day, $id, $token, $level, $cursor);
        $stamp = gmdate('Y-m-d H:i:s');
        $cursor = '';
        $seen = [];
        $rows = [];
        $field = $meta ? 'data' : 'results';
        do {
            $page = $fetch($cursor);
            if (isset($page['error']) || !is_array($page[$field] ?? null)) {
                throw new \UnexpectedValueException('Invalid ads page');
            }
            foreach ($page[$field] as $row) {
                $data = Ads::parse($provider, $day, [$field => [$row]], $id);
                $data['campaignName'] = $meta ? $row['campaign_name'] ?? null : $row['campaign']['name'] ?? null;
                $ids = [$meta ? $row['campaign_id'] ?? null : $row['campaign']['id'] ?? null];
                if ($level === 'ad') {
                    $ids[] = $meta ? $row['adset_id'] ?? null : $row['adGroup']['id'] ?? null;
                    $ids[] = $meta ? $row['ad_id'] ?? null : $row['adGroupAd']['ad']['id'] ?? null;
                    $data['groupName'] = $meta ? $row['adset_name'] ?? null : $row['adGroup']['name'] ?? null;
                    if ($meta) {
                        $data['adName'] = $row['ad_name'] ?? null;
                    } else {
                        $data['adType'] = $row['adGroupAd']['ad']['type'] ?? null;
                    }
                }
                foreach ($ids as $i => $value) {
                    if (!is_string($value) || !preg_match('/^[0-9]{1,24}$/D', $value)) {
                        throw new \UnexpectedValueException('Missing advertising ID');
                    }
                    $data[['campaign','group','ad'][$i]] = $value;
                }
                if ($meta) {
                    if (isset($row['reach'])) {
                        $data['reach'] = Reports::countValue($row['reach']);
                    }
                    foreach (['actions','action_values'] as $name) {
                        foreach ($row[$name] ?? [] as $action) {
                            $type = $action['action_type'] ?? '';
                            if (!$type || isset($data[$name][$type])) {
                                throw new \UnexpectedValueException('Invalid action type');
                            }
                            $data[$name][$type] = self::number($action['value'] ?? null);
                        }
                    }
                } else {
                    foreach (['conversions','conversionsValue'] as $name) {
                        $data[$name] = self::number($row['metrics'][$name] ?? null);
                    }
                }
                $key = implode('-', $ids);
                if (isset($rows[$key]) || count($rows) >= 50000) {
                    throw new \UnexpectedValueException('Duplicate or oversized ads report');
                }
                $rows[$key] = [$site,$source,$day,$stamp,$key,json_encode($data, JSON_THROW_ON_ERROR)];
            }
            $cursor = $meta ? (empty($page['paging']['next']) ? '' : ($page['paging']['cursors']['after'] ?? null))
                : ($page['nextPageToken'] ?? '');
            if (
                !is_string($cursor) || isset($seen[$cursor]) || count($seen) >= 2000
                || ($meta && !empty($page['paging']['next']) && $cursor === '')
            ) {
                throw new \UnexpectedValueException('Invalid ads cursor');
            }
            $seen[$cursor] = true;
        } while ($cursor !== '');
        return Observations::replaceBatch($site, $source, $day, $stamp, $rows);
    }
}
