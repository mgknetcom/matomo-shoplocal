<?php

namespace Piwik\Plugins\ShopLocal;

use Piwik\Db;

final class Forecast
{
    public static function report(int $site, string $end): array
    {
        $cutoff = new \DateTimeImmutable($end);
        $start = $cutoff->modify('-209 days')->format('Y-m-d');
        $covered = Monitor::covered($site, $start, $end);
        $orders = Db::fetchAll('SELECT s.currency,s.order_id,HEX(c.customer_key) AS buyer,
            DATEDIFF(?,s.day) AS age, SUM(s.gross-s.discount-s.refund) AS amount
            FROM ' . ShopLocal::lines() . ' s LEFT JOIN ' . Customers::table() . ' c
            ON c.idsite=s.idsite AND c.order_id=s.order_id WHERE s.idsite=? AND s.day BETWEEN ? AND ?
            GROUP BY s.currency,s.order_id,c.customer_key,s.day LIMIT 50001', [$end,$site,$start,$end]);
        if (count($orders) > 50000) {
            return ['covered' => $covered,'missing' => null,'segments' => [],'limited' => true];
        }
        $missing = 0;
        $histories = [];
        foreach ($orders as $order) {
            if (!$order['buyer']) {
                $missing++;
                continue;
            }
            $histories[$order['currency'] . ':' . $order['buyer']][] = $order;
        }
        $segments = self::estimate($histories, $covered === 210 && $missing === 0);
        return compact('covered', 'missing', 'segments') + ['limited' => false];
    }

    public static function estimate(array $histories, bool $complete): array
    {
        $groups = [];
        foreach ($histories as $history) {
            foreach ([180,90,0] as $offset) {
                $recent = $future = [];
                foreach ($history as $order) {
                    $age = $order['age'] - $offset;
                    if ($age >= 0 && $age < 30) {
                        $recent[] = $age;
                    } elseif ($age < 0 && $age >= -90) {
                        $future[] = $order['amount'];
                    }
                }
                if (!$recent) {
                    continue;
                }
                $label = (count($recent) > 1 ? 'Repeat' : 'Single') . (min($recent) < 14 ? 'Recent' : 'Earlier');
                $key = $history[0]['currency'] . ':' . $label;
                $groups[$key][$offset][] = [array_sum($future), (int)!$future];
            }
        }
        ksort($groups);
        $segments = [];
        foreach ($groups as $key => $windows) {
            if (!isset($windows[0])) {
                continue;
            }
            [$currency,$label] = explode(':', $key);
            $train = $windows[180] ?? [];
            $test = $windows[90] ?? [];
            $row = [
                'currency' => $currency, 'label' => $label, 'buyers' => count($windows[0]),
                'train' => count($train), 'test' => count($test), 'value' => null, 'risk' => null,
                'error' => null, 'gap' => null,
            ];
            if ($complete && count($train) >= 20 && count($test) >= 10) {
                $value = array_sum(array_column($train, 0)) / count($train);
                $risk = array_sum(array_column($train, 1)) / count($train);
                $error = 0;
                foreach ($test as [$actual]) {
                    $error += abs($actual - $value);
                }
                $row['error'] = round($error / count($test), 2);
                $row['gap'] = round(100 * abs(array_sum(array_column($test, 1)) / count($test) - $risk), 1);
                $pooled = array_merge($train, $test);
                $row['value'] = round(array_sum(array_column($pooled, 0)) / count($pooled), 2);
                $row['risk'] = round(100 * array_sum(array_column($pooled, 1)) / count($pooled), 1) . '%';
            }
            $segments[] = $row;
        }
        return $segments;
    }
}
