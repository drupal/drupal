<?php

declare(strict_types=1);

namespace Drupal\Tests\TestTools\Extension\SharedEnvironment;

use Drupal\TestTools\Attribute\ShareEnvironment;
use Drupal\TestTools\Extension\SharedEnvironment\SharedEnvironmentAllocator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests that a test class whose tests run in one process gets no database.
 *
 * The SharedEnvironmentAllocator extension allocates a database only for a
 * test class whose test methods run in separate processes. The test methods of
 * this test class do not, so no database prefix is allocated for it.
 *
 * @phpstan-ignore testClass.metadataForbidden (This test class is not a kernel test on purpose.)
 */
#[CoversClass(SharedEnvironmentAllocator::class)]
#[Group('TestTools')]
#[ShareEnvironment]
class NonIsolatedSharedEnvironmentTest extends TestCase {

  /**
   * Tests that no database is allocated for the test class.
   */
  public function testNoDatabaseIsAllocated(): void {
    $this->assertNull(SharedEnvironmentAllocator::getDatabasePrefix(static::class));
  }

}
