<?php

declare(strict_types=1);

namespace Rollgate\Bridge\Symfony\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'rollgate:export', description: 'Print every flag as a flagd JSON file')]
final class ExportCommand extends AbstractFlagCommand
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->write($this->flags->export(), false, OutputInterface::OUTPUT_RAW);

        return self::SUCCESS;
    }
}
