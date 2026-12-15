<?php

declare(strict_types=1);

namespace Rollgate\Bridge\Symfony\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'rollgate:disable', description: 'Kill switch: turn a flag off everywhere, so callers get their default value', aliases: ['rollgate:kill'])]
final class DisableCommand extends AbstractFlagCommand
{
    protected function configure(): void
    {
        $this->addArgument('key', InputArgument::REQUIRED, 'Flag key')->addAuditOptions();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $key = self::key($input);
        $this->flags->disable($key, self::actor($input), self::comment($input));
        (new SymfonyStyle($input, $output))->success(sprintf('Flag "%s" is off.', $key));

        return self::SUCCESS;
    }
}
