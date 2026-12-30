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
        $this->addNoValueOption('empty', null, 'Confirm a verified day without orders or existing snapshots');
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
        if ($input->getOption('empty')) {
            if ($input->getOption('api')) {
                throw new \InvalidArgumentException('Choose one source');
            }
            $rows = [];
            Shopify::replace($site, $day, $rows, true);
        } elseif ($input->getOption('api')) {
            try {
                $rows = ShopifyApi::download($site, $day);
                Shopify::replace($site, $day, $rows);
            } catch (\Throwable $e) {
                \Piwik\Plugins\ShopLocal\Monitor::mark($site, $day, false);
                throw $e;
            }
        } else {
            $rows = Shopify::csv(STDIN);
            Shopify::replace($site, $day, $rows);
        }
        $this->getOutput()->writeln(count($rows) . ' lines reconciled for ' . $day);
        return 0;
    }
}
