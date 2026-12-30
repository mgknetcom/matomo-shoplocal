<?php

namespace Piwik\Plugins\MatomoHide;

use Piwik\Plugin;
use Piwik\Widget\WidgetsList;

class MatomoHide extends Plugin
{
    public function registerEvents()
    {
        return ['Widget.filterWidgets' => 'hidePremiumSections'];
    }

    public function hidePremiumSections(WidgetsList $widgets): void
    {
        $categories = [
            'ProfessionalServices_PromoFunnels',
            'ProfessionalServices_PromoSessionRecording',
            'ProfessionalServices_PromoHeatmaps',
            'ProfessionalServices_PromoAbTesting',
            'ProfessionalServices_PromoCrashAnalytics',
            'ProfessionalServices_PromoCustomReports',
            'ProfessionalServices_PromoFormAnalytics',
            'ProfessionalServices_PromoMediaAnalytics',
        ];
        foreach ($categories as $category) {
            $widgets->remove($category);
        }
        $widgets->remove('Marketplace_Marketplace', 'Marketplace_PaidPlugins');
    }
}
