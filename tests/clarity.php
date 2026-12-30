<?php

use Piwik\Db;
use Piwik\Plugins\ShopLocal\Clarity;
use Piwik\Plugins\ShopLocal\ShopLocal;

define('PIWIK_DOCUMENT_ROOT', getcwd());
define('PIWIK_INCLUDE_PATH', getcwd());
require 'core/bootstrap.php';
(new Piwik\Application\Environment('cli'))->init();

function verify($condition)
{
    if (!$condition) {
        throw new RuntimeException('Unexpected Clarity result');
    }
}

$traffic = ['metricName' => 'Traffic','information' => [['totalSessionCount' => '42']]];
verify(Clarity::parse(json_encode([$traffic])) === ['received',42]);
$other = ['metricName' => 'Other','information' => array_fill(0, 999, [])];
verify(Clarity::parse(json_encode([$traffic,$other])) === ['possibly_truncated',null]);
Db::query('START TRANSACTION');
try {
    $calls = 0;
    $fetch = function () use (&$calls, $traffic) {
        $calls++;
        return Clarity::parse(json_encode([$traffic]));
    };
    Clarity::run(987650, $fetch);
    Clarity::run(987650, $fetch);
    Clarity::run(987651, static fn() => Clarity::parse('[]'));
    verify($calls === 1);
    verify((int)Db::fetchOne('SELECT sessions FROM ' . ShopLocal::clarity() . ' WHERE idsite=987650') === 42);
    verify(Db::fetchOne('SELECT status FROM ' . ShopLocal::clarity() . ' WHERE idsite=987651') === 'import_error');
} finally {
    Db::query('ROLLBACK');
}
echo "Clarity offline checks passed\n";
