<?php

namespace Piwik\Plugins\ShopLocal;

use Piwik\Common;
use Piwik\Db;

final class Journey
{
    public static function table(): string
    {
        return Common::prefixTable('shoplocal_sessions');
    }

    public static function install(): void
    {
        Db::query('CREATE TABLE IF NOT EXISTS ' . self::table() . ' (
            idsite INT UNSIGNED NOT NULL, day DATE NOT NULL, session_key VARBINARY(64) NOT NULL,
            events TEXT NOT NULL, PRIMARY KEY(idsite,day,session_key)
        ) ENGINE=InnoDB');
    }

    public static function validId($id): bool
    {
        return is_string($id) && preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $id);
    }

    public static function import(int $site, array $data): void
    {
        $day = $data['day'] ?? '';
        Shopify::bounds($site, $day);
        if (!is_array($data['sessions'] ?? null) || !array_is_list($data['sessions']) || !$data['sessions']) {
            throw new \InvalidArgumentException('Expected sessions');
        }
        $sessions = [];
        $orders = [];
        foreach ($data['sessions'] as $session) {
            $id = $session['id'] ?? '';
            if (
                !self::validId($id) || isset($sessions[$id]) || !is_array($session['events'] ?? null)
                || !array_is_list($session['events']) || !$session['events']
            ) {
                throw new \InvalidArgumentException('Invalid or duplicate session');
            }
            $events = [];
            foreach ($session['events'] as $event) {
                if (
                    !is_array($event) || !array_is_list($event) || count($event) !== 3 ||
                    !self::validId($event[0]) || !self::validId($event[2]) ||
                    !in_array($event[1], ['view','page','cart','checkout','order'], true)
                ) {
                    throw new \InvalidArgumentException('Invalid event');
                }
                [$key,$action,$value] = $event;
                if (isset($events[$key]) && $events[$key] !== [$action,$value]) {
                    throw new \InvalidArgumentException('Conflicting event key');
                }
                if ($action === 'order') {
                    if (($orders[$value] ?? $id) !== $id) {
                        throw new \InvalidArgumentException('Order linked to multiple sessions');
                    }
                    $orders[$value] = $id;
                }
                $events[$key] = [$action,$value];
            }
            $sessions[$id] = json_encode(array_values($events), JSON_THROW_ON_ERROR);
        }
        Db::query('START TRANSACTION');
        try {
            Db::query('DELETE FROM ' . self::table() . ' WHERE idsite=? AND day=?', [$site,$day]);
            foreach ($sessions as $key => $json) {
                Db::query('INSERT INTO ' . self::table() . ' VALUES (?,?,?,?)', [$site,$day,$key,$json]);
            }
            Db::query('COMMIT');
        } catch (\Throwable $e) {
            Db::query('ROLLBACK');
            throw $e;
        }
    }

    public static function report(int $site, string $start, string $end, string $product, string $strict): array
    {
        if (!self::validId($product) || !preg_match('/^[01]{3}$/D', $strict)) {
            throw new \InvalidArgumentException('Expected a product ID and three transition flags');
        }
        $args = [$site,$start,$end];
        $lines = Db::fetchAll('SELECT DISTINCT day,order_id,product FROM ' . ShopLocal::lines() .
            ' WHERE idsite=? AND day BETWEEN ? AND ? LIMIT 50001', $args);
        $sessions = Db::fetchAll('SELECT day,events FROM ' . self::table() .
            ' WHERE idsite=? AND day BETWEEN ? AND ? LIMIT 10001', $args);
        if (count($lines) > 50000 || count($sessions) > 10000) {
            throw new \LengthException('Narrow the report period');
        }
        $orders = $co = $next = $observed = $days = [];
        foreach ($lines as $line) {
            $orders[$line['day'] . ':' . $line['order_id']][$line['product']] = true;
        }
        $purchases = 0;
        foreach ($orders as $products) {
            if (isset($products[$product])) {
                $purchases++;
                foreach ($products as $item => $_) {
                    if ((string)$item !== $product) {
                        $co[$item] = ($co[$item] ?? 0) + 1;
                    }
                }
            }
        }
        $steps = [0,0,0,0];
        $groups = ['Bought' => 0,'Other' => 0,'Unobserved' => 0,'Unknown' => 0];
        $returns = 0;
        foreach ($sessions as $session) {
            $days[$session['day']] = true;
            $stage = 0;
            $previous = null;
            $locked = $bought = $other = $unknown = false;
            $first = null;
            foreach (json_decode($session['events'], true, 16, JSON_THROW_ON_ERROR) as $event) {
                if ($event === $previous) {
                    continue;
                }
                $previous = $event;
                [$action,$value] = $event;
                if (!$stage) {
                    if ($event === ['view',$product]) {
                        $stage = 1;
                        $steps[0]++;
                    }
                    continue;
                }
                $first ??= $action === 'order' ? 'order' : $action . ':' . $value;
                if ($event === ['view',$product]) {
                    $returns++;
                }
                $match = false;
                if ($action === 'order') {
                    $key = $session['day'] . ':' . $value;
                    if (!isset($orders[$key])) {
                        $unknown = true;
                    } elseif (isset($orders[$key][$product])) {
                        $bought = $match = $observed[$key] = true;
                    } else {
                        $other = true;
                    }
                }
                if ($locked || $stage === 4) {
                    continue;
                }
                $target = [1 => 'cart',2 => 'checkout',3 => 'order'][$stage];
                if ($action === $target && ($stage === 3 ? $match : $value === $product)) {
                    $steps[$stage++]++;
                } elseif ($strict[$stage - 1] === '1') {
                    $locked = true;
                }
            }
            if ($stage) {
                $first ??= '—';
                $next[$first] = ($next[$first] ?? 0) + 1;
                $groups[$bought ? 'Bought' : ($unknown ? 'Unknown' : ($other ? 'Other' : 'Unobserved'))]++;
            }
        }
        arsort($co);
        arsort($next);
        $unlinked = $purchases - count($observed);
        $eventDays = count($days);
        return compact('steps', 'groups', 'returns', 'co', 'next', 'purchases', 'unlinked', 'eventDays');
    }
}
