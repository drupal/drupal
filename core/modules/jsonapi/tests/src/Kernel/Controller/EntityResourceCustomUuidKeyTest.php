<?php

declare(strict_types=1);

namespace Drupal\Tests\jsonapi\Kernel\Controller;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\jsonapi\Controller\EntityResource;
use Drupal\Tests\jsonapi\Kernel\JsonapiKernelTestBase;
use Drupal\TestTools\Attribute\ShareEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests EntityResource with an entity type using a custom UUID entity key.
 *
 * @internal
 */
#[CoversClass(EntityResource::class)]
#[Group('jsonapi')]
#[RunTestsInSeparateProcesses]
#[ShareEnvironment(FALSE)]
class EntityResourceCustomUuidKeyTest extends JsonapiKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'entity_test',
    'serialization',
    'system',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('entity_test');
  }

  /**
   * Implements hook_entity_type_alter().
   */
  #[Hook('entity_type_alter')]
  public function entityTypeAlter(array &$entity_types): void {
    /** @var \Drupal\Core\Entity\EntityTypeInterface[] $entity_types */
    $keys = $entity_types['entity_test']->getKeys();
    $keys['uuid'] = 'test_uuid';
    $entity_types['entity_test']->set('entity_keys', $keys);
  }

  /**
   * Tests that an entity with a custom UUID key is found by its UUID.
   */
  public function testEntityExistsWithCustomUuidKey(): void {
    $this->assertSame('test_uuid', $this->container->get('entity_type.manager')->getDefinition('entity_test')->getKey('uuid'));
    $entity = EntityTest::create(['name' => 'Existing']);
    $entity->save();

    $this->assertTrue($this->entityExists($entity));
  }

  /**
   * Tests that an unsaved entity with a custom UUID key does not exist.
   */
  public function testEntityDoesNotExistWithCustomUuidKey(): void {
    $this->assertFalse($this->entityExists(EntityTest::create(['name' => 'New'])));
  }

  /**
   * Calls the protected EntityResource::entityExists() method.
   *
   * @param \Drupal\entity_test\Entity\EntityTest $entity
   *   The entity to check.
   *
   * @return bool
   *   TRUE if the entity exists.
   */
  protected function entityExists(EntityTest $entity): bool {
    $method = new \ReflectionMethod(EntityResource::class, 'entityExists');
    return $method->invoke($this->container->get('jsonapi.entity_resource'), $entity);
  }

}
