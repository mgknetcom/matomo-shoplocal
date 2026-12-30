<?php

use Piwik\Db;
use Piwik\Plugins\ShopLocal\Catalog;
use Piwik\Plugins\ShopLocal\Collection;

define('PIWIK_DOCUMENT_ROOT', getcwd());
define('PIWIK_INCLUDE_PATH', getcwd());
require 'core/bootstrap.php';
(new Piwik\Application\Environment('cli'))->init();
Piwik\Plugin\Manager::getInstance()->loadActivatedPlugins();

function expectCollection($condition)
{
    if (!$condition) {
        throw new RuntimeException('Unexpected collection result');
    }
}

function page($cursor)
{
    $item = [
        'id'=>'gid://shopify/ProductVariant/' . ($cursor ? '12345678901234567' : '12'),
        'sku'=>'BLUE', 'title'=>'Blue', 'price'=>'10.50', 'compareAtPrice'=>null,
        'inventoryQuantity'=>$cursor ? null : -1,
        'product'=>['id'=>'gid://shopify/Product/88','title'=>'Blue shirt','handle'=>'shirt','status'=>'ACTIVE'],
    ];
    return ['data'=>['shop'=>['currencyCode'=>'EUR'],'productVariants'=>[
        'nodes'=>[$item],'pageInfo'=>['hasNextPage'=>!$cursor,'endCursor'=>'second'],
    ]]];
}

Piwik\Access::doAsSuperUser(function () {
    Collection::install();
    Collection::install();
    // Refuse to overwrite any non-demo catalog.
    if (Db::fetchOne('SELECT COUNT(*) FROM ' . Catalog::table() . ' WHERE idsite=1')) {
        throw new RuntimeException('Use a clean synthetic site');
    }
    try {
        expectCollection(Catalog::capture(1, 'page') === 2);
        expectCollection(Catalog::capture(1, 'page') === 2);
        try {
            Catalog::capture(1, static fn($cursor) => $cursor ? ['errors'=>[['message'=>'fixture']]] : page(null));
            throw new LogicException('Accepted a truncated catalog');
        } catch (RuntimeException $e) {
            expectCollection($e->getMessage() === 'Incomplete catalog page');
        }
        $rows = Db::fetchAll('SELECT variant,stock FROM ' . Catalog::table() . ' WHERE idsite=1 ORDER BY variant');
        expectCollection(count($rows) === 2 && $rows[1]['variant'] === '12345678901234567');
        expectCollection((int)$rows[0]['stock'] === -1 && $rows[1]['stock'] === null);
    } finally {
        Db::query('DELETE FROM ' . Catalog::table() . ' WHERE idsite=1 AND product="88" AND sku="BLUE"');
    }
    putenv('SHOPLOCAL_SHOPIFY_BACKFILL_1=14');
    $days = Collection::orderDays(1, new DateTimeImmutable('2024-01-15'));
    expectCollection(count($days) === 6 && $days[3] === '2024-01-01');
    putenv('SHOPLOCAL_GA4_BACKFILL_1=90');
    expectCollection(count(Collection::reportDays(1, 'ga4')) === 4);
    putenv('SHOPLOCAL_GA4_ENABLED_1=1');
    putenv('SHOPLOCAL_GA4_TOKEN_1');
    Db::query('START TRANSACTION');
    try {
        expectCollection(Collection::collect(1, 'ga4') === 'missing_config');
        expectCollection(Db::fetchOne('SELECT status FROM ' . Collection::table() .
            ' WHERE idsite=1 AND source="ga4"') === 'missing_config');
    } finally {
        Db::query('ROLLBACK');
    }
});
echo "OK: catalog replay, partial page, null stock, bounded backfill and missing credentials\n";
