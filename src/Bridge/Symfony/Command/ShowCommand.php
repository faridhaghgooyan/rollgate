<?php

declare(strict_types=1);

namespace Rollgate\Bridge\Symfony\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'rollgate:show', description: 'Print a flag as flagd JSON')]
final class ShowCommand extends AbstractFlagCommand
{
    protected function configure(): void
    {
        $this->addArgument('key', InputArgument::REQUIRED, 'Flag key');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $flag = $this->flags->get(self::key($input));
        $output->writeln(json_encode([$flag->key => $flag->toArray()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
