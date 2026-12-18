<?php

declare(strict_types=1);

namespace Drupal\FunctionalTests\Bootstrap;

use Drupal\Core\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Container base class which triggers an error.
 */
class ErrorContainer extends Container {

  /**
   * {@inheritdoc}
   */
  public function get(string $id, int $invalidBehavior = ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE): ?object {
    if ($id === 'http_kernel') {
      $callable = function (ErrorContainer $container): void {
      };
      // We pass an incorrect argument type to trigger a recoverable error.
      // @phpstan-ignore argument.type
      $callable(1);
    }
    return parent::get($id, $invalidBehavior);
  }

}
