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
        $site = (int)$this->getInput()->getArgument('site');
        \Piwik\Site::getNameFor($site);
        $rows = json_decode(stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($rows) || !$rows) {
            throw new \InvalidArgumentException('Expected non-empty JSON list');
        }
        foreach ($rows as $row) {
            if (!is_array($row) || count($row)!==5 ||
                !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $row[0]) ||
                date('Y-m-d',strtotime($row[0])) !== $row[0] ||
                !preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $row[1]) ||
                !preg_match('/^[A-Z]{3}$/D', $row[2]) ||
                !is_int($row[3]) || $row[3]<0 || !is_int($row[4])) {
                throw new \InvalidArgumentException('Invalid daily snapshot');
            }
        }
        Db::query('START TRANSACTION');
        try {
            foreach ($rows as $row) {
                Db::query('INSERT INTO '.ShopLocal::table().' (idsite,day,product,currency,orders,net,imported_at)
                    VALUES (?,?,?,?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE orders=VALUES(orders), net=VALUES(net), imported_at=UTC_TIMESTAMP()',
                    array_merge([$site],$row));
            }
            Db::query('COMMIT');
        } catch (\Throwable $e) {
            Db::query('ROLLBACK');
            throw $e;
        }
        return 0;
    }
}
