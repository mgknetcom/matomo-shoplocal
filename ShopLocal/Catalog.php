<?php

namespace Piwik\Plugins\ShopLocal;

use Piwik\Common;
use Piwik\Db;
use Piwik\Site;

final class Catalog
{
    private const QUERY = <<<'GRAPHQL'
query ShopLocalCatalog($cursor: String) {
  shop { currencyCode }
  productVariants(first: 100, after: $cursor) {
    pageInfo { hasNextPage endCursor }
    nodes {
      id sku title price compareAtPrice inventoryQuantity
      product { id title handle status }
    }
  }
}
GRAPHQL;

    public static function table(): string
    {
        return Common::prefixTable('shoplocal_catalog');
    }

    public static function install(): void
    {
        Db::query('CREATE TABLE IF NOT EXISTS ' . self::table() . ' (
            idsite INT UNSIGNED NOT NULL, day DATE NOT NULL, captured_utc DATETIME NOT NULL,
            variant VARBINARY(64) NOT NULL, product VARBINARY(64) NOT NULL, sku TEXT, title TEXT,
            variant_title TEXT, handle TEXT, status VARCHAR(32), currency CHAR(3) NOT NULL,
            price DECIMAL(24,6) NOT NULL, compare_price DECIMAL(24,6), stock INT,
            PRIMARY KEY(idsite,day,variant), KEY product_history(idsite,product,day)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }

    public static function capture(int $site, ?callable $fetch = null): int
    {
        $fetch ??= static fn($cursor) => ShopifyApi::query($site, self::QUERY, ['cursor' => $cursor]);
        $now = new \DateTimeImmutable('now', new \DateTimeZone(Site::getTimezoneFor($site)));
        $day = $now->format('Y-m-d');
        $stamp = gmdate('Y-m-d H:i:s', $now->getTimestamp());
        $seen = $rows = [];
        $cursor = $currency = null;
        do {
            $response = $fetch($cursor);
            $page = $response['data']['productVariants'] ?? [];
            $code = $response['data']['shop']['currencyCode'] ?? '';
            $currency ??= $code;
            if (
                !empty($response['errors']) || $currency !== $code || !preg_match('/^[A-Z]{3}$/D', $code)
                || !is_array($page['nodes'] ?? null) || !is_bool($page['pageInfo']['hasNextPage'] ?? null)
            ) {
                throw new \RuntimeException('Incomplete catalog page');
            }
            foreach ($page['nodes'] as $item) {
                $product = $item['product'] ?? [];
                if (
                    !preg_match('#^gid://shopify/ProductVariant/([0-9]{1,64})$#D', $item['id'] ?? '', $v)
                    || !preg_match('#^gid://shopify/Product/([0-9]{1,64})$#D', $product['id'] ?? '', $p)
                    || isset($rows[$v[1]]) || !array_key_exists('inventoryQuantity', $item)
                    || ($item['inventoryQuantity'] !== null && !is_int($item['inventoryQuantity']))
                ) {
                    throw new \RuntimeException('Invalid or duplicate variant');
                }
                foreach ([$item['price'] ?? '',$item['compareAtPrice'] ?? '0'] as $price) {
                    if (!is_string($price) || !preg_match('/^[0-9]{1,18}(?:\.[0-9]{1,6})?$/D', $price)) {
                        throw new \RuntimeException('Invalid catalog price');
                    }
                }
                $rows[$v[1]] = [$site,$day,$stamp,$v[1],$p[1],$item['sku'],$product['title'],$item['title'],
                    $product['handle'],$product['status'],$currency,$item['price'],$item['compareAtPrice'],
                    $item['inventoryQuantity']];
            }
            if (!$page['pageInfo']['hasNextPage']) {
                break;
            }
            $cursor = $page['pageInfo']['endCursor'] ?? '';
            if (!$cursor || isset($seen[$cursor]) || count($seen) >= 249) {
                throw new \RuntimeException('Catalog pagination limit');
            }
            $seen[$cursor] = true;
        } while (true);
        if (!$rows) {
            throw new \RuntimeException('Empty catalog not applied');
        }
        Db::query('START TRANSACTION');
        try {
            Db::query('DELETE FROM ' . self::table() . ' WHERE idsite=? AND day=?', [$site,$day]);
            foreach (array_chunk($rows, 100) as $batch) {
                $values = implode(',', array_fill(0, count($batch), '(?,?,?,?,?,?,?,?,?,?,?,?,?,?)'));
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
