<?php

declare(strict_types=1);

namespace Rollgate\Tests\Symfony;

use Rollgate\Bridge\Symfony\RollgateBundle;
use Rollgate\Tests\Fixtures\ArrayRedisClient;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel;

final class TestKernel extends Kernel
{
    /**
     * @param array<string, mixed> $rollgateConfig
     */
    public function __construct(private readonly array $rollgateConfig = ['client' => 'test.redis'])
    {
        parent::__construct('test', false);
    }

    public function registerBundles(): iterable
    {
        return [new FrameworkBundle(), new RollgateBundle()];
    }

    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $loader->load(function (ContainerBuilder $container): void {
            $container->loadFromExtension('framework', [
                'test' => true,
                'secret' => 'test',
                'http_method_override' => false,
                'handle_all_throwables' => true,
                'php_errors' => ['log' => true],
            ]);
            $container->loadFromExtension('rollgate', $this->rollgateConfig);
            $container->register('test.redis', ArrayRedisClient::class)->setPublic(true);
        });
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/rollgate-tests/'.md5(serialize($this->rollgateConfig)).'/cache';
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/rollgate-tests/logs';
    }
}
