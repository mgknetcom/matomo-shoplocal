<?php

namespace Piwik\Plugins\ShopLocal\Commands;

use Piwik\Plugins\ShopLocal\Journey;

class ImportJourney extends \Piwik\Plugin\ConsoleCommand
{
    protected function configure()
    {
        $this->setName('shoplocal:journey');
        $this->setDescription('Replace one closed date of ordered sessions from JSON');
        $this->addRequiredArgument('site', 'Site ID');
    }

    protected function doExecute(): int
    {
        $site = filter_var($this->getInput()->getArgument('site'), FILTER_VALIDATE_INT);
        if (!$site || $site < 1) {
            throw new \InvalidArgumentException('Invalid site');
        }
        Journey::import($site, json_decode(stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR));
        return 0;
    }
}
