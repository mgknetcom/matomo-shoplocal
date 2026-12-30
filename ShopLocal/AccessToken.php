<?php

namespace Piwik\Plugins\ShopLocal;

final class AccessToken
{
    private static array $cache = [];

    public static function keys(int $site, string $provider): array
    {
        if (Reports::config($site, $provider, 'TOKEN') !== '') {
            return ['TOKEN'];
        }
        $keys = match ($provider) {
            'shopify' => ['CLIENT_ID','CLIENT_SECRET'],
            'ga4','gsc','googleads' => ['CLIENT_ID','CLIENT_SECRET','REFRESH_TOKEN'],
            default => ['TOKEN'],
        };
        foreach ($keys as $key) {
            if (Reports::config($site, $provider, $key) !== '') {
                return $keys;
            }
        }
        return ['TOKEN'];
    }

    public static function get(int $site, string $provider, ?callable $exchange = null): string
    {
        $keys = self::keys($site, $provider);
        if ($keys === ['TOKEN']) {
            return Reports::config($site, $provider, 'TOKEN');
        }
        $form = [];
        foreach ($keys as $key) {
            $value = Reports::config($site, $provider, $key);
            if ($value === '') {
                throw new \RuntimeException('Incomplete credentials');
            }
            $form[strtolower($key)] = $value;
        }
        if ($provider === 'shopify') {
            $host = Reports::config($site, $provider, 'HOST');
            if (!preg_match('/^[a-z0-9][a-z0-9-]*\.myshopify\.com$/D', $host)) {
                throw new \RuntimeException('Invalid Shopify host');
            }
            $url = "https://$host/admin/oauth/access_token";
            $form['grant_type'] = 'client_credentials';
        } else {
            $url = 'https://oauth2.googleapis.com/token';
            $form['grant_type'] = 'refresh_token';
        }
        $key = hash('sha256', serialize([$site,$provider,$url,$form]));
        $now = time();
        if ((self::$cache[$key]['until'] ?? 0) > $now) {
            return self::$cache[$key]['token'];
        }
        $data = $exchange ? $exchange($url, $form) : self::post($url, $form);
        $token = $data['access_token'] ?? null;
        $ttl = Reports::countValue($data['expires_in'] ?? null);
        if (!is_string($token) || !preg_match('/^[!-~]{1,8192}$/D', $token) || $ttl <= 60 || isset($data['error'])) {
            throw new \RuntimeException('Token exchange failed');
        }
        self::$cache[$key] = ['token' => $token,'until' => $now + min($ttl, 86400) - 60];
        return $token;
    }

    private static function post(string $url, array $form): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POSTFIELDS => http_build_query($form),
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 20,
        ]);
        $body = curl_exec($ch);
        if (curl_getinfo($ch, CURLINFO_HTTP_CODE) !== 200 || !is_string($body)) {
            throw new \RuntimeException('Token endpoint unavailable or grant rejected');
        }
        return json_decode($body, true, 16, JSON_THROW_ON_ERROR);
    }
}
