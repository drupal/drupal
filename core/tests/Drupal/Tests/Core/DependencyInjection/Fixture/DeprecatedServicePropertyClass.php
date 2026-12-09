<?php

declare(strict_types=1);

namespace Drupal\Tests\Core\DependencyInjection\Fixture;

use Drupal\Core\DependencyInjection\DeprecatedServicePropertyTrait;

/**
 * Test fixture that uses DeprecatedServicePropertyTrait.
 *
 * @property-read object $foo
 * @property-read object $legacy
 *
 * @phpstan-import-type DeprecatedServiceProperty from DeprecatedServicePropertyTrait
 *
 * @todo In https://www.drupal.org/node/3642960, remove this import and the
 *   corresponding @var once PHPStan checks $deprecatedProperties automatically.
 */
class DeprecatedServicePropertyClass {
  use DeprecatedServicePropertyTrait;

  /**
   * Deprecated service properties.
   *
   * @var array<string, DeprecatedServiceProperty|string>
   */
  protected $deprecatedProperties = [
    'legacy' => 'bar',
    'foo' => [
      'service_id' => 'bar',
      'deprecation_version' => 'example:12.1.14',
      'removed_version' => 'example:13.0.0',
    ],
  ];

}
