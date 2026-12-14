<?php

declare(strict_types=1);

namespace Drupal\Tests\mysqli\Unit;

use Drupal\mysqli\Driver\Database\mysqli\NamedPlaceholderConverter;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests \Drupal\mysqli\Driver\Database\mysqli\NamedPlaceholderConverter.
 */
#[CoversClass(NamedPlaceholderConverter::class)]
#[Group('Database')]
class NamedPlaceholderConverterTest extends UnitTestCase {

  /**
   * Tests ::parse().
   *
   * @see ::parse
   * @see ::getConvertedSQL
   * @see ::getConvertedParameters
   */
  #[DataProvider('statementsWithParametersProvider')]
  public function testParse(
    string $sql,
    array $parameters,
    string $expectedSql,
    array $expectedParameters,
    bool $noBackslashEscapes = FALSE,
    ?string $expectedExceptionMessage = NULL,
  ): void {
    if ($expectedExceptionMessage) {
      $this->expectExceptionMessageIs($expectedExceptionMessage);
    }
    $converter = new NamedPlaceholderConverter($noBackslashEscapes);
    $converter->parse($sql, $parameters);
    $this->assertSame($expectedSql, $converter->getConvertedSQL());
    $this->assertSame($expectedParameters, $converter->getConvertedParameters());
  }

  /**
   * Data for testParse.
   */
  public static function statementsWithParametersProvider(): iterable {
    yield [
      'SELECT ?',
      ['foo'],
      'SELECT ?',
      ['foo'],
    ];

    yield [
      'SELECT * FROM Foo WHERE bar IN (?, ?, ?)',
      ['baz', 'qux', 'fred'],
      'SELECT * FROM Foo WHERE bar IN (?, ?, ?)',
      ['baz', 'qux', 'fred'],
    ];

    yield [
      'SELECT ? FROM ?',
      ['baz', 'qux'],
      'SELECT ? FROM ?',
      ['baz', 'qux'],
    ];

    yield [
      'SELECT "?" FROM foo WHERE bar = ?',
      ['baz'],
      'SELECT "?" FROM foo WHERE bar = ?',
      ['baz'],
    ];

    yield [
      "SELECT '?' FROM foo WHERE bar = ?",
      ['baz'],
      "SELECT '?' FROM foo WHERE bar = ?",
      ['baz'],
    ];

    yield [
      'SELECT `?` FROM foo WHERE bar = ?',
      ['baz'],
      'SELECT `?` FROM foo WHERE bar = ?',
      ['baz'],
    ];

    yield [
      'SELECT [?] FROM foo WHERE bar = ?',
      ['baz'],
      'SELECT [?] FROM foo WHERE bar = ?',
      ['baz'],
    ];

    yield [
      'SELECT * FROM foo WHERE jsonb_exists_any(foo.bar, ARRAY[?])',
      ['baz'],
      'SELECT * FROM foo WHERE jsonb_exists_any(foo.bar, ARRAY[?])',
      ['baz'],
    ];

    yield [
      "SELECT 'foo-bar?' FROM foo WHERE bar = ?",
      ['baz'],
      "SELECT 'foo-bar?' FROM foo WHERE bar = ?",
      ['baz'],
    ];

    yield [
      'SELECT "foo-bar?" FROM foo WHERE bar = ?',
      ['baz'],
      'SELECT "foo-bar?" FROM foo WHERE bar = ?',
      ['baz'],
    ];

    yield [
      'SELECT `foo-bar?` FROM foo WHERE bar = ?',
      ['baz'],
      'SELECT `foo-bar?` FROM foo WHERE bar = ?',
      ['baz'],
    ];

    yield [
      'SELECT [foo-bar?] FROM foo WHERE bar = ?',
      ['baz'],
      'SELECT [foo-bar?] FROM foo WHERE bar = ?',
      ['baz'],
    ];

    yield [
      'SELECT :foo FROM :bar',
      [':foo' => 'baz', ':bar' => 'qux'],
      'SELECT ? FROM ?',
      ['baz', 'qux'],
    ];

    yield [
      'SELECT * FROM Foo WHERE bar IN (:name1, :name2)',
      [':name1' => 'baz', ':name2' => 'qux'],
      'SELECT * FROM Foo WHERE bar IN (?, ?)',
      ['baz', 'qux'],
    ];

    yield [
      'SELECT ":foo" FROM Foo WHERE bar IN (:name1, :name2)',
      [':name1' => 'baz', ':name2' => 'qux'],
      'SELECT ":foo" FROM Foo WHERE bar IN (?, ?)',
      ['baz', 'qux'],
    ];

    yield [
      "SELECT ':foo' FROM Foo WHERE bar IN (:name1, :name2)",
      [':name1' => 'baz', ':name2' => 'qux'],
      "SELECT ':foo' FROM Foo WHERE bar IN (?, ?)",
      ['baz', 'qux'],
    ];

    yield [
      'SELECT :foo_id',
      [':foo_id' => 'bar'],
      'SELECT ?',
      ['bar'],
    ];

    yield [
      'SELECT @rank := 1 AS rank, :foo AS foo FROM :bar',
      [':foo' => 'baz', ':bar' => 'qux'],
      'SELECT @rank := 1 AS rank, ? AS foo FROM ?',
      ['baz', 'qux'],
    ];

    yield [
      'SELECT * FROM Foo WHERE bar > :start_date AND baz > :start_date',
      [':start_date' => 'qux'],
      'SELECT * FROM Foo WHERE bar > ? AND baz > ?',
      ['qux', 'qux'],
    ];

    yield [
      'SELECT foo::date as date FROM Foo WHERE bar > :start_date AND baz > :start_date',
      [':start_date' => 'qux'],
      'SELECT foo::date as date FROM Foo WHERE bar > ? AND baz > ?',
      ['qux', 'qux'],
    ];

    yield [
      'SELECT `d.ns:col_name` FROM my_table d WHERE `d.date` >= :param1',
      [':param1' => 'qux'],
      'SELECT `d.ns:col_name` FROM my_table d WHERE `d.date` >= ?',
      ['qux'],
    ];

    yield [
      'SELECT [d.ns:col_name] FROM my_table d WHERE [d.date] >= :param1',
      [':param1' => 'qux'],
      'SELECT [d.ns:col_name] FROM my_table d WHERE [d.date] >= ?',
      ['qux'],
    ];

    yield [
      'SELECT * FROM foo WHERE jsonb_exists_any(foo.bar, ARRAY[:foo])',
      [':foo' => 'qux'],
      'SELECT * FROM foo WHERE jsonb_exists_any(foo.bar, ARRAY[?])',
      ['qux'],
    ];

    yield [
      'SELECT * FROM foo WHERE jsonb_exists_any(foo.bar, array[:foo])',
      [':foo' => 'qux'],
      'SELECT * FROM foo WHERE jsonb_exists_any(foo.bar, array[?])',
      ['qux'],
    ];

    yield [
      "SELECT table.column1, ARRAY['3'] FROM schema.table table WHERE table.f1 = :foo AND ARRAY['3']",
      [':foo' => 'qux'],
      "SELECT table.column1, ARRAY['3'] FROM schema.table table WHERE table.f1 = ? AND ARRAY['3']",
      ['qux'],
    ];

    yield [
      "SELECT table.column1, ARRAY['3']::integer[] FROM schema.table table WHERE table.f1 = :foo AND ARRAY['3']::integer[]",
      [':foo' => 'qux'],
      "SELECT table.column1, ARRAY['3']::integer[] FROM schema.table table WHERE table.f1 = ? AND ARRAY['3']::integer[]",
      ['qux'],
    ];

    yield [
      "SELECT table.column1, ARRAY[:foo] FROM schema.table table WHERE table.f1 = :bar AND ARRAY['3']",
      [':foo' => 'qux', ':bar' => 'git'],
      "SELECT table.column1, ARRAY[?] FROM schema.table table WHERE table.f1 = ? AND ARRAY['3']",
      ['qux', 'git'],
    ];

    yield [
      'SELECT table.column1, ARRAY[:foo]::integer[] FROM schema.table table' . " WHERE table.f1 = :bar AND ARRAY['3']::integer[]",
      [':foo' => 'qux', ':bar' => 'git'],
      'SELECT table.column1, ARRAY[?]::integer[] FROM schema.table table' . " WHERE table.f1 = ? AND ARRAY['3']::integer[]",
      ['qux', 'git'],
    ];

    yield 'Parameter array with placeholder keys missing starting colon' => [
      'SELECT table.column1, ARRAY[:foo]::integer[] FROM schema.table table' . " WHERE table.f1 = :bar AND ARRAY['3']::integer[]",
      ['foo' => 'qux', 'bar' => 'git'],
      'SELECT table.column1, ARRAY[?]::integer[] FROM schema.table table' . " WHERE table.f1 = ? AND ARRAY['3']::integer[]",
      ['qux', 'git'],
    ];

    yield 'Quotes inside literals escaped by doubling' => [
      <<<'SQL'
SELECT * FROM foo
WHERE bar = ':not_a_param1 ''":not_a_param2"'''
   OR bar=:a_param1
   OR bar=:a_param2||':not_a_param3'
   OR bar=':not_a_param4 '':not_a_param5'' :not_a_param6'
   OR bar=''
   OR bar=:a_param3
SQL,
      [':a_param1' => 'qux', ':a_param2' => 'git', ':a_param3' => 'foo'],
    <<<'SQL'
SELECT * FROM foo
WHERE bar = ':not_a_param1 ''":not_a_param2"'''
   OR bar=?
   OR bar=?||':not_a_param3'
   OR bar=':not_a_param4 '':not_a_param5'' :not_a_param6'
   OR bar=''
   OR bar=?
SQL,
      ['qux', 'git', 'foo'],
    ];

    yield [
      'SELECT data.age AS age, data.id AS id, data.name AS name, data.id AS id FROM test_data data WHERE (data.description LIKE :condition_0 ESCAPE \'\\\\\') AND (data.description LIKE :condition_1 ESCAPE \'\\\\\') ORDER BY id ASC',
      [':condition_0' => 'qux', ':condition_1' => 'git'],
      'SELECT data.age AS age, data.id AS id, data.name AS name, data.id AS id FROM test_data data WHERE (data.description LIKE ? ESCAPE \'\\\\\') AND (data.description LIKE ? ESCAPE \'\\\\\') ORDER BY id ASC',
      ['qux', 'git'],
    ];

    yield [
      'SELECT data.age AS age, data.id AS id, data.name AS name, data.id AS id FROM test_data data WHERE (data.description LIKE :condition_0 ESCAPE "\\\\") AND (data.description LIKE :condition_1 ESCAPE "\\\\") ORDER BY id ASC',
      [':condition_0' => 'qux', ':condition_1' => 'git'],
      'SELECT data.age AS age, data.id AS id, data.name AS name, data.id AS id FROM test_data data WHERE (data.description LIKE ? ESCAPE "\\\\") AND (data.description LIKE ? ESCAPE "\\\\") ORDER BY id ASC',
      ['qux', 'git'],
    ];

    yield 'Combined single and double quotes' => [
      <<<'SQL'
SELECT data.age AS age, data.id AS id, data.name AS name, data.id AS id
  FROM test_data data
 WHERE (data.description LIKE :condition_0 ESCAPE "\\")
   AND (data.description LIKE :condition_1 ESCAPE '\\') ORDER BY id ASC
SQL,
      [':condition_0' => 'qux', ':condition_1' => 'git'],
      <<<'SQL'
SELECT data.age AS age, data.id AS id, data.name AS name, data.id AS id
  FROM test_data data
 WHERE (data.description LIKE ? ESCAPE "\\")
   AND (data.description LIKE ? ESCAPE '\\') ORDER BY id ASC
SQL,
      ['qux', 'git'],
    ];

    yield [
      'SELECT data.age AS age, data.id AS id, data.name AS name, data.id AS id FROM test_data data WHERE (data.description LIKE :condition_0 ESCAPE `\\\\`) AND (data.description LIKE :condition_1 ESCAPE `\\\\`) ORDER BY id ASC',
      [':condition_0' => 'qux', ':condition_1' => 'git'],
      'SELECT data.age AS age, data.id AS id, data.name AS name, data.id AS id FROM test_data data WHERE (data.description LIKE ? ESCAPE `\\\\`) AND (data.description LIKE ? ESCAPE `\\\\`) ORDER BY id ASC',
      ['qux', 'git'],
    ];

    yield 'Combined single quotes and backticks' => [
      <<<'SQL'
SELECT data.age AS age, data.id AS id, data.name AS name, data.id AS id
  FROM test_data data
 WHERE (data.description LIKE :condition_0 ESCAPE '\\')
   AND (data.description LIKE :condition_1 ESCAPE `\\`) ORDER BY id ASC
SQL,
      [':condition_0' => 'qux', ':condition_1' => 'git'],
      <<<'SQL'
SELECT data.age AS age, data.id AS id, data.name AS name, data.id AS id
  FROM test_data data
 WHERE (data.description LIKE ? ESCAPE '\\')
   AND (data.description LIKE ? ESCAPE `\\`) ORDER BY id ASC
SQL,
      ['qux', 'git'],
    ];

    yield 'Positional placeholders inside comments' => [
      <<<'SQL'
/*
 * test placeholder ?
 */
SELECT dummy as "dummy?"
  FROM DUAL
 WHERE '?' = '?'
-- AND dummy <> ?
   AND dummy = ?
SQL,
      ['baz'],
      <<<'SQL'
/*
 * test placeholder ?
 */
SELECT dummy as "dummy?"
  FROM DUAL
 WHERE '?' = '?'
-- AND dummy <> ?
   AND dummy = ?
SQL,
      ['baz'],
    ];

    yield 'Named placeholders inside comments' => [
      <<<'SQL'
/*
 * test :placeholder
 */
SELECT dummy as "dummy?"
  FROM DUAL
 WHERE '?' = '?'
-- AND dummy <> :dummy
   AND dummy = :key
SQL,
      [':key' => 'baz'],
      <<<'SQL'
/*
 * test :placeholder
 */
SELECT dummy as "dummy?"
  FROM DUAL
 WHERE '?' = '?'
-- AND dummy <> :dummy
   AND dummy = ?
SQL,
      ['baz'],
    ];

    yield 'Double minus stops being a comment at the end of the line' => [
      <<<'SQL'
SELECT * FROM foo
 WHERE bar = 1--2
   AND baz = :a_param
SQL,
      [':a_param' => 'qux'],
      <<<'SQL'
SELECT * FROM foo
 WHERE bar = 1--2
   AND baz = ?
SQL,
      ['qux'],
    ];

    yield 'Placeholder after a double minus on the same line' => [
      'SELECT * FROM foo WHERE bar = 1--2 AND baz = :a_param',
      [':a_param' => 'qux'],
      'SELECT * FROM foo WHERE bar = 1--2 AND baz = ?',
      ['qux'],
    ];

    yield 'Comment with nothing between the dashes and the newline' => [
      <<<'SQL'
SELECT * FROM foo WHERE bar = 1 --
   AND baz = :a_param
SQL,
      [':a_param' => 'qux'],
      <<<'SQL'
SELECT * FROM foo WHERE bar = 1 --
   AND baz = ?
SQL,
      ['qux'],
    ];

    yield 'Statement ending with the dashes of a comment' => [
      'SELECT * FROM foo WHERE bar = :a_param --',
      [':a_param' => 'qux'],
      'SELECT * FROM foo WHERE bar = ? --',
      ['qux'],
    ];

    yield 'Double minus inside quoted strings' => [
      <<<'SQL'
SELECT * FROM foo
 WHERE bar = 'a -- :not_a_param1' AND baz = :a_param1
   AND bar = "b -- :not_a_param2" AND baz = :a_param2
   AND bar = 'c--d' AND baz = :a_param3
   AND bar = '--' AND baz = :a_param4
   AND `e -- f` = :a_param5
SQL,
      [':a_param1' => 'qux', ':a_param2' => 'git', ':a_param3' => 'foo', ':a_param4' => 'bar', ':a_param5' => 'baz'],
      <<<'SQL'
SELECT * FROM foo
 WHERE bar = 'a -- :not_a_param1' AND baz = ?
   AND bar = "b -- :not_a_param2" AND baz = ?
   AND bar = 'c--d' AND baz = ?
   AND bar = '--' AND baz = ?
   AND `e -- f` = ?
SQL,
      ['qux', 'git', 'foo', 'bar', 'baz'],
    ];

    yield 'Backtick escaped by doubling inside backtick quoted identifier' => [
      "SELECT `it``s :not_a_param ?`, :a_param",
      [':a_param' => 'qux'],
      "SELECT `it``s :not_a_param ?`, ?",
      ['qux'],
    ];

    yield 'Backslash at the end of a backtick quoted identifier' => [
      'SELECT `a\`, :a_param FROM `t`',
      [':a_param' => 'qux'],
      'SELECT `a\`, ? FROM `t`',
      ['qux'],
    ];

    yield 'Single quote escaped by backslash inside single quoted literal' => [
      "SELECT 'it\'s :not_a_param ?', :a_param",
      [':a_param' => 'qux'],
      "SELECT 'it\'s :not_a_param ?', ?",
      ['qux'],
    ];

    yield 'Double quote escaped by backslash inside double quoted literal that includes a string part equal to a named parameter' => [
      'SELECT "a\", :a_param, ", b, :a_param',
      [':a_param' => 'qux'],
      'SELECT "a\", :a_param, ", b, ?',
      ['qux'],
    ];

    yield 'Double quote escaped by backslash inside double quoted literal' => [
      'SELECT "say \" :not_a_param ?", :a_param',
      [':a_param' => 'qux'],
      'SELECT "say \" :not_a_param ?", ?',
      ['qux'],
    ];

    yield 'Double quote escaped by backslash with SQL mode NO_BACKSLASH_ESCAPES set' => [
      'SELECT "say \" :not_a_param ?", :a_param',
      [':a_param' => 'qux'],
      'SELECT "say \" :not_a_param ?", ?',
      ['qux'],
      'noBackslashEscapes' => TRUE,
      'expectedExceptionMessage' => 'Missing Named Parameter not_a_param',
    ];

    yield 'Escaped question' => [
      <<<'SQL'
SELECT '{"a":null}'::jsonb ?? :key
SQL,
      [':key' => 'qux'],
      <<<'SQL'
SELECT '{"a":null}'::jsonb ?? ?
SQL,
      ['qux'],
    ];
  }

  /**
   * Tests reusing the parser object.
   *
   * @see ::parse
   * @see ::getConvertedSQL
   * @see ::getConvertedParameters
   */
  public function testParseReuseObject(): void {
    $converter = new NamedPlaceholderConverter();
    $converter->parse('SELECT ?', ['foo']);
    $this->assertSame('SELECT ?', $converter->getConvertedSQL());
    $this->assertSame(['foo'], $converter->getConvertedParameters());

    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessageIs('Missing Positional Parameter 0');
    $converter->parse('SELECT ?', []);
  }

}
