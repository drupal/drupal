<?php

declare(strict_types=1);

namespace Drupal\Tests\mysql\Kernel\mysql;

use Drupal\KernelTests\Core\Database\DriverSpecificKernelTestBase;
use Drupal\mysql\Driver\Database\mysql\Connection;
use Drupal\TestTools\Attribute\ShareEnvironment;
use Pdo\Mysql;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the deprecations of the MySQL database driver classes in Core.
 */
#[Group('Database')]
#[RunTestsInSeparateProcesses]
#[ShareEnvironment]
class MysqlDriverTest extends DriverSpecificKernelTestBase {

  /**
   * Tests connection.
   *
   * @see \Drupal\mysql\Driver\Database\mysql\Connection
   */
  public function testConnection(): void {
    $connection = new Connection($this->createStub(Mysql::class), []);
    $this->assertInstanceOf(Connection::class, $connection);
  }

}
