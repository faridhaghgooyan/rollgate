<?php

declare(strict_types=1);

namespace Rollgate\Bridge\Symfony\Command;

use Rollgate\Audit\AuditLog;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'rollgate:history', description: 'Show recent flag changes from the audit log')]
final class HistoryCommand extends Command
{
    public function __construct(private readonly AuditLog $audit)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('key', InputArgument::OPTIONAL, 'Only this flag')
            ->addOption('limit', 'l', InputOption::VALUE_REQUIRED, 'How many entries', '20');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $key = $input->getArgument('key');
        $entries = $this->audit->latest((int) $input->getOption('limit'), is_string($key) ? $key : null);
        $io = new SymfonyStyle($input, $output);
        if ([] === $entries) {
            $io->note('No changes recorded.');

            return self::SUCCESS;
        }

        $rows = [];
        foreach ($entries as $entry) {
            $rows[] = [$entry->at->format('Y-m-d H:i:s T'), $entry->flagKey, $entry->action, $entry->actor ?? '-', $entry->comment ?? ''];
        }
        $io->table(['When', 'Flag', 'Change', 'Who', 'Comment'], $rows);

        return self::SUCCESS;
    }
}
