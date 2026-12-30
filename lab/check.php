<?php
use Piwik\Db;
use Piwik\Plugins\ShopLocal\{Collection,Observations,ShopLocal,Reports};
if (PHP_SAPI !== 'cli' || !is_file('config/.shoplocal-synthetic')) exit(1);
define('PIWIK_DOCUMENT_ROOT',getcwd());
define('PIWIK_INCLUDE_PATH',getcwd());
require 'core/bootstrap.php';
(new Piwik\Application\Environment('cli'))->init();
Piwik\Access::getInstance()->setSuperUserAccess(true);
$day=(new DateTimeImmutable('yesterday',new DateTimeZone(Piwik\Site::getTimezoneFor(1))))->format('Y-m-d');
$date=gmdate('Y-m-d',time()-4*86400);
foreach ([
    [Collection::table(),'status="received" AND success_utc>=UTC_TIMESTAMP()-INTERVAL 2 HOUR',[],count(Collection::SOURCES)],
    [ShopLocal::lines(),'day=?',[$day],1],
    [Reports::table(),'day=? AND status="received"',[$date],4],
    [Observations::batches(),'day=? AND records=1',[$date],count(Collection::DETAILS)],
    [Observations::table(),'day=?',[$date],count(Collection::DETAILS)],
] as [$table,$where,$args,$expected]) {
    $count=(int)Db::fetchOne("SELECT COUNT(*) FROM $table WHERE idsite=1 AND $where",$args);
    if ($count!==$expected) throw new RuntimeException("Unexpected row count in $table");
}
echo "OK: all imports fresh, one sales line, four totals and one batch per calendar breakdown\n";
