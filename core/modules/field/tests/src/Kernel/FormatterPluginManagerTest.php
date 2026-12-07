<?php

declare(strict_types=1);

namespace Drupal\Tests\field\Kernel;

use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\TestTools\Attribute\ShareEnvironment;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the field formatter plugin manager.
 */
#[Group('field')]
#[RunTestsInSeparateProcesses]
#[ShareEnvironment(FALSE)]
class FormatterPluginManagerTest extends FieldKernelTestBase {

  /**
   * Tests that getInstance falls back on default if current is not applicable.
   *
   * @see \Drupal\field\Tests\WidgetPluginManagerTest::testNotApplicableFallback()
   */
  public function testNotApplicableFallback(): void {
    /** @var \Drupal\Core\Field\FormatterPluginManager $formatter_plugin_manager */
    $formatter_plugin_manager = \Drupal::service('plugin.manager.field.formatter');

    $base_field_definition = BaseFieldDefinition::create('test_field')
      // Set a name that will make isApplicable() return TRUE.
      ->setName('field_test_field');

    $formatter_options = [
      'field_definition' => $base_field_definition,
      'view_mode' => 'default',
      'configuration' => [
        'type' => 'field_test_applicable',
      ],
    ];

    $instance = $formatter_plugin_manager->getInstance($formatter_options);
    $this->assertEquals('field_test_applicable', $instance->getPluginId());

    // Now set name to something that makes isApplicable() return FALSE.
    $base_field_definition->setName('deny_applicable');
    $instance = $formatter_plugin_manager->getInstance($formatter_options);

    // Instance should be default widget.
    $this->assertNotSame('field_test_applicable', $instance->getPluginId());
    $this->assertEquals('field_test_default', $instance->getPluginId());
  }

  /**
   * Tests a field type without a default formatter.
   */
  public function testFieldTypeWithoutDefaultFormatter(): void {
    /** @var \Drupal\Core\Field\FormatterPluginManager $formatter_plugin_manager */
    $formatter_plugin_manager = \Drupal::service('plugin.manager.field.formatter');

    // The 'shape' field type has no default formatter.
    $configuration = $formatter_plugin_manager->prepareConfiguration('shape', []);
    $this->assertNull($configuration['type']);
    $this->assertSame([], $configuration['settings']);

    $instance = $formatter_plugin_manager->getInstance([
      'field_definition' => BaseFieldDefinition::create('shape')->setName('field_shape'),
      'view_mode' => 'default',
      'configuration' => [],
    ]);
    $this->assertFalse($instance);
  }

}
