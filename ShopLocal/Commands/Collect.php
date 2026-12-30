<?php

namespace Piwik\Plugins\ShopLocal\Commands;

use Piwik\Plugins\ShopLocal\Collection;

class Collect extends \Piwik\Plugin\ConsoleCommand
{
    protected function configure()
    {
        $this->setName('shoplocal:collect');
        $this->setDescription('Check collection settings without network access, or run enabled sources');
        $this->addRequiredArgument('site', 'Site ID');
        $this->addOptionalArgument('source', implode(', ', Collection::SOURCES));
        $this->addNoValueOption('run', null, 'Collect from enabled providers');
    }

    protected function doExecute(): int
    {
        $input = $this->getInput();
        $site = filter_var($input->getArgument('site'), FILTER_VALIDATE_INT);
        if (!$site || $site < 1) {
            throw new \InvalidArgumentException('Invalid site');
        }
        \Piwik\Site::getNameFor($site);
        $source = $input->getArgument('source');
        if ($source !== null && !in_array($source, Collection::SOURCES, true)) {
            throw new \InvalidArgumentException('Unsupported source');
        }
        $exit = 0;
        $active = 0;
        foreach ($source === null ? Collection::SOURCES : [$source] as $name) {
            [$enabled,$missing] = Collection::config($site, $name);
            $active += (int)$enabled;
            $status = $enabled ? ($missing ? 'missing_config' : 'configured') : 'disabled';
            if ($input->getOption('run')) {
                $status = Collection::collect($site, $name);
            }
            if (
                !in_array($status, ['configured','received','disabled','already_received'], true)
                || ($source !== null && !$enabled)
            ) {
                $exit = 1;
            }
            $note = $missing ? ' missing ' . implode(', ', $missing) : '';
            $this->getOutput()->writeln($name . ' ' . $status . $note);
        }
        if ($active === 0 && $input->getOption('run')) {
            $this->getOutput()->writeln('No sources enabled. No data collected.');
            return 1;
        }
        return $exit;
    }
}
