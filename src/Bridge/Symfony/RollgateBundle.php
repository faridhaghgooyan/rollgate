<?php

declare(strict_types=1);

namespace Rollgate\Bridge\Symfony;

use OpenFeature\OpenFeatureAPI;
use Rollgate\Audit\AuditLog;
use Rollgate\Audit\NullAuditLog;
use Rollgate\Audit\RedisAuditLog;
use Rollgate\Bridge\Symfony\Command\DisableCommand;
use Rollgate\Bridge\Symfony\Command\EnableCommand;
use Rollgate\Bridge\Symfony\Command\ExportCommand;
use Rollgate\Bridge\Symfony\Command\HistoryCommand;
use Rollgate\Bridge\Symfony\Command\ImportCommand;
use Rollgate\Bridge\Symfony\Command\ListCommand;
use Rollgate\Bridge\Symfony\Command\RolloutCommand;
use Rollgate\Bridge\Symfony\Command\ShowCommand;
use Rollgate\FlagManager;
use Rollgate\OpenFeature\RollgateProvider;
use Rollgate\Redis\RedisClient;
use Rollgate\Redis\RedisClients;
use Rollgate\Rollgate;
use Rollgate\Store\FlagStore;
use Rollgate\Store\RedisFlagStore;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

final class RollgateBundle extends AbstractBundle
{
    protected string $extensionAlias = 'rollgate';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('dsn')
                    ->info('Redis DSN, e.g. "%env(REDIS_URL)%". Needs symfony/cache. Connect and read timeouts default to 1 second. Use this or "client".')
                    ->defaultNull()
                ->end()
                ->scalarNode('client')
                    ->info('Id of an existing service holding a \Redis, \RedisCluster or Predis client. Use this or "dsn".')
                    ->defaultNull()
                ->end()
                ->scalarNode('prefix')
                    ->info('Prefix for every Redis key Rollgate writes.')
                    ->defaultValue('rollgate:')
                    ->cannotBeEmpty()
                ->end()
                ->arrayNode('audit')
                    ->addDefaultsIfNotSet()
                    ->canBeDisabled()
                    ->children()
                        ->integerNode('max_entries')
                            ->info('How many changes to keep in the audit log.')
                            ->defaultValue(1000)
                            ->min(1)
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('openfeature')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('set_provider')
                            ->info('Register Rollgate as the global OpenFeature provider when the kernel boots.')
                            ->defaultTrue()
                        ->end()
                    ->end()
                ->end()
            ->end()
            ->validate()
                ->ifTrue(static fn (array $c): bool => (null === $c['dsn']) === (null === $c['client']))
                ->thenInvalid('Configure exactly one of "rollgate.dsn" or "rollgate.client".')
            ->end();
    }

    /**
     * @param array{dsn: ?string, client: ?string, prefix: string, audit: array{enabled: bool, max_entries: int}, openfeature: array{set_provider: bool}} $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $services = $container->services();
        $builder->setParameter('rollgate.set_openfeature_provider', $config['openfeature']['set_provider']);

        if (null !== $config['client']) {
            $services->alias('rollgate.redis_connection', $config['client']);
        } else {
            if (!class_exists(RedisAdapter::class)) {
                throw new \LogicException('"rollgate.dsn" needs symfony/cache. Run "composer require symfony/cache", or point "rollgate.client" at a Redis service.');
            }
            $services->set('rollgate.redis_connection', \Redis::class)
                ->factory([RedisAdapter::class, 'createConnection'])
                // Short timeouts so a Redis outage costs a request at most a second.
                // Options in the DSN query (?timeout=...) take precedence.
                ->args([$config['dsn'], ['lazy' => true, 'timeout' => 1, 'read_timeout' => 1]]);
        }

        $services->set('rollgate.redis_client', RedisClient::class)
            ->factory([RedisClients::class, 'wrap'])
            ->args([service('rollgate.redis_connection')]);

        $services->set('rollgate.store', RedisFlagStore::class)
            ->args([service('rollgate.redis_client'), $config['prefix']])
            ->tag('kernel.reset', ['method' => 'reset']);

        if ($config['audit']['enabled']) {
            $services->set('rollgate.audit_log', RedisAuditLog::class)
                ->args([service('rollgate.redis_client'), $config['prefix'], $config['audit']['max_entries']]);
        } else {
            $services->set('rollgate.audit_log', NullAuditLog::class);
        }

        $services->set('rollgate', Rollgate::class)
            ->args([service('rollgate.store'), service('clock')->nullOnInvalid()])
            ->public();

        $services->set('rollgate.manager', FlagManager::class)
            ->args([service('rollgate.store'), service('rollgate.audit_log'), service('clock')->nullOnInvalid()])
            ->public();

        $services->set('rollgate.openfeature_provider', RollgateProvider::class)
            ->args([service('rollgate')])
            ->public();

        $services->alias(Rollgate::class, 'rollgate');
        $services->alias(FlagManager::class, 'rollgate.manager');
        $services->alias(FlagStore::class, 'rollgate.store');
        $services->alias(AuditLog::class, 'rollgate.audit_log');
        $services->alias(RollgateProvider::class, 'rollgate.openfeature_provider');

        if (class_exists(Command::class)) {
            foreach ([ListCommand::class, ShowCommand::class, EnableCommand::class, DisableCommand::class, RolloutCommand::class, ImportCommand::class, ExportCommand::class] as $command) {
                $services->set($command)->args([service('rollgate.manager')])->tag('console.command');
            }
            $services->set(HistoryCommand::class)->args([service('rollgate.audit_log')])->tag('console.command');
        }
    }

    public function boot(): void
    {
        if (null === $this->container || !$this->container->getParameter('rollgate.set_openfeature_provider')) {
            return;
        }
        $provider = $this->container->get('rollgate.openfeature_provider');
        if ($provider instanceof RollgateProvider) {
            OpenFeatureAPI::getInstance()->setProvider($provider);
        }
    }
}
