<?php

declare(strict_types=1);

namespace Drupal\KernelTests;

use Drupal\TestTools\Attribute\ShareEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Shares its environment, whether or not the test runner allocated a database.
 *
 * Drupal\KernelTests\SharedEnvironmentFallbackTest runs this test class without
 * the extension that allocates the database.
 */
#[CoversClass(KernelTestBase::class)]
#[Group('PHPUnit')]
#[Group('Test')]
#[Group('KernelTests')]
#[RunTestsInSeparateProcesses]
#[ShareEnvironment]
class SharedEnvironmentFallbackHelperTest extends KernelTestBase {

  /**
   * A table that ::setUpEnvironment() creates.
   */
  private const string PROBE_TABLE = 'shared_environment_fallback_probe';

  /**
   * {@inheritdoc}
   */
  protected function setUpEnvironment(): void {
    $this->container->get('database')->schema()->createTable(self::PROBE_TABLE, [
      'fields' => [
        'id' => ['type' => 'int', 'not null' => TRUE],
      ],
    ]);
  }

  /**
   * Tests that the environment exists in the first test method.
   */
  public function testFirst(): void {
    $this->assertTrue($this->container->get('database')->schema()->tableExists(self::PROBE_TABLE));
  }

  /**
   * Tests that the environment exists in the second test method.
   */
  public function testSecond(): void {
    $this->assertTrue($this->container->get('database')->schema()->tableExists(self::PROBE_TABLE));
  }

}
