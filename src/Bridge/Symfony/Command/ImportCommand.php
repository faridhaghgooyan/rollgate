<?php

declare(strict_types=1);

namespace Rollgate\Bridge\Symfony\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'rollgate:import', description: 'Create or update flags from a flagd JSON file')]
final class ImportCommand extends AbstractFlagCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('file', InputArgument::REQUIRED, 'Path to a flagd flag file, or "-" for stdin')
            ->addAuditOptions();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $file = (string) $input->getArgument('file');
        $json = '-' === $file ? stream_get_contents(STDIN) : (is_file($file) ? file_get_contents($file) : false);
        if (false === $json) {
            throw new InvalidArgumentException(sprintf('Cannot read "%s".', $file));
        }
        $changed = $this->flags->import($json, self::actor($input));
        (new SymfonyStyle($input, $output))->success(sprintf('%d flag%s created or updated.', $changed, 1 === $changed ? '' : 's'));

        return self::SUCCESS;
    }
}
