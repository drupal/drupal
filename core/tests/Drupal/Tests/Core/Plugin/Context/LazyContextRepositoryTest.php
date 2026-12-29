<?php

declare(strict_types=1);

namespace Drupal\Tests\Core\Plugin\Context;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Plugin\Context\Context;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Plugin\Context\ContextProviderInterface;
use Drupal\Core\Plugin\Context\LazyContextRepository;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use Symfony\Component\DependencyInjection\ServiceLocator;

/**
 * Tests Drupal\Core\Plugin\Context\LazyContextRepository.
 */
#[CoversClass(LazyContextRepository::class)]
#[Group('context')]
class LazyContextRepositoryTest extends UnitTestCase {

  /**
   * The context provider services, keyed by service ID.
   *
   * @var \Drupal\Core\Plugin\Context\ContextProviderInterface[]
   */
  protected array $contextProviders = [];

  /**
   * Tests get runtime contexts single.
   */
  public function testGetRuntimeContextsSingle(): void {
    $contexts = $this->setupContextAndProvider('test_provider', ['test_context']);

    $lazy_context_repository = $this->getContextRepository();
    $run_time_contexts = $lazy_context_repository->getRuntimeContexts(['@test_provider:test_context']);
    $this->assertEquals(['@test_provider:test_context' => $contexts[0]], $run_time_contexts);
  }

  /**
   * Tests get runtime multiple contexts per service.
   *
   * @see ::getRuntimeContexts
   */
  public function testGetRuntimeMultipleContextsPerService(): void {
    $contexts = $this->setupContextAndProvider('test_provider', ['test_context0', 'test_context1']);

    $lazy_context_repository = $this->getContextRepository();
    $run_time_contexts = $lazy_context_repository->getRuntimeContexts([
      '@test_provider:test_context0',
      '@test_provider:test_context1',
    ]);
    $this->assertEquals(['@test_provider:test_context0' => $contexts[0], '@test_provider:test_context1' => $contexts[1]], $run_time_contexts);
  }

  /**
   * Tests get runtime multiple context providers.
   *
   * @see ::getRuntimeContexts
   */
  public function testGetRuntimeMultipleContextProviders(): void {
    $contexts0 = $this->setupContextAndProvider('test_provider', ['test_context0', 'test_context1'], ['test_context0']);
    $contexts1 = $this->setupContextAndProvider('test_provider2', ['test1_context0', 'test1_context1'], ['test1_context0']);

    $lazy_context_repository = $this->getContextRepository();
    $run_time_contexts = $lazy_context_repository->getRuntimeContexts([
      '@test_provider:test_context0',
      '@test_provider2:test1_context0',
    ]);
    $this->assertEquals([
      '@test_provider:test_context0' => $contexts0[0],
      '@test_provider2:test1_context0' => $contexts1[1],
    ], $run_time_contexts);
  }

  /**
   * Tests invalid context id.
   *
   * @see ::getRuntimeContexts
   */
  public function testInvalidContextId(): void {
    $lazy_context_repository = $this->getContextRepository();
    $this->expectException(\AssertionError::class);
    $this->expectExceptionMessageIs('You must provide the context IDs in the @{service_id}:{unqualified_context_id} format.');
    $lazy_context_repository->getRuntimeContexts(['test_context', '@test_provider:test_context1']);
  }

  /**
   * Tests get runtime static cache.
   *
   * @see ::getRuntimeContexts
   */
  public function testGetRuntimeStaticCache(): void {
    $context0 = new Context(new ContextDefinition('example'));
    $context1 = new Context(new ContextDefinition('example'));

    $context_provider = $this->prophesize(ContextProviderInterface::class);
    $context_provider->getRuntimeContexts(['test_context0', 'test_context1'])
      ->shouldBeCalledTimes(1)
      ->willReturn(['test_context0' => $context0, 'test_context1' => $context1]);
    $this->contextProviders['test_provider'] = $context_provider->reveal();

    $lazy_context_repository = $this->getContextRepository();
    $lazy_context_repository->getRuntimeContexts(['@test_provider:test_context0', '@test_provider:test_context1']);
    $lazy_context_repository->getRuntimeContexts(['@test_provider:test_context0', '@test_provider:test_context1']);
  }

  /**
   * Tests get available contexts.
   */
  public function testGetAvailableContexts(): void {
    $contexts0 = $this->setupContextAndProvider('test_provider0', ['test0_context0', 'test0_context1']);
    $contexts1 = $this->setupContextAndProvider('test_provider1', ['test1_context0', 'test1_context1']);

    $lazy_context_repository = $this->getContextRepository();
    $contexts = $lazy_context_repository->getAvailableContexts();

    $this->assertEquals([
      '@test_provider0:test0_context0' => $contexts0[0],
      '@test_provider0:test0_context1' => $contexts0[1],
      '@test_provider1:test1_context0' => $contexts1[0],
      '@test_provider1:test1_context1' => $contexts1[1],
    ], $contexts);

  }

  /**
   * Tests that runtime lookups only instantiate the requested provider.
   */
  public function testGetRuntimeContextsLazyProviders(): void {
    $contexts = $this->setupContextAndProvider('test_provider', ['test_context']);
    $locator = new ServiceLocator([
      'unused_provider' => function (): ContextProviderInterface {
        $this->fail('This context provider must not be instantiated.');
      },
      'test_provider' => fn() => $this->contextProviders['test_provider'],
    ]);
    $repository = new LazyContextRepository($locator);
    $this->assertSame([], $repository->getRuntimeContexts([]));
    $this->assertSame(['@test_provider:test_context' => $contexts[0]], $repository->getRuntimeContexts(['@test_provider:test_context']));
  }

  /**
   * Tests the deprecated container and service IDs constructor arguments.
   */
  #[IgnoreDeprecations]
  public function testContainerDeprecated(): void {
    $contexts0 = $this->setupContextAndProvider('test_provider0', ['test0_context0']);
    $contexts1 = $this->setupContextAndProvider('test_provider1', ['test1_context0']);
    $container = new ContainerBuilder();
    foreach ($this->contextProviders as $service_id => $context_provider) {
      $container->set($service_id, $context_provider);
    }

    $this->expectUserDeprecationMessage('Passing the service container and a list of service IDs to Drupal\Core\Plugin\Context\LazyContextRepository::__construct() is deprecated in drupal:12.1.0 and is removed from drupal:13.0.0. Pass a service locator of context providers instead. See https://www.drupal.org/node/3642971');
    $repository = new LazyContextRepository($container, ['test_provider0']);

    $this->assertSame(['@test_provider0:test0_context0' => $contexts0[0]], $repository->getAvailableContexts());
    // Runtime lookups are not limited to the given service IDs.
    $this->assertSame(['@test_provider1:test1_context0' => $contexts1[0]], $repository->getRuntimeContexts(['@test_provider1:test1_context0']));
  }

  /**
   * Returns a context repository for the configured context providers.
   *
   * @return \Drupal\Core\Plugin\Context\LazyContextRepository
   *   The context repository.
   */
  protected function getContextRepository(): LazyContextRepository {
    $factories = [];
    foreach ($this->contextProviders as $service_id => $context_provider) {
      $factories[$service_id] = fn() => $context_provider;
    }
    return new LazyContextRepository(new ServiceLocator($factories));
  }

  /**
   * Sets up contexts and context providers.
   *
   * @param string $service_id
   *   The service ID of the service provider.
   * @param string[] $unqualified_context_ids
   *   An array of context slot names.
   * @param string[] $expected_unqualified_context_ids
   *   The expected unqualified context IDs passed to getRuntimeContexts.
   *
   * @return array
   *   An array of set up contexts.
   */
  protected function setupContextAndProvider(string $service_id, array $unqualified_context_ids, array $expected_unqualified_context_ids = []): array {
    $contexts = [];
    for ($i = 0; $i < count($unqualified_context_ids); $i++) {
      $contexts[] = new Context(new ContextDefinition('example'));
    }

    $expected_unqualified_context_ids = $expected_unqualified_context_ids ?: $unqualified_context_ids;

    $context_provider = $this->prophesize(ContextProviderInterface::class);
    $context_provider->getRuntimeContexts($expected_unqualified_context_ids)
      ->willReturn(array_combine($unqualified_context_ids, $contexts));
    $context_provider->getAvailableContexts()
      ->willReturn(array_combine($unqualified_context_ids, $contexts));
    $this->contextProviders[$service_id] = $context_provider->reveal();

    return $contexts;
  }

}
