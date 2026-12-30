<?php
// Synthetic Docker project only. This file must never ship in the plugin ZIP.
use Piwik\Plugins\ShopLocal\{AdDetails,Catalog,Clarity,Collection,GaDetails,LocalFeed,Observations,Reports,SearchDetails,Shopify};
use Piwik\Db;

if (PHP_SAPI !== 'cli' || !is_file('config/.shoplocal-synthetic')) {
    exit(1);
}
define('PIWIK_DOCUMENT_ROOT',getcwd());
define('PIWIK_INCLUDE_PATH',getcwd());
require 'core/bootstrap.php';
(new Piwik\Application\Environment('cli'))->init();
Piwik\Access::getInstance()->setSuperUserAccess(true);
if (Piwik\Site::getNameFor(1)!=='Pilot' || Piwik\Site::getMainUrlFor(1)!=='https://shop.invalid') {
    throw new RuntimeException('Expected an isolated Pilot site');
}
if (!Db::fetchOne("SELECT GET_LOCK('shoplocal_synthetic',0)")) {
    throw new RuntimeException('Collection already in progress');
}
$today = new DateTimeImmutable('today',new DateTimeZone(Piwik\Site::getTimezoneFor(1)));
$day = $today->modify('-1 day')->format('Y-m-d');
$reportDay = gmdate('Y-m-d',time()-4*86400);
$stamp = gmdate('c');
$done = [];
function recordDemo(string $source): void {
    global $done;
    Db::query('INSERT INTO '.Collection::table().' VALUES (1,?,"received",UTC_TIMESTAMP(),UTC_TIMESTAMP())
        ON DUPLICATE KEY UPDATE status="received",attempted_utc=UTC_TIMESTAMP(),success_utc=UTC_TIMESTAMP()',[$source]);
    $done[]=$source;
}
function demoPage($node) {
    return ['nodes'=>[$node],'pageInfo'=>['hasNextPage'=>false,'endCursor'=>null]];
}
function demoId($type,$id='100') {
    return ['id'=>"gid://shopify/$type/$id"];
}
$order=str_replace('-','',$day);
$price=1000+(int)$today->format('d')*10;
Shopify::replace(1,$day,[[$day,$order,'10','88','100','EUR',(string)$price,'0','0','1','1']]);
recordDemo('shopify');
$folder='/tmp/feeds/1';
if (!is_dir($folder)) mkdir($folder,0700,true);
putenv('SHOPLOCAL_FEEDS_ROOT_1=/tmp/feeds');
$journey=['day'=>$day,'sessions'=>[['id'=>'demo'.$order,'events'=>[
    ['a','view','88'],['b','cart','88'],['c','checkout','88'],['d','order',$order],
]]]];
$files=[
    'journey'=>json_encode($journey),
    'inventory'=>"day,product,variant,currency,price,stock,sold,lead_days,minimum\n$day,88,100,EUR,$price,22,1,3,12\n",
    'costs'=>"order_id,line_id,currency,cogs,shipping,fees,tax,ads\n$order,10,EUR,500,60,30,120,90\n",
    'customers'=>"order_id,customer_key\n$order,".str_repeat('a',64)."\n",
];
foreach ($files as $name=>$body) {
    $file="$folder/$name-$day.".($name==='journey'?'json':'csv');
    file_put_contents($file,$body);
    try {
        LocalFeed::collect(1,$name,$today);
    } finally {
        unlink($file);
    }
    recordDemo($name);
}
$product=demoId('Product','88');
$variant=demoId('ProductVariant');
$item=$variant+['sku'=>'BLUE','title'=>'Blue','price'=>sprintf('%.2f',$price/100),'compareAtPrice'=>null,
    'inventoryQuantity'=>22,'product'=>$product+['title'=>'Blue shirt','handle'=>'shirt','status'=>'ACTIVE']];
Catalog::capture(1,fn()=>['data'=>['shop'=>['currencyCode'=>'EUR'],'productVariants'=>demoPage($item)]]);
recordDemo('catalog');
$money=['shopMoney'=>['amount'=>'10.00','currencyCode'=>'EUR']];
$nodes=[
    'products'=>$product+['handle'=>'shirt','onlineStoreUrl'=>'https://shop.invalid/products/shirt',
        'collections'=>demoPage(demoId('Collection')+['title'=>'Sale','handle'=>'sale'])],
    'locations'=>$variant+['product'=>$product,'inventoryItem'=>['tracked'=>true,
        'inventoryLevels'=>demoPage(['location'=>demoId('Location'),'quantities'=>[['name'=>'available','quantity'=>22]]])]],
    'checkouts'=>demoId('AbandonedCheckout')+['createdAt'=>$stamp,'updatedAt'=>$stamp,'completedAt'=>null,
        'totalPriceSet'=>$money,'lineItems'=>demoPage(['product'=>$product,'variant'=>$variant,'quantity'=>1])],
    'returns'=>demoId('Order')+['test'=>false,'updatedAt'=>$stamp,'cancelledAt'=>null,
        'displayFinancialStatus'=>'REFUNDED','displayFulfillmentStatus'=>'FULFILLED',
        'returns'=>demoPage(demoId('Return')+['createdAt'=>$stamp,'status'=>'CLOSED','totalQuantity'=>1]),
        'refunds'=>[demoId('Refund')+['createdAt'=>$stamp,'totalRefundedSet'=>$money]]],
];
foreach ($nodes as $source=>$node) {
    Observations::capture(1,$source,fn()=>['data'=>['items'=>demoPage($node)]]);
    recordDemo($source);
}
foreach (Reports::SOURCES as $source) {
    $fixtures[$source]=json_decode(str_replace('2024-01-08',$reportDay,file_get_contents("/fixtures/$source.json")),true);
    Reports::sync(1,$source,$reportDay,$fixtures[$source]);
    recordDemo($source);
}
foreach (AdDetails::SOURCES as $source) {
    $provider=AdDetails::provider($source);
    $fixture=$fixtures[$provider];
    if ($provider==='meta') {
        $fixture['data'][0]+=['campaign_id'=>'11','campaign_name'=>'Demo','adset_id'=>'12','ad_id'=>'13'];
    } else {
        $fixture['results'][0]+=['campaign'=>['id'=>'11','name'=>'Demo'],'adGroup'=>['id'=>'12'],'adGroupAd'=>['ad'=>['id'=>'13']]];
        $fixture['results'][0]['metrics']+=['conversions'=>'1','conversionsValue'=>'12'];
    }
    AdDetails::capture(1,$source,$reportDay,fn()=>$fixture);
    recordDemo($source);
}
foreach (GaDetails::SOURCES as $source) {
    GaDetails::capture(1,$source,$reportDay,fn($r)=>[
        'dimensionHeaders'=>$r['dimensions'],'metricHeaders'=>$r['metrics'],'rowCount'=>1,
        'metadata'=>['currencyCode'=>'EUR','timeZone'=>'Europe/Sofia'],
        'rows'=>[['dimensionValues'=>array_map(fn($d)=>['value'=>$d['name']==='itemId'?'88':'demo'],$r['dimensions']),
            'metricValues'=>array_fill(0,count($r['metrics']),['value'=>'1'])]],
    ]);
    recordDemo($source);
}
foreach (SearchDetails::SOURCES as $source) {
    SearchDetails::capture(1,$source,$reportDay,fn($r)=>['rows'=>[[
        'keys'=>array_map(fn($d)=>$d==='page'?'https://shop.invalid/products/shirt':'demo',$r['dimensions']),
        'clicks'=>12,'impressions'=>200,'ctr'=>0.06,'position'=>7.25,
    ]]]);
    recordDemo($source);
}
$traffic=['metricName'=>'Traffic','information'=>[['totalSessionCount'=>'42']]];
$status=Clarity::run(1,fn()=>Clarity::parse(json_encode([$traffic])));
if (!in_array($status,['received','already_received'],true)) throw new RuntimeException('Clarity import failed');
recordDemo('clarity');
foreach (Clarity::GROUPS as $source=>$dimension) {
    $group=$traffic;
    $group['information'][0][$dimension]='demo';
    Clarity::details(1,$source,[$group]);
    recordDemo($source);
}
if (array_diff(Collection::SOURCES,$done)) throw new RuntimeException('Incomplete run');
echo gmdate('c').' Synthetic imports '.count($done).'/'.count(Collection::SOURCES)." sales=$day reports=$reportDay\n";
