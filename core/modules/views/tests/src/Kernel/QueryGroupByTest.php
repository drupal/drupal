<?php

declare(strict_types=1);

namespace Drupal\Tests\views\Kernel;

use Drupal\entity_test\Entity\EntityTestMul;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\TestTools\Attribute\ShareEnvironment;
use Drupal\views\Plugin\views\query\Sql;
use Drupal\views\Views;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests aggregate functionality of views, for example count.
 */
#[Group('views')]
#[RunTestsInSeparateProcesses]
#[ShareEnvironment(FALSE)]
class QueryGroupByTest extends ViewsKernelTestBase {

  /**
   * Views used by this test.
   *
   * @var array
   */
  public static $testViews = [
    'test_group_by_in_filters',
    'test_aggregate_count',
    'test_aggregate_count_function',
    'test_aggregate_count_numeric',
    'test_aggregate_decimal',
    'test_group_by_count',
    'test_group_by_count_multicardinality',
    'test_group_by_field_not_within_bundle',
  ];

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'entity_test',
    'field',
    'language',
  ];

  /**
   * The storage for the test entity type.
   *
   * @var \Drupal\Core\Entity\Sql\SqlContentEntityStorage
   */
  public $storage;

  /**
   * {@inheritdoc}
   */
  protected function setUp($import_test_views = TRUE): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('entity_test');
    $this->installEntitySchema('entity_test_mul');

    $this->storage = $this->container->get('entity_type.manager')->getStorage('entity_test');

    ConfigurableLanguage::createFromLangcode('it')->save();
  }

  /**
   * Tests aggregate count feature.
   */
  public function testAggregateCount(): void {
    $this->setupTestEntities();

    $view = Views::getView('test_aggregate_count');
    $this->executeView($view);

    $this->assertCount(2, $view->result, 'Make sure the count of items is right.');

    $types = [];
    foreach ($view->result as $item) {
      // num_records is an alias for id.
      $types[$item->entity_test_name] = $item->num_records;
    }

    $this->assertEquals(4, $types['name1']);
    $this->assertEquals(3, $types['name2']);
  }

  /**
   * Tests aggregate count feature with no group by.
   */
  public function testAggregateCountFunction(): void {
    $this->setupTestEntities();

    $view = Views::getView('test_aggregate_count_function');
    $this->executeView($view);

    $this->assertEquals(7, $view->result[0]->id);
    $this->assertCount(1, $view->result, 'Make sure the count of rows is one.');
  }

  /**
   * Tests aggregate count feature with a numeric field.
   */
  public function testAggregateCountNumeric(): void {
    // Create 4 entities with one timestamp.
    for ($i = 0; $i < 4; $i++) {
      $this->storage->create([
        'name' => $this->randomMachineName(),
        // Tue, 8 Apr 2025 - 10:45.
        'created' => '1744073136',
      ])->save();
    }
    // Create 3 entities with another timestamp.
    for ($i = 0; $i < 3; $i++) {
      $this->storage->create([
        'name' => $this->randomMachineName(),
        // Tue, 1 Apr 2025 - 10:46.
        'created' => '1743464778',
      ])->save();
    }

    $view = Views::getView('test_aggregate_count_numeric');
    $this->executeView($view);

    $this->assertCount(2, $view->result);
    $this->assertEquals('4', $view->getStyle()->getField(0, 'created_count'));
    $this->assertEquals('Tue, 8 Apr 2025 - 10:45', $view->getStyle()->getField(0, 'created_group'));
    $this->assertEquals('3', $view->getStyle()->getField(1, 'created_count'));
    $this->assertEquals('Tue, 1 Apr 2025 - 10:46', $view->getStyle()->getField(1, 'created_group'));
  }

  /**
   * Tests formatted output for an aggregated decimal field.
   */
  public function testAggregateDecimalOutput(): void {
    FieldStorageConfig::create([
      'field_name' => 'field_decimal',
      'entity_type' => 'entity_test',
      'type' => 'decimal',
      'settings' => [
        'precision' => 10,
        'scale' => 3,
      ],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_decimal',
      'entity_type' => 'entity_test',
      'bundle' => 'entity_test',
    ])->save();

    // The test view rounds the sum, 5.789, to two decimal places and uses a
    // comma as the decimal point, resulting in "5,79".
    $this->storage->create([
      'name' => $this->randomMachineName(),
      'field_decimal' => '1.234',
    ])->save();
    $this->storage->create([
      'name' => $this->randomMachineName(),
      'field_decimal' => '4.555',
    ])->save();

    $view = Views::getView('test_aggregate_decimal');
    $this->executeView($view);

    $this->assertCount(1, $view->result);
    $this->assertEquals('5,79', $view->getStyle()->getField(0, 'field_decimal'));
  }

  /**
   * Provides a test helper which runs a view with some aggregation function.
   *
   * @param string|null $aggregation_function
   *   Which aggregation function should be used, for example sum or count. If
   *   NULL is passed the aggregation will be tested with no function.
   * @param array $values
   *   The expected views result.
   */
  public function groupByTestHelper($aggregation_function, array $values): void {
    $this->setupTestEntities();

    $view = Views::getView('test_group_by_count');
    $view->setDisplay();
    // There is no need for a function in order to have aggregation.
    if (empty($aggregation_function)) {
      // The test table has 2 fields ('id' and 'name'). We'll remove 'id'
      // because it's unique and will test aggregation on 'name'.
      unset($view->displayHandlers->get('default')->options['fields']['id']);
    }
    else {
      $view->displayHandlers->get('default')->options['fields']['id']['group_type'] = $aggregation_function;
    }

    $this->executeView($view);

    $this->assertCount(2, $view->result, 'Make sure the count of items is right.');
    // Group by name to identify the right count.
    $results = [];
    foreach ($view->result as $item) {
      $results[$item->entity_test_name] = $item->id;
    }
    $aggregation_function ??= 'NULL';
    $this->assertEquals($values[0], $results['name1'], "Aggregation with $aggregation_function and group by name: name1 returned the expected amount of results");
    $this->assertEquals($values[1], $results['name2'], "Aggregation with $aggregation_function and group by name: name2 returned the expected amount of results");
  }

  /**
   * Helper method that creates some test entities.
   */
  protected function setupTestEntities(): void {
    // Create 4 entities with name1 and 3 entities with name2.
    $entity_1 = [
      'name' => 'name1',
    ];

    $this->storage->create($entity_1)->save();
    $this->storage->create($entity_1)->save();
    $this->storage->create($entity_1)->save();
    $this->storage->create($entity_1)->save();

    $entity_2 = [
      'name' => 'name2',
    ];
    $this->storage->create($entity_2)->save();
    $this->storage->create($entity_2)->save();
    $this->storage->create($entity_2)->save();
  }

  /**
   * Tests the count aggregation function.
   */
  public function testGroupByCount(): void {
    $this->groupByTestHelper('count', [4, 3]);
  }

  /**
   * Tests the sum aggregation function.
   */
  public function testGroupBySum(): void {
    $this->groupByTestHelper('sum', [10, 18]);
  }

  /**
   * Tests the average aggregation function.
   */
  public function testGroupByAverage(): void {
    $this->groupByTestHelper('avg', [2.5, 6]);
  }

  /**
   * Tests the min aggregation function.
   */
  public function testGroupByMin(): void {
    $this->groupByTestHelper('min', [1, 5]);
  }

  /**
   * Tests the max aggregation function.
   */
  public function testGroupByMax(): void {
    $this->groupByTestHelper('max', [4, 7]);
  }

  /**
   * Tests aggregation with no specific function.
   */
  public function testGroupByNone(): void {
    $this->groupByTestHelper(NULL, [1, 5]);
  }

  /**
   * Tests group by with filters.
   */
  public function testGroupByCountOnlyFilters(): void {
    // Check if GROUP BY and HAVING are included when a view
    // doesn't display SUM, COUNT, MAX, etc. functions in SELECT statement.

    for ($x = 0; $x < 10; $x++) {
      $this->storage->create(['name' => 'name1'])->save();
    }

    $view = Views::getView('test_group_by_in_filters');
    $this->executeView($view);

    $this->assertStringContainsString('GROUP BY', (string) $view->build_info['query'], 'Make sure that GROUP BY is in the query');
    $this->assertStringContainsString('HAVING', (string) $view->build_info['query'], 'Make sure that HAVING is in the query');
  }

  /**
   * Tests grouping on base field.
   */
  public function testGroupByBaseField(): void {
    $this->setupTestEntities();

    $view = Views::getView('test_group_by_count');
    $view->setDisplay();
    // This tests that the GROUP BY portion of the query is properly formatted
    // to include the base table to avoid ambiguous field errors.
    $view->displayHandlers->get('default')->options['fields']['name']['group_type'] = 'min';
    unset($view->displayHandlers->get('default')->options['fields']['id']['group_type']);
    $this->executeView($view);
    $this->assertMatchesRegularExpression('/GROUP BY .*[^\w\s]entity_test[^\w\s]\.[^\w\s]id[^\w\s]/', (string) $view->build_info['query'], 'GROUP BY field includes the base table name when grouping on the base field.');
  }

  /**
   * Tests grouping a field with cardinality > 1.
   */
  public function testGroupByFieldWithCardinality(): void {
    $field_storage = FieldStorageConfig::create([
      'type' => 'integer',
      'field_name' => 'field_test',
      'cardinality' => 4,
      'entity_type' => 'entity_test_mul',
    ]);
    $field_storage->save();
    $field = FieldConfig::create([
      'field_name' => 'field_test',
      'entity_type' => 'entity_test_mul',
      'bundle' => 'entity_test_mul',
    ]);
    $field->save();

    $entities = [];
    $entity = EntityTestMul::create([
      'field_test' => [1, 1, 1],
    ]);
    $entity->save();
    $entities[] = $entity;

    $entity = EntityTestMul::create([
      'field_test' => [2, 2, 2],
    ]);
    $entity->save();
    $entities[] = $entity;

    $entity = EntityTestMul::create([
      'field_test' => [2, 2, 2],
    ]);
    $entity->save();
    $entities[] = $entity;

    $view = Views::getView('test_group_by_count_multicardinality');
    $this->executeView($view);
    $this->assertCount(2, $view->result);

    $this->assertEquals('3', $view->getStyle()->getField(0, 'id'));
    $this->assertEquals('1', $view->getStyle()->getField(0, 'field_test'));
    $this->assertEquals('6', $view->getStyle()->getField(1, 'id'));
    $this->assertEquals('2', $view->getStyle()->getField(1, 'field_test'));

    $entities[2]->field_test[0]->value = 3;
    $entities[2]->field_test[1]->value = 4;
    $entities[2]->field_test[2]->value = 5;
    $entities[2]->save();

    $view = Views::getView('test_group_by_count_multicardinality');
    $this->executeView($view);
    $this->assertCount(5, $view->result);

    $this->assertEquals('3', $view->getStyle()->getField(0, 'id'));
    $this->assertEquals('1', $view->getStyle()->getField(0, 'field_test'));
    $this->assertEquals('3', $view->getStyle()->getField(1, 'id'));
    $this->assertEquals('2', $view->getStyle()->getField(1, 'field_test'));
    $this->assertEquals('1', $view->getStyle()->getField(2, 'id'));
    $this->assertEquals('3', $view->getStyle()->getField(2, 'field_test'));
    $this->assertEquals('1', $view->getStyle()->getField(3, 'id'));
    $this->assertEquals('4', $view->getStyle()->getField(3, 'field_test'));
    $this->assertEquals('1', $view->getStyle()->getField(4, 'id'));
    $this->assertEquals('5', $view->getStyle()->getField(4, 'field_test'));

    // Check that translated values are correctly retrieved and are not grouped
    // into the original entity.
    $translation = $entity->addTranslation('it');
    $translation->field_test = [6, 6, 6];
    $translation->save();

    $view = Views::getView('test_group_by_count_multicardinality');
    $this->executeView($view);

    $this->assertCount(6, $view->result);
    $this->assertEquals('3', $view->getStyle()->getField(5, 'id'));
    $this->assertEquals('6', $view->getStyle()->getField(5, 'field_test'));
  }

  /**
   * Tests aggregate functions on a configurable field.
   *
   * @param string $group_type
   *   The aggregation function.
   * @param int $expected
   *   The expected aggregated value.
   * @param string $additional_function
   *   The expected function applied to the additional fields.
   */
  #[DataProvider('providerAggregateConfigurableField')]
  public function testAggregateConfigurableField(string $group_type, int $expected, string $additional_function): void {
    FieldStorageConfig::create([
      'type' => 'integer',
      'field_name' => 'field_test',
      'cardinality' => 4,
      'entity_type' => 'entity_test_mul',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_test',
      'entity_type' => 'entity_test_mul',
      'bundle' => 'entity_test_mul',
    ])->save();

    EntityTestMul::create(['field_test' => [1, 3]])->save();
    EntityTestMul::create(['field_test' => [1, 3]])->save();

    $view = Views::getView('test_group_by_count_multicardinality');
    $view->setDisplay();
    $display = $view->displayHandlers->get('default');
    unset($display->options['fields']['id']);
    $display->options['sorts'] = [];
    $display->options['fields']['field_test']['group_type'] = $group_type;
    $this->executeView($view);

    $this->assertCount(1, $view->result);
    // PostgreSQL returns the average as a numeric with trailing zeros.
    $this->assertEquals($expected, (float) (string) $view->getStyle()->getField(0, 'field_test'));
    // The value column keeps the selected aggregate function. Additional fields
    // use MIN() for counts and numeric-only functions, preserving column values
    // and avoiding PostgreSQL errors on string columns such as langcode.
    $aliases = $view->field['field_test']->aliases;
    assert($view->query instanceof Sql);
    $this->assertSame($group_type, $view->query->fields[$aliases['field_test_value']]['function']);
    foreach (['delta', 'langcode', 'bundle'] as $additional_field) {
      $this->assertSame($additional_function, $view->query->fields[$aliases[$additional_field]]['function']);
    }
  }

  /**
   * Data provider for testAggregateConfigurableField().
   */
  public static function providerAggregateConfigurableField(): array {
    return [
      'count' => ['count', 4, 'min'],
      'count distinct' => ['count_distinct', 2, 'min'],
      'sum' => ['sum', 8, 'min'],
      'average' => ['avg', 2, 'min'],
      'minimum' => ['min', 1, 'min'],
      'maximum' => ['max', 3, 'max'],
    ];
  }

  /**
   * Tests group by with a non-existent field on some bundle.
   */
  public function testGroupByWithFieldsNotExistingOnBundle(): void {
    $field_storage = FieldStorageConfig::create([
      'type' => 'integer',
      'field_name' => 'field_test',
      'cardinality' => 4,
      'entity_type' => 'entity_test_mul',
    ]);
    $field_storage->save();
    $field = FieldConfig::create([
      'field_name' => 'field_test',
      'entity_type' => 'entity_test_mul',
      'bundle' => 'entity_test_mul',
    ]);
    $field->save();

    $entities = [];
    $entity = EntityTestMul::create([
      'field_test' => [1],
      'type' => 'entity_test_mul',
    ]);
    $entity->save();
    $entities[] = $entity;

    $entity = EntityTestMul::create([
      'type' => 'entity_test_mul2',
    ]);
    $entity->save();
    $entities[] = $entity;

    $view = Views::getView('test_group_by_field_not_within_bundle');
    $this->executeView($view);

    $this->assertCount(2, $view->result);
    // The first result is coming from entity_test_mul2, so no field could be
    // rendered.
    $this->assertEquals('', $view->getStyle()->getField(0, 'field_test'));
    // The second result is coming from entity_test_mul, so its field value
    // could be rendered.
    $this->assertEquals('1', $view->getStyle()->getField(1, 'field_test'));
  }

}
