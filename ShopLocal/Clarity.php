<?php

namespace Piwik\Plugins\ShopLocal;

use Piwik\Db;

final class Clarity
{
    // Retain numeric aggregates only. Exclude all page, title, visitor and URL breakdowns.
    private const METRICS = ['Traffic','ScrollDepth','EngagementTime','DeadClickCount','RageClickCount',
        'QuickbackClick','QuickBackClick','ExcessiveScroll','ScriptErrorCount','ErrorClickCount','LowScrollDepth'];

    private const FIELDS = ['totalSessionCount','totalBotSessionCount','distantUserCount','distinctUserCount',
        'pagesPerSessionPercentage','averageScrollDepth','averageTime','totalTime','activeTime','averageActiveTime',
        'sessionsCount','sessionsWithMetricPercentage','sessionsWithMetricCount','pagesViews','pageViews',
        'subTotal','totalCount','percentage','count','average','averageTimeSpent','averageEngagementTime'];

    public static function parse(string $json): array
    {
        $metrics = json_decode($json, false, 32, JSON_THROW_ON_ERROR);
        if (!is_array($metrics)) {
            throw new \UnexpectedValueException('Expected metric list');
        }
        $total = null;
        $extra = [];
        $count = 0;
        foreach ($metrics as $metric) {
            if (!is_array($metric->information ?? null)) {
                throw new \UnexpectedValueException('Invalid information');
            }
            $count += count($metric->information);
            $name = str_replace(' ', '', $metric->metricName ?? '');
            if (in_array($name, self::METRICS, true) && count($metric->information) === 1) {
                foreach ($metric->information[0] as $key => $value) {
                    if (
                        in_array($key, self::FIELDS, true) && is_numeric($value)
                        && preg_match('/^-?[0-9]{1,18}(?:\.[0-9]{1,18})?$/D', (string)$value)
                    ) {
                        $extra[$name][$key] = (string)$value;
                    }
                }
            }
            if ($name !== 'Traffic') {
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
        return ['received', $total, $extra];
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

    public static function run(int $site, callable $fetch): string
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
            $prior = Db::fetchOne('SELECT status FROM ' . ShopLocal::clarity() .
                ' WHERE idsite=? AND run_day=?', [$site,$day]);
            return $prior === 'received' ? 'already_received' : (string)$prior;
        }
        try {
            [$status,$sessions,$extra] = array_pad($fetch(), 3, null);
        } catch (\Throwable $e) {
            $status = 'import_error';
            $sessions = null;
            $extra = null;
        }
        Db::query(
            'UPDATE ' . ShopLocal::clarity() . ' SET status=?,sessions=?,metrics=? WHERE idsite=? AND run_day=?',
            [$status,$sessions,$extra === null ? null : json_encode($extra, JSON_THROW_ON_ERROR),$site,$day]
        );
        return $status;
    }
}
