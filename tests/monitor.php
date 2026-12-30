<?php

use Piwik\Db;
use Piwik\Plugins\ShopLocal\Customers;
use Piwik\Plugins\ShopLocal\Forecast;
use Piwik\Plugins\ShopLocal\Monitor;
use Piwik\Plugins\ShopLocal\ShopLocal;

define('PIWIK_DOCUMENT_ROOT', getcwd());
define('PIWIK_INCLUDE_PATH', getcwd());
require 'core/bootstrap.php';
(new Piwik\Application\Environment('cli'))->init();

function checkResult($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$site = 987654;
$tables = [Monitor::dates(),Monitor::table(),ShopLocal::coverage(),ShopLocal::lines(),Customers::table()];
foreach ($tables as $table) {
    checkResult(!Db::fetchOne("SELECT COUNT(*) FROM $table WHERE idsite=?", [$site]), 'Test site must be unused');
}
function dayAgo($age)
{
    return (new DateTimeImmutable('2024-01-31'))->modify("-$age days")->format('Y-m-d');
}

function sale($buyer, $age, $amount)
{
    global $site;
    $order = "$buyer-$age";
    Db::query('INSERT INTO ' . ShopLocal::lines() . ' VALUES (?,?,?,1,"X","V","EUR",?,0,0,NULL,NULL)',
        [$site,dayAgo($age),$order,$amount]);
    Db::query('INSERT INTO ' . Customers::table() . ' VALUES (?,?,UNHEX(?))',
        [$site,$order,str_pad(dechex($buyer), 64, '0', STR_PAD_LEFT)]);
}

try {
    for ($i = 0; $i < 210; $i++) {
        Monitor::mark($site, dayAgo($i), true);
        Db::query('INSERT INTO ' . ShopLocal::coverage() . ' VALUES (?,?,"complete",UTC_TIMESTAMP())', [$site,dayAgo($i)]);
    }
    for ($i = 1; $i <= 20; $i++) {
        sale($i, 180, 100);
        if ($i <= 10) {
            sale($i, 150, 200);
            sale(100 + $i, 90, 100);
            sale(100 + $i, 45, 300);
            sale(200 + $i, 9, 100);
        }
    }
    $report = Forecast::report($site, dayAgo(0));
    $row = $report['segments'][0];
    checkResult($row['train'] === 20 && $row['test'] === 10 && $row['buyers'] === 10, 'Temporal partition');
    checkResult($row['value'] == 166.67 && $row['risk'] === '33.3%', 'Pooled prediction');
    checkResult($row['error'] == 200 && $row['gap'] == 50, 'Held-out error');
    checkResult(Forecast::report($site + 1, dayAgo(0))['segments'] === [], 'Site isolation');
    Monitor::refresh($site, dayAgo(0));
    Monitor::refresh($site, dayAgo(0));
    $alerts = static fn() => Db::fetchAll('SELECT signal_key FROM ' . Monitor::table() . ' WHERE idsite=?', [$site]);
    checkResult($alerts() === [['signal_key' => 'SalesDrop:EUR']], 'Single active drop');
    Monitor::mark($site, dayAgo(1), false);
    Monitor::refresh($site, dayAgo(0));
    checkResult($alerts() === [['signal_key' => 'CoverageGap']], 'Suppress drops on failed refresh');
    checkResult(Forecast::report($site, dayAgo(0))['segments'][0]['value'] === null, 'Suppress forecast on gap');
    Monitor::mark($site, dayAgo(1), true);
    sale(500, 0, 1000);
    Monitor::refresh($site, dayAgo(0));
    checkResult(!$alerts(), 'Resolved alert');
    Db::query('DELETE FROM ' . Customers::table() . ' WHERE idsite=? AND order_id="500-0"', [$site]);
    checkResult(Forecast::report($site, dayAgo(0))['segments'][0]['risk'] === null, 'Missing links');
    echo "OK: forecasts, holdout errors, coverage suppression, isolated and resolved alerts\n";
} finally {
    foreach ($tables as $table) {
        Db::query("DELETE FROM $table WHERE idsite=?", [$site]);
    }
}
