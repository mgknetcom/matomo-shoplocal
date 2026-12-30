<?php

define('PIWIK_DOCUMENT_ROOT', getcwd());
define('PIWIK_INCLUDE_PATH', getcwd());
require 'core/bootstrap.php';
(new Piwik\Application\Environment('cli'))->init();
Piwik\Plugin\Manager::getInstance()->loadActivatedPlugins();
Piwik\Access::doAsSuperUser(function () {
    $settings = Piwik\Plugins\SitesManager\API::getInstance()->getSiteSettings(1);
    if (!str_contains(json_encode($settings), "sync_shopify") || !str_contains(json_encode($settings), "sync_catalog")) {
        throw new RuntimeException('Missing Shopify admin setting');
    }
    echo "Shopify site controls registered\n";
});
