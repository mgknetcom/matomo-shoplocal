<?php

namespace Piwik\Plugins\ShopLocal;

use Piwik\Db;

final class Clarity
{
    // Only the unsegmented Traffic metric is retained. Never persist URLs or raw responses.
    public static function parse(string $json): array
    {
        $metrics = json_decode($json, false, 32, JSON_THROW_ON_ERROR);
        if (!is_array($metrics)) {
            throw new \UnexpectedValueException('Expected metric list');
        }
        $total = null;
        $count = 0;
        foreach ($metrics as $metric) {
            if (!is_array($metric->information ?? null)) {
                throw new \UnexpectedValueException('Invalid information');
            }
            $count += count($metric->information);
            if (($metric->metricName ?? null) !== 'Traffic') {
                continue;
            }
            $value = $metric->information[0]->totalSessionCount ?? null;
            if (
                $total !== null || count($metric->information) !== 1 ||
                (!is_string($value) && !is_int($value)) ||
                !preg_match('/^[0-9]{1,18}$/D', (string)$value)
            ) {
                throw new \UnexpectedValueException('Ambiguous Traffic metric');
            }
            $total = (int)$value;
        }
        if ($count >= 1000) {
            return ['possibly_truncated', null];
        }
        if ($total === null) {
            throw new \UnexpectedValueException('Missing Traffic metric');
        }
        return ['received', $total];
    }

    public static function fetch(string $token): array
    {
        if (!preg_match('/^[A-Za-z0-9._~+\/=\-]+$/D', $token)) {
            return ['invalid_token', null];
        }
        $ch = curl_init('https://www.clarity.ms/export-data/api/v1/project-live-insights?numOfDays=1');
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 25,
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($code !== 200 || !is_string($body)) {
            return [$code ? 'http_' . $code : 'network_error', null];
        }
        return self::parse($body);
    }

    public static function run(int $site, callable $fetch): void
    {
        $now = time();
        $day = gmdate('Y-m-d', $now);
        $format = 'Y-m-d H:i:s';
        // Reserve before contacting the provider, even if a concurrent worker starts.
        $result = Db::query(
            'INSERT IGNORE INTO ' . ShopLocal::clarity() .
            ' (idsite,run_day,start_utc,end_utc,status) VALUES (?,?,?,?,?)',
            [$site,$day,gmdate($format, $now - 86400),gmdate($format, $now),'pending']
        );
        if (!Db::get()->rowCount($result)) {
            return;
        }
        try {
            [$status,$sessions] = $fetch();
        } catch (\Throwable $e) {
            $status = 'import_error';
            $sessions = null;
        }
        Db::query(
            'UPDATE ' . ShopLocal::clarity() . ' SET status=?,sessions=? WHERE idsite=? AND run_day=?',
            [$status,$sessions,$site,$day]
        );
    }
}
