<?php

namespace Piwik\Plugins\ShopLocal\Categories;

use Piwik\Category\Category;
use Piwik\Piwik;
use Piwik\Request;

class ShopLocalCategory extends Category
{
    protected $id = 'ShopLocal_Reports';
    protected $groups = ['ShopLocal_Menu'];
    protected $groupsWithoutTrackingRequirement = ['ShopLocal_Menu'];

    public function getGroups(): array
    {
        $site = Request::fromRequest()->getIntegerParameter('idSite', 0);
        return $site > 0 && Piwik::isUserHasAdminAccess($site) ? parent::getGroups() : [];
    }
}
