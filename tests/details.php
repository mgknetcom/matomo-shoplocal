<?php

use Piwik\Db;
use Piwik\Plugins\ShopLocal\Observations;
use Piwik\Plugins\ShopLocal\Collection;

define('PIWIK_DOCUMENT_ROOT', getcwd());
define('PIWIK_INCLUDE_PATH', getcwd());
require 'core/bootstrap.php';
(new Piwik\Application\Environment('cli'))->init();
use Piwik\Plugins\ShopLocal\SearchDetails;
use Piwik\Plugins\ShopLocal\AdDetails;
use Piwik\Plugins\ShopLocal\Clarity;

$day='2024-01-08';
function checkDetails($source,$run,$expected) {
    global $day;
    $args=[1,$source,$day];
    $where=' WHERE idsite=? AND source=? AND day=?';
    $tables=[Observations::table(),Observations::batches()];
    foreach ($tables as $table) {
        if (Db::fetchOne("SELECT COUNT(*) FROM $table$where",$args)) throw new RuntimeException('Requires empty demo dates');
    }
    try {
        $run(false);
        $run(false);
        try {
            $run(true);
            throw new RuntimeException('Bad data accepted');
        } catch (UnexpectedValueException $error) {}
        $values=Db::fetchAll("SELECT payload FROM $tables[0]$where",$args);
        $json=json_encode($values,JSON_UNESCAPED_SLASHES);
        if (count($values)!==$expected || str_contains($json,'SECRET')) throw new RuntimeException('Bad batch');
    } finally {
        foreach ($tables as $table) Db::query("DELETE FROM $table$where",$args);
    }
}
foreach (SearchDetails::SOURCES as $source) {
    checkDetails($source,function($bad) use ($day,$source) {
        SearchDetails::capture(1,$source,$day,function($request) use ($bad) {
            $keys=array_map(fn($name)=>$name==='page'?'https://example.test/a?token=SECRET':$name,$request['dimensions']);
            $row=['keys'=>$keys,'clicks'=>1,'impressions'=>2,'ctr'=>0.5,'position'=>1.2];
            return ['rows'=>$bad?[$row,$row]:[$row]];
        });
    },1);
}
echo "OK: search dimensions, replay, URL filtering and duplicate rejection\n";
foreach (AdDetails::SOURCES as $source) {
    $meta=AdDetails::provider($source)==='meta';
    putenv('SHOPLOCAL_'.strtoupper(AdDetails::provider($source)).'_ID_1=45');
    checkDetails($source,function($bad) use ($day,$source,$meta) {
        AdDetails::capture(1,$source,$day,function($cursor) use ($day,$bad,$meta) {
            $id=$cursor===''?'1':'2';
            $base=['clicks'=>'2','impressions'=>'20'];
            $account=$bad && $cursor!==''?'46':'45';
            if ($meta) {
                return ['data'=>[$base+['account_id'=>$account,'account_currency'=>'EUR','date_start'=>$day,
                    'date_stop'=>$day,'spend'=>'1.05','campaign_id'=>$id,'adset_id'=>'4','ad_id'=>'7',
                    'actions'=>[['action_type'=>'purchase','value'=>'2']]]],
                    'paging'=>$cursor===''?['next'=>'SECRET','cursors'=>['after'=>'next']]:[]];
            }
            return ['results'=>[['customer'=>['id'=>$account,'currencyCode'=>'EUR'],'campaign'=>['id'=>$id],
                'adGroup'=>['id'=>'4'],'adGroupAd'=>['ad'=>['id'=>'7']],'segments'=>['date'=>$day],
                'metrics'=>$base+['costMicros'=>'100000','conversions'=>'1.5','conversionsValue'=>'43.3']]],
                'nextPageToken'=>$cursor===''?'next':''];
        });
    },2);
}
echo "OK: ad campaigns, groups, ads, pagination and mismatched account rollback\n";
$day=gmdate('Y-m-d');
foreach (Clarity::GROUPS as $source=>$dim) {
    checkDetails($source,function($bad) use ($source,$dim) {
        $row=[$dim=>'sample','totalSessionCount'=>'2','URL'=>'SECRET','PagesPerSessionPercentage'=>1.4];
        Clarity::details(1,$source,[['metricName'=>'Traffic','information'=>$bad?[$row,$row]:[$row]]]);
    },1);
}
echo "OK: Clarity dimensions and field filtering\n";
$day='2024-01-08';
checkDetails('gscpages',function($bad) use ($day) {
    if ($bad) throw new UnexpectedValueException();
    SearchDetails::capture(1,'gscpages',$day,fn()=>['rows'=>[],'responseAggregationType'=>'byPage']);
    $gaps=Collection::gaps(1,new DateTimeImmutable('2024-01-14',new DateTimeZone('UTC')));
    if (($gaps['gscpages']??[])!==['2024-01-09','2024-01-10']) throw new RuntimeException('Wrong gaps');
},0);
echo "OK: empty search report counts as covered and missing dates stay visible\n";
