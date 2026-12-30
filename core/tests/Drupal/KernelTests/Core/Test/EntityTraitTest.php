<?php

declare(strict_types=1);

namespace Drupal\KernelTests\Core\Test;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\EntityTrait;
use Drupal\TestTools\Attribute\ShareEnvironment;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests \Drupal\Tests\EntityTrait.
 */
#[CoversTrait(EntityTrait::class)]
#[Group('Test')]
#[Group('Entity')]
#[RunTestsInSeparateProcesses]
#[ShareEnvironment]
class EntityTraitTest extends KernelTestBase {

  use EntityTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['config_test'];

  /**
   * The entity type manager service.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->entityTypeManager = $this->container->get('entity_type.manager');
  }

  /**
   * Tests ::reloadEntity() with a config entity.
   */
  public function testReloadConfigEntity(): void {
    $storage = $this->entityTypeManager->getStorage('config_test');
    $entity = $storage->create([
      'id' => 'test_1',
      'label' => 'Original label',
    ]);
    $entity->save();

    $entity = $this->reloadEntity($entity);
    $this->assertSame('Original label', $entity->label());

    $config_name = $entity->getConfigDependencyName();
    $config_storage = $this->container->get('config.storage');
    $data = $config_storage->read($config_name);
    $this->assertIsArray($data);
    $data['label'] = 'Updated label';
    $config_storage->write($config_name, $data);

    $reloaded = $this->reloadEntity($entity);
    $this->assertSame('Updated label', $reloaded->label());
  }

  /**
   * Tests ::generateRandomEntityId().
   */
  public function testGenerateRandomEntityId(): void {
    $int_id_1 = $this->generateRandomEntityId();
    $int_id_2 = $this->generateRandomEntityId();
    $this->assertIsInt($int_id_1);
    $this->assertGreaterThanOrEqual(1, $int_id_1);
    $this->assertLessThanOrEqual(0x7FFFFFFF, $int_id_1);
    $this->assertIsInt($int_id_2);
    $this->assertNotSame($int_id_1, $int_id_2);

    $string_id_1 = $this->generateRandomEntityId(TRUE);
    $string_id_2 = $this->generateRandomEntityId(TRUE);
    $this->assertIsString($string_id_1);
    $this->assertNotEmpty($string_id_1);
    $this->assertIsString($string_id_2);
    $this->assertNotSame($string_id_1, $string_id_2);
  }

}
