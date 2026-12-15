<?php

declare(strict_types=1);

namespace Rollgate\Bridge\Symfony\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'rollgate:list', description: 'List all flags')]
final class ListCommand extends AbstractFlagCommand
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $flags = $this->flags->all();
        if ([] === $flags) {
            $io->note('No flags yet. Add some with rollgate:import.');

            return self::SUCCESS;
        }

        $rows = [];
        foreach ($flags as $flag) {
            $rows[] = [
                $flag->key,
                $flag->enabled ? '<info>on</info>' : '<error>off</error>',
                $flag->defaultVariant ?? '-',
                implode(', ', array_keys($flag->variants)),
                null === $flag->targeting ? '-' : (isset($flag->targeting['fractional']) ? 'rollout' : 'rules'),
            ];
        }
        $io->table(['Flag', 'State', 'Default', 'Variants', 'Targeting'], $rows);

        return self::SUCCESS;
    }
}
