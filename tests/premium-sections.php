<?php

use Piwik\Access;
use Piwik\Plugin\Manager;
use Piwik\Plugins\API\API;
use Piwik\Widget\WidgetConfig;
use Piwik\Widget\WidgetsList;

define('PIWIK_DOCUMENT_ROOT', getcwd());
define('PIWIK_INCLUDE_PATH', getcwd());
require 'core/bootstrap.php';
(new Piwik\Application\Environment('cli'))->init();
Manager::getInstance()->loadActivatedPlugins();

// Exercise the filter even when a user already dismissed previews in the lab.
$widgets = new WidgetsList();
foreach (['ProfessionalServices_PromoFunnels', 'ProfessionalServices_PromoSessionRecording', 'Funnels_Funnels'] as $category) {
    $widget = new WidgetConfig();
    $widget->setCategoryId($category);
    $widget->setModule('Fixture');
    $widget->setAction($category);
    $widgets->addWidgetConfig($widget);
}
Piwik\Piwik::postEvent('Widget.filterWidgets', [$widgets]);
if (count($widgets->getWidgetConfigs()) !== 1 || !$widgets->isDefined('Fixture', 'Funnels_Funnels')) {
    throw new RuntimeException('The filter must target promotional categories only');
}

Access::doAsSuperUser(function () {
    $_GET['idSite'] = 1;
    $browse = false;
    $ecommerce = false;
    foreach (API::getInstance()->getReportPagesMetadata(1) as $page) {
        $category = $page['category']['id'];
        $section = $page['subcategory']['id'] ?? '';
        if (str_starts_with($category, 'ProfessionalServices_Promo') || $section === 'Marketplace_PaidPlugins') {
            throw new RuntimeException("Unexpected promotional page: $category/$section");
        }
        $browse = $browse || $section === 'Marketplace_Browse';
        $ecommerce = $ecommerce || $category === 'Goals_Ecommerce';
    }
    if (!$browse || !$ecommerce || !Manager::getInstance()->isPluginActivated('MatomoHide')) {
        throw new RuntimeException('Expected reporting pages or active menu filter missing');
    }
});
echo "OK: promotional pages hidden, Marketplace browsing and ecommerce reports available\n";
