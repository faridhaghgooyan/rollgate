<?php

declare(strict_types=1);

namespace Rollgate\Bridge\Symfony\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'rollgate:rollout', description: 'Serve a variant to a percentage of users; each user keeps the same answer')]
final class RolloutCommand extends AbstractFlagCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('key', InputArgument::REQUIRED, 'Flag key')
            ->addArgument('percent', InputArgument::REQUIRED, 'Percentage of targeting keys, 0 to 100')
            ->addOption('variant', null, InputOption::VALUE_REQUIRED, 'Variant to roll out', 'on')
            ->addOption('otherwise', null, InputOption::VALUE_REQUIRED, 'Variant for everyone else', 'off')
            ->addAuditOptions()
            ->setHelp(<<<'HELP'
                Serves a variant to a percentage of targeting keys:

                  <info>php %command.full_name% new-checkout 10</info>

                Raising the percentage later only adds users; nobody who had
                the variant loses it. The flag's other targeting rules are
                kept and still decide first.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $key = self::key($input);
        $percent = $input->getArgument('percent');
        if (!is_numeric($percent)) {
            throw new InvalidArgumentException('The percentage must be a number.');
        }
        $variant = (string) $input->getOption('variant');
        $this->flags->rollout($key, (float) $percent, $variant, (string) $input->getOption('otherwise'), self::actor($input), self::comment($input));
        (new SymfonyStyle($input, $output))->success(sprintf('Flag "%s" serves "%s" to %s%% of users.', $key, $variant, $percent + 0));

        return self::SUCCESS;
    }
}
