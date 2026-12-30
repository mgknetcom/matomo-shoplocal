<?php

namespace Piwik\Plugins\ShopLocal;

class Controller extends \Piwik\Plugin\Controller
{
    public function exportCsv()
    {
        [$rows] = Sales::read();
        $file = fopen('php://temp', 'w+');
        fputcsv($file, Sales::HEADER, ',', '"', '');
        foreach ($rows as $row) {
            if (str_starts_with($row[2], '-')) {
                $row[2] = "'" . $row[2];
            }
            fputcsv($file, $row, ',', '"', '');
        }
        rewind($file);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="shoplocal.csv"');
        header('Cache-Control: private, no-store');
        return stream_get_contents($file);
    }
}
