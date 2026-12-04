<?php

declare(strict_types=1);

namespace Drupal\KernelTests\Core\Entity;

use Drupal\Core\Entity\Display\EntityFormDisplayInterface;
use Drupal\Core\Entity\Entity\EntityFormMode;
use Drupal\Core\Entity\EntityDisplayRepositoryInterface;
use Drupal\entity_test\Entity\EntityTestBundle;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\Core\Config\ConfigEntityValidationTestBase;
use Drupal\Tests\node\Traits\ContentTypeCreationTrait;
use Drupal\TestTools\Attribute\ShareEnvironment;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests validation of entity_form_display entities.
 */
#[Group('Entity')]
#[Group('Validation')]
#[Group('config')]
#[RunTestsInSeparateProcesses]
#[ShareEnvironment]
class EntityFormDisplayValidationTest extends ConfigEntityValidationTestBase {

  use ContentTypeCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected bool $hasLabel = FALSE;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['entity_test', 'field', 'node', 'text', 'user'];

  /**
   * {@inheritdoc}
   */
  protected function setUpEnvironment(): void {
    parent::setUpEnvironment();

    $this->installEntitySchema('node');
    $this->installEntitySchema('user');
    $this->installConfig('node');
    $this->createContentType(['type' => 'one']);
    $this->createContentType(['type' => 'two']);

    EntityTestBundle::create(['id' => 'one'])->save();
    EntityTestBundle::create(['id' => 'two'])->save();

    EntityFormMode::create([
      'id' => 'node.test',
      'label' => 'Test',
      'targetEntityType' => 'node',
    ])->save();

    $text_field_storage_config = FieldStorageConfig::create([
      'type' => 'text_long',
      'field_name' => 'novel',
      'entity_type' => 'user',
    ]);
    $text_field_storage_config->save();

    FieldConfig::create([
      'field_storage' => $text_field_storage_config,
      'bundle' => 'user',
      'dependencies' => [
        'config' => [
          $text_field_storage_config->getConfigDependencyName(),
        ],
      ],
    ])->save();

    $this->entity = $this->container->get(EntityDisplayRepositoryInterface::class)
      ->getFormDisplay('node', 'one', 'test');
    $this->entity->save();
  }

  /**
   * Tests validation of entity form display component's widget settings.
   */
  public function testMultilineTextFieldWidgetTextAreaPlaceholder(): void {
    assert($this->entity instanceof EntityFormDisplayInterface);
    $this->entity->setComponent('novel', [
      'type' => 'text_textarea',
      'region' => 'content',
      'settings' => [
        'rows' => 5,
        'placeholder' => "Multi\nLine",
      ],
      'third_party_settings' => [],
    ]);

    $this->assertValidationErrors([]);
  }

  /**
   * Tests validation of entity form display component's widget settings.
   *
   * @todo move in https://www.drupal.org/project/drupal/issues/3551650.
   */
  public function testMultilineTextFieldWidgetTextAreaSummaryPlaceholder(): void {
    assert($this->entity instanceof EntityFormDisplayInterface);
    $this->entity->setComponent('novel', [
      'type' => 'text_textarea',
      'region' => 'content',
      'settings' => [
        'rows' => 5,
        'placeholder' => "Multi\nLine",
      ],
      'third_party_settings' => [],
    ]);

    $this->assertValidationErrors([]);
  }

  /**
   * Tests that the target bundle of the entity form display is checked.
   */
  public function testTargetBundleMustExist(): void {
    $this->entity->set('bundle', 'superhero');
    $this->assertValidationErrors([
      '' => "The 'bundle' property cannot be changed.",
      'bundle' => "The 'superhero' bundle does not exist on the 'node' entity type.",
    ]);
  }

  /**
   * Tests that the ID must match the target entity type, bundle and mode.
   *
   * The entity class always derives its ID from those properties, so the
   * constraint is exercised on the raw config data.
   */
  public function testIdMustMatchProperties(): void {
    $data = $this->entity->toArray();
    $data['id'] = 'node.one.other';
    $violations = $this->container->get('config.typed')
      ->createFromNameAndData('core.entity_form_display.node.one.test', $data)
      ->validate();
    $this->assertCount(1, $violations);
    $this->assertSame('id', $violations->get(0)->getPropertyPath());
    $this->assertSame("Expected 'node.one.test', not 'node.one.other'. Format: '&lt;%parent.targetEntityType&gt;.&lt;%parent.bundle&gt;.&lt;%parent.mode&gt;'.", (string) $violations->get(0)->getMessage());
  }

  /**
   * {@inheritdoc}
   */
  public function testImmutableProperties(array $valid_values = []): void {
    parent::testImmutableProperties([
      'id' => 'entity_test_with_bundle.two.default',
      'targetEntityType' => 'entity_test_with_bundle',
      'bundle' => 'two',
    ]);
  }

}
