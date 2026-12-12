<?php

declare(strict_types=1);

namespace Drupal\Tests\mysql\Kernel\mysql;

use Drupal\Core\Database\Database;
use Drupal\Core\Database\DatabaseExceptionWrapper;
use Drupal\KernelTests\Core\Database\DriverSpecificDatabaseTestBase;
use Drupal\mysql\Driver\Database\mysql\Connection;
use Drupal\TestTools\Attribute\ShareEnvironment;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests compatibility of the MySQL driver with various sql_mode options.
 */
#[Group('Database')]
#[RunTestsInSeparateProcesses]
#[ShareEnvironment(FALSE)]
class SqlModeTest extends DriverSpecificDatabaseTestBase {

  /**
   * {@inheritdoc}
   */
  protected function getDatabaseConnectionInfo(): array {
    $info = parent::getDatabaseConnectionInfo();

    // This runs during setUp(), so is not yet skipped for non MySQL databases.
    // We defer skipping the test to later in setUp(), so that that can be
    // based on databaseType() rather than 'driver', but here all we have to go
    // on is 'driver'.
    if ($info['default']['driver'] === 'mysql') {
      $info['default']['init_commands']['sql_mode'] = "SET sql_mode = 'NO_BACKSLASH_ESCAPES'";
    }

    return $info;
  }

  /**
   * Tests quoting identifiers in queries.
   */
  public function testQuotingIdentifiers(): void {
    // Use SQL-reserved words for both the table and column names.
    $query = $this->connection->query('SELECT [update] FROM {select}');
    $this->assertEquals('Update value 1', $query->fetchObject()->update);
    $this->assertStringContainsString('SELECT `update` FROM `', $query->getQueryString());
  }

  /**
   * Tests disabling backslash escapes.
   */
  public function testNoBackslashEscapes(): void {
    $query = $this->connection->query('SELECT "it\" FROM DUAL');
    $this->assertSame('it\\', $query->fetchField());
    $this->assertStringContainsString('SELECT "it\" FROM DUAL', $query->getQueryString());

    $this->connection->insert('test')->fields(['name' => 'Ring_'])->execute();
    $names = $this->connection->select('test')
      ->fields('test', ['name'])
      ->condition('name', $this->connection->escapeLike('Ring_'), 'LIKE')
      ->execute()
      ->fetchCol();
    $this->assertSame(['Ring_'], $names);

    // This should fail as the first double quote is not escaped, so we end up
    // with a syntax error.
    $this->expectException(DatabaseExceptionWrapper::class);
    $this->connection->query('SELECT "it\"s a nice idea" FROM DUAL');
  }

  /**
   * Tests LIKE escaping with connections using different SQL modes.
   */
  public function testLikeEscapeWithMixedSqlModes(): void {
    $connection_class = Connection::class;

    // Open a second connection using Drupal's default SQL mode.
    $info = Database::getConnectionInfo('default')['default'];
    unset($info['init_commands']);
    Database::addConnectionInfo('backslash_escapes', 'default', $info);
    $backslashEscapesConnection = Database::getConnection('default', 'backslash_escapes');
    $this->assertInstanceOf($connection_class, $backslashEscapesConnection);
    $this->assertFalse($backslashEscapesConnection->noBackslashEscapes);
    $this->assertInstanceOf($connection_class, $this->connection);
    $this->assertTrue($this->connection->noBackslashEscapes);

    $this->connection->insert('test')->fields(['name' => 'Ring_'])->execute();

    // Alternate between the connections, so that the one compiling a LIKE
    // condition last is not the one that compiled the first one.
    foreach ([$backslashEscapesConnection, $this->connection, $backslashEscapesConnection] as $connection) {
      $names = $connection->select('test')
        ->fields('test', ['name'])
        ->condition('name', $connection->escapeLike('Ring_'), 'LIKE')
        ->execute()
        ->fetchCol();
      $this->assertSame(['Ring_'], $names);

      // Condition operators are case-insensitive.
      $names = $connection->select('test')
        ->fields('test', ['name'])
        ->condition('name', $connection->escapeLike('Ring_'), 'not like')
        ->execute()
        ->fetchCol();
      $this->assertNotContains('Ring_', $names);
      $this->assertContains('Ringo', $names);
    }
  }

}
