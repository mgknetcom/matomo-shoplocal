<?php

namespace Piwik\Plugins\ShopLocal;

use Piwik\Common;
use Piwik\Db;

final class Monitor
{
    public static function table(): string
    {
        return Common::prefixTable('shoplocal_alerts');
    }

    public static function install(): void
    {
        Db::query('CREATE TABLE IF NOT EXISTS ' . self::table() . ' (
            idsite INT UNSIGNED NOT NULL, signal_key VARCHAR(48) NOT NULL,
            opened DATE NOT NULL, checked DATE NOT NULL, details VARCHAR(120) NOT NULL,
            PRIMARY KEY(idsite,signal_key)
        ) ENGINE=InnoDB');
        Db::query('CREATE TABLE IF NOT EXISTS ' . self::dates() . ' (
            idsite INT UNSIGNED NOT NULL, day DATE NOT NULL, valid TINYINT NOT NULL,
            PRIMARY KEY(idsite,day)
        ) ENGINE=InnoDB');
    }

    public static function dates(): string
    {
        return Common::prefixTable('shoplocal_shopify_dates');
    }

    public static function mark(int $site, string $day, bool $valid): void
    {
        Db::query(
            'INSERT INTO ' . self::dates() . ' VALUES (?,?,?) ON DUPLICATE KEY UPDATE valid=VALUES(valid)',
            [$site,$day,(int)$valid]
        );
    }

    public static function covered(int $site, string $start, string $end): int
    {
        return (int)Db::fetchOne('SELECT COUNT(*) FROM ' . self::dates() . ' s JOIN ' .
            ShopLocal::coverage() . ' d ON d.idsite=s.idsite AND d.day=s.day
            WHERE s.idsite=? AND s.day BETWEEN ? AND ? AND s.valid=1 AND d.status="complete"', [$site,$start,$end]);
    }

    public static function summary(int $site, string $end): array
    {
        $date = new \DateTimeImmutable($end);
        $start = $date->modify('-13 days')->format('Y-m-d');
        $week = $date->modify('-6 days')->format('Y-m-d');
        $covered = self::covered($site, $start, $end);
        $sales = Db::fetchAll(
            'SELECT currency,
            COUNT(DISTINCT CASE WHEN day>=? THEN order_id END) AS orders,
            SUM(CASE WHEN day>=? THEN gross-discount-refund ELSE 0 END) AS current_net,
            COUNT(DISTINCT CASE WHEN day<? THEN order_id END) AS prior_orders,
            SUM(CASE WHEN day<? THEN gross-discount-refund ELSE 0 END) AS prior_net
            FROM ' . ShopLocal::lines() . ' WHERE idsite=? AND day BETWEEN ? AND ? GROUP BY currency ORDER BY currency',
            [$week,$week,$week,$week,$site,$start,$end]
        );
        $signals = [];
        if ($covered !== 14) {
            $signals['CoverageGap'] = "$covered / 14";
        }
        foreach ($sales as &$row) {
            $row['change'] = null;
            if ($covered === 14 && $row['prior_orders'] >= 10 && $row['prior_net'] > 0) {
                $delta = 100 * ($row['current_net'] / $row['prior_net'] - 1);
                $row['change'] = round($delta, 1) . '%';
                if ($row['current_net'] * 5 <= $row['prior_net'] * 4) {
                    $signals['SalesDrop:' . $row['currency']] = $row['currency'] . ' ' . $row['change'];
                }
            }
        }
        unset($row);
        $sources = Db::fetchAll('SELECT r.source,r.day,r.status FROM ' . Reports::table() . ' r
            JOIN (SELECT source,MAX(day) AS day FROM ' . Reports::table() .
            ' WHERE idsite=? AND day<=? GROUP BY source) latest ON latest.source=r.source AND latest.day=r.day
            WHERE r.idsite=? ORDER BY r.source', [$site,$end,$site]);
        foreach ($sources as $row) {
            if ($row['status'] === 'failed') {
                $signals['ProviderFailure:' . $row['source']] = $row['source'] . ' ' . $row['day'];
            }
        }
        $stock = Db::fetchRow('SELECT COUNT(*) AS tracked, SUM(stock=0) AS empty_count
            FROM ' . Inventory::table() . ' WHERE idsite=? AND day=?', [$site,$end]);
        if ($stock['empty_count'] > 0) {
            $signals['OutOfStock'] = $stock['empty_count'] . ' / ' . $stock['tracked'];
        }
        return compact('end', 'week', 'covered', 'sales', 'signals', 'sources', 'stock');
    }

    public static function refresh(int $site, string $day): void
    {
        $signals = self::summary($site, $day)['signals'];
        Db::query('START TRANSACTION');
        try {
            foreach ($signals as $key => $details) {
                Db::query(
                    'INSERT INTO ' . self::table() . ' VALUES (?,?,?,?,?)
                    ON DUPLICATE KEY UPDATE checked=VALUES(checked), details=VALUES(details)',
                    [$site,$key,$day,$day,$details]
                );
            }
            $params = [$site];
            $condition = '';
            if ($signals) {
                $condition = ' AND signal_key NOT IN (' . implode(',', array_fill(0, count($signals), '?')) . ')';
                $params = [$site,...array_keys($signals)];
            }
            Db::query('DELETE FROM ' . self::table() . ' WHERE idsite=?' . $condition, $params);
            Db::query('COMMIT');
        } catch (\Throwable $e) {
            Db::query('ROLLBACK');
            throw $e;
        }
    }
}
