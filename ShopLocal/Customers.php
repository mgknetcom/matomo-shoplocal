<?php

namespace Piwik\Plugins\ShopLocal;

use Piwik\Common;
use Piwik\Db;

final class Customers
{
    public static function table(): string
    {
        return Common::prefixTable('shoplocal_customers');
    }

    public static function install(): void
    {
        Db::query('CREATE TABLE IF NOT EXISTS ' . self::table() . ' (
            idsite INT UNSIGNED NOT NULL, order_id VARBINARY(64) NOT NULL, customer_key BINARY(32) NOT NULL,
            PRIMARY KEY(idsite,order_id)
        ) ENGINE=InnoDB');
    }

    public static function import(int $site, $stream): void
    {
        \Piwik\Site::getNameFor($site);
        if (fgetcsv($stream, 0, ',', '"', '') !== ['order_id','customer_key']) {
            throw new \InvalidArgumentException('Expected order_id,customer_key');
        }
        $map = [];
        while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            if (
                count($row) !== 2 || !Journey::validId($row[0]) || isset($map[$row[0]]) ||
                !preg_match('/^[a-f0-9]{64}$/D', $row[1])
            ) {
                throw new \InvalidArgumentException('Expected unique orders and opaque 64-character hex IDs');
            }
            $map[$row[0]] = $row[1];
        }
        if (!$map) {
            throw new \InvalidArgumentException('Empty mapping');
        }
        Db::query('START TRANSACTION');
        try {
            foreach ($map as $order => $key) {
                if (
                    !Db::fetchOne('SELECT 1 FROM ' . ShopLocal::lines() .
                    ' WHERE idsite=? AND order_id=? LIMIT 1', [$site,(string)$order])
                ) {
                    throw new \InvalidArgumentException('Unknown order for this site');
                }
                Db::query('INSERT INTO ' . self::table() . ' VALUES (?,?,UNHEX(?))
                    ON DUPLICATE KEY UPDATE customer_key=VALUES(customer_key)', [$site,(string)$order,$key]);
            }
            Db::query('COMMIT');
        } catch (\Throwable $e) {
            Db::query('ROLLBACK');
            throw $e;
        }
    }

    public static function report(int $site, string $start, string $end): array
    {
        $orders = Db::fetchAll(
            'SELECT s.day,s.currency,s.order_id,HEX(c.customer_key) AS buyer,
            SUM(s.gross-s.discount-s.refund) AS amount FROM ' . ShopLocal::lines() . ' s
            LEFT JOIN ' . self::table() . ' c ON c.idsite=s.idsite AND c.order_id=s.order_id
            WHERE s.idsite=? AND s.day BETWEEN ? AND ?
            GROUP BY s.day,s.currency,s.order_id,c.customer_key ORDER BY s.day,s.order_id LIMIT 50001',
            [$site,$start,$end]
        );
        if (count($orders) > 50000) {
            throw new \LengthException('Narrow the customer report period');
        }
        $buyers = [];
        $missing = 0;
        foreach ($orders as $order) {
            if (!$order['buyer']) {
                $missing++;
                continue;
            }
            $buyers[$order['currency'] . ':' . $order['buyer']][] = $order;
        }
        $cohorts = [];
        foreach ($buyers as $history) {
            $first = $history[0];
            $month = substr($first['day'], 0, 7);
            $key = $month . ':' . $first['currency'];
            $cohorts[$key] ??= [
                'month' => $month, 'currency' => $first['currency'], 'customers' => 0,
                'repeat' => 0, 'orders' => 0, 'revenue' => 0, 'interval' => 0,
            ];
            $cohorts[$key]['customers']++;
            $cohorts[$key]['orders'] += count($history);
            $cohorts[$key]['revenue'] += array_sum(array_column($history, 'amount'));
            if (isset($history[1])) {
                $cohorts[$key]['repeat']++;
                $date = new \DateTimeImmutable($first['day']);
                $cohorts[$key]['interval'] += $date->diff(new \DateTimeImmutable($history[1]['day']))->days;
            }
        }
        foreach ($cohorts as &$row) {
            $row['interval'] = $row['repeat'] ? round($row['interval'] / $row['repeat'], 1) : null;
            $row['perBuyer'] = round($row['revenue'] / $row['customers'], 2);
            $row['share'] = round(100 * $row['repeat'] / $row['customers'], 1) . '%';
        }
        unset($row);
        $total = count($orders);
        return compact('cohorts', 'missing', 'total');
    }
}
