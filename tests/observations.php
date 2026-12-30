<?php

use Piwik\Db;
use Piwik\Plugins\ShopLocal\Observations;
use Piwik\Plugins\ShopLocal\Collection;

define('PIWIK_DOCUMENT_ROOT', getcwd());
define('PIWIK_INCLUDE_PATH', getcwd());
require 'core/bootstrap.php';
(new Piwik\Application\Environment('cli'))->init();
Piwik\Plugin\Manager::getInstance()->loadActivatedPlugins();

function guardObservation($ok)
{
    if (!$ok) {
        throw new RuntimeException('Unexpected Shopify observation');
    }
}

function pageOf(array $nodes, bool $more = false)
{
    return ['pageInfo'=>['hasNextPage'=>$more, 'endCursor'=>'second'],'nodes'=>$nodes];
}

function responseFor($node)
{
    return ['data'=>['items'=>pageOf([$node])]];
}

function gid($type, $id = '90071992547409930')
{
    return ['id'=>"gid://shopify/$type/$id"];
}

Piwik\Access::doAsSuperUser(function () {
    $tables = [Observations::table(), Observations::batches()];
    foreach ($tables as $table) {
        guardObservation(!Db::fetchOne("SELECT COUNT(*) FROM $table WHERE idsite=1"));
    }
    $now = gmdate('c');
    $money = ['shopMoney'=>['amount'=>'50.10','currencyCode'=>'EUR']];
    $nodes = [
        'products'=>gid('Product')+['handle'=>'shirt','onlineStoreUrl'=>'https://example.org/products/shirt?token=private#x',
            'collections'=>pageOf([gid('Collection')+['title'=>'Sale','handle'=>'sale']])],
        'locations'=>gid('ProductVariant')+['product'=>gid('Product'),'inventoryItem'=>['tracked'=>true,
            'inventoryLevels'=>pageOf([['location'=>gid('Location'),'quantities'=>[
                ['name'=>'available','quantity'=>-2],['name'=>'incoming','quantity'=>10],
            ]]])]],
        'checkouts'=>gid('AbandonedCheckout')+['createdAt'=>$now,'updatedAt'=>$now,'completedAt'=>null,
            'totalPriceSet'=>$money,'email'=>'private','abandonedCheckoutUrl'=>'private',
            'lineItems'=>pageOf([['product'=>gid('Product'),'variant'=>null,'quantity'=>2]])],
        'returns'=>gid('Order')+['test'=>false,'updatedAt'=>$now,'cancelledAt'=>null,
            'displayFinancialStatus'=>'REFUNDED','displayFulfillmentStatus'=>'FULFILLED',
            'returns'=>pageOf([gid('Return')+['createdAt'=>$now,'status'=>'CLOSED','totalQuantity'=>2]]),
            'refunds'=>[gid('Refund')+['createdAt'=>$now,'totalRefundedSet'=>$money]]],
    ];
    try {
        foreach ($nodes as $source=>$node) {
            for ($i=0; $i<2; $i++) {
                guardObservation(Observations::capture(1, $source, static fn($vars)=>responseFor($node))===1);
            }
            $data = Db::fetchAll('SELECT entity,payload FROM '.Observations::table().' WHERE idsite=1 AND source=?', [$source]);
            guardObservation(count($data)===1 && $data[0]['entity']==='90071992547409930');
            guardObservation(!str_contains($data[0]['payload'], 'private'));
            $payload = json_decode($data[0]['payload'],true);
            guardObservation(match ($source) {
                'products'=>$payload['url']==='https://example.org/products/shirt' && $payload['collections'][0]['title']==='Sale',
                'locations'=>$payload['levels'][0]['available']===-2 && $payload['levels'][0]['incoming']===10,
                'checkouts'=>$payload['lines'][0]['variant']===null && $payload['lines'][0]['quantity']===2,
                'returns'=>$payload['returns'][0]['quantity']===2 && $payload['refunds'][0]['total']['amount']==='50.10',
            });
        }
        $partial = $nodes['products'];
        $partial['collections']=pageOf([],true);
        try {
            Observations::capture(1,'products',static fn($vars)=>responseFor($partial));
            throw new LogicException('Incomplete collections accepted');
        } catch (UnexpectedValueException $e) {
            guardObservation(str_contains($e->getMessage(), 'Incomplete'));
        }
        guardObservation((int)Db::fetchOne('SELECT COUNT(*) FROM '.Observations::table().' WHERE idsite=1')===4);
        guardObservation(Observations::capture(1,'checkouts',static fn($vars)=>['data'=>['items'=>pageOf([])]])===0);
        guardObservation((int)Db::fetchOne('SELECT COUNT(*) FROM '.Observations::batches().
            ' WHERE idsite=1 AND records=0')===1);
        // 22:30 UTC on Jan 14 is already Jan 15 at the Pilot site in Sofia.
        Db::query('START TRANSACTION');
        try {
            $batch = 'INSERT INTO '.Observations::batches().' (idsite,source,day,captured_utc,records)
                VALUES (?,?,?,UTC_TIMESTAMP(),0)';
            foreach (Observations::SOURCES as $source) {
                Db::query($batch,[1,$source,'2024-01-11']);
                Db::query($batch,[1,$source,'2024-01-13']);
                Db::query($batch,[2,$source,'2024-01-12']);
            }
            $instant = (new DateTimeImmutable('2024-01-14 22:30:00 UTC'))
                ->setTimezone(new DateTimeZone(Piwik\Site::getTimezoneFor(1)));
            $gaps = Collection::gaps(1,$instant);
            foreach (Observations::SOURCES as $source) {
                guardObservation($gaps[$source] === ['2024-01-12','2024-01-14']);
            }
            Db::query($batch,[1,'products','2023-12-01']);
            $dates = Collection::gaps(1,$instant)['products'];
            guardObservation(count($dates) === 12 && $dates[0] === '2024-01-01');
        } finally {
            Db::query('ROLLBACK');
        }
        putenv('SHOPLOCAL_LOCATIONS_ENABLED_1=1');
        putenv('SHOPLOCAL_SHOPIFY_TOKEN_1');
        [$enabled,$missing]=Collection::config(1,'locations');
        guardObservation($enabled && in_array('SHOPLOCAL_SHOPIFY_TOKEN_1',$missing,true));
    } finally {
        foreach ($tables as $table) {
            Db::query("DELETE FROM $table WHERE idsite=1");
        }
    }
});
echo "OK: membership, URL stripping, location stock, checkout privacy, refunds, replay and partial batches\n";
