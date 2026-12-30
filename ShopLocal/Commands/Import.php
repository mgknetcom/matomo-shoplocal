<?php

namespace Piwik\Plugins\ShopLocal\Commands;

use Piwik\Plugins\ShopLocal\ShopLocal;
use Piwik\Db;

class Import extends \Piwik\Plugin\ConsoleCommand
{
    protected function configure()
    {
        $this->setName('shoplocal:import');
        $this->setDescription('Read daily product snapshots as JSON from stdin');
        $this->addRequiredArgument('site', 'Matomo site ID');
    }

    protected function doExecute(): int
    {
        $site = filter_var($this->getInput()->getArgument('site'), FILTER_VALIDATE_INT);
        if (!$site || $site < 1) {
            throw new \InvalidArgumentException('Expected a positive site ID');
        }
        \Piwik\Site::getNameFor($site);
        $rows = json_decode(stream_get_contents(STDIN), false, 16, JSON_THROW_ON_ERROR);
        $day = null;
        $status = 'partial';
        if (is_object($rows)) {
            $day = $rows->day ?? '';
            $status = $rows->status ?? '';
            $rows = $rows->rows ?? null;
            if (
                !is_string($day) || !preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $day)
                || date('Y-m-d', strtotime($day)) !== $day
                || !in_array($status, ['complete','partial','failed','missing'], true)
                || ($status !== 'complete' && $rows !== [])
            ) {
                throw new \InvalidArgumentException('Invalid daily coverage declaration');
            }
        }
        if (!is_array($rows) || (!$rows && $day === null)) {
            throw new \InvalidArgumentException('Expected non-empty JSON list');
        }
        foreach ($rows as $row) {
            if (
                !is_array($row) || count($row) !== 5 || ($day !== null && $row[0] !== $day) ||
                !is_string($row[0]) || !is_string($row[1]) || !is_string($row[2]) ||
                !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $row[0]) ||
                ((int)substr($row[0], 0, 4) < 1000 ||
                    !checkdate((int)substr($row[0], 5, 2), (int)substr($row[0], 8, 2), (int)substr($row[0], 0, 4))) ||
                !preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $row[1]) ||
                !preg_match('/^[A-Z]{3}$/D', $row[2]) ||
                !is_int($row[3]) || $row[3] < 0 || $row[3] > 4294967295 || !is_int($row[4])
            ) {
                throw new \InvalidArgumentException('Invalid daily snapshot');
            }
        }
        Db::query('START TRANSACTION');
        try {
            $days = $day === null ? array_unique(array_column($rows, 0)) : [$day];
            sort($days);
            foreach ($days as $key) {
                Db::query('INSERT INTO ' . ShopLocal::coverage() . ' (idsite,day,status,updated_utc)
                    VALUES (?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE
                    status=VALUES(status),updated_utc=UTC_TIMESTAMP()', [$site,$key,$status]);
                if (
                    Db::fetchOne('SELECT COUNT(*) FROM ' . ShopLocal::lines() .
                    ' WHERE idsite=? AND day=?', [$site,$key])
                ) {
                    throw new \RuntimeException('Use shoplocal:shopify to revise an existing Shopify day');
                }
                \Piwik\Plugins\ShopLocal\Monitor::mark($site, $key, false);
            }
            if ($status === 'complete') {
                Db::query('DELETE FROM ' . ShopLocal::table() . ' WHERE idsite=? AND day=?', [$site,$day]);
            }
            foreach ($rows as $row) {
                Db::query(
                    'INSERT INTO ' . ShopLocal::table() . ' (idsite,day,product,currency,orders,net,imported_at)
                    VALUES (?,?,?,?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE
                    orders=VALUES(orders), net=VALUES(net), imported_at=UTC_TIMESTAMP()',
                    array_merge([$site], $row)
                );
            }
            Db::query('COMMIT');
        } catch (\Throwable $e) {
            Db::query('ROLLBACK');
            throw $e;
        }
        return 0;
    }
}
