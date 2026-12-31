<?php

namespace Drupal\Core\Database;

use Drupal\Core\Database\Exception\SchemaTableAlreadyExistsException;
use Drupal\Core\Database\Exception\SchemaTableDoesNotExistException;
use Drupal\Core\Database\SchemaDefinition\Schema as SchemaDefinition;
use Drupal\Core\Database\SchemaDefinition\SchemaDefinitionType;
use Drupal\Core\Database\SchemaDefinition\Table as TableDefinition;

/**
 * Provides a base implementation for Database Schema.
 *
 * @phpstan-type TableColumnDefinition array{
 *   description?: string,
 *   type: string,
 *   serialize?: bool,
 *   size?: string,
 *   not null?: bool,
 *   default?: scalar|array<scalar>,
 *   length?: string,
 *   unsigned?: bool,
 *   precision?: int,
 *   scale?: int,
 *   binary?: bool
 * }
 * @phpstan-type TableColumns array<string, TableColumnDefinition>
 * @phpstan-type KeyColumns array<string|array{0: string, 1: int}>
 */
abstract class Schema {

  /**
   * The placeholder counter.
   *
   * @var int
   *
   * @deprecated in drupal:12.1.0 and is removed from drupal:13.0.0. There is no
   *   replacement.
   *
   * @see https://www.drupal.org/node/3640258
   */
  protected $placeholder = 0;

  /**
   * Definition of prefixInfo array structure.
   *
   * Rather than redefining DatabaseSchema::getPrefixInfo() for each driver,
   * by defining the defaultSchema variable only MySQL has to re-write the
   * method.
   *
   * @var string
   *
   * @see DatabaseSchema::getPrefixInfo()
   */
  protected $defaultSchema = 'public';

  /**
   * A unique identifier for this query object.
   *
   * @var string
   *
   * @deprecated in drupal:12.1.0 and is removed from drupal:13.0.0. There is no
   *   replacement.
   *
   * @see https://www.drupal.org/node/3640258
   */
  protected $uniqueIdentifier;

  /**
   * Constructs a new Schema object.
   *
   * @param \Drupal\Core\Database\Connection $connection
   *   The database connection.
   */
  public function __construct(
    protected $connection,
  ) {
  }

  /**
   * Deprecated.
   *
   * @deprecated in drupal:12.1.0 and is removed from drupal:13.0.0. There is no
   *   replacement.
   *
   * @see https://www.drupal.org/node/3640258
   */
  public function uniqueIdentifier() {
    @trigger_error(__METHOD__ . "() is deprecated in drupal:12.1.0 and is removed from drupal:13.0.0. There is no replacement. See https://www.drupal.org/node/3640258", E_USER_DEPRECATED);
    if (!isset($this->uniqueIdentifier)) {
      $this->uniqueIdentifier = bin2hex(random_bytes(12));
    }
    return $this->uniqueIdentifier;
  }

  /**
   * Deprecated.
   *
   * @deprecated in drupal:12.1.0 and is removed from drupal:13.0.0. There is no
   *   replacement.
   *
   * @see https://www.drupal.org/node/3640258
   */
  // @phpstan-ignore missingType.return
  public function nextPlaceholder() {
    @trigger_error(__METHOD__ . "() is deprecated in drupal:12.1.0 and is removed from drupal:13.0.0. There is no replacement. See https://www.drupal.org/node/3640258", E_USER_DEPRECATED);
    return $this->placeholder++;
  }

  /**
   * Get information about the table name and schema from the prefix.
   *
   * @param string $table
   *   Name of table to look prefix up for. Defaults to 'default' because that's
   *   default key for prefix.
   * @param bool $add_prefix
   *   Boolean that indicates whether the given table name should be prefixed.
   *
   * @return array
   *   A keyed array with information about the schema, table name and prefix.
   */
  protected function getPrefixInfo($table = 'default', $add_prefix = TRUE) {
    $info = [
      'schema' => $this->defaultSchema,
      'prefix' => $this->connection->getPrefix(),
    ];
    if ($add_prefix) {
      $table = $info['prefix'] . $table;
    }
    // If the prefix contains a period in it, then that means the prefix also
    // contains a schema reference in which case we will change the schema key
    // to the value before the period in the prefix. Everything after the dot
    // will be prefixed onto the front of the table.
    if (($pos = strpos($table, '.')) !== FALSE) {
      // Grab everything before the period.
      $info['schema'] = substr($table, 0, $pos);
      // Grab everything after the dot.
      $info['table'] = substr($table, ++$pos);
    }
    else {
      $info['table'] = $table;
    }
    return $info;
  }

  /**
   * Create names for indexes, primary keys and constraints.
   *
   * This prevents using {} around non-table names like indexes and keys.
   */
  public function prefixNonTable($table) {
    $args = func_get_args();
    $info = $this->getPrefixInfo($table);
    $args[0] = $info['table'];
    return implode('_', $args);
  }

  /**
   * Executes a data definition language (DDL) statement.
   *
   * This method allows to void an active transaction when the driver does
   * not support transactional DDL.
   *
   * @param string $sql
   *   The DDL statement to execute. This is a SQL string that may contain
   *   placeholders.
   * @param array $arguments
   *   (Optional) The associative array of arguments for the prepared
   *   statement.
   * @param array $options
   *   (Optional) An associative array of options to control how the query is
   *   run. The given options will be merged with self::defaultOptions().
   */
  protected function executeDdlStatement(string $sql, array $arguments = [], array $options = []): void {
    $this->connection->query($sql, $arguments, $options);
    // DDL statements when in a transaction force a commit in some databases.
    // Void the transaction in that case.
    if (!$this->connection->supportsTransactionalDDL() && $this->connection->transactionManager()->inTransaction()) {
      $this->connection->transactionManager()->handleAutomaticCommit();
    }
  }

  /**
   * Builds a condition to match a table name against the information_schema.
   *
   * The information_schema is a SQL standard that provides information about
   * the database server and the databases, schemas, tables, columns and users
   * within it. This makes information_schema a useful tool to use across the
   * drupal database drivers and is used by a few different functions. The
   * function below describes the conditions to be meet when querying
   * information_schema.tables for drupal tables or information associated with
   * drupal tables. Even though this is the standard method, not all databases
   * follow standards and so this method should be overwritten by a database
   * driver if the database provider uses alternate methods. Because
   * information_schema.tables is used in a few different functions, a database
   * driver will only need to override this function to make all the others
   * work. For example see core/includes/databases/mysql/schema.inc.
   *
   * @param string $table_name
   *   The name of the table in question.
   * @param string $operator
   *   The operator to apply on the 'table' part of the condition.
   * @param bool $add_prefix
   *   Boolean to indicate whether the table name needs to be prefixed.
   *
   * @return \Drupal\Core\Database\Query\Condition
   *   A Condition object.
   *
   * @deprecated in drupal:12.1.0 and is removed from drupal:13.0.0. There is no
   *   replacement.
   *
   * @see https://www.drupal.org/node/3640258
   */
  protected function buildTableNameCondition($table_name, $operator = '=', $add_prefix = TRUE) {
    @trigger_error(__METHOD__ . "() is deprecated in drupal:12.1.0 and is removed from drupal:13.0.0. There is no replacement. See https://www.drupal.org/node/3640258", E_USER_DEPRECATED);
    $info = $this->connection->getConnectionOptions();

    // Retrieve the table name and schema.
    $table_info = $this->getPrefixInfo($table_name, $add_prefix);

    $condition = $this->connection->condition('AND');
    $condition->condition('table_catalog', $info['database']);
    $condition->condition('table_schema', $table_info['schema']);
    $condition->condition('table_name', $table_info['table'], $operator);
    return $condition;
  }

  /**
   * Check if a table exists.
   *
   * @param string $table
   *   The name of the table in drupal (no prefixing).
   * @param bool $add_prefix
   *   Boolean to indicate whether the table name needs to be prefixed.
   *
   * @return bool
   *   TRUE if the given table exists, otherwise FALSE.
   */
  public function tableExists($table, bool $add_prefix = TRUE) {
    // This is implementing the ANSI standard information_schema. Drivers
    // should override this method where necessary.
    $table_info = $this->getPrefixInfo($table, $add_prefix);
    $select = $this->connection->select('information_schema.tables', 't')
      ->condition('table_catalog', $this->connection->getConnectionOptions()['database'])
      ->condition('table_schema', $table_info['schema'])
      ->condition('table_name', $table_info['table'])
      ->condition('table_type', 'BASE TABLE');
    $select->addExpression('1');
    return (bool) $select->execute()->fetchField();
  }

  /**
   * Finds all tables that are like the specified base table name.
   *
   * @param string $table_expression
   *   A case-insensitive pattern against which table names are compared. Both
   *   '_' and '%' are treated like wildcards in MySQL 'LIKE' expressions, where
   *   '_' matches any single character and '%' matches an arbitrary number of
   *   characters (including zero characters). So 'foo%bar' matches table names
   *   like 'foobar', 'fooXBar', 'fooXBaR',  or 'fooXxBar'; whereas 'foo_bar'
   *   matches 'fooXBar' and 'fooXBaR' but not 'fooBar' or 'fooXxxBar'.
   *
   * @return array
   *   Both the keys and the values are the matching tables.
   */
  public function findTables($table_expression) {
    // This is implementing the ANSI standard information_schema. Drivers
    // should override this method where necessary.
    //
    // When $table_expression is '%', meaning we need to find all the tables,
    // we prefix it with a '_' to avoid returning a no-name table with its real
    // name equal to the prefix.
    if ($table_expression === '%') {
      $table_expression = '_%';
    }
    $prefix = $this->connection->getPrefix();
    $escapedPrefix = str_replace(['%', '_'], ['\\%', '\\_'], $prefix);
    $select = $this->connection->select('information_schema.tables', 't')
      ->fields('t', ['table_name'])
      ->condition('table_catalog', $this->connection->getConnectionOptions()['database'])
      ->condition('table_schema', $this->defaultSchema)
      ->condition('table_type', 'BASE TABLE');
    $select->where(
      'LOWER([table_name]) LIKE :table_name_lower ESCAPE \'\\\'',
      [':table_name_lower' => strtolower($escapedPrefix . $table_expression)],
    );
    $select->addExpression('SUBSTRING([table_name],' . (strlen($prefix) + 1) . ')', 'unprefixed_table_name');
    return $select->execute()->fetchAllKeyed(1, 1);
  }

  /**
   * Check if a column exists in the given table.
   *
   * @param string $table
   *   The name of the table in drupal (no prefixing).
   * @param string $column
   *   The name of the column.
   *
   * @return bool
   *   TRUE if the given column exists, otherwise FALSE.
   */
  public function fieldExists($table, $column) {
    // This is implementing the ANSI standard information_schema. Drivers
    // should override this method where necessary.
    $table_info = $this->getPrefixInfo($table);
    $select = $this->connection->select('information_schema.columns', 'c')
      ->condition('table_catalog', $this->connection->getConnectionOptions()['database'])
      ->condition('table_schema', $table_info['schema'])
      ->condition('table_name', $table_info['table'])
      ->condition('column_name', $column);
    $select->addExpression('1');
    return (bool) $select->execute()->fetchField();
  }

  /**
   * Returns a mapping of Drupal schema field names to DB-native field types.
   *
   * Because different field types do not map 1:1 between databases, Drupal has
   * its own normalized field type names. This function returns a
   * driver-specific mapping table from Drupal names to the native names for
   * each database.
   *
   * @return array
   *   An array of Schema API field types to driver-specific field types.
   */
  abstract public function getFieldTypeMap();

  /**
   * Rename a table.
   *
   * @param string $table
   *   The table to be renamed.
   * @param string $new_name
   *   The new name for the table.
   *
   * @throws \Drupal\Core\Database\Exception\SchemaTableDoesNotExistException
   *   If the specified table doesn't exist.
   * @throws \Drupal\Core\Database\Exception\SchemaTableAlreadyExistsException
   *   If a table with the specified new name already exists.
   */
  abstract public function renameTable($table, $new_name);

  /**
   * Drop a table.
   *
   * @param string $table
   *   The table to be dropped.
   *
   * @return bool
   *   TRUE if the table was successfully dropped, FALSE if there was no table
   *   by that name to begin with.
   */
  abstract public function dropTable($table);

  /**
   * Add a new field to a table.
   *
   * @param string $table
   *   Name of the table to be altered.
   * @param string $field
   *   Name of the field to be added.
   * @param array $spec
   *   The field specification array, as taken from a schema definition.
   *   The specification may also contain the key 'initial', the newly
   *   created field will be set to the value of the key in all rows.
   *   This is most useful for creating NOT NULL columns with no default
   *   value in existing tables.
   *   Alternatively, the 'initial_from_field' key may be used, which will
   *   auto-populate the new field with values from the specified field.
   * @param array|null $keys_new
   *   (optional) Keys and indexes specification to be created on the
   *   table along with adding the field. The format is the same as a
   *   table specification but without the 'fields' element. If you are
   *   adding a type 'serial' field, you MUST specify at least one key
   *   or index including it in this array. See ::changeField() for more
   *   explanation why.
   *
   * @throws \Drupal\Core\Database\Exception\SchemaTableDoesNotExistException
   *   If the specified table doesn't exist.
   * @throws \Drupal\Core\Database\SchemaObjectExistsException
   *   If the specified table already has a field by that name.
   * @throws \Drupal\Core\Database\SchemaException
   *   If the specified keys fail validation.
   */
  abstract public function addField($table, $field, $spec, $keys_new = []);

  /**
   * Drop a field.
   *
   * @param string $table
   *   The table to be altered.
   * @param string $field
   *   The field to be dropped.
   *
   * @return bool
   *   TRUE if the field was successfully dropped, FALSE if there was no field
   *   by that name to begin with.
   */
  abstract public function dropField($table, $field);

  /**
   * Checks if an index exists in the given table.
   *
   * @param string $table
   *   The name of the table in drupal (no prefixing).
   * @param string $name
   *   The name of the index in drupal (no prefixing).
   *
   * @return bool
   *   TRUE if the given index exists, otherwise FALSE.
   */
  abstract public function indexExists($table, $name);

  /**
   * Add a primary key.
   *
   * @param string $table
   *   The table to be altered.
   * @param array $fields
   *   Fields for the primary key. Partial column length specifications are not
   *   allowed.
   *
   * @throws \Drupal\Core\Database\Exception\SchemaTableDoesNotExistException
   *   If the specified table doesn't exist.
   * @throws \Drupal\Core\Database\SchemaObjectExistsException
   *   If the specified table already has a primary key.
   * @throws \Drupal\Core\Database\SchemaException
   *   If the specified key fails validation.
   */
  abstract public function addPrimaryKey($table, $fields);

  /**
   * Validates a primary key schema definition.
   *
   * @param KeyColumns $key_fields
   *   An array containing the fields that will form the primary key.
   * @param TableColumns $fields
   *   (Optional) An array containing the field specifications of the table,
   *   as per the schema data structure format.
   *
   * @throws \Drupal\Core\Database\SchemaException
   *   If the specified fields fail validation.
   */
  protected function validatePrimaryKeySchema(array $key_fields, array $fields = []): void {
    // Partial column lengths are only allowed on indexes.
    foreach ($key_fields as $key_field) {
      if (is_array($key_field)) {
        @trigger_error('Specification of primary key with column length is deprecated in drupal:12.1.0 and will throw a SchemaException from drupal:13.0.0. Specify full columns for a primary key, or use an index for columns with partial length. See https://www.drupal.org/node/3375071', E_USER_DEPRECATED);
        break;
      }
    }

    // Primary key columns must be NOT NULL.
    foreach (array_intersect($this->fieldNames($key_fields), array_keys($fields)) as $field_name) {
      if (!isset($fields[$field_name]['not null']) || $fields[$field_name]['not null'] !== TRUE) {
        throw new SchemaException("The '$field_name' field specification does not define 'not null' as TRUE.");
      }
    }
  }

  /**
   * Drop the primary key.
   *
   * @param string $table
   *   The table to be altered.
   *
   * @return bool
   *   TRUE if the primary key was successfully dropped, FALSE if there was no
   *   primary key on this table to begin with.
   */
  abstract public function dropPrimaryKey($table);

  /**
   * Finds the primary key columns of a table, from the database.
   *
   * @param string $table
   *   The name of the table.
   *
   * @return string[]|false
   *   A simple array with the names of the columns composing the table's
   *   primary key, or FALSE if the table does not exist.
   *
   * @throws \RuntimeException
   *   If the driver does not override this method.
   */
  protected function findPrimaryKeyColumns($table) {
    if (!$this->tableExists($table)) {
      return FALSE;
    }
    throw new \RuntimeException("The '" . $this->connection->driver() . "' database driver does not implement " . __METHOD__);
  }

  /**
   * Add a unique key.
   *
   * @param string $table
   *   The table to be altered.
   * @param string $name
   *   The name of the key.
   * @param array $fields
   *   An array of field names. Partial column length specifications are not
   *   allowed.
   *
   * @throws \Drupal\Core\Database\Exception\SchemaTableDoesNotExistException
   *   If the specified table doesn't exist.
   * @throws \Drupal\Core\Database\SchemaObjectExistsException
   *   If the specified table already has a key by that name.
   * @throws \Drupal\Core\Database\SchemaException
   *   If the specified key fails validation.
   */
  abstract public function addUniqueKey($table, $name, $fields);

  /**
   * Validates a unique key schema definition.
   *
   * @param KeyColumns $key_fields
   *   An array containing the fields that will form the unique key.
   *
   * @throws \Drupal\Core\Database\SchemaException
   *   If the specified key fails validation.
   */
  protected function validateUniqueKeySchema(array $key_fields): void {
    foreach ($key_fields as $key_field) {
      if (is_array($key_field)) {
        @trigger_error('Specification of unique keys with column length is deprecated in drupal:12.1.0 and will throw a SchemaException from drupal:13.0.0. Specify full columns for an unique key, or use an index for columns with partial length. See https://www.drupal.org/node/3375071', E_USER_DEPRECATED);
      }
    }
  }

  /**
   * Drop a unique key.
   *
   * @param string $table
   *   The table to be altered.
   * @param string $name
   *   The name of the key.
   *
   * @return bool
   *   TRUE if the key was successfully dropped, FALSE if there was no key by
   *   that name to begin with.
   */
  abstract public function dropUniqueKey($table, $name);

  /**
   * Add an index.
   *
   * @param string $table
   *   The table to be altered.
   * @param string $name
   *   The name of the index.
   * @param array $fields
   *   An array of field names or field information; if field information is
   *   passed, it's an array whose first element is the field name and whose
   *   second is the maximum length in the index. For example, the following
   *   will use the full length of the `foo` field, but limit the `bar` field to
   *   4 characters:
   *   @code
   *     $fields = ['foo', ['bar', 4]];
   *   @endcode
   * @param array $spec
   *   The table specification for the table to be altered. This is used in
   *   order to be able to ensure that the index length is not too long.
   *   This schema definition can usually be obtained through hook_schema(), or
   *   in case the table was created by the Entity API, through the schema
   *   handler listed in the entity class definition. For reference, see
   *   SqlContentEntityStorageSchema::getDedicatedTableSchema() and
   *   SqlContentEntityStorageSchema::getSharedTableFieldSchema().
   *
   *   In order to prevent human error, it is recommended to pass in the
   *   complete table specification. However, in the edge case of the complete
   *   table specification not being available, we can pass in a partial table
   *   definition containing only the fields that apply to the index:
   *   @code
   *   $spec = [
   *     // Example partial specification for a table:
   *     'fields' => [
   *       'example_field' => [
   *         'description' => 'An example field',
   *         'type' => 'varchar',
   *         'length' => 32,
   *         'not null' => TRUE,
   *         'default' => '',
   *       ],
   *     ],
   *     'indexes' => [
   *       'table_example_field' => ['example_field'],
   *     ],
   *   ];
   *   @endcode
   *   Note that the above is a partial table definition and that we would
   *   usually pass a complete table definition as obtained through
   *   hook_schema() instead.
   *
   * @see schemaapi
   * @see hook_schema()
   *
   * @throws \Drupal\Core\Database\Exception\SchemaTableDoesNotExistException
   *   If the specified table doesn't exist.
   * @throws \Drupal\Core\Database\SchemaObjectExistsException
   *   If the specified table already has an index by that name.
   *
   * @todo remove the $spec argument whenever schema introspection is added.
   */
  abstract public function addIndex($table, $name, $fields, array $spec);

  /**
   * Drop an index.
   *
   * @param string $table
   *   The table to be altered.
   * @param string $name
   *   The name of the index.
   *
   * @return bool
   *   TRUE if the index was successfully dropped, FALSE if there was no index
   *   by that name to begin with.
   */
  abstract public function dropIndex($table, $name);

  /**
   * Finds the columns for the primary key, unique keys and indexes of a table.
   *
   * @param string $table
   *   The name of the table.
   *
   * phpcs:ignore Drupal.Commenting.FunctionComment.InvalidNoReturn
   * @return array
   *   A schema array with the following keys: 'primary key', 'unique keys' and
   *   'indexes', and values as arrays of database columns.
   *
   * @throws \Drupal\Core\Database\Exception\SchemaTableDoesNotExistException
   *   If the specified table doesn't exist.
   * @throws \RuntimeException
   *   If the driver does not implement this method.
   */
  protected function introspectIndexSchema($table) {
    if (!$this->tableExists($table)) {
      throw new SchemaTableDoesNotExistException("The table $table doesn't exist.");
    }
    throw new \RuntimeException("The '{$this->connection->driver()}' database driver does not implement " . __METHOD__);
  }

  /**
   * Change a field definition.
   *
   * IMPORTANT NOTE: To maintain database portability, you have to explicitly
   * recreate all indices and primary keys that are using the changed field.
   *
   * That means that you have to drop all affected keys and indexes with
   * Schema::dropPrimaryKey(), Schema::dropUniqueKey(), or Schema::dropIndex()
   * before calling ::changeField().
   * To recreate the keys and indices, pass the key definitions as the
   * optional $keys_new argument directly to ::changeField().
   *
   * For example, suppose you have:
   * @code
   * $schema['foo'] = [
   *   'fields' => [
   *     'bar' => ['type' => 'int', 'not null' => TRUE]
   *   ],
   *   'primary key' => ['bar']
   * ];
   * @endcode
   * and you want to change foo.bar to be type serial, leaving it as the
   * primary key. The correct sequence is:
   * @code
   * $injected_database->schema()->dropPrimaryKey('foo');
   * $injected_database->schema()->changeField('foo', 'bar', 'bar',
   *   ['type' => 'serial', 'not null' => TRUE],
   *   ['primary key' => ['bar'])];
   * @endcode
   *
   * The reasons for this are due to the different database engines:
   *
   * On PostgreSQL, changing a field definition involves adding a new field and
   * dropping an old one which* causes any indices, primary keys and sequences
   * (from serial-type fields) that use the changed field to be dropped.
   *
   * On MySQL, all type 'serial' fields must be part of at least one key
   * or index as soon as they are created. You cannot use
   * Schema::addPrimaryKey, Schema::addUniqueKey(), or Schema::addIndex()
   * for this purpose because the ALTER TABLE command will fail to add
   * the column without a key or index specification.
   * The solution is to use the optional $keys_new argument to create the key
   * or index at the same time as field.
   *
   * You could use Schema::addPrimaryKey, Schema::addUniqueKey(), or
   * Schema::addIndex() in all cases unless you are converting a field to
   * be type serial. You can use the $keys_new argument in all cases.
   *
   * @param string $table
   *   Name of the table.
   * @param string $field
   *   Name of the field to change.
   * @param string $field_new
   *   New name for the field (set to the same as $field if you don't want to
   *   change the name).
   * @param array $spec
   *   The field specification for the new field.
   * @param array|null $keys_new
   *   (optional) Keys and indexes specification to be created on the
   *   table along with changing the field. The format is the same as a
   *   table specification but without the 'fields' element.
   *
   * @throws \Drupal\Core\Database\Exception\SchemaTableDoesNotExistException
   *   If the specified table doesn't exist.
   * @throws \Drupal\Core\Database\SchemaObjectDoesNotExistException
   *   If the specified source field doesn't exist.
   * @throws \Drupal\Core\Database\SchemaObjectExistsException
   *   If the specified destination field already exists.
   * @throws \Drupal\Core\Database\SchemaException
   *   If the specified keys fail validation.
   */
  abstract public function changeField($table, $field, $field_new, $spec, $keys_new = []);

  /**
   * Creates the tables in a schema definition.
   *
   * @param \Drupal\Core\Database\SchemaDefinition\Schema $schema
   *   A Schema definition.
   *
   * @throws \Drupal\Core\Database\Exception\SchemaTableAlreadyExistsException
   *   If any of the specified tables already exists.
   * @throws \BadMethodCallException
   *   When concrete driver class is missing implementations.
   */
  final public function createSchemaFromDefinition(SchemaDefinition $schema): void {
    foreach ($schema->tables as $table) {
      $this->createTableFromDefinition($schema->type, $schema->name, $table);
    }
  }

  /**
   * Creates a new table from a table schema definition.
   *
   * @param \Drupal\Core\Database\SchemaDefinition\SchemaDefinitionType $schemaDefinitionType
   *   The type of Drupal feature providing the schema.
   * @param string $schemaName
   *   The schema name.
   * @param \Drupal\Core\Database\SchemaDefinition\Table $table
   *   The table definition.
   *
   * @throws \Drupal\Core\Database\Exception\SchemaTableAlreadyExistsException
   *   If the specified table already exists.
   * @throws \BadMethodCallException
   *   When concrete driver class is missing implementations.
   */
  final public function createTableFromDefinition(SchemaDefinitionType $schemaDefinitionType, string $schemaName, TableDefinition $table): void {
    $this->createTable($table->name, $table->toArray());
  }

  /**
   * Create a new table from a Drupal array table definition.
   *
   * @param string $name
   *   The name of the table to create.
   * @param array $table
   *   A Schema API table definition array.
   *
   * @throws \Drupal\Core\Database\Exception\SchemaTableAlreadyExistsException
   *   If the specified table already exists.
   * @throws \Drupal\Core\Database\SchemaException
   *   If the table definition fails validation.
   * @throws \BadMethodCallException
   *   When ::createTableSql() is not implemented in the concrete driver class.
   */
  public function createTable($name, $table) {
    if ($this->tableExists($name)) {
      throw new SchemaTableAlreadyExistsException("Table '$name' already exists.");
    }
    $statements = $this->createTableSql($name, $table);
    foreach ($statements as $statement) {
      $this->executeDdlStatement($statement);
    }
  }

  /**
   * Generate SQL to create a new table from a Drupal schema definition.
   *
   * This method should be implemented in extending classes.
   *
   * @param string $name
   *   The name of the table to create.
   * @param array $table
   *   A Schema API table definition array.
   *
   * phpcs:ignore Drupal.Commenting.FunctionComment.InvalidNoReturn
   * @return array
   *   An array of SQL statements to create the table.
   *
   * @throws \BadMethodCallException
   *   If the method is not implemented in the concrete driver class.
   *
   * @todo This method is called by Schema::createTable on the abstract class,
   *   and therefore should be defined as well on the abstract class to prevent
   *   static analysis errors. In D11, consider changing it to an abstract
   *   method, or to make it private for each driver, and ::createTable actually
   *   an abstract method here for implementation in each driver.
   */
  protected function createTableSql($name, $table) {
    throw new \BadMethodCallException(get_class($this) . '::createTableSql() not implemented.');
  }

  /**
   * Gets an array of field names from an array of key/index column specifiers.
   *
   * This is usually an identity function but if a key/index uses a column
   * prefix specification, this function extracts just the name.
   *
   * @param array $fields
   *   An array of key/index column specifiers.
   *
   * @return array
   *   An array of field names.
   */
  public function fieldNames($fields) {
    $return = [];
    foreach ($fields as $field) {
      if (is_array($field)) {
        $return[] = $field[0];
      }
      else {
        $return[] = $field;
      }
    }
    return $return;
  }

  /**
   * Prepare a table or column comment for database query.
   *
   * @param string $comment
   *   The comment string to prepare.
   * @param int $length
   *   Optional upper limit on the returned string length.
   *
   * @return string
   *   The prepared comment.
   */
  public function prepareComment($comment, $length = NULL) {
    // Remove semicolons to avoid triggering multi-statement check.
    $comment = strtr($comment, [';' => '.']);
    return $this->connection->quote($comment);
  }

  /**
   * Escapes a value to be used as the default value on a column.
   *
   * @param mixed $value
   *   The value to be escaped (int, float, null or string).
   *
   * @return string|int|float
   *   The escaped value.
   */
  protected function escapeDefaultValue($value) {
    if (is_null($value)) {
      return 'NULL';
    }
    return is_string($value) ? $this->connection->quote($value) : $value;
  }

  /**
   * Ensures that all the primary key fields are correctly defined.
   *
   * @param array $primary_key
   *   An array containing the fields that will form the primary key of a table.
   * @param array $fields
   *   An array containing the field specifications of the table, as per the
   *   schema data structure format.
   *
   * @throws \Drupal\Core\Database\SchemaException
   *   Thrown if any primary key field specification does not exist or if they
   *   do not define 'not null' as TRUE.
   *
   * @deprecated in drupal:12.1.0 and is removed from drupal:13.0.0. Use
   *   ::validatePrimaryKeySchema() instead.
   *
   * @see https://www.drupal.org/node/3375071
   */
  protected function ensureNotNullPrimaryKey(array $primary_key, array $fields) {
    @trigger_error(__METHOD__ . ' is deprecated in drupal:12.1.0 and is removed from drupal:13.0.0. Use ::validatePrimaryKeySchema() instead. See https://www.drupal.org/node/3375071', E_USER_DEPRECATED);
    foreach (array_intersect($primary_key, array_keys($fields)) as $field_name) {
      if (!isset($fields[$field_name]['not null']) || $fields[$field_name]['not null'] !== TRUE) {
        throw new SchemaException("The '$field_name' field specification does not define 'not null' as TRUE.");
      }
    }
  }

}
