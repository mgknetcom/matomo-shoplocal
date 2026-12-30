<?php

use Piwik\Access;
use Piwik\Config;
use Piwik\Plugins\UsersManager\API;

if (PHP_SAPI !== 'cli' || !is_file('config/.shoplocal-synthetic')) {
    exit(1);
}
define('PIWIK_DOCUMENT_ROOT', getcwd());
define('PIWIK_INCLUDE_PATH', getcwd());
require 'core/bootstrap.php';
(new Piwik\Application\Environment('cli'))->init();
Piwik\Plugin\Manager::getInstance()->loadActivatedPlugins();

Access::doAsSuperUser(function () {
    $users = API::getInstance();
    $email = 'shoplocal-demo@example.invalid';
    if ($users->userExists('admin') && $users->getUser('admin')['email'] !== $email) {
        throw new RuntimeException('An unrelated admin account already exists.');
    }
    $config = Config::getInstance();
    $config->General['disable_checks_usernames_attributes'] = 1;
    $config->forceSave();
    if (!$users->userExists('admin')) {
        $users->addUser('admin', 'admin', $email);
    }
    $users->setSuperUserAccess('admin', true);
});
