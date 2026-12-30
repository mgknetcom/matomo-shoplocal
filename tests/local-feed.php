<?php

use Piwik\Db;
use Piwik\Plugins\ShopLocal\Observations;
use Piwik\Plugins\ShopLocal\Collection;

define('PIWIK_DOCUMENT_ROOT', getcwd());
define('PIWIK_INCLUDE_PATH', getcwd());
require 'core/bootstrap.php';
(new Piwik\Application\Environment('cli'))->init();
use Piwik\Plugins\ShopLocal\LocalFeed;

Piwik\Access::getInstance()->setSuperUserAccess(true);
$base=sys_get_temp_dir().'/shoplocal-'.bin2hex(random_bytes(12));
mkdir("$base/1",0700,true);
putenv("SHOPLOCAL_FEEDS_ROOT_1=$base");
$files=json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR);
try {
    foreach (LocalFeed::SOURCES as $name) {
        $date=$name==='journey'?'2024-01-18':'2024-01-08';
        $today=(new DateTimeImmutable($date))->modify('+1 day');
        $path="$base/1/$name-$date.".($name==='journey'?'json':'csv');
        putenv('SHOPLOCAL_'.strtoupper($name).'_ENABLED_1=1');
        if (Collection::config(1,$name)!==[true,[]]) throw new RuntimeException('Invalid config');
        file_put_contents($path,$files[$name]);
        LocalFeed::collect(1,$name,$today);
        LocalFeed::collect(1,$name,$today);
        unlink($path);
        symlink('/dev/null',$path);
        try {
            LocalFeed::collect(1,$name,$today);
            throw new LogicException('Accepted a symlink');
        } catch (RuntimeException $expected) {}
        unlink($path);
    }
} finally {
    foreach (glob("$base/1/*") as $file) unlink($file);
    rmdir("$base/1");
    rmdir($base);
}
echo "OK: four local feeds, replay, site directory and symlink rejection\n";
