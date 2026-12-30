<?php

use Piwik\Access;
use Piwik\Db;
use Piwik\NoAccessException;
use Piwik\Plugins\Login\Auth;
use Piwik\Plugins\ShopLocal\Controller;
use Piwik\Plugins\ShopLocal\ShopLocal;
use Piwik\Plugins\SitesManager\API as Sites;
use Piwik\Plugins\UsersManager\API as Users;

define('PIWIK_DOCUMENT_ROOT', getcwd());
define('PIWIK_INCLUDE_PATH', getcwd());
require 'core/bootstrap.php';
(new Piwik\Application\Environment('cli'))->init();
Piwik\Plugin\Manager::getInstance()->loadActivatedPlugins();

function expectDenied(Controller $controller): void
{
    try {
        $controller->exportCsv();
    } catch (NoAccessException $expected) {
        return;
    }
    throw new RuntimeException('Unexpected access to the sales CSV');
}

$login = 'shoplocal-fixture-' . bin2hex(random_bytes(6));
$password = 'Aa9' . bin2hex(random_bytes(18));
$site = null;
$userCreated = false;
try {
    Access::doAsSuperUser(function () use (&$site, &$userCreated, $login, $password) {
        $site = Sites::getInstance()->addSite('ShopLocal access fixture', ['https://fixture.invalid']);
        Db::query(
            'INSERT INTO ' . ShopLocal::table() .
                ' (idsite,day,product,currency,orders,net,imported_at) VALUES (?,?,?,?,?,?,UTC_TIMESTAMP())',
            [$site, '2026-12-14', 'X', 'EUR', 1, 7700]
        );
        Users::getInstance()->addUser($login, $password, $login . '@example.org');
        $userCreated = true;
        Users::getInstance()->setUserAccess($login, 'admin', 1);
        Users::getInstance()->setUserAccess($login, 'view', $site);
    });

    $auth = new Auth();
    $auth->setLogin($login);
    $auth->setPassword($password);
    $access = Access::getInstance();
    $access->setSuperUserAccess(false);
    if (!$access->reloadAccess($auth) || $access->getLogin() !== $login) {
        throw new RuntimeException('Could not authenticate fixture user');
    }

    $_GET = ['idSite' => 1, 'period' => 'day', 'date' => '2026-12-14'];
    $controller = new Controller();
    $csv = $controller->exportCsv();
    if (!str_contains($csv, '2026-12-14,partial,X,EUR,1,2200') || str_contains($csv, '7700')) {
        throw new RuntimeException('Site 1 administrator received incorrect sales');
    }
    $_GET['idSite'] = $site;
    expectDenied($controller);

    Access::doAsSuperUser(function () use ($login, $site) {
        Users::getInstance()->setUserAccess($login, 'noaccess', 1);
        Users::getInstance()->setUserAccess($login, 'admin', $site);
    });
    $access->reloadAccess($auth);
    $csv = $controller->exportCsv();
    if (!str_contains($csv, '2026-12-14,partial,X,EUR,1,7700') || str_contains($csv, '2200')) {
        throw new RuntimeException('Second site administrator received incorrect sales');
    }
    $_GET['idSite'] = 1;
    expectDenied($controller);
} finally {
    Access::doAsSuperUser(function () use ($login, $site, $userCreated) {
        if ($userCreated) {
            Users::getInstance()->deleteUser($login);
        }
        if ($site !== null) {
            Db::query('DELETE FROM ' . ShopLocal::table() . ' WHERE idsite=?', [$site]);
            Sites::getInstance()->deleteSite($site);
        }
    });
}
echo "OK: site-admin CSV isolation, viewer denial and cross-site denial\n";
