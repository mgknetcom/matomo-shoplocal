<?php

namespace Piwik\Plugins\ShopLocal;

use Piwik\Common;
use Piwik\Db;

final class Inventory
{
    private const HEADER = ['day','product','variant','currency','price','stock','sold','lead_days','minimum'];

    public static function table(): string
    {
        return Common::prefixTable('shoplocal_inventory');
    }

    public static function install(): void
    {
        Db::query('CREATE TABLE IF NOT EXISTS ' . self::table() . ' (
            idsite INT UNSIGNED NOT NULL, day DATE NOT NULL, product VARBINARY(64) NOT NULL,
            variant VARBINARY(64) NOT NULL, currency CHAR(3) NOT NULL, price BIGINT UNSIGNED NOT NULL,
            stock INT UNSIGNED NOT NULL, sold INT UNSIGNED NOT NULL, lead_days INT UNSIGNED NOT NULL,
            minimum INT UNSIGNED NOT NULL, PRIMARY KEY(idsite,day,product,variant)
        ) ENGINE=InnoDB');
    }

    public static function import(int $site, $stream): void
    {
        if (fgetcsv($stream, 0, ',', '"', '') !== self::HEADER) {
            throw new \InvalidArgumentException('Unexpected inventory header');
        }
        $rows = [];
        while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            if (count($row) !== 9 || !preg_match('/^[A-Z]{3}$/D', $row[3])) {
                throw new \InvalidArgumentException('Invalid inventory row');
            }
            Shopify::bounds($site, $row[0]);
            foreach ([$row[1],$row[2]] as $id) {
                if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $id)) {
                    throw new \InvalidArgumentException('Invalid product or variant');
                }
            }
            foreach (array_slice($row, 4) as $amount) {
                if (!preg_match('/^[0-9]{1,9}$/D', $amount)) {
                    throw new \InvalidArgumentException('Expected unsigned inventory quantities');
                }
            }
            $key = implode(':', array_slice($row, 0, 3));
            if (isset($rows[$key]) || $row[7] > 3650) {
                throw new \InvalidArgumentException('Repeated snapshot or unsupported lead time');
            }
            $rows[$key] = $row;
        }
        if (!$rows) {
            throw new \InvalidArgumentException('Expected inventory snapshots');
        }
        ksort($rows);
        Db::query('START TRANSACTION');
        try {
            foreach ($rows as $row) {
                Db::query('INSERT INTO ' . self::table() . ' VALUES (?,?,?,?,?,?,?,?,?,?)
                    ON DUPLICATE KEY UPDATE currency=VALUES(currency),price=VALUES(price),stock=VALUES(stock),
                    sold=VALUES(sold),lead_days=VALUES(lead_days),minimum=VALUES(minimum)', [$site,...$row]);
            }
            Db::query('COMMIT');
        } catch (\Throwable $e) {
            Db::query('ROLLBACK');
            throw $e;
        }
    }

    public static function report(int $site, string $start, string $end): array
    {
        $rows = Db::fetchAll('SELECT day,product,variant,currency,price,stock,sold,lead_days,minimum FROM ' .
            self::table() . ' WHERE idsite=? AND day BETWEEN DATE_SUB(?, INTERVAL 6 DAY) AND ?
            ORDER BY day,product,variant LIMIT 50001', [$site,$start,$end]);
        if (count($rows) > 50000) {
            throw new \LengthException('Narrow the inventory date range');
        }
        $windows = [];
        $result = [];
        foreach ($rows as $row) {
            $key = $row['product'] . ':' . $row['variant'];
            $windows[$key][] = $row;
            if (count($windows[$key]) > 7) {
                array_shift($windows[$key]);
            }
            if ($row['day'] < $start) {
                continue;
            }
            $window = $windows[$key];
            $row['cover'] = null;
            $row['suggestion'] = null;
            $prior = (new \DateTimeImmutable($row['day']))->modify('-6 days')->format('Y-m-d');
            if (count($window) === 7 && $window[0]['day'] === $prior && min(array_column($window, 'stock')) > 0) {
                $sold = array_sum(array_column($window, 'sold'));
                $row['cover'] = $sold ? round($row['stock'] * 7 / $sold, 1) : null;
                $target = intdiv($sold * ($row['lead_days'] + 7) + 6, 7);
                $row['suggestion'] = $target > $row['stock'] ? max($target - $row['stock'], $row['minimum']) : 0;
            }
            $result[] = $row;
        }
        return array_slice(array_reverse($result), 0, 500);
    }
}
