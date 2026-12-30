<?php
define('PIWIK_DOCUMENT_ROOT', getcwd());
define('PIWIK_INCLUDE_PATH', getcwd());
require 'core/bootstrap.php';
(new Piwik\Application\Environment('cli'))->init();
$rows = Piwik\Plugins\ShopLocal\Costs::report(1, '2024-01-08', '2024-01-08');
if (count($rows) !== 2 || $rows[0]['currency'] !== 'EUR' || (int)$rows[0]['matched'] !== 1
    || $rows[0]['contribution'] !== null) {
    throw new RuntimeException('Changed refund must suppress the entire product margin');
}
echo "OK: revised refund suppresses stale margin\n";
