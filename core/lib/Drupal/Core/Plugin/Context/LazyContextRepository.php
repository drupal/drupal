<?php

namespace Drupal\Core\Plugin\Context;

use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Contracts\Service\ServiceCollectionInterface;

/**
 * Provides a context repository which uses context provider services.
 */
class LazyContextRepository implements ContextRepositoryInterface {

  /**
   * The statically cached contexts.
   *
   * @var \Drupal\Core\Plugin\Context\ContextInterface[]
   */
  protected $contexts = [];

  /**
   * Constructs a LazyContextRepository object.
   *
   * @param \Symfony\Contracts\Service\ServiceCollectionInterface|\Symfony\Component\DependencyInjection\ContainerInterface $contextProviders
   *   A service locator containing the services tagged 'context_provider',
   *   keyed by service ID. Passing the service container is deprecated.
   * @param string[]|null $contextProviderServiceIDs
   *   (deprecated) The context provider service IDs. Only used when the
   *   service container is passed as $contextProviders.
   */
  public function __construct(
    #[AutowireLocator('context_provider')]
    protected ServiceCollectionInterface|ContainerInterface $contextProviders,
    protected ?array $contextProviderServiceIDs = NULL,
  ) {
    if ($contextProviders instanceof ContainerInterface) {
      @trigger_error('Passing the service container and a list of service IDs to ' . __METHOD__ . '() is deprecated in drupal:12.1.0 and is removed from drupal:13.0.0. Pass a service locator of context providers instead. See https://www.drupal.org/node/3642971', E_USER_DEPRECATED);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getRuntimeContexts(array $context_ids) {
    $contexts = [];

    // Create a map of context providers (service IDs) to unqualified context
    // IDs.
    $context_ids_by_service = [];
    foreach ($context_ids as $id) {
      if (isset($this->contexts[$id])) {
        $contexts[$id] = $this->contexts[$id];
        continue;
      }
      assert($id[0] === '@' && str_contains($id, ':'), 'You must provide the context IDs in the @{service_id}:{unqualified_context_id} format.');
      list($service_id, $unqualified_context_id) = explode(':', $id, 2);
      // Remove the leading '@'.
      $service_id = substr($service_id, 1);
      $context_ids_by_service[$service_id][] = $unqualified_context_id;
    }

    // Iterate over all missing context providers (services), gather the
    // runtime contexts and assign them as requested.
    foreach ($context_ids_by_service as $service_id => $unqualified_context_ids) {
      $contexts_by_service = $this->contextProviders->get($service_id)->getRuntimeContexts($unqualified_context_ids);

      $wanted_contexts = array_intersect_key($contexts_by_service, array_flip($unqualified_context_ids));
      foreach ($wanted_contexts as $unqualified_context_id => $context) {
        $context_id = '@' . $service_id . ':' . $unqualified_context_id;
        $this->contexts[$context_id] = $contexts[$context_id] = $context;
      }
    }

    return $contexts;
  }

  /**
   * {@inheritdoc}
   */
  public function getAvailableContexts() {
    $contexts = [];
    $context_providers = $this->contextProviders;
    // The deprecated container cannot be iterated, so use the service IDs.
    if ($context_providers instanceof ContainerInterface) {
      $context_providers = [];
      foreach ($this->contextProviderServiceIDs ?? [] as $service_id) {
        $context_providers[$service_id] = $this->contextProviders->get($service_id);
      }
    }
    foreach ($context_providers as $service_id => $context_provider) {
      $contexts_by_service = $context_provider->getAvailableContexts();
      foreach ($contexts_by_service as $unqualified_context_id => $context) {
        $context_id = '@' . $service_id . ':' . $unqualified_context_id;
        $contexts[$context_id] = $context;
      }
    }

    return $contexts;
  }

}
