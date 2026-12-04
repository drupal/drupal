<?php

declare(strict_types=1);

namespace Drupal\Tests\pgsql\Unit;

use Drupal\pgsql\Driver\Database\pgsql\Connection;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests PostgreSQL DSN construction in Drupal\pgsql\Driver\Database\pgsql\Connection.
 */
#[CoversClass(Connection::class)]
#[Group('Database')]
class SslConnectionTest extends UnitTestCase {

  /**
   * Provides connection options and expected DSNs for SSL mode test cases.
   *
   * @return array<string, array{0: array<string, string>, 1: string}>
   *   Test cases, each containing connection options and the expected DSN.
   */
  public static function sslOptionsProvider(): array {
    $hostOptions = [
      'host' => 'localhost',
      'database' => 'database',
      'port' => '5432',
    ];

    $hostString = "pgsql:host='localhost' dbname='database' port='5432' client_encoding='UTF8'";

    return [
      'disable' => [
        $hostOptions + [
          'sslmode' => 'disable',
        ],
        $hostString . " sslmode='disable'",
      ],
      'allow' => [
        $hostOptions + ['sslmode' => 'allow'],
        $hostString . " sslmode='allow'",
      ],
      'prefer' => [
        $hostOptions + ['sslmode' => 'prefer'],
        $hostString . " sslmode='prefer'",
      ],
      'require' => [
        $hostOptions + ['sslmode' => 'require'],
        $hostString . " sslmode='require'",
      ],
      'verify-ca' => [
        $hostOptions + [
          'sslmode' => 'verify-ca',
          'sslrootcert' => '/path/root.crt',
        ],
        $hostString . " sslmode='verify-ca' sslrootcert='/path/root.crt'",
      ],
      'verify-full' => [
        $hostOptions + [
          'sslmode' => 'verify-full',
          'sslcert' => '/path/client.crt',
          'sslkey' => '/path/client.key',
          'sslrootcert' => '/path/root.crt',
        ],
        $hostString . " sslmode='verify-full' sslcert='/path/client.crt' sslkey='/path/client.key' sslrootcert='/path/root.crt'",
      ],
    ];
  }

  /**
   * Tests that SSL connection options are added to the PostgreSQL DSN.
   *
   * @param array<string, string> $options
   *   The database connection options.
   * @param string $expectedDsn
   *   The expected PostgreSQL DSN.
   */
  #[DataProvider('sslOptionsProvider')]
  public function testSslOptionsInDsn(array $options, string $expectedDsn): void {
    $method = new \ReflectionMethod(Connection::class, 'buildDsn');
    $builtDsn = $method->invoke(NULL, $options);

    $this->assertSame(
      $expectedDsn,
      $builtDsn,
    );
  }

  /**
   * Provides connection options with DSN values needing quoting or escaping.
   *
   * @return array<string, array{0: array<string, string|int>, 1: string}>
   *   Test cases, each containing connection options and the expected DSN.
   */
  public static function dsnQuotedEscapedValuesProvider(): array {
    return [
      'spaces' => [
        [
          'host' => 'local host',
          'database' => 'drupal database',
          'port' => 5432,
        ],
        "pgsql:host='local host' dbname='drupal database' port='5432' client_encoding='UTF8'",
      ],
      'backslashes' => [
        [
          'host' => 'local\\host',
          'database' => 'database',
          'port' => 5432,
          'sslkey' => '/path/key\\file.key',
        ],
        "pgsql:host='local\\\\host' dbname='database' port='5432' client_encoding='UTF8' sslkey='/path/key\\\\file.key'",
      ],
      'single quotes' => [
        [
          'host' => 'localhost',
          'database' => 'database',
          'port' => 5432,
          'sslcert' => "/path/'certificate'.crt",
        ],
        "pgsql:host='localhost' dbname='database' port='5432' client_encoding='UTF8' sslcert='/path/\\'certificate\\'.crt'",
      ],
      'semicolons and spaces' => [
        [
          'host' => 'localhost',
          'database' => 'database',
          'port' => 5432,
          'sslcert' => '/path/certificate; with spaces.crt',
        ],
        "pgsql:host='localhost' dbname='database' port='5432' client_encoding='UTF8' sslcert='/path/certificate; with spaces.crt'",
      ],
    ];
  }

  /**
   * Tests that PostgreSQL DSN parameter values are quoted and escaped.
   *
   * @param array<string, string|int> $options
   *   The database connection options.
   * @param string $expectedDsn
   *   The expected PostgreSQL DSN.
   */
  #[DataProvider('dsnQuotedEscapedValuesProvider')]
  public function testDsnValuesAreQuotedAndEscaped(array $options, string $expectedDsn): void {
    $method = new \ReflectionMethod(Connection::class, 'buildDsn');
    $built_dsn = $method->invoke(NULL, $options);

    $this->assertSame(
      $expectedDsn,
      $built_dsn,
    );
  }

}
