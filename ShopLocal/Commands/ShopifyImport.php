<?php

namespace Piwik\Plugins\ShopLocal\Commands;

use Piwik\Plugins\ShopLocal\Shopify;
use Piwik\Plugins\ShopLocal\ShopifyApi;

class ShopifyImport extends \Piwik\Plugin\ConsoleCommand
{
    protected function configure()
    {
        $this->setName('shoplocal:shopify');
        $this->setDescription('Replace a complete Shopify sales day from CSV or the read-only API');
        $this->addRequiredArgument('site', 'Matomo site ID');
        $this->addRequiredArgument('day', 'Closed date in the Matomo site timezone');
        $this->addNoValueOption('api', null, 'Read Shopify instead of normalized CSV on stdin');
    }

    protected function doExecute(): int
    {
        $input = $this->getInput();
        $site = filter_var($input->getArgument('site'), FILTER_VALIDATE_INT);
        if (!$site || $site < 1) {
            throw new \InvalidArgumentException('Invalid site');
        }
        $day = $input->getArgument('day');
        Shopify::bounds($site, $day);
        $rows = $input->getOption('api') ? ShopifyApi::download($site, $day) : Shopify::csv(STDIN);
        Shopify::replace($site, $day, $rows);
        $this->getOutput()->writeln(count($rows) . ' lines reconciled for ' . $day);
        return 0;
    }
}
