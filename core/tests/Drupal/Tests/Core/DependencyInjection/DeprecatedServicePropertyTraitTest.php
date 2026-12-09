<?php

declare(strict_types=1);

namespace Drupal\Tests\Core\DependencyInjection;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\DeprecatedServicePropertyTrait;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Plugin\Discovery\DirectoryWithMetadataDiscovery;
use Drupal\Tests\Core\DependencyInjection\Fixture\DeprecatedServicePropertyClass;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use Symfony\Component\DependencyInjection\Container;

/**
 * Tests access to deprecated service properties.
 */
#[CoversTrait(DeprecatedServicePropertyTrait::class)]
#[Group('DependencyInjection')]
class DeprecatedServicePropertyTraitTest extends UnitTestCase {

  /**
   * Tests reporting a property deprecation without a change record.
   */
  #[IgnoreDeprecations]
  public function testDeprecatedServicePropertyTrait(): void {
    $container = new Container();
    $container->set('bar', $this);
    \Drupal::setContainer($container);

    $this->expectUserDeprecationMessage('Accessing ' . DeprecatedServicePropertyClass::class . '::$foo (service: bar) is deprecated in example:12.1.14 and is removed from example:13.0.0.');
    $class = new DeprecatedServicePropertyClass();
    $this->assertSame($this, $class->foo);
  }

  /**
   * Tests that a legacy definition still resolves its service.
   */
  #[IgnoreDeprecations]
  public function testLegacyServiceProperty(): void {
    $container = new Container();
    $container->set('bar', $this);
    \Drupal::setContainer($container);

    $class = new DeprecatedServicePropertyClass();
    $this->expectUserDeprecationMessage('Using a service ID string for ' . $class::class . '::$deprecatedProperties[\'legacy\'] is deprecated in drupal:11.5.0 and is removed from drupal:13.0.0. Use an array with service_id, deprecation_version, and removed_version instead. See https://www.drupal.org/node/3642994');
    $this->expectUserDeprecationMessage('The property legacy (bar service) is deprecated in ' . $class::class . '.');
    $this->assertSame($this, $class->legacy);
  }

  /**
   * Tests that the trait requires a deprecated properties map.
   */
  public function testDeprecatedServicePropertyTraitException(): void {
    $class = new class() {
      use DeprecatedServicePropertyTrait;
    };

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('When using this trait, the deprecatedProperties property must be defined.');
    $class->__get('foo');
  }

  /**
   * Tests access to an unmapped property.
   */
  public function testUnknownProperty(): void {
    $class = new DeprecatedServicePropertyClass();
    $this->assertNull($class->__get('unknown'));
  }

  /**
   * Tests that the deprecated fileSystem property follows the interface alias.
   */
  #[IgnoreDeprecations]
  public function testDeprecatedFileSystemProperty(): void {
    $redirected_file_system = $this->createStub(FileSystemInterface::class);
    $container = new ContainerBuilder();
    $container->set('file_system', $this->createStub(FileSystemInterface::class));
    $container->set('custom.file_system', $redirected_file_system);
    $container->setAlias(FileSystemInterface::class, 'custom.file_system');
    \Drupal::setContainer($container);

    $discovery = new DirectoryWithMetadataDiscovery([], 'test', 'component');
    $this->expectUserDeprecationMessage('Accessing ' . DirectoryWithMetadataDiscovery::class . '::$fileSystem (service: ' . FileSystemInterface::class . ') is deprecated in drupal:11.3.0 and is removed from drupal:13.0.0. See https://www.drupal.org/node/3530869');
    $this->assertSame($redirected_file_system, $discovery->fileSystem);
  }

}
