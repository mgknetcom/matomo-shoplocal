<?php

namespace Piwik\Plugins\ShopLocal\Commands;

use Piwik\Plugins\ShopLocal\Inventory;

class ImportInventory extends \Piwik\Plugin\ConsoleCommand
{
    protected function configure()
    {
        $this->setName('shoplocal:inventory');
        $this->setDescription('Import historical stock and demand from CSV');
        $this->addRequiredArgument('site', 'Site ID');
    }

    protected function doExecute(): int
    {
        $site = filter_var($this->getInput()->getArgument('site'), FILTER_VALIDATE_INT);
        if (!$site || $site < 1) {
            throw new \InvalidArgumentException('Invalid site');
        }
        Inventory::import($site, STDIN);
        return 0;
    }
}
