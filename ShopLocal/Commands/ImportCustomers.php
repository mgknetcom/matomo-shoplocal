<?php

namespace Piwik\Plugins\ShopLocal\Commands;

use Piwik\Plugins\ShopLocal\Customers;

class ImportCustomers extends \Piwik\Plugin\ConsoleCommand
{
    protected function configure()
    {
        $this->setName('shoplocal:customers');
        $this->setDescription('Upsert pseudonymous Shopify order links from CSV');
        $this->addRequiredArgument('site', 'Site ID');
    }

    protected function doExecute(): int
    {
        $site = filter_var($this->getInput()->getArgument('site'), FILTER_VALIDATE_INT);
        if (!$site || $site < 1) {
            throw new \InvalidArgumentException('Invalid site');
        }
        Customers::import($site, STDIN);
        return 0;
    }
}
