<?php

namespace Piwik\Plugins\ShopLocal;

use Piwik\Common;
use Piwik\Db;
use Piwik\Site;

final class Collection
{
    public const SOURCES = ['catalog','shopify','clarity','ga4','gsc','googleads','meta',
        ...Observations::SOURCES, ...self::DETAILS, ...LocalFeed::SOURCES,
        'cldevice','clbrowser','clos','clchannel','clsource','clcampaign'];
    public const DETAILS = [...GaDetails::SOURCES, ...SearchDetails::SOURCES, ...AdDetails::SOURCES];

    public static function table(): string
    {
        return Common::prefixTable('shoplocal_collection');
    }

    public static function install(): void
    {
        Catalog::install();
        foreach (
            [ShopLocal::lines() => ['quantity' => 'INT UNSIGNED','current_quantity' => 'INT UNSIGNED'],
            ShopLocal::clarity() => ['metrics' => 'TEXT']] as $table => $columns
        ) {
            $existing = array_column(Db::fetchAll('SHOW COLUMNS FROM ' . $table), 'Field');
            foreach ($columns as $name => $type) {
                if (!in_array($name, $existing, true)) {
                    Db::query("ALTER TABLE $table ADD COLUMN $name $type NULL");
                }
            }
        }
        Db::query('CREATE TABLE IF NOT EXISTS ' . self::table() . ' (
            idsite INT UNSIGNED NOT NULL, source VARCHAR(16) NOT NULL, status VARCHAR(32) NOT NULL,
            attempted_utc DATETIME NOT NULL, success_utc DATETIME NULL, PRIMARY KEY(idsite,source)
        ) ENGINE=InnoDB');
    }

    public static function config(int $site, string $source): array
    {
        $prefix = in_array($source, ['catalog', ...Observations::SOURCES], true) ? 'shopify' : $source;
        if (in_array($source, GaDetails::SOURCES, true)) {
            $prefix = 'ga4';
        }
        if (in_array($source, SearchDetails::SOURCES, true)) {
            $prefix = 'gsc';
        }
        if (in_array($source, AdDetails::SOURCES, true)) {
            $prefix = AdDetails::provider($source);
        }
        if (isset(Clarity::GROUPS[$source])) {
            $prefix = 'clarity';
        }
        if (in_array($source, LocalFeed::SOURCES, true)) {
            $prefix = 'feeds';
        }
        $keys = match ($prefix) {
            'catalog','shopify' => ['HOST','TOKEN'],
            'clarity' => ['TOKEN'],
            'feeds' => ['ROOT'],
            'googleads' => ['ID','TOKEN','DEVELOPER_TOKEN'],
            default => ['ID','TOKEN'],
        };
        if (in_array('TOKEN', $keys, true)) {
            $keys = [...array_diff($keys, ['TOKEN']), ...AccessToken::keys($site, $prefix)];
        }
        $missing = [];
        foreach ($keys as $key) {
            if (Reports::config($site, $prefix, $key) === '') {
                $missing[] = 'SHOPLOCAL_' . strtoupper($prefix) . '_' . $key . '_' . $site;
            }
        }
        $enabled = match ($source) {
            'catalog' => (bool)(new MeasurableSettings($site))->syncCatalog->getValue(),
            'shopify' => (bool)(new MeasurableSettings($site))->syncShopify->getValue(),
            'clarity' => !$missing,
            default => Reports::config($site, $source, 'ENABLED') === '1',
        };
        return [$enabled,$missing];
    }

    public static function collect(int $site, string $source): string
    {
        if (!in_array($source, self::SOURCES, true)) {
            throw new \InvalidArgumentException('Unsupported source');
        }
        [$enabled,$missing] = self::config($site, $source);
        if (!$enabled) {
            return 'disabled';
        }
        $lock = 'shoplocal_' . md5(self::table() . ':' . $site . ':' . $source);
        if (!Db::fetchOne('SELECT GET_LOCK(?,0)', [$lock])) {
            return 'busy';
        }
        try {
            if (isset(Clarity::GROUPS[$source]) && !$missing) {
                $last = Db::fetchOne(
                    'SELECT status FROM ' . self::table() .
                    ' WHERE idsite=? AND source=? AND attempted_utc>=UTC_DATE()',
                    [$site,$source]
                );
                if ($last && $last !== 'missing_config') {
                    return $last === 'received' ? 'already_received' : 'failed';
                }
            }
            Db::query('INSERT INTO ' . self::table() . ' (idsite,source,status,attempted_utc)
                VALUES (?,?,"running",UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE
                status="running",attempted_utc=UTC_TIMESTAMP()', [$site,$source]);
            try {
                $status = $missing ? 'missing_config' : self::execute($site, $source);
            } catch (\Throwable $e) {
                $status = 'failed';
            }
            Db::query(
                'UPDATE ' . self::table() . ' SET status=?,
                success_utc=IF(?="received",UTC_TIMESTAMP(),success_utc) WHERE idsite=? AND source=?',
                [$status,$status,$site,$source]
            );
            return $status;
        } finally {
            Db::fetchOne('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    private static function execute(int $site, string $source): string
    {
        if (in_array($source, Observations::SOURCES, true)) {
            Observations::capture($site, $source);
        } elseif (in_array($source, LocalFeed::SOURCES, true)) {
            LocalFeed::collect($site, $source);
        } elseif ($source === 'catalog') {
            Catalog::capture($site);
        } elseif (isset(Clarity::GROUPS[$source])) {
            Clarity::details($site, $source);
        } elseif ($source === 'clarity') {
            $token = Reports::config($site, 'clarity', 'TOKEN');
            return Clarity::run($site, static fn() => Clarity::fetch($token));
        } elseif ($source === 'shopify') {
            $today = new \DateTimeImmutable('today', new \DateTimeZone(Site::getTimezoneFor($site)));
            foreach (self::orderDays($site, $today) as $day) {
                try {
                    Shopify::replace($site, $day, ShopifyApi::download($site, $day));
                } catch (\Throwable $e) {
                    Monitor::mark($site, $day, false);
                    throw $e;
                }
            }
        } else {
            foreach (self::reportDays($site, $source) as $day) {
                if (in_array($source, GaDetails::SOURCES, true)) {
                    GaDetails::capture($site, $source, $day);
                } elseif (in_array($source, SearchDetails::SOURCES, true)) {
                    SearchDetails::capture($site, $source, $day);
                } elseif (in_array($source, AdDetails::SOURCES, true)) {
                    AdDetails::capture($site, $source, $day);
                } else {
                    Reports::sync($site, $source, $day);
                }
            }
        }
        return 'received';
    }

    public static function orderDays(int $site, \DateTimeImmutable $today): array
    {
        $days = [];
        for ($offset = 1; $offset <= 3; $offset++) {
            $days[] = $today->modify("-$offset days")->format('Y-m-d');
        }
        $max = min(58, max(3, (int)Reports::config($site, 'shopify', 'BACKFILL')));
        if ($max > 3) {
            $done = Db::fetchAll('SELECT day FROM ' . Monitor::dates() .
                ' WHERE idsite=? AND valid=1 AND day>=?', [$site,$today->modify("-$max days")->format('Y-m-d')]);
            $known = array_column($done, 'day');
            for ($offset = $max; $offset > 3 && count($days) < 6; $offset--) {
                $day = $today->modify("-$offset days")->format('Y-m-d');
                if (!in_array($day, $known, true)) {
                    $days[] = $day;
                }
            }
        }
        return $days;
    }

    public static function gaps(int $site, \DateTimeImmutable $siteNow): array
    {
        $reportEnd = $siteNow->setTimezone(new \DateTimeZone('UTC'))->modify('-4 days');
        $observationEnd = $siteNow->modify('-1 day');
        $start = $reportEnd->modify('-13 days')->format('Y-m-d');
        $known = Db::fetchAll(
            'SELECT source,day FROM ' . Observations::batches() . ' WHERE idsite=? AND day>=?
            UNION ALL SELECT source,day FROM ' . Reports::table() .
            ' WHERE idsite=? AND day>=? AND status="received"',
            [$site,$start,$site,$start]
        );
        $first = Db::fetchAll(
            'SELECT source,MIN(day) AS first_day FROM ' . Observations::batches() . ' WHERE idsite=? GROUP BY source
            UNION ALL SELECT source,MIN(day) AS first_day FROM ' . Reports::table() .
            ' WHERE idsite=? AND status="received" GROUP BY source',
            [$site,$site]
        );
        $days = [];
        foreach ($known as $row) {
            $days[$row['source']][$row['day']] = true;
        }
        $missing = [];
        foreach ($first as $row) {
            $source = $row['source'];
            if (in_array($source, Observations::SOURCES, true)) {
                $end = $observationEnd;
            } elseif (in_array($source, [...Reports::SOURCES,...self::DETAILS], true)) {
                $end = $reportEnd;
            } else {
                continue;
            }
            for ($offset = 13; $offset >= 0; $offset--) {
                $day = $end->modify("-$offset days")->format('Y-m-d');
                if ($day >= $row['first_day'] && !isset($days[$source][$day])) {
                    $missing[$source][] = $day;
                }
            }
        }
        return $missing;
    }

    public static function reportDays(int $site, string $source): array
    {
        $today = new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        $days = [$today->modify('-4 days')->format('Y-m-d')];
        $max = min(90, max(4, (int)Reports::config($site, $source, 'BACKFILL')));
        if ($max > 4) {
            $detail = in_array($source, self::DETAILS, true);
            $done = Db::fetchAll(
                'SELECT day FROM ' . ($detail ? Observations::batches() : Reports::table()) .
                ' WHERE idsite=? AND source=? AND ' . ($detail ? '' : 'status="received" AND ') . 'day>=?',
                [$site,$source,$today->modify("-$max days")->format('Y-m-d')]
            );
            $known = array_column($done, 'day');
            for ($offset = 5; $offset <= $max && count($days) < 4; $offset++) {
                $day = $today->modify("-$offset days")->format('Y-m-d');
                if (!in_array($day, $known, true)) {
                    $days[] = $day;
                }
            }
        }
        return $days;
    }
}
