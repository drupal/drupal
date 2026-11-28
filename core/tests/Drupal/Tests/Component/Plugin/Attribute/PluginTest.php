<?php

declare(strict_types=1);

namespace Drupal\Tests\Component\Plugin\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests Drupal\Component\Plugin\Attribute\Plugin.
 */
#[CoversClass(Plugin::class)]
#[Group('Attribute')]
class PluginTest extends TestCase {

  /**
   * @see ::__construct
   * @see ::get
   */
  public function testGet(): void {
    $plugin = new PluginStub(id: 'example', deriver: DerivedPluginStub::class);
    // @phpstan-ignore argument.type
    $plugin->setClass('foo');
    $this->assertEquals([
      'id' => 'example',
      'class' => 'foo',
      'deriver' => DerivedPluginStub::class,
    ], $plugin->get());
  }

  /**
   * @see ::setProvider
   * @see ::getProvider
   */
  public function testSetProvider(): void {
    $plugin = new Plugin(id: 'example');
    $plugin->setProvider('example');
    $this->assertEquals('example', $plugin->getProvider());
  }

  /**
   * Tests get id.
   */
  public function testGetId(): void {
    $plugin = new Plugin(id: 'example');
    $this->assertEquals('example', $plugin->getId());
  }

  /**
   * @see ::setClass
   * @see ::getClass
   */
  public function testSetClass(): void {
    $plugin = new Plugin(id: 'test');
    // @phpstan-ignore argument.type
    $plugin->setClass('example');
    $this->assertEquals('example', $plugin->getClass());
  }

}

/**
 * {@inheritdoc}
 */
class PluginStub extends Plugin {

}

/**
 * {@inheritdoc}
 */
class DerivedPluginStub extends Plugin {

}
