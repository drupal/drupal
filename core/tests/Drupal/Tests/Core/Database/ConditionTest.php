<?php

declare(strict_types=1);

namespace Drupal\Tests\Core\Database;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\InvalidQueryException;
use Drupal\Core\Database\Query\Condition;
use Drupal\Core\Database\Query\PlaceholderInterface;
use Drupal\Tests\Core\Database\Stub\StubCondition;
use Drupal\Tests\Core\Database\Stub\StubConnection;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

// cSpell:ignore ilike

/**
 * Tests Drupal\Core\Database\Query\Condition.
 */
#[CoversClass(Condition::class)]
#[Group('Database')]
class ConditionTest extends UnitTestCase {

  /**
   * Provides a list of known operations and the expected output.
   *
   * @return array
   *   - Expected result for the string version of the condition.
   *   - The field name to input in the condition.
   */
  public static function providerSimpleCondition(): array {
    return [
      ['name = :db_condition_placeholder_0', 'name'],
      ['name123 = :db_condition_placeholder_0', 'name-123'],
    ];
  }

  /**
   * Tests simple condition.
   *
   * @legacy-covers ::compile
   */
  #[DataProvider('providerSimpleCondition')]
  public function testSimpleCondition($expected, $field_name): void {
    $connection = $this->createStub(Connection::class);
    $connection->method('escapeField')->willReturnCallback(function (string $field): string|array|null {
      return preg_replace('/[^A-Za-z0-9_.]+/', '', $field);
    });
    $connection->method('mapConditionOperator')->willReturn(['operator' => '=']);
    $connection->method('condition')->willReturn(new Condition('AND'));

    $query_placeholder = $this->prophesize(PlaceholderInterface::class);

    $counter = 0;
    $query_placeholder->nextPlaceholder()->will(function () use (&$counter) {
      return $counter++;
    });
    $query_placeholder->uniqueIdentifier()->willReturn(4);
    $query_placeholder = $query_placeholder->reveal();

    $condition = $connection->condition('AND');
    $condition->condition($field_name, 'value');
    $condition->compile($connection, $query_placeholder);

    $this->assertEquals($expected, $condition->__toString());
    $this->assertEquals([':db_condition_placeholder_0' => 'value'], $condition->arguments());
  }

  /**
   * Tests compile with known operators.
   *
   * @param string $expected
   *   The expected generated SQL condition.
   * @param string $field
   *   The field to pass into the condition() method.
   * @param mixed $value
   *   The value to pass into the condition() method.
   * @param string $operator
   *   The operator to pass into the condition() method.
   * @param mixed $expected_arguments
   *   (optional) The expected set arguments.
   */
  #[DataProvider('dataProviderTestCompileWithKnownOperators')]
  public function testCompileWithKnownOperators($expected, $field, $value, $operator, $expected_arguments = NULL): void {
    $connection = $this->createStub(Connection::class);
    $connection->method('escapeField')->willReturnCallback(function (string $field): string|array|null {
      return preg_replace('/[^A-Za-z0-9_.]+/', '', $field);
    });
    $connection->method('mapConditionOperator')->willReturn(NULL);
    $connection->method('condition')->willReturn(new Condition('AND'));

    $query_placeholder = $this->prophesize(PlaceholderInterface::class);

    $counter = 0;
    $query_placeholder->nextPlaceholder()->will(function () use (&$counter) {
      return $counter++;
    });
    $query_placeholder->uniqueIdentifier()->willReturn(4);
    $query_placeholder = $query_placeholder->reveal();

    $condition = $connection->condition('AND');
    $condition->condition($field, $value, $operator);
    $condition->compile($connection, $query_placeholder);

    $this->assertEquals($expected, $condition->__toString());
    if (isset($expected_arguments)) {
      $this->assertEquals($expected_arguments, $condition->arguments());
    }
  }

  /**
   * Provides a list of known operations and the expected output.
   *
   * @return array
   *   An array of known operations and the expected output.
   */
  public static function dataProviderTestCompileWithKnownOperators(): array {
    // Below are a list of commented out test cases, which should work but
    // aren't directly supported by core, but instead need manual handling with
    // prefix/suffix at the moment.
    $data = [];
    $data[] = ['name = :db_condition_placeholder_0', 'name', 'value', '='];
    $data[] = ['name != :db_condition_placeholder_0', 'name', 'value', '!='];
    $data[] = ['name <> :db_condition_placeholder_0', 'name', 'value', '<>'];
    $data[] = ['name >= :db_condition_placeholder_0', 'name', 'value', '>='];
    $data[] = ['name > :db_condition_placeholder_0', 'name', 'value', '>'];
    $data[] = ['name <= :db_condition_placeholder_0', 'name', 'value', '<='];
    $data[] = ['name < :db_condition_placeholder_0', 'name', 'value', '<'];
    // @todo Fix the following in https://www.drupal.org/i/3641423
    // $data[] = ['GREATEST (1, 2, 3)', '', [1, 2, 3], 'GREATEST'];
    $data[] = [
      'name IN (:db_condition_placeholder_0, :db_condition_placeholder_1, :db_condition_placeholder_2)',
      'name',
      ['1', '2', '3'],
      'IN',
    ];
    $data[] = [
      'name NOT IN (:db_condition_placeholder_0, :db_condition_placeholder_1, :db_condition_placeholder_2)',
      'name',
      ['1', '2', '3'],
      'NOT IN',
    ];
    // @todo Fix the following in https://www.drupal.org/i/3641423
    // $data[] = ['INTERVAL (1, 2, 3)', '', [1, 2, 3], 'INTERVAL'];
    $data[] = ['name IS NULL', 'name', NULL, 'IS NULL'];
    $data[] = ['name IS NOT NULL', 'name', NULL, 'IS NOT NULL'];
    $data[] = ['name IS :db_condition_placeholder_0', 'name', 'TRUE', 'IS'];
    // @todo Fix the following in https://www.drupal.org/i/3641423
    // $data[] = ['LEAST (1, 2, 3)', '', [1, 2, 3], 'LEAST'];
    $data[] = [
      "name LIKE :db_condition_placeholder_0 ESCAPE '\\\\'",
      'name',
      '%muh%',
      'LIKE',
      [':db_condition_placeholder_0' => '%muh%'],
    ];
    $data[] = [
      "name NOT LIKE :db_condition_placeholder_0 ESCAPE '\\\\'",
      'name',
      '%muh%',
      'NOT LIKE',
      [':db_condition_placeholder_0' => '%muh%'],
    ];
    $data[] = [
      "name BETWEEN :db_condition_placeholder_0 AND :db_condition_placeholder_1",
      'name',
      [1, 2],
      'BETWEEN',
      [':db_condition_placeholder_0' => 1, ':db_condition_placeholder_1' => 2],
    ];
    $data[] = [
      "name NOT BETWEEN :db_condition_placeholder_0 AND :db_condition_placeholder_1",
      'name',
      [1, 2],
      'NOT BETWEEN',
      [':db_condition_placeholder_0' => 1, ':db_condition_placeholder_1' => 2],
    ];
    // @todo Fix the following in https://www.drupal.org/i/3641423
    // $data[] = ['STRCMP (name, :db_condition_placeholder_0)', '', ['test-string'], 'STRCMP', [':db_condition_placeholder_0' => 'test-string']];
    // $data[] = ['EXISTS', '', NULL, 'EXISTS'];
    // $data[] = ['name NOT EXISTS', 'name', NULL, 'NOT EXISTS'];

    return $data;
  }

  /**
   * Tests compile with an operator that appends a suffix to the field.
   *
   * @legacy-covers ::compile
   */
  public function testCompileWithFieldSuffixOperator(): void {
    $connection = $this->createStub(Connection::class);
    $connection->method('escapeField')->willReturnCallback(function (string $field): string|array|null {
      return preg_replace('/[^A-Za-z0-9_.]+/', '', $field);
    });
    $connection->method('mapConditionOperator')->willReturn(['operator' => 'ILIKE', 'field_suffix' => '::text']);
    $connection->method('condition')->willReturn(new Condition('AND'));

    $query_placeholder = $this->prophesize(PlaceholderInterface::class);

    $counter = 0;
    $query_placeholder->nextPlaceholder()->will(function () use (&$counter): int {
      return $counter++;
    });
    $query_placeholder->uniqueIdentifier()->willReturn(4);
    $query_placeholder = $query_placeholder->reveal();

    $condition = $connection->condition('AND');
    $condition->condition('name', '%value%', 'LIKE');
    $condition->compile($connection, $query_placeholder);

    $this->assertEquals('name::text ILIKE :db_condition_placeholder_0', $condition->__toString());
    $this->assertEquals([':db_condition_placeholder_0' => '%value%'], $condition->arguments());
  }

  /**
   * Tests compile with sql injection for operator.
   */
  #[DataProvider('providerTestCompileWithSqlInjectionForOperator')]
  public function testCompileWithSqlInjectionForOperator($operator): void {
    $connection = $this->createStub(Connection::class);
    $connection->method('escapeField')->willReturnCallback(function (string $field): string|array|null {
      return preg_replace('/[^A-Za-z0-9_.]+/', '', $field);
    });
    $connection->method('mapConditionOperator')->willReturn(NULL);
    $connection->method('condition')->willReturn(new Condition('AND'));

    $query_placeholder = $this->prophesize(PlaceholderInterface::class);

    $counter = 0;
    $query_placeholder->nextPlaceholder()->will(function () use (&$counter) {
      return $counter++;
    });
    $query_placeholder->uniqueIdentifier()->willReturn(4);
    $query_placeholder = $query_placeholder->reveal();

    $condition = $connection->condition('AND');
    $condition->condition('name', 'value', $operator);
    $this->expectException(InvalidQueryException::class);
    $this->expectExceptionMessageIsOrContains('Invalid characters in query operator:');
    $condition->compile($connection, $query_placeholder);
  }

  /**
   * Provides data for testing SQL injection.
   */
  public static function providerTestCompileWithSqlInjectionForOperator(): array {
    $data = [];
    $data[] = ["IS NOT NULL) ;INSERT INTO {test} (name) VALUES ('test12345678'); -- "];
    $data[] = ["IS NOT NULL) UNION ALL SELECT name, pass FROM {users_field_data} -- "];
    $data[] = ["IS NOT NULL) UNION ALL SELECT name FROM {TEST_UPPERCASE} -- "];
    $data[] = ["= 1 UNION ALL SELECT password FROM user WHERE uid ="];

    return $data;
  }

  /**
   * Tests that the core Condition can be overridden.
   */
  public function testContribCondition(): void {
    $connection = new StubConnection($this->createStub(\PDO::class), [
      'namespace' => 'Drupal\mock\Driver\Database\mock',
      'prefix' => '',
    ]);
    $condition = $connection->condition('AND');
    $this->assertSame(StubCondition::class, get_class($condition));
  }

}
