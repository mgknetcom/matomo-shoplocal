<?php

namespace Piwik\Plugins\ShopLocal;

use Piwik\Common;
use Piwik\Db;
use Piwik\Site;

final class Observations
{
    public const SOURCES = ['products','locations','checkouts','returns'];

    private const QUERIES = [
        'products' => <<<'GRAPHQL'
query ShopLocalProducts($cursor: String) {
  items: products(first: 20, after: $cursor) {
    pageInfo { hasNextPage endCursor }
    nodes {
      id onlineStoreUrl handle
      collections(first: 30) { pageInfo { hasNextPage } nodes { id title handle } }
    }
  }
}
GRAPHQL,
        'locations' => <<<'GRAPHQL'
query ShopLocalLocations($cursor: String) {
  items: productVariants(first: 10, after: $cursor) {
    pageInfo { hasNextPage endCursor }
    nodes {
      id product { id }
      inventoryItem {
        tracked
        inventoryLevels(first: 20) {
          pageInfo { hasNextPage }
          nodes {
            location { id }
            quantities(names: ["available","on_hand","committed","incoming","reserved"]) { name quantity }
          }
        }
      }
    }
  }
}
GRAPHQL,
        'checkouts' => <<<'GRAPHQL'
query ShopLocalCheckouts($cursor: String, $filter: String!) {
  items: abandonedCheckouts(first: 5, after: $cursor, query: $filter) {
    pageInfo { hasNextPage endCursor }
    nodes {
      id createdAt updatedAt completedAt totalPriceSet { shopMoney { amount currencyCode } }
      lineItems(first: 30) { pageInfo { hasNextPage } nodes { product { id } variant { id } quantity } }
    }
  }
}
GRAPHQL,
        'returns' => <<<'GRAPHQL'
query ShopLocalReturns($cursor: String, $filter: String!) {
  items: orders(first: 10, after: $cursor, query: $filter, sortKey: UPDATED_AT) {
    pageInfo { hasNextPage endCursor }
    nodes {
      id test updatedAt cancelledAt displayFinancialStatus displayFulfillmentStatus
      returns(first: 20) { pageInfo { hasNextPage } nodes { id createdAt status totalQuantity } }
      refunds { id createdAt totalRefundedSet { shopMoney { amount currencyCode } } }
    }
  }
}
GRAPHQL,
    ];

    public static function table(): string
    {
        return Common::prefixTable('shoplocal_observations');
    }

    public static function batches(): string
    {
        return Common::prefixTable('shoplocal_batches');
    }

    public static function install(): void
    {
        Db::query('CREATE TABLE IF NOT EXISTS ' . self::batches() . ' (
            idsite INT UNSIGNED NOT NULL, source VARCHAR(16) NOT NULL, day DATE NOT NULL,
            captured_utc DATETIME NOT NULL, records INT UNSIGNED NOT NULL,
            PRIMARY KEY(idsite,source,day)
        ) ENGINE=InnoDB');
        Db::query('CREATE TABLE IF NOT EXISTS ' . self::table() . ' (
            idsite INT UNSIGNED NOT NULL, source VARCHAR(16) NOT NULL, day DATE NOT NULL,
            captured_utc DATETIME NOT NULL, entity VARBINARY(128) NOT NULL, payload MEDIUMTEXT NOT NULL,
            PRIMARY KEY(idsite,source,day,entity)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }

    private static function id(array $item, string $kind): string
    {
        if (!preg_match('#^gid://shopify/' . $kind . '/([A-Za-z0-9_-]{1,128})$#D', $item['id'] ?? '', $match)) {
            throw new \UnexpectedValueException('Invalid Shopify identifier');
        }
        return $match[1];
    }

    private static function children(array $connection): array
    {
        if (
            ($connection['pageInfo']['hasNextPage'] ?? null) !== false ||
            !is_array($connection['nodes'] ?? null) || !array_is_list($connection['nodes'])
        ) {
            throw new \UnexpectedValueException('Incomplete nested connection');
        }
        return $connection['nodes'];
    }

    private static function money(array $bag): array
    {
        $money = $bag['shopMoney'];
        if (
            !preg_match('/^[A-Z]{3}$/D', $money['currencyCode'] ?? '') ||
            !preg_match('/^[0-9]{1,18}(?:\.[0-9]{1,6})?$/D', $money['amount'] ?? '')
        ) {
            throw new \UnexpectedValueException('Invalid amount');
        }
        return ['amount' => $money['amount'],'currency' => $money['currencyCode']];
    }

    private static function products(array $item): array
    {
        $url = $item['onlineStoreUrl'] ?? null;
        if ($url !== null) {
            $parts = parse_url($url);
            if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user'])) {
                throw new \UnexpectedValueException('Invalid product URL');
            }
            $url = 'https://' . $parts['host'] . ($parts['path'] ?? '/');
        }
        $collections = [];
        foreach (self::children($item['collections']) as $group) {
            $collections[] = ['id' => self::id($group, 'Collection'),'handle' => $group['handle'],
                'title' => $group['title']];
        }
        return [self::id($item, 'Product'),['url' => $url,'handle' => $item['handle'],'collections' => $collections]];
    }

    private static function locations(array $item): array
    {
        $inventory = $item['inventoryItem'];
        $levels = [];
        foreach (self::children($inventory['inventoryLevels']) as $level) {
            $values = ['location' => self::id($level['location'], 'Location')];
            foreach ($level['quantities'] as $quantity) {
                $name = $quantity['name'];
                if (
                    in_array($name, ['available','on_hand','committed','incoming','reserved'], true)
                    && is_int($quantity['quantity'])
                ) {
                    $values[$name] = $quantity['quantity'];
                }
            }
            $levels[] = $values;
        }
        return [self::id($item, 'ProductVariant'),['product' => self::id($item['product'], 'Product'),
            'tracked' => $inventory['tracked'],'levels' => $levels]];
    }

    private static function checkouts(array $item): array
    {
        $lines = [];
        foreach (self::children($item['lineItems']) as $line) {
            $lines[] = ['product' => $line['product'] ? self::id($line['product'], 'Product') : null,
                'variant' => $line['variant'] ? self::id($line['variant'], 'ProductVariant') : null,
                'quantity' => $line['quantity']];
        }
        return [self::id($item, 'AbandonedCheckout'),['created' => $item['createdAt'],'updated' => $item['updatedAt'],
            'completed' => $item['completedAt'],'total' => self::money($item['totalPriceSet']),'lines' => $lines]];
    }

    private static function returns(array $item): array
    {
        $returns = $refunds = [];
        foreach (self::children($item['returns']) as $record) {
            $returns[] = ['id' => self::id($record, 'Return'),'created' => $record['createdAt'],
                'status' => $record['status'],'quantity' => $record['totalQuantity']];
        }
        foreach ($item['refunds'] as $record) {
            $refunds[] = ['id' => self::id($record, 'Refund'),'created' => $record['createdAt'],
                'total' => self::money($record['totalRefundedSet'])];
        }
        return [self::id($item, 'Order'),['updated' => $item['updatedAt'],'cancelled' => $item['cancelledAt'],
            'financial' => $item['displayFinancialStatus'],'fulfillment' => $item['displayFulfillmentStatus'],
            'returns' => $returns,'refunds' => $refunds]];
    }

    public static function capture(int $site, string $source, ?callable $fetch = null): int
    {
        if (!in_array($source, self::SOURCES, true)) {
            throw new \InvalidArgumentException('Unknown observation source');
        }
        $now = new \DateTimeImmutable('now', new \DateTimeZone(Site::getTimezoneFor($site)));
        $day = $now->format('Y-m-d');
        $stamp = gmdate('Y-m-d H:i:s', $now->getTimestamp());
        $query = self::QUERIES[$source];
        $recent = in_array($source, ['checkouts','returns'], true);
        $fetch ??= static fn($variables) => ShopifyApi::query($site, $query, $variables);
        $cursor = null;
        $rows = $seen = [];
        do {
            $variables = ['cursor' => $cursor];
            if ($recent) {
                $variables['filter'] = "updated_at:>='" . gmdate('c', $now->getTimestamp() - 7 * 86400) . "'";
            }
            $response = $fetch($variables);
            $page = $response['data']['items'] ?? [];
            if (
                !empty($response['errors']) || !empty($response['extensions']['search'][0]['warnings'])
                || !is_array($page['nodes'] ?? null) || !array_is_list($page['nodes'])
                || !is_bool($page['pageInfo']['hasNextPage'] ?? null)
            ) {
                throw new \RuntimeException('Incomplete Shopify observation');
            }
            foreach ($page['nodes'] as $item) {
                if ($source === 'returns' && $item['test']) {
                    continue;
                }
                [$key,$payload] = match ($source) {
                    'products' => self::products($item),
                    'locations' => self::locations($item),
                    'checkouts' => self::checkouts($item),
                    'returns' => self::returns($item),
                };
                if (isset($rows[$key])) {
                    throw new \RuntimeException('Duplicate observation');
                }
                $rows[$key] = [$site,$source,$day,$stamp,$key,json_encode($payload, JSON_THROW_ON_ERROR)];
            }
            if (!$page['pageInfo']['hasNextPage']) {
                break;
            }
            $cursor = $page['pageInfo']['endCursor'] ?? '';
            if (!$cursor || isset($seen[$cursor]) || count($seen) >= 499) {
                throw new \RuntimeException('Observation pagination failed');
            }
            $seen[$cursor] = true;
        } while (true);
        if (!$rows && !$recent) {
            throw new \RuntimeException('Empty catalog not applied');
        }
        return self::replaceBatch($site, $source, $day, $stamp, $rows);
    }

    public static function replaceBatch(int $site, string $source, string $day, string $stamp, array $rows): int
    {
        Db::query('START TRANSACTION');
        try {
            Db::query(
                'INSERT INTO ' . self::batches() . ' VALUES (?,?,?,?,?)
                ON DUPLICATE KEY UPDATE captured_utc=VALUES(captured_utc),records=VALUES(records)',
                [$site,$source,$day,$stamp,count($rows)]
            );
            Db::query('DELETE FROM ' . self::table() . ' WHERE idsite=? AND source=? AND day=?', [$site,$source,$day]);
            foreach (array_chunk($rows, 50) as $batch) {
                $values = implode(',', array_fill(0, count($batch), '(?,?,?,?,?,?)'));
                Db::query('INSERT INTO ' . self::table() . ' VALUES ' . $values, array_merge(...$batch));
            }
            Db::query('COMMIT');
        } catch (\Throwable $e) {
            Db::query('ROLLBACK');
            throw $e;
        }
        return count($rows);
    }
}
