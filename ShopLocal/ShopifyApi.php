<?php

namespace Piwik\Plugins\ShopLocal;

final class ShopifyApi
{
    private const QUERY = <<<'GRAPHQL'
query ShopLocal($filter: String!, $cursor: String) {
  orders(first: 3, after: $cursor, query: $filter, sortKey: CREATED_AT) {
    pageInfo { hasNextPage endCursor }
    nodes {
      id createdAt test cancelledAt displayFinancialStatus
      currentSubtotalPriceSet { shopMoney { amount currencyCode } }
      lineItems(first: 30) {
        pageInfo { hasNextPage }
        nodes {
          id quantity currentQuantity product { id } variant { id }
          originalTotalSet { shopMoney { amount currencyCode } }
          discountAllocations { allocatedAmountSet { shopMoney { amount currencyCode } } }
        }
      }
      refunds {
        refundLineItems(first: 30) {
          pageInfo { hasNextPage }
          nodes { lineItem { id } subtotalSet { shopMoney { amount currencyCode } } }
        }
      }
    }
  }
}
GRAPHQL;

    public static function download(int $site, string $day): array
    {
        [$start,$end] = Shopify::bounds($site, $day);
        if ($start->getTimestamp() < time() - 59 * 86400) {
            throw new \RuntimeException('Use CSV for older dates');
        }
        return self::pages($start, $end, static fn($variables) => self::query($site, self::QUERY, $variables));
    }

    public static function query(int $site, string $query, array $variables): array
    {
        $host = getenv('SHOPLOCAL_SHOPIFY_HOST_' . $site);
        $token = getenv('SHOPLOCAL_SHOPIFY_TOKEN_' . $site);
        if (
            !preg_match('/^[a-z0-9][a-z0-9-]*\.myshopify\.com$/D', (string)$host)
            || !preg_match('/^[a-zA-Z0-9_-]+$/D', (string)$token)
        ) {
            throw new \RuntimeException('Missing or invalid server-side Shopify configuration');
        }
        $ch = curl_init('https://' . $host . '/admin/api/2026-10/graphql.json');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(
                ['query' => $query,'variables' => $variables],
                JSON_THROW_ON_ERROR
            ),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json','X-Shopify-Access-Token: ' . $token],
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 35, CURLOPT_CONNECTTIMEOUT => 5,
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($code !== 200 || !is_string($body)) {
            throw new \RuntimeException('Shopify request failed (HTTP ' . $code . ')');
        }
        $response = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        $cost = $response['extensions']['cost'] ?? [];
        $throttle = $cost['throttleStatus'] ?? [];
        $rate = (float)($throttle['restoreRate'] ?? 0);
        $need = ($cost['requestedQueryCost'] ?? 0) - ($throttle['currentlyAvailable'] ?? 0);
        if ($rate > 0 && $need > 0 && empty($response['errors'])) {
            sleep(min(15, (int)ceil($need / $rate)));
        }
        return $response;
    }

    private static function nodes(array $connection): array
    {
        if (($connection['pageInfo']['hasNextPage'] ?? null) !== false || !is_array($connection['nodes'] ?? null)) {
            throw new \RuntimeException('Incomplete order details. Use CSV.');
        }
        return $connection['nodes'];
    }

    private static function amount(array $bag, string $currency): int
    {
        $money = $bag['shopMoney'];
        if (
            $money['currencyCode'] !== $currency ||
            !preg_match('/^([0-9]{1,12})(?:\.([0-9]{1,2}))?$/D', $money['amount'], $parts)
        ) {
            throw new \RuntimeException('Unsupported amount or currency mismatch');
        }
        return (int)$parts[1] * 100 + (int)str_pad($parts[2] ?? '', 2, '0');
    }

    private static function id(string $gid, string $type): string
    {
        if (!preg_match('#^gid://shopify/' . $type . '/([0-9]+)$#D', $gid, $parts)) {
            throw new \RuntimeException('Missing Shopify identifier');
        }
        return $parts[1];
    }

    private static function lines(array $order, string $day): array
    {
        if (
            $order['test'] || $order['cancelledAt'] !== null ||
            !in_array($order['displayFinancialStatus'], ['PAID','PARTIALLY_REFUNDED','REFUNDED'], true)
        ) {
            return [];
        }
        $orderId = self::id($order['id'], 'Order');
        $subtotal = $order['currentSubtotalPriceSet'];
        $currency = $subtotal['shopMoney']['currencyCode'];
        if (!in_array($currency, ['EUR','USD','GBP','BGN','CAD','AUD','CHF','RON','PLN'], true)) {
            throw new \RuntimeException('Use normalized CSV for this currency');
        }
        $remaining = self::amount($subtotal, $currency);
        $lines = [];
        foreach (self::nodes($order['lineItems']) as $line) {
            $key = self::id($line['id'], 'LineItem');
            $gross = self::amount($line['originalTotalSet'], $currency);
            $discount = 0;
            foreach ($line['discountAllocations'] as $allocation) {
                $discount += self::amount($allocation['allocatedAmountSet'], $currency);
            }
            if (!is_int($line['quantity'] ?? null) || !is_int($line['currentQuantity'] ?? null)) {
                throw new \RuntimeException('Missing line quantities');
            }
            $lines[$key] = [$day,$orderId,$key,self::id($line['product']['id'], 'Product'),
                self::id($line['variant']['id'], 'ProductVariant'),$currency,$gross,$discount,0,
                $line['quantity'],$line['currentQuantity']];
            $remaining -= $gross - $discount;
        }
        foreach ($order['refunds'] as $refund) {
            foreach (self::nodes($refund['refundLineItems']) as $item) {
                $key = self::id($item['lineItem']['id'], 'LineItem');
                if (!isset($lines[$key])) {
                    throw new \RuntimeException('Unmatched refund');
                }
                $amount = self::amount($item['subtotalSet'], $currency);
                $lines[$key][8] += $amount;
                $remaining += $amount;
            }
        }
        if ($remaining !== 0 || !$lines) {
            throw new \RuntimeException('Order subtotal mismatch. Prior sales preserved.');
        }
        return array_values($lines);
    }

    public static function pages(\DateTimeImmutable $start, \DateTimeImmutable $end, callable $fetch): array
    {
        $from = gmdate('Y-m-d\TH:i:s\Z', $start->getTimestamp());
        $until = gmdate('Y-m-d\TH:i:s\Z', $end->getTimestamp());
        $filter = "created_at:>='$from' AND created_at:<'$until'";
        $cursor = null;
        $seen = [];
        $rows = [];
        do {
            $response = $fetch(compact('filter', 'cursor'));
            $page = $response['data']['orders'] ?? null;
            if (
                !empty($response['errors']) || !empty($response['extensions']['search'][0]['warnings'])
                || !is_array($page['nodes'] ?? null) || !is_bool($page['pageInfo']['hasNextPage'] ?? null)
            ) {
                throw new \RuntimeException('Incomplete Shopify query. Check access and API limits.');
            }
            foreach ($page['nodes'] as $order) {
                $time = new \DateTimeImmutable($order['createdAt']);
                if ($time < $start || $time >= $end) {
                    throw new \RuntimeException('Order outside requested date');
                }
                array_push($rows, ...self::lines($order, $start->format('Y-m-d')));
            }
            if (!$page['pageInfo']['hasNextPage']) {
                return $rows;
            }
            $cursor = $page['pageInfo']['endCursor'] ?? '';
            if (!$cursor || isset($seen[$cursor]) || count($seen) >= 500) {
                throw new \RuntimeException('Invalid or excessive pagination');
            }
            $seen[$cursor] = true;
        } while (true);
    }
}
