<?php

namespace Piwik\Plugins\ShopLocal\Commands;

use Piwik\Plugins\ShopLocal\Reports;

class Report extends \Piwik\Plugin\ConsoleCommand
{
    protected function configure()
    {
        $this->setName('shoplocal:report');
        $this->setDescription('Import one closed provider date from JSON or API');
        $this->addRequiredArgument('site', 'Site ID');
        $this->addRequiredArgument('source', implode(', ', Reports::SOURCES));
        $this->addRequiredArgument('day', 'YYYY-MM-DD');
        $this->addNoValueOption('api', null, 'Call provider instead of reading JSON from stdin');
    }

    protected function doExecute(): int
    {
        $input = $this->getInput();
        $site = filter_var($input->getArgument('site'), FILTER_VALIDATE_INT);
        if (!$site || $site < 1) {
            throw new \InvalidArgumentException('Invalid site');
        }
        $data = null;
        if (!$input->getOption('api')) {
            $data = json_decode(stream_get_contents(STDIN), true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($data)) {
                throw new \InvalidArgumentException('Invalid report');
            }
        }
        Reports::sync($site, $input->getArgument('source'), $input->getArgument('day'), $data);
        return 0;
    }
}
