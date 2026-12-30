<?php

use Piwik\Db;
use Piwik\Plugins\ShopLocal\Observations;
use Piwik\Plugins\ShopLocal\Collection;

define('PIWIK_DOCUMENT_ROOT', getcwd());
define('PIWIK_INCLUDE_PATH', getcwd());
require 'core/bootstrap.php';
(new Piwik\Application\Environment('cli'))->init();
use Piwik\Plugins\ShopLocal\GaDetails;

$day = '2024-01-08';
foreach (GaDetails::SOURCES as $source) {
    $args = [1,$source,$day];
    $where = ' WHERE idsite=? AND source=? AND day=?';
    $table = Observations::table();
    $log = Observations::batches();
    foreach ([$table,$log] as $name) {
        if (Db::fetchOne("SELECT COUNT(*) FROM $name$where", $args)) {
            throw new RuntimeException('Requires empty demo dates');
        }
    }
    $fixture = static function ($request) {
        $key = $request['offset'];
        return ['dimensionHeaders'=>$request['dimensions'],'metricHeaders'=>$request['metrics'],
            'metadata'=>['currencyCode'=>'EUR','timeZone'=>'Europe/Sofia'],'rowCount'=>2,
            'rows'=>[['dimensionValues'=>array_fill(0,count($request['dimensions']),['value'=>"demo$key"]),
                'metricValues'=>array_map(fn($m)=>['value'=>$m['name']==='keyEvents'?'0.25':'2'],$request['metrics'])]]];
    };
    try {
        for ($i=0;$i<2;$i++) {
            if (GaDetails::capture(1,$source,$day,$fixture)!==2) {
                throw new RuntimeException('Unexpected count');
            }
        }
        foreach (['duplicate','loss','partial','sample'] as $fault) {
            try {
                GaDetails::capture(1,$source,$day,static function ($request) use ($fixture,$fault) {
                    $page=$fixture($request);
                    if ($request['offset']==='1') {
                        if ($fault==='duplicate') $page=$fixture(['offset'=>'0']+$request);
                        if ($fault==='loss') $page['metadata']['dataLossFromOtherRow']=true;
                        if ($fault==='partial') $page['rows']=[];
                        if ($fault==='sample') $page['metadata']['samplingMetadatas']=[['samplesReadCount'=>'1']];
                    }
                    return $page;
                });
                throw new RuntimeException('Accepted bad page');
            } catch (UnexpectedValueException $expected) {
            }
        }
        $rows=Db::fetchAll("SELECT payload FROM $table$where",$args);
        $payload=json_decode($rows[0]['payload'],true);
        if (count($rows)!==2 || ($source!=='gaitems' && $payload['keyEvents']!=='0.25')) {
            throw new RuntimeException('Lost GA4 data');
        }
    } finally {
        foreach ([$table,$log] as $name) Db::query("DELETE FROM $name$where",$args);
    }
}
echo "OK: GA4 detail pagination, replay, fractional conversions and rejected incomplete reports\n";
