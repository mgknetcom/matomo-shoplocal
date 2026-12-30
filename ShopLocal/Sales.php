<?php

namespace Piwik\Plugins\ShopLocal;

use Piwik\Db;
use Piwik\Period\Factory;
use Piwik\Piwik;
use Piwik\Request;
use Piwik\Site;

final class Sales
{
    /** Hides sales widgets from users who are not admins of the requested site. */
    public static function isVisible(): bool
    {
        $site = Request::fromRequest()->getIntegerParameter('idSite', 0);
        return $site > 0 && Piwik::isUserHasAdminAccess($site);
    }

    public static function period(): array
    {
        $request = Request::fromRequest();
        $site = $request->getIntegerParameter('idSite');
        Piwik::checkUserHasAdminAccess($site);
        $period = Factory::makePeriodFromQueryParams(
            Site::getTimezoneFor($site),
            $request->getStringParameter('period', 'day'),
            $request->getStringParameter('date', 'today')
        );
        $start = $period->getDateStart()->toString();
        $end = $period->getDateEnd()->toString();
        $days = (new \DateTimeImmutable($start))->diff(new \DateTimeImmutable($end))->days + 1;
        if ($days > 366 || $start > $end) {
            throw new \InvalidArgumentException('Choose up to 366 days');
        }
        return [$site,$start,$end,$days];
    }

    public static function read(): array
    {
        [$site,$start,$end,$days] = self::period();
        $request = Request::fromRequest();
        $product = $request->getStringParameter('product', '');
        if ($product !== '' && !preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $product)) {
            throw new \InvalidArgumentException('Invalid product');
        }
        $args = [$site,$start,$end];
        $coverage = Db::fetchAll('SELECT day,status FROM ' . ShopLocal::coverage() .
            ' WHERE idsite=? AND day BETWEEN ? AND ?', $args);
        $statuses = array_column($coverage, 'status', 'day');
        if ($product !== '') {
            $args[] = $product;
        }
        $sales = Db::fetchAll('SELECT day,product,currency,orders,net FROM ' . ShopLocal::table() .
            ' WHERE idsite=? AND day BETWEEN ? AND ?' . ($product !== '' ? ' AND product=?' : '') .
            ' ORDER BY day DESC,product,currency LIMIT 10001', $args);
        if (count($sales) > 10000) {
            throw new \LengthException('Narrow the date range or select a product');
        }
        $byDay = [];
        foreach ($sales as $row) {
            $byDay[$row['day']][] = $row;
        }
        $rows = [];
        $cursor = new \DateTimeImmutable($end);
        for ($i = 0; $i < $days; $i++) {
            $date = $cursor->format('Y-m-d');
            $cursor = $cursor->modify('-1 day');
            $status = $statuses[$date] ?? (isset($byDay[$date]) ? 'partial' : 'missing');
            if (!isset($byDay[$date]) || in_array($status, ['failed','missing'], true)) {
                $zero = $status === 'complete' ? '0' : '';
                $rows[] = [$date,$status,$product,'',$zero,$zero];
                continue;
            }
            foreach ($byDay[$date] as $row) {
                $rows[] = [$date,$status,$row['product'],$row['currency'],$row['orders'],$row['net']];
            }
        }
        return [$rows,$site,$start,$end,$product];
    }

    public const HEADER = ['Date','Coverage','Product','Currency','Orders','Net (minor units)'];
}
