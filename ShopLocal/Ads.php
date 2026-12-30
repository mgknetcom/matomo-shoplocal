<?php

namespace Piwik\Plugins\ShopLocal;

final class Ads
{
    public static function download(
        int $site,
        string $source,
        string $day,
        string $id,
        string $token,
        string $level = 'account',
        string $cursor = ''
    ): array {
        if (!preg_match('/^[0-9]{1,24}$/D', $id)) {
            throw new \InvalidArgumentException('Use a numeric ad account ID');
        }
        if ($source === 'meta') {
            $fields = 'account_id,account_currency,spend,impressions,clicks,date_start,date_stop';
            if ($level !== 'account') {
                $fields .= ',campaign_id,campaign_name,actions,action_values,reach';
                if ($level === 'ad') {
                    $fields .= ',adset_id,adset_name,ad_id,ad_name';
                }
            }
            $query = http_build_query([
                'level' => $level,
                'fields' => $fields,
                'time_range' => json_encode(['since' => $day, 'until' => $day]),
            ] + ($cursor === '' ? [] : ['after' => $cursor]));
            return Reports::request("https://graph.facebook.com/v27.0/act_$id/insights?$query", $token, null);
        }
        $developer = Reports::config($site, $source, 'DEVELOPER_TOKEN');
        $manager = Reports::config($site, $source, 'MANAGER');
        if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $developer) || ($manager !== '' && !ctype_digit($manager))) {
            throw new \InvalidArgumentException('Check Google Ads credentials');
        }
        $headers = ['developer-token: ' . $developer];
        if ($manager !== '') {
            $headers[] = 'login-customer-id: ' . $manager;
        }
        $query = "SELECT customer.id, customer.currency_code, segments.date, metrics.cost_micros,
            metrics.clicks, metrics.impressions FROM customer WHERE segments.date = '$day'";
        if ($level !== 'account') {
            $fields = 'campaign.id, campaign.name, metrics.conversions, metrics.conversions_value';
            $from = 'campaign';
            if ($level === 'ad') {
                $fields .= ', ad_group.id, ad_group.name, ad_group_ad.ad.id, ad_group_ad.ad.type';
                $from = 'ad_group_ad';
            }
            $query = "SELECT customer.id, customer.currency_code, segments.date, metrics.cost_micros,
                metrics.clicks, metrics.impressions, $fields FROM $from WHERE segments.date = '$day'";
        }
        $url = "https://googleads.googleapis.com/v26/customers/$id/googleAds:search";
        return Reports::request($url, $token, ['query' => $query] +
            ($cursor === '' ? [] : ['pageToken' => $cursor]), $headers);
    }

    public static function parse(string $source, string $day, array $response, string $expected): array
    {
        $meta = $source === 'meta';
        $rows = $response[$meta ? 'data' : 'results'] ?? [];
        if (
            !empty($response['error']) || !empty($response['paging']['next'])
            || !empty($response['nextPageToken']) || count($rows) !== 1
        ) {
            throw new \UnexpectedValueException('Expected one unpaginated account total');
        }
        $row = $rows[0];
        if ($meta) {
            $account = $row['account_id'] ?? '';
            $currency = $row['account_currency'] ?? '';
            $metrics = $row;
            if (
                ($row['date_start'] ?? '') !== $day || ($row['date_stop'] ?? '') !== $day
                || !is_string($row['spend'] ?? null)
                || !preg_match('/^([0-9]{1,12})(?:\.([0-9]{1,6}))?$/D', $row['spend'], $parts)
            ) {
                throw new \UnexpectedValueException('Invalid Meta date or spend');
            }
            $micros = (int)$parts[1] * 1000000 + (int)str_pad($parts[2] ?? '', 6, '0');
        } else {
            $account = $row['customer']['id'] ?? '';
            $currency = $row['customer']['currencyCode'] ?? '';
            $metrics = $row['metrics'] ?? [];
            if (($row['segments']['date'] ?? '') !== $day) {
                throw new \UnexpectedValueException('Wrong Google Ads date');
            }
            $micros = Reports::countValue($metrics['costMicros'] ?? null);
        }
        if (
            !is_string($account) || !preg_match('/^[0-9]{1,24}$/D', $account)
            || ($expected !== '' && $account !== $expected) || !preg_match('/^[A-Z]{3}$/D', $currency)
        ) {
            throw new \UnexpectedValueException('Invalid ad account or currency');
        }
        return [
            'account' => $account,
            'currency' => $currency,
            'spend' => intdiv($micros, 1000000) . '.' . sprintf('%06d', $micros % 1000000),
            'clicks' => Reports::countValue($metrics['clicks'] ?? null),
            'impressions' => Reports::countValue($metrics['impressions'] ?? null),
        ];
    }
}
