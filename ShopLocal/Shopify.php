<?php

namespace Piwik\Plugins\ShopLocal;

use Piwik\Db;
use Piwik\Site;

final class Shopify
{
    public const HEADER = ['day','order_id','line_id','product','variant','currency','gross','discount','refund'];

    public static function bounds(int $site, string $day): array
    {
        $zone = new \DateTimeZone(Site::getTimezoneFor($site));
        $start = \DateTimeImmutable::createFromFormat('!Y-m-d', $day, $zone);
        if (!$start || $start->format('Y-m-d') !== $day || $start >= new \DateTimeImmutable('today', $zone)) {
            throw new \InvalidArgumentException('Choose a closed site date in YYYY-MM-DD format');
        }
        return [$start,$start->modify('+1 day')];
    }

    public static function csv($stream): array
    {
        $header = fgetcsv($stream, 0, ',', '"', '');
        if ($header !== self::HEADER && $header !== [...self::HEADER, 'quantity', 'current_quantity']) {
            throw new \InvalidArgumentException('Unexpected CSV header');
        }
        $rows = [];
        while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            if (count($row) !== count($header)) {
                throw new \InvalidArgumentException('Unexpected line width');
            }
            $rows[] = $row;
        }
        if (!$rows) {
            throw new \InvalidArgumentException('Empty CSV cannot certify zero sales');
        }
        return $rows;
    }

    public static function replace(int $site, string $day, array $rows, bool $emptyOnly = false): void
    {
        self::bounds($site, $day);
        $seen = [];
        $currencies = [];
        foreach ($rows as $row) {
            if (!in_array(count($row), [9,11], true) || $row[0] !== $day || !preg_match('/^[A-Z]{3}$/D', $row[5])) {
                throw new \InvalidArgumentException('Invalid date or currency');
            }
            foreach (array_slice($row, 1, 4) as $id) {
                if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $id)) {
                    throw new \InvalidArgumentException('Invalid identifier');
                }
            }
            foreach (array_slice($row, 6) as $amount) {
                if (!preg_match('/^[0-9]{1,14}$/D', (string)$amount)) {
                    throw new \InvalidArgumentException('Expected integer minor units');
                }
            }
            if (count($row) === 11 && ($row[9] > 2147483647 || $row[10] > $row[9])) {
                throw new \InvalidArgumentException('Invalid quantities');
            }
            if (
                isset($seen[$row[1]][$row[2]]) || ($currencies[$row[1]] ?? $row[5]) !== $row[5]
                || $row[7] + $row[8] > $row[6]
            ) {
                throw new \InvalidArgumentException('Duplicate line, mixed order currency or excessive deduction');
            }
            $seen[$row[1]][$row[2]] = true;
            $currencies[$row[1]] = $row[5];
        }
        Db::query('START TRANSACTION');
        try {
            $args = [$site,$day];
            Db::query('INSERT INTO ' . ShopLocal::coverage() . ' VALUES (?,?,"complete",UTC_TIMESTAMP())
                ON DUPLICATE KEY UPDATE status="complete",updated_utc=UTC_TIMESTAMP()', $args);
            $where = ' WHERE idsite=? AND day=?';
            $existing = Db::fetchOne('SELECT COUNT(*) FROM ' . ShopLocal::table() . $where, $args);
            if ($emptyOnly && ($existing || $rows)) {
                throw new \RuntimeException('Cannot certify a populated day as empty');
            }
            if ($existing && !Db::fetchOne('SELECT COUNT(*) FROM ' . ShopLocal::lines() . $where, $args)) {
                throw new \RuntimeException('Existing non-Shopify snapshots. Choose a dedicated site.');
            }
            Db::query('DELETE FROM ' . ShopLocal::lines() . $where, $args);
            Db::query('DELETE FROM ' . ShopLocal::table() . $where, $args);
            foreach ($rows as $row) {
                Db::query('INSERT INTO ' . ShopLocal::lines() .
                    ' (idsite,day,order_id,line_id,product,variant,currency,gross,discount,refund,
                     quantity,current_quantity)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', [$site,...array_pad($row, 11, null)]);
            }
            Db::query('INSERT INTO ' . ShopLocal::table() . ' (idsite,day,product,currency,orders,net,imported_at)
                SELECT idsite,day,product,currency,COUNT(DISTINCT order_id),SUM(gross-discount-refund),UTC_TIMESTAMP()
                FROM ' . ShopLocal::lines() . $where . ' GROUP BY idsite,day,product,currency', $args);
            Monitor::mark($site, $day, true);
            Db::query('COMMIT');
        } catch (\Throwable $e) {
            Db::query('ROLLBACK');
            throw $e;
        }
    }
}
