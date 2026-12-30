<?php

namespace Piwik\Plugins\ShopLocal;

use Piwik\Common;
use Piwik\Db;

final class Costs
{
    public const HEADER = ['order_id','line_id','currency','cogs','shipping','fees','tax','ads'];

    public static function table(): string
    {
        return Common::prefixTable('shoplocal_costs');
    }

    public static function install(): void
    {
        Db::query('CREATE TABLE IF NOT EXISTS ' . self::table() . ' (
            idsite INT UNSIGNED NOT NULL, day DATE NOT NULL, order_id VARBINARY(64) NOT NULL,
            line_id VARBINARY(64) NOT NULL, product VARBINARY(64) NOT NULL, variant VARBINARY(64) NOT NULL,
            currency CHAR(3) NOT NULL, gross BIGINT NOT NULL, discount BIGINT NOT NULL, refund BIGINT NOT NULL,
            cogs BIGINT NOT NULL, shipping BIGINT NOT NULL, fees BIGINT NOT NULL,
            tax BIGINT NOT NULL, ads BIGINT NOT NULL,
            PRIMARY KEY(idsite,day,order_id,line_id)
        ) ENGINE=InnoDB');
    }

    public static function replace(int $site, string $day, $stream): void
    {
        Shopify::bounds($site, $day);
        if (fgetcsv($stream, 0, ',', '"', '') !== self::HEADER) {
            throw new \InvalidArgumentException('Unexpected cost header');
        }
        $rows = [];
        while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            if (count($row) !== 8 || !preg_match('/^[A-Z]{3}$/D', $row[2])) {
                throw new \InvalidArgumentException('Invalid cost row');
            }
            foreach (array_slice($row, 3) as $amount) {
                if (!preg_match('/^[0-9]{1,14}$/D', $amount)) {
                    throw new \InvalidArgumentException('Use explicit nonnegative amounts in minor units');
                }
            }
            $rows[] = $row;
        }
        if (!$rows) {
            throw new \InvalidArgumentException('Empty cost file');
        }
        Db::query('START TRANSACTION');
        try {
            $where = ' WHERE idsite=? AND day=?';
            $status = Db::fetchOne(
                'SELECT status FROM ' . ShopLocal::coverage() . $where . ' FOR UPDATE',
                [$site,$day]
            );
            if ($status !== 'complete') {
                throw new \RuntimeException('Expected complete Shopify coverage');
            }
            Db::query('DELETE FROM ' . self::table() . $where, [$site,$day]);
            foreach ($rows as $row) {
                $result = Db::query(
                    'INSERT INTO ' . self::table() .
                    ' SELECT idsite,day,order_id,line_id,product,variant,currency,gross,discount,refund,?,?,?,?,?
                    FROM ' . ShopLocal::lines() . $where . ' AND order_id=? AND line_id=? AND currency=?',
                    [...array_slice($row, 3),$site,$day,$row[0],$row[1],$row[2]]
                );
                if (!Db::get()->rowCount($result)) {
                    throw new \RuntimeException('No matching Shopify line and currency');
                }
            }
            Db::query('COMMIT');
        } catch (\Throwable $e) {
            Db::query('ROLLBACK');
            throw $e;
        }
    }

    public static function report(int $site, string $start, string $end): array
    {
        return Db::fetchAll('SELECT s.day,s.product,s.currency,COUNT(*) AS line_count,COUNT(c.line_id) AS matched,
            SUM(s.gross-s.discount-s.refund) AS net,
            CASE WHEN COUNT(*)=COUNT(c.line_id)
                THEN SUM(s.gross-s.discount-s.refund-c.cogs-c.shipping-c.fees-c.tax-c.ads) END AS contribution
            FROM ' . ShopLocal::lines() . ' s
            JOIN ' . ShopLocal::coverage() . ' d ON d.idsite=s.idsite AND d.day=s.day AND d.status="complete"
            LEFT JOIN ' . self::table() . ' c ON c.idsite=s.idsite AND c.day=s.day AND c.order_id=s.order_id
                AND c.line_id=s.line_id AND c.product=s.product AND c.variant=s.variant AND c.currency=s.currency
                AND c.gross=s.gross AND c.discount=s.discount AND c.refund=s.refund
            WHERE s.idsite=? AND s.day BETWEEN ? AND ?
            GROUP BY s.day,s.product,s.currency
            ORDER BY s.day DESC,s.product,s.currency LIMIT 500', [$site,$start,$end]);
    }
}
