<?php

declare(strict_types=1);

namespace Rollgate\Bridge\Symfony\Command;

use Rollgate\FlagManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

/**
 * @internal
 */
abstract class AbstractFlagCommand extends Command
{
    public function __construct(protected readonly FlagManager $flags)
    {
        parent::__construct();
    }

    protected function addAuditOptions(): static
    {
        return $this
            ->addOption('actor', null, InputOption::VALUE_REQUIRED, 'Who is making the change, for the audit log', self::defaultActor())
            ->addOption('comment', 'm', InputOption::VALUE_REQUIRED, 'Why, for the audit log');
    }

    protected static function actor(InputInterface $input): ?string
    {
        $actor = $input->getOption('actor');

        return is_string($actor) && '' !== $actor ? $actor : null;
    }

    protected static function comment(InputInterface $input): ?string
    {
        $comment = $input->getOption('comment');

        return is_string($comment) && '' !== $comment ? $comment : null;
    }

    protected static function key(InputInterface $input): string
    {
        $key = $input->getArgument('key');

        return is_string($key) ? $key : '';
    }

    private static function defaultActor(): string
    {
        $user = function_exists('posix_getpwuid') && function_exists('posix_geteuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? null) : null;

        return 'cli:'.($user ?? (get_current_user() ?: 'unknown'));
    }
}
