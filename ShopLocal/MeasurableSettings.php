<?php

namespace Piwik\Plugins\ShopLocal;

use Piwik\Piwik;
use Piwik\Settings\FieldConfig;

class MeasurableSettings extends \Piwik\Settings\Measurable\MeasurableSettings
{
    public $syncShopify;
    public $syncCatalog;

    protected function init()
    {
        $this->syncShopify = $this->makeSetting(
            'sync_shopify',
            false,
            FieldConfig::TYPE_BOOL,
            function (FieldConfig $field) {
                $field->title = Piwik::translate('ShopLocal_SyncShopify');
                $field->inlineHelp = Piwik::translate('ShopLocal_SyncHelp');
                $field->uiControl = FieldConfig::UI_CONTROL_CHECKBOX;
            }
        );
        $this->syncCatalog = $this->makeSetting(
            'sync_catalog',
            false,
            FieldConfig::TYPE_BOOL,
            function (FieldConfig $field) {
                $field->title = Piwik::translate('ShopLocal_SyncCatalog');
                $field->inlineHelp = Piwik::translate('ShopLocal_CatalogHelp');
                $field->uiControl = FieldConfig::UI_CONTROL_CHECKBOX;
            }
        );
    }
}
