<?php

namespace Piwik\Plugins\ShopLocal\Commands;

use Piwik\Plugins\ShopLocal\Costs;

class ImportCosts extends \Piwik\Plugin\ConsoleCommand
{
    protected function configure()
    {
        $this->setName('shoplocal:costs');
        $this->setDescription('Replace allocated line costs for a closed site day from CSV');
        $this->addRequiredArgument('site', 'Site ID');
        $this->addRequiredArgument('day', 'YYYY-MM-DD');
    }

    protected function doExecute(): int
    {
        $site = filter_var($this->getInput()->getArgument('site'), FILTER_VALIDATE_INT);
        if (!$site || $site < 1) {
            throw new \InvalidArgumentException('Invalid site');
        }
        Costs::replace($site, $this->getInput()->getArgument('day'), STDIN);
        return 0;
    }
}
