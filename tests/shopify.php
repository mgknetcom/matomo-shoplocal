<?php

use Piwik\Plugins\ShopLocal\ShopifyApi;

require 'plugins/ShopLocal/ShopifyApi.php';

function money($value)
{
    return ['shopMoney' => ['currencyCode' => 'EUR','amount' => $value]];
}

function connection($items)
{
    return ['pageInfo' => ['hasNextPage' => false], 'nodes' => $items];
}

$start = new DateTimeImmutable('2024-01-08', new DateTimeZone('Europe/Sofia'));
$line = [
    'quantity' => 3, 'currentQuantity' => 2,
    'id' => 'gid://shopify/LineItem/10',
    'product' => ['id' => 'gid://shopify/Product/11'],
    'variant' => ['id' => 'gid://shopify/ProductVariant/12'],
    'originalTotalSet' => money('20.05'),
    'discountAllocations' => [['allocatedAmountSet' => money('2.5')]],
];
$order = [
    'id' => 'gid://shopify/Order/90071992547409930',
    'createdAt' => '2024-01-07T22:01:00Z',
    'test' => false, 'cancelledAt' => null, 'displayFinancialStatus' => 'PARTIALLY_REFUNDED',
    'lineItems' => connection([$line]),
    'refunds' => [['refundLineItems' => connection([
        ['lineItem' => ['id' => $line['id']], 'subtotalSet' => money('5')],
    ])]],
    'currentSubtotalPriceSet' => money('12.55'),
];
function runPages($order)
{
    global $start;
    return ShopifyApi::pages($start, $start->modify('+1 day'), function ($vars) use ($order) {
        if ($vars['cursor'] === null) {
            $page = ['nodes' => [],'pageInfo' => ['hasNextPage' => true,'endCursor' => 'next']];
        } else {
            $page = connection([$order]);
        }
        return ['data' => ['orders' => $page]];
    });
}
if (runPages($order) !== [['2024-01-08','90071992547409930','10','11','12','EUR',2005,250,500,3,2]]) {
    throw new RuntimeException('Unexpected Shopify amounts');
}
foreach (['test' => true,'cancelledAt' => '2024-01-08','displayFinancialStatus' => 'PENDING'] as $key => $value) {
    if (runPages([$key => $value] + $order) !== []) {
        throw new RuntimeException('Unexpected unpaid order');
    }
}
foreach ([
    ['currentSubtotalPriceSet' => money('1.01')],
    ['lineItems' => ['pageInfo' => ['hasNextPage' => true]]],
    ['createdAt' => '2024-01-08T22:00:00Z'],
] as $change) {
    try {
        runPages($change + $order);
    } catch (RuntimeException $e) {
        continue;
    }
    throw new RuntimeException('Expected an incomplete day to fail');
}
echo "Shopify GraphQL fixture checks passed\n";
