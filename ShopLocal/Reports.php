<?php

namespace Piwik\Plugins\ShopLocal;

use Piwik\Common;
use Piwik\Db;
use Piwik\Http;

final class Reports
{
    public const SOURCES = ['ga4','gsc','meta','googleads'];

    public static function table(): string
    {
        return Common::prefixTable('shoplocal_reports');
    }

    public static function install(): void
    {
        Db::query('CREATE TABLE IF NOT EXISTS ' . self::table() . ' (
            idsite INT UNSIGNED NOT NULL, source VARCHAR(16) NOT NULL, day DATE NOT NULL,
            metrics TEXT NULL, status VARCHAR(16) NOT NULL, updated_utc DATETIME NOT NULL,
            PRIMARY KEY(idsite,source,day)
        ) ENGINE=InnoDB');
    }

    public static function config(int $site, string $source, string $key): string
    {
        return (string)getenv('SHOPLOCAL_' . strtoupper($source) . '_' . $key . '_' . $site);
    }

    public static function request(string $url, string $token, ?array $payload, array $headers = []): array
    {
        if (!$token || preg_match('/[\r\n]/', $token)) {
            throw new \RuntimeException('Missing or invalid provider token');
        }
        $headers = array_merge(['Authorization: Bearer ' . $token,'Content-Type: application/json'], $headers);
        $body = $payload === null ? null : json_encode($payload, JSON_THROW_ON_ERROR);
        [$code,$body] = self::send($url, $headers, $body, 30);
        if ($code !== 200) {
            throw new \RuntimeException('Provider HTTP status ' . $code);
        }
        return json_decode($body, true, 32, JSON_THROW_ON_ERROR);
    }

    /**
     * Sends a request through Matomo's HTTP client so proxy settings and host checks apply.
     * Redirects are never followed. Returns [status, body]; status 0 means a network error.
     * Error details are dropped so that hosts, headers and tokens never reach logs.
     */
    public static function send(string $url, array $headers, ?string $body, int $timeout): array
    {
        try {
            $response = Http::sendHttpRequestBy(
                Http::getTransportMethod(),
                $url,
                $timeout,
                null,
                null,
                null,
                0,
                false,
                false,
                false,
                true,
                $body === null ? 'GET' : 'POST',
                null,
                null,
                $body,
                $headers,
                null,
                true,
                false,
                false
            );
        } catch (\Exception $e) {
            return [0, ''];
        }
        return [(int)($response['status'] ?? 0), (string)($response['data'] ?? '')];
    }

    public static function download(int $site, string $source, string $day): array
    {
        $id = self::config($site, $source, 'ID');
        $token = AccessToken::get($site, $source);
        if (in_array($source, ['meta','googleads'], true)) {
            return Ads::download($site, $source, $day, $id, $token);
        }
        $range = ['startDate' => $day,'endDate' => $day];
        if ($source === 'ga4' && ctype_digit($id)) {
            return self::request("https://analyticsdata.googleapis.com/v1beta/properties/$id:runReport", $token, [
                'dateRanges' => [$range],
                'metrics' => [['name' => 'sessions'],['name' => 'screenPageViews']],
            ]);
        }
        if ($source === 'gsc' && preg_match('#^(sc-domain:|https?://)#', $id)) {
            $url = 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode($id) . '/searchAnalytics/query';
            return self::request($url, $token, $range + ['type' => 'web','dataState' => 'final']);
        }
        throw new \InvalidArgumentException('Invalid source ID');
    }

    public static function countValue($value): int
    {
        if (is_float($value) && is_finite($value) && floor($value) === $value && abs($value) < 1e15) {
            $value = (int)$value;
        }
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^[0-9]{1,18}$/D', (string)$value)) {
            throw new \UnexpectedValueException('Expected an unsigned count');
        }
        return (int)$value;
    }

    public static function parse(string $source, array $data): array
    {
        if (isset($data['error']) || count($data['rows'] ?? []) !== 1) {
            throw new \UnexpectedValueException('Expected exactly one provider total');
        }
        $row = $data['rows'][0];
        if ($source === 'ga4') {
            if (
                array_column($data['metricHeaders'] ?? [], 'name') !== ['sessions','screenPageViews']
                || !empty($row['dimensionValues']) || !empty($data['metadata']['subjectToThresholding'])
                || !empty($data['metadata']['samplingMetadatas']) || ($data['rowCount'] ?? 1) !== 1
            ) {
                throw new \UnexpectedValueException('Expected unsegmented, unsampled GA4 metrics');
            }
            return [
                'sessions' => self::countValue($row['metricValues'][0]['value'] ?? null),
                'views' => self::countValue($row['metricValues'][1]['value'] ?? null),
            ];
        }
        if (
            $source !== 'gsc' || !empty($row['keys']) || !is_numeric($row['position'] ?? null)
            || $row['position'] < 0 || !is_finite((float)$row['position'])
        ) {
            throw new \UnexpectedValueException('Expected unsegmented Search Console metrics');
        }
        $clicks = self::countValue($row['clicks'] ?? null);
        $impressions = self::countValue($row['impressions'] ?? null);
        return ['clicks' => $clicks,'impressions' => $impressions,
            'ctr_percent' => $impressions ? round(100 * $clicks / $impressions, 3) : null,
            'position' => $impressions ? round((float)$row['position'], 3) : null];
    }

    public static function sync(int $site, string $source, string $day, ?array $fixture = null): void
    {
        if (!in_array($source, self::SOURCES, true)) {
            throw new \InvalidArgumentException('Unsupported source');
        }
        Shopify::bounds($site, $day);
        try {
            $payload = $fixture ?? self::download($site, $source, $day);
            $metrics = in_array($source, ['meta','googleads'], true)
                ? Ads::parse($source, $day, $payload, self::config($site, $source, 'ID'))
                : self::parse($source, $payload);
            $json = json_encode($metrics, JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            if ($fixture === null) {
                self::save($site, $source, $day, null);
            }
            throw $e;
        }
        self::save($site, $source, $day, $json);
    }

    private static function save(int $site, string $source, string $day, ?string $json): void
    {
        Db::query(
            'INSERT INTO ' . self::table() . ' (idsite,source,day,metrics,status,updated_utc)
            VALUES (?,?,?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE
            metrics=COALESCE(VALUES(metrics),metrics),status=VALUES(status),updated_utc=UTC_TIMESTAMP()',
            [$site,$source,$day,$json,$json === null ? 'failed' : 'received']
        );
    }
}
