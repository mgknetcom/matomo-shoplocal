<?php

namespace Piwik\Plugins\ShopLocal;

use Piwik\Site;

final class LocalFeed
{
    public const SOURCES = ['journey','costs','inventory','customers'];

    public static function collect(int $site, string $source, ?\DateTimeImmutable $today = null): void
    {
        $base = Reports::config($site, 'feeds', 'ROOT');
        $folder = $base . '/' . $site;
        $web = realpath(PIWIK_DOCUMENT_ROOT);
        if (
            !in_array($source, self::SOURCES, true) || !str_starts_with($base, '/')
            || realpath($folder) !== $folder || !$web || str_starts_with($folder . '/', $web . '/')
        ) {
            throw new \RuntimeException('Expected private site feed directory');
        }
        $today ??= new \DateTimeImmutable('today', new \DateTimeZone(Site::getTimezoneFor($site)));
        $suffix = $source === 'journey' ? '.json' : '.csv';
        $failed = null;
        for ($offset = 3; $offset >= 1; $offset--) {
            $day = $today->modify("-$offset days")->format('Y-m-d');
            $file = "$folder/$source-$day$suffix";
            if ($offset > 1 && !file_exists($file)) {
                continue;
            }
            try {
                self::load($site, $source, $day, $file);
            } catch (\Throwable $e) {
                $failed = $e;
            }
        }
        if ($failed) {
            throw new \RuntimeException('Missing or invalid daily feed', 0, $failed);
        }
    }

    private static function load(int $site, string $source, string $day, string $file): void
    {
        Shopify::bounds($site, $day);
        if (realpath($file) !== $file || !is_file($file) || !is_readable($file)) {
            throw new \RuntimeException('Expected a regular file');
        }
        $max = 8 * 1024 * 1024;
        $body = file_get_contents($file, false, null, 0, $max + 1);
        if (!$body || strlen($body) > $max || strlen($body) !== filesize($file)) {
            throw new \RuntimeException('Incomplete or oversized file');
        }
        if ($source === 'journey') {
            $data = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
            if (($data['day'] ?? '') !== $day) {
                throw new \UnexpectedValueException('Wrong journey date');
            }
            Journey::import($site, $data);
            return;
        }
        $stream = fopen('php://temp', 'w+b');
        try {
            if (fwrite($stream, $body) !== strlen($body) || !rewind($stream)) {
                throw new \RuntimeException('Cannot stage input');
            }
            if ($source === 'inventory') {
                fgetcsv($stream, 0, ',', '"', '');
                while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                    if ($row[0] !== $day) {
                        throw new \UnexpectedValueException('Wrong inventory date');
                    }
                }
                rewind($stream);
                Inventory::import($site, $stream);
            } elseif ($source === 'customers') {
                Customers::import($site, $stream);
            } else {
                Costs::replace($site, $day, $stream);
            }
        } finally {
            fclose($stream);
        }
    }
}
