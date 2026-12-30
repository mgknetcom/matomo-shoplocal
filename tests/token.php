<?php

use Piwik\Db;
use Piwik\Plugins\ShopLocal\Observations;
use Piwik\Plugins\ShopLocal\Collection;

define('PIWIK_DOCUMENT_ROOT', getcwd());
define('PIWIK_INCLUDE_PATH', getcwd());
require 'core/bootstrap.php';
(new Piwik\Application\Environment('cli'))->init();
use Piwik\Plugins\ShopLocal\AccessToken;
function verifyGrant($ok) {
    if (!$ok) throw new RuntimeException('Unexpected renewal result');
}
foreach (['shopify','ga4','gsc','googleads'] as $provider) {
    $prefix='SHOPLOCAL_'.strtoupper($provider).'_';
    foreach ([1,2] as $site) {
        foreach (['CLIENT_ID','CLIENT_SECRET','REFRESH_TOKEN'] as $key) {
            putenv($prefix.$key.'_'.$site.'=fixture');
        }
        putenv($prefix.'TOKEN_'.$site.'=');
        putenv($prefix.'HOST_'.$site.'=demo.myshopify.com');
        $calls=0;
        $exchange=function($url,$form) use (&$calls,$provider,$site) {
            $calls++;
            $shop=$provider==='shopify';
            verifyGrant($url===($shop?'https://demo.myshopify.com/admin/oauth/access_token':'https://oauth2.googleapis.com/token'));
            verifyGrant($form['grant_type']===($shop?'client_credentials':'refresh_token'));
            verifyGrant(isset($form['refresh_token'])!==$shop);
            return ['access_token'=>"demo-$provider-$site",'expires_in'=>3600];
        };
        for ($i=0;$i<2;$i++) verifyGrant(AccessToken::get($site,$provider,$exchange)==="demo-$provider-$site");
        verifyGrant($calls===1);
        putenv($prefix.'CLIENT_SECRET_'.$site.'=rotated');
        try {
            AccessToken::get($site,$provider,fn()=>['access_token'=>'bad','expires_in'=>1]);
            throw new LogicException('Expired token accepted');
        } catch (RuntimeException $expected) {}
        putenv($prefix.'TOKEN_'.$site.'=static');
        verifyGrant(AccessToken::get($site,$provider,$exchange)==='static' && $calls===1);
    }
}
putenv('SHOPLOCAL_SHOPIFY_TOKEN_1=');
putenv('SHOPLOCAL_SHOPIFY_HOST_1=demo.myshopify.com.invalid');
try {
    AccessToken::get(1,'shopify',fn()=>throw new LogicException('Unsafe endpoint'));
    throw new LogicException('Invalid host accepted');
} catch (RuntimeException $expected) {}
echo "OK: token endpoints, provider and site isolation, rotation, expiry and direct credentials\n";
