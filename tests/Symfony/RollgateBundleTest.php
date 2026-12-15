<?php

declare(strict_types=1);

namespace Rollgate\Tests\Symfony;

use OpenFeature\OpenFeatureAPI;
use PHPUnit\Framework\TestCase;
use Rollgate\Audit\AuditLog;
use Rollgate\Audit\NullAuditLog;
use Rollgate\Audit\RedisAuditLog;
use Rollgate\Evaluation\Context;
use Rollgate\Flag;
use Rollgate\FlagManager;
use Rollgate\OpenFeature\RollgateProvider;
use Rollgate\Rollgate;
use Rollgate\Store\FlagStore;
use Rollgate\Store\RedisFlagStore;
use Rollgate\Tests\Fixtures\ArrayRedisClient;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Filesystem\Filesystem;

final class RollgateBundleTest extends TestCase
{
    /** @var list<TestKernel> */
    private array $kernels = [];
    private mixed $exceptionHandler = null;

    public static function setUpBeforeClass(): void
    {
        (new Filesystem())->remove(sys_get_temp_dir().'/rollgate-tests');
    }

    protected function setUp(): void
    {
        $this->exceptionHandler = self::exceptionHandler();
    }

    protected function tearDown(): void
    {
        foreach ($this->kernels as $kernel) {
            $kernel->shutdown();
        }
        $this->kernels = [];

        // Symfony 6.4 installs its error handler on boot; put PHPUnit's back.
        for ($i = 0; $i < 10 && self::exceptionHandler() !== $this->exceptionHandler; ++$i) {
            restore_exception_handler();
        }
    }

    private static function exceptionHandler(): mixed
    {
        $handler = set_exception_handler(null);
        set_exception_handler($handler);

        return $handler;
    }

    public function testWiresServices(): void
    {
        $container = $this->boot();

        self::assertInstanceOf(Rollgate::class, $container->get(Rollgate::class));
        self::assertInstanceOf(FlagManager::class, $container->get(FlagManager::class));
        self::assertInstanceOf(RedisFlagStore::class, $container->get(FlagStore::class));
        self::assertInstanceOf(RedisAuditLog::class, $container->get(AuditLog::class));
        self::assertInstanceOf(RollgateProvider::class, $container->get(RollgateProvider::class));
    }

    public function testSetsTheGlobalOpenFeatureProvider(): void
    {
        $container = $this->boot();
        $container->get(FlagManager::class)->save(Flag::boolean('checkout', true));

        $api = OpenFeatureAPI::getInstance();
        self::assertSame('Rollgate', $api->getProviderMetadata()->getName());
        self::assertTrue($api->getClient()->getBooleanValue('checkout', false));
    }

    public function testFlagsAreStoredInTheConfiguredRedis(): void
    {
        $container = $this->boot(['client' => 'test.redis', 'prefix' => 'shop:']);
        $container->get(FlagManager::class)->save(Flag::boolean('a'));

        $redis = $container->get('test.redis');
        self::assertInstanceOf(ArrayRedisClient::class, $redis);
        self::assertArrayHasKey('a', $redis->hashes['shop:flags']);
        self::assertCount(1, $redis->lists['shop:audit']);
    }

    public function testResetForgetsMemoisedFlags(): void
    {
        $container = $this->boot();
        $container->get(FlagManager::class)->save(Flag::boolean('a', true));
        $rollgate = $container->get(Rollgate::class);
        self::assertTrue($rollgate->isEnabled('a'));

        // Another process flips the kill switch.
        $redis = $container->get('test.redis');
        self::assertInstanceOf(ArrayRedisClient::class, $redis);
        $redis->hSet('rollgate:flags', 'a', json_encode(Flag::boolean('a', true)->withEnabled(false)->toArray(), JSON_THROW_ON_ERROR));
        self::assertTrue($rollgate->isEnabled('a'));

        $container->get('services_resetter')->reset();
        self::assertFalse($rollgate->isEnabled('a'));
    }

    public function testAuditCanBeDisabled(): void
    {
        $container = $this->boot(['client' => 'test.redis', 'audit' => false]);

        self::assertInstanceOf(NullAuditLog::class, $container->get(AuditLog::class));
    }

    public function testRequiresARedisConnection(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('exactly one of "rollgate.dsn" or "rollgate.client"');

        $this->boot([]);
    }

    public function testDsnBuildsALazyConnection(): void
    {
        if (!extension_loaded('redis') && !class_exists(\Predis\Client::class)) {
            self::markTestSkipped('Needs ext-redis or predis.');
        }
        $container = $this->boot(['dsn' => 'redis://127.0.0.1:6390', 'openfeature' => ['set_provider' => false]]);

        // Lazy: building the services must not connect.
        self::assertInstanceOf(Rollgate::class, $container->get(Rollgate::class));
    }

    public function testCommands(): void
    {
        $container = $this->boot();
        $kernel = $container->get('kernel');
        self::assertInstanceOf(TestKernel::class, $kernel);
        $app = new Application($kernel);

        $file = tempnam(sys_get_temp_dir(), 'flags');
        file_put_contents($file, '{"flags": {"checkout": {"variants": {"on": true, "off": false}, "defaultVariant": "off"}}}');
        $this->runCommand($app, 'rollgate:import', ['file' => $file, '--actor' => 'ana']);
        unlink($file);

        $list = $this->runCommand($app, 'rollgate:list');
        self::assertStringContainsString('checkout', $list);

        $this->runCommand($app, 'rollgate:rollout', ['key' => 'checkout', 'percent' => '25', '-m' => 'start small']);
        self::assertSame(['fractional' => [['on', 2500], ['off', 7500]]], $container->get(FlagManager::class)->get('checkout')->targeting);

        $this->runCommand($app, 'rollgate:kill', ['key' => 'checkout', '-m' => 'incident']);
        self::assertSame('DISABLED', $container->get(Rollgate::class)->boolean('checkout', false, Context::for('user-1'))->reason);

        $this->runCommand($app, 'rollgate:enable', ['key' => 'checkout']);
        self::assertTrue($container->get(FlagManager::class)->get('checkout')->enabled);

        self::assertStringContainsString('"fractional"', $this->runCommand($app, 'rollgate:show', ['key' => 'checkout']));
        self::assertStringContainsString('"$schema"', $this->runCommand($app, 'rollgate:export'));

        $history = $this->runCommand($app, 'rollgate:history', ['key' => 'checkout']);
        foreach (['created', 'rollout', 'disabled', 'enabled', 'incident', 'ana'] as $expected) {
            self::assertStringContainsString($expected, $history);
        }
    }

    /**
     * @param array<string, mixed> $input
     */
    private function runCommand(Application $app, string $name, array $input = []): string
    {
        $tester = new CommandTester($app->find($name));
        $tester->execute($input);
        $tester->assertCommandIsSuccessful();

        return $tester->getDisplay();
    }

    /**
     * @param array<string, mixed> $config
     */
    private function boot(array $config = ['client' => 'test.redis']): ContainerInterface
    {
        $kernel = new TestKernel($config);
        $this->kernels[] = $kernel;
        $kernel->boot();

        return $kernel->getContainer()->get('test.service_container');
    }
}
