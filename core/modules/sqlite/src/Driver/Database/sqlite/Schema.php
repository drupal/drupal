<?php

namespace Drupal\sqlite\Driver\Database\sqlite;

use Drupal\Core\Database\Exception\SchemaTableAlreadyExistsException;
use Drupal\Core\Database\Exception\SchemaTableDoesNotExistException;
use Drupal\Core\Database\Schema as DatabaseSchema;
use Drupal\Core\Database\SchemaDefinition\GeneratedColumnStorage;
use Drupal\Core\Database\SchemaException;
use Drupal\Core\Database\SchemaObjectDoesNotExistException;
use Drupal\Core\Database\SchemaObjectExistsException;

// cspell:ignore autoincrement xinfo

/**
 * @ingroup schemaapi
 * @{
 */

/**
 * SQLite implementation of \Drupal\Core\Database\Schema.
 */
class Schema extends DatabaseSchema {

  /**
   * Override DatabaseSchema::$defaultSchema.
   *
   * @var string
   */
  protected $defaultSchema = 'main';

  /**
   * {@inheritdoc}
   */
  public function tableExists($table, $add_prefix = TRUE) {
    $info = $this->getPrefixInfo($table, $add_prefix);

    // Don't use {} around sqlite_master table.
    return (bool) $this->connection->query('SELECT 1 FROM [' . $info['schema'] . '].sqlite_master WHERE type = :type AND name = :name', [
      ':type' => 'table',
      ':name' => $info['table'],
    ])->fetchField();
  }

  /**
   * {@inheritdoc}
   */
  public function fieldExists($table, $column) {
    $schema = $this->introspectSchema($table);
    return !empty($schema['fields'][$column]);
  }

  /**
   * {@inheritdoc}
   */
  public function createTableSql($name, $table) {
    if (!empty($table['primary key']) && is_array($table['primary key'])) {
      $this->validatePrimaryKeySchema($table['primary key'], $table['fields']);
    }
    if (!empty($table['unique keys'])) {
      foreach ($table['unique keys'] as $key_fields) {
        $this->validateUniqueKeySchema($key_fields);
      }
    }

    $sql = [];
    $sql[] = "CREATE TABLE {" . $name . "} (\n" . $this->createColumnsSql($name, $table) . "\n)\n";
    return array_merge($sql, $this->createIndexSql($name, $table));
  }

  /**
   * Build the SQL expression for indexes.
   */
  protected function createIndexSql($tablename, $schema) {
    $sql = [];
    $info = $this->getPrefixInfo($tablename);
    if (!empty($schema['unique keys'])) {
      foreach ($schema['unique keys'] as $key => $fields) {
        $sql[] = 'CREATE UNIQUE INDEX [' . $info['schema'] . '].[' . $info['table'] . '_' . $key . '] ON [' . $info['table'] . '] (' . $this->createKeySql($fields) . ")\n";
      }
    }
    if (!empty($schema['indexes'])) {
      foreach ($schema['indexes'] as $key => $fields) {
        $sql[] = 'CREATE INDEX [' . $info['schema'] . '].[' . $info['table'] . '_' . $key . '] ON [' . $info['table'] . '] (' . $this->createKeySql($fields) . ")\n";
      }
    }
    return $sql;
  }

  /**
   * Build the SQL expression for creating columns.
   */
  protected function createColumnsSql($tablename, $schema) {
    $sql_array = [];

    // Add the SQL statement for each field.
    foreach ($schema['fields'] as $name => $field) {
      if (isset($field['type']) && $field['type'] == 'serial') {
        if (isset($schema['primary key']) && ($key = array_search($name, $schema['primary key'])) !== FALSE) {
          unset($schema['primary key'][$key]);
        }
      }
      $sql_array[] = $this->createFieldSql($name, $this->processField($field));
    }

    // Process keys.
    if (!empty($schema['primary key'])) {
      $sql_array[] = " PRIMARY KEY (" . $this->createKeySql($schema['primary key']) . ")";
    }

    return implode(", \n", $sql_array);
  }

  /**
   * Build the SQL expression for keys.
   */
  protected function createKeySql($fields) {
    $return = [];
    foreach ($fields as $field) {
      if (is_array($field)) {
        $return[] = '[' . $field[0] . ']';
      }
      else {
        $return[] = '[' . $field . ']';
      }
    }
    return implode(', ', $return);
  }

  /**
   * Set database-engine specific properties for a field.
   *
   * @param array $field
   *   A field description array, as specified in the schema documentation.
   */
  protected function processField($field) {
    // Definitions recovered by self::introspectSchema() are already complete.
    if (isset($field['sqlite_definition'])) {
      return $field;
    }

    if (!isset($field['size'])) {
      $field['size'] = 'normal';
    }

    // Set the correct database-engine specific datatype.
    // In case one is already provided, force it to uppercase.
    if (isset($field['sqlite_type'])) {
      $field['sqlite_type'] = mb_strtoupper($field['sqlite_type']);
    }
    else {
      $map = $this->getFieldTypeMap();
      $field['sqlite_type'] = $map[$field['type'] . ':' . $field['size']];

      // Numeric fields with a specified scale have to be stored as floats.
      if ($field['sqlite_type'] === 'NUMERIC' && isset($field['scale'])) {
        $field['sqlite_type'] = 'FLOAT';
      }
    }

    if (isset($field['type']) && $field['type'] == 'serial') {
      $field['auto_increment'] = TRUE;
    }

    return $field;
  }

  /**
   * Create an SQL string for a field to be used in table create or alter.
   *
   * Before passing a field out of a schema definition into this function it has
   * to be processed by self::processField().
   *
   * @param string $name
   *   Name of the field.
   * @param array $spec
   *   The field specification, as per the schema data structure format.
   */
  protected function createFieldSql($name, $spec) {
    // A definition recovered by self::introspectSchema() is reused verbatim.
    // SQLite keeps a generated column's expression only in the CREATE TABLE
    // text, and re-deriving one from the schema array would mean parsing that
    // expression and mapping the declared type back to a Drupal type. Copying
    // the original definition avoids both.
    if (isset($spec['sqlite_definition'])) {
      return $spec['sqlite_definition'];
    }

    $name = $this->connection->escapeField($name);
    if (!empty($spec['auto_increment'])) {
      $sql = $name . " INTEGER PRIMARY KEY AUTOINCREMENT";
      if (!empty($spec['unsigned'])) {
        $sql .= ' CHECK (' . $name . '>= 0)';
      }
    }
    else {
      $sql = $name . ' ' . $spec['sqlite_type'];

      if (in_array($spec['sqlite_type'], ['VARCHAR', 'TEXT'])) {
        if (isset($spec['length'])) {
          $sql .= '(' . $spec['length'] . ')';
        }

        if (isset($spec['binary']) && $spec['binary'] === FALSE) {
          $sql .= ' COLLATE NOCASE_UTF8';
        }
      }

      if (isset($spec['generated'])) {
        $sql .= ' GENERATED ALWAYS AS (' . $spec['generated']->generatedExpression->expression . ') ';
        $sql .= match ($spec['generated']->generatedStorage) {
          GeneratedColumnStorage::Virtual => 'VIRTUAL',
          GeneratedColumnStorage::Stored => 'STORED',
        };
      }

      if (isset($spec['not null'])) {
        if ($spec['not null']) {
          $sql .= ' NOT NULL';
        }
        else {
          $sql .= ' NULL';
        }
      }

      if (!empty($spec['unsigned'])) {
        $sql .= ' CHECK (' . $name . '>= 0)';
      }

      if (isset($spec['default'])) {
        if (is_string($spec['default'])) {
          $spec['default'] = $this->connection->quote($spec['default']);
        }
        $sql .= ' DEFAULT ' . $spec['default'];
      }

      if (empty($spec['not null']) && !isset($spec['default']) && !isset($spec['generated'])) {
        $sql .= ' DEFAULT NULL';
      }
    }
    return $sql;
  }

  /**
   * {@inheritdoc}
   */
  public function getFieldTypeMap() {
    // Put :normal last so it gets preserved by array_flip. This makes
    // it much easier for modules (such as schema.module) to map
    // database types back into schema types.
    // $map does not use drupal_static as its value never changes.
    static $map = [
      'varchar_ascii:normal' => 'VARCHAR',

      'varchar:normal'  => 'VARCHAR',
      'char:normal'     => 'CHAR',

      'text:tiny'       => 'TEXT',
      'text:small'      => 'TEXT',
      'text:medium'     => 'TEXT',
      'text:big'        => 'TEXT',
      'text:normal'     => 'TEXT',

      'serial:tiny'     => 'INTEGER',
      'serial:small'    => 'INTEGER',
      'serial:medium'   => 'INTEGER',
      'serial:big'      => 'INTEGER',
      'serial:normal'   => 'INTEGER',

      'int:tiny'        => 'INTEGER',
      'int:small'       => 'INTEGER',
      'int:medium'      => 'INTEGER',
      'int:big'         => 'INTEGER',
      'int:normal'      => 'INTEGER',

      'float:tiny'      => 'FLOAT',
      'float:small'     => 'FLOAT',
      'float:medium'    => 'FLOAT',
      'float:big'       => 'FLOAT',
      'float:normal'    => 'FLOAT',

      'numeric:normal'  => 'NUMERIC',

      'blob:big'        => 'BLOB',
      'blob:normal'     => 'BLOB',

      // Only the SQLite driver has this field map to due to a fatal error
      // error caused by this driver's schema on table introspection.
      // @todo Add support to all drivers in https://drupal.org/i/3343634
      'json:normal'     => 'JSON',
    ];
    return $map;
  }

  /**
   * {@inheritdoc}
   */
  public function renameTable($table, $new_name) {
    if (!$this->tableExists($table)) {
      throw new SchemaTableDoesNotExistException("Cannot rename '$table' to '$new_name': table '$table' doesn't exist.");
    }
    if ($this->tableExists($new_name)) {
      throw new SchemaTableAlreadyExistsException("Cannot rename '$table' to '$new_name': table '$new_name' already exists.");
    }

    $schema = $this->introspectSchema($table);

    // SQLite doesn't allow you to rename tables outside of the current
    // database. So the syntax '... RENAME TO database.table' would fail.
    // So we must determine the full table name here rather than surrounding
    // the table with curly braces in case the db_prefix contains a reference
    // to a database outside of our existing database.
    $info = $this->getPrefixInfo($new_name);
    $this->executeDdlStatement('ALTER TABLE {' . $table . '} RENAME TO [' . $info['table'] . ']');

    // Drop the indexes, there is no RENAME INDEX command in SQLite.
    if (!empty($schema['unique keys'])) {
      foreach ($schema['unique keys'] as $key => $fields) {
        $this->dropIndex($table, $key);
      }
    }
    if (!empty($schema['indexes'])) {
      foreach ($schema['indexes'] as $index => $fields) {
        $this->dropIndex($table, $index);
      }
    }

    // Recreate the indexes.
    $statements = $this->createIndexSql($new_name, $schema);
    foreach ($statements as $statement) {
      $this->executeDdlStatement($statement);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function dropTable($table) {
    if (!$this->tableExists($table)) {
      return FALSE;
    }
    $this->connection->tableDropped = TRUE;
    $this->executeDdlStatement('DROP TABLE {' . $table . '}');
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function addField($table, $field, $specification, $keys_new = []) {
    if (!$this->tableExists($table)) {
      throw new SchemaTableDoesNotExistException("Cannot add field '$table.$field': table doesn't exist.");
    }
    if ($this->fieldExists($table, $field)) {
      throw new SchemaObjectExistsException("Cannot add field '$table.$field': field already exists.");
    }
    if (!empty($keys_new['primary key'])) {
      $this->validatePrimaryKeySchema($keys_new['primary key'], [$field => $specification]);
    }
    if (!empty($keys_new['unique keys'])) {
      foreach ($keys_new['unique keys'] as $key_fields) {
        $this->validateUniqueKeySchema($key_fields);
      }
    }

    // SQLite doesn't have a full-featured ALTER TABLE statement. It only
    // supports adding new fields to a table, in some simple cases. In most
    // cases, we have to create a new table and copy the data over. ALTER TABLE
    // can add a VIRTUAL generated column, but not a STORED one.
    $stored_generated = isset($specification['generated']) && $specification['generated']->generatedStorage === GeneratedColumnStorage::Stored;
    if (!$stored_generated && empty($keys_new) && (empty($specification['not null']) || isset($specification['default']))) {
      // When we don't have to create new keys and we are not creating a NOT
      // NULL column without a default value, we can use the quicker version.
      $query = 'ALTER TABLE {' . $table . '} ADD ' . $this->createFieldSql($field, $this->processField($specification));
      $this->executeDdlStatement($query);

      // Apply the initial value if set.
      if (isset($specification['initial_from_field'])) {
        if (isset($specification['initial'])) {
          $expression = 'COALESCE(' . $specification['initial_from_field'] . ', :default_initial_value)';
          $arguments = [':default_initial_value' => $specification['initial']];
        }
        else {
          $expression = $specification['initial_from_field'];
          $arguments = [];
        }
        $this->connection->update($table)
          ->expression($field, $expression, $arguments)
          ->execute();
      }
      elseif (isset($specification['initial'])) {
        $this->connection->update($table)
          ->fields([$field => $specification['initial']])
          ->execute();
      }
    }
    else {
      // We cannot add the field directly. Use the slower table alteration
      // method, starting from the old schema.
      $old_schema = $this->introspectSchema($table);
      $new_schema = $old_schema;

      // Add the new field.
      $new_schema['fields'][$field] = $specification;

      // Build the mapping between the old fields and the new fields.
      $mapping = [];
      if (isset($specification['initial_from_field'])) {
        // If we have an initial value, copy it over.
        if (isset($specification['initial'])) {
          $expression = 'COALESCE(' . $specification['initial_from_field'] . ', :default_initial_value)';
          $arguments = [':default_initial_value' => $specification['initial']];
        }
        else {
          $expression = $specification['initial_from_field'];
          $arguments = [];
        }
        $mapping[$field] = [
          'expression' => $expression,
          'arguments' => $arguments,
        ];
      }
      elseif (isset($specification['initial'])) {
        // If we have an initial value, copy it over.
        $mapping[$field] = [
          'expression' => ':new_field_initial',
          'arguments' => [':new_field_initial' => $specification['initial']],
        ];
      }
      else {
        // Else use the default of the field.
        $mapping[$field] = NULL;
      }

      // Add the new indexes.
      $new_schema = array_merge($new_schema, $keys_new);

      $this->alterTable($table, $old_schema, $new_schema, $mapping);
    }
  }

  /**
   * Create a table with a new schema containing the old content.
   *
   * As SQLite does not support ALTER TABLE (with a few exceptions) it is
   * necessary to create a new table and copy over the old content.
   *
   * @param string $table
   *   Name of the table to be altered.
   * @param array $old_schema
   *   The old schema array for the table.
   * @param array $new_schema
   *   The new schema array for the table.
   * @param array $mapping
   *   An optional mapping between the fields of the old specification and the
   *   fields of the new specification. An associative array, whose keys are
   *   the fields of the new table, and values can take two possible forms:
   *     - a simple string, which is interpreted as the name of a field of the
   *       old table,
   *     - an associative array with two keys 'expression' and 'arguments',
   *       that will be used as an expression field.
   */
  protected function alterTable($table, $old_schema, $new_schema, array $mapping = []) {
    $i = 0;
    do {
      $new_table = $table . '_' . $i++;
    } while ($this->tableExists($new_table));

    $this->createTable($new_table, $new_schema);

    // Build a SQL query to migrate the data from the old table to the new.
    $select = $this->connection->select($table);

    // Complete the mapping. Generated columns are computed by the database and
    // reject writes, so they take no part in the data copy.
    $generated = array_filter(
      $new_schema['fields'],
      fn (array $spec): bool => isset($spec['sqlite_definition']) || isset($spec['generated']),
    );
    $possible_keys = array_keys(array_diff_key($new_schema['fields'], $generated));
    $mapping += array_combine($possible_keys, $possible_keys);
    $mapping = array_diff_key($mapping, $generated);

    // Now add the fields.
    foreach ($mapping as $field_alias => $field_source) {
      // Just ignore this field (ie. use its default value).
      if (!isset($field_source)) {
        continue;
      }

      if (is_array($field_source)) {
        $select->addExpression($field_source['expression'], $field_alias, $field_source['arguments']);
      }
      else {
        $select->addField($table, $field_source, $field_alias);
      }
    }

    // Execute the data migration query.
    $this->connection->insert($new_table)
      ->from($select)
      ->execute();

    $old_count = $this->connection->query('SELECT COUNT(*) FROM {' . $table . '}')->fetchField();
    $new_count = $this->connection->query('SELECT COUNT(*) FROM {' . $new_table . '}')->fetchField();
    if ($old_count == $new_count) {
      $this->dropTable($table);
      $this->renameTable($new_table, $table);
    }
  }

  /**
   * Find out the schema of a table.
   *
   * This function uses introspection methods provided by the database to
   * create a schema array. This is useful, for example, during update when
   * the old schema is not available.
   *
   * @param string $table
   *   Name of the table.
   *
   * @return array
   *   An array representing the schema.
   *
   * @throws \Exception
   *   If a column of the table could not be parsed.
   * @throws \Drupal\Core\Database\SchemaException
   *   If the definition of a generated column could not be recovered.
   */
  protected function introspectSchema($table) {
    $mapped_fields = array_flip($this->getFieldTypeMap());
    $schema = [
      'fields' => [],
      'primary key' => [],
      'unique keys' => [],
      'indexes' => [],
    ];

    $info = $this->getPrefixInfo($table);
    // table_xinfo is table_info plus the hidden columns, which is how generated
    // columns are reported. Without them a table rebuilt from this schema would
    // silently lose every generated column it had.
    // @see https://www.sqlite.org/pragma.html#pragma_table_xinfo
    $result = $this->connection->query('PRAGMA [' . $info['schema'] . '].table_xinfo([' . $info['table'] . '])');
    $definitions = NULL;
    foreach ($result as $row) {
      // The hidden flag is 0 for an ordinary column, 1 for a hidden virtual
      // table column, 2 for a VIRTUAL generated column and 3 for a STORED one.
      if ((int) $row->hidden === 1) {
        continue;
      }
      if ((int) $row->hidden > 1) {
        $definitions ??= $this->getColumnDefinitions($info['schema'], $info['table']);
        if (!isset($definitions[$row->name])) {
          throw new SchemaException("Unable to recover the definition of generated column {$row->name}");
        }
        $schema['fields'][$row->name] = ['sqlite_definition' => $definitions[$row->name]];
        continue;
      }

      if (preg_match('/^([^(]+)\((.*)\)$/', $row->type, $matches)) {
        $type = $matches[1];
        $length = $matches[2];
      }
      else {
        $type = $row->type;
        $length = NULL;
      }
      if (isset($mapped_fields[$type])) {
        [$type, $size] = explode(':', $mapped_fields[$type]);
        $schema['fields'][$row->name] = [
          'type' => $type,
          'size' => $size,
          'not null' => !empty($row->notnull) || $row->pk !== "0",
        ];
        if ($length) {
          $schema['fields'][$row->name]['length'] = $length;
        }

        // Convert the default into a properly typed value.
        if ($row->dflt_value === 'NULL') {
          $schema['fields'][$row->name]['default'] = NULL;
        }
        elseif (is_string($row->dflt_value) && $row->dflt_value[0] === '\'') {
          // Remove the wrapping single quotes. And replace duplicate single
          // quotes with a single quote.
          $schema['fields'][$row->name]['default'] = str_replace("''", "'", substr($row->dflt_value, 1, -1));
        }
        elseif (is_numeric($row->dflt_value)) {
          // Adding 0 to a string will cause PHP to convert it to a float or
          // an integer depending on what the string is. For example:
          // - '1' + 0 = 1
          // - '1.0' + 0 = 1.0
          $schema['fields'][$row->name]['default'] = $row->dflt_value + 0;
        }
        else {
          $schema['fields'][$row->name]['default'] = $row->dflt_value;
        }
        // $row->pk contains a number that reflects the primary key order. We
        // use that as the key and sort (by key) below to return the primary key
        // in the same order that it is stored in.
        if ($row->pk) {
          $schema['primary key'][$row->pk] = $row->name;
        }
      }
      else {
        throw new \Exception("Unable to parse the column type " . $row->type);
      }
    }
    ksort($schema['primary key']);
    // Re-key the array because $row->pk starts counting at 1.
    $schema['primary key'] = array_values($schema['primary key']);

    $indexes = [];
    $result = $this->connection->query('PRAGMA [' . $info['schema'] . '].index_list([' . $info['table'] . '])');
    foreach ($result as $row) {
      if (!str_starts_with($row->name, 'sqlite_autoindex_')) {
        $indexes[] = [
          'schema_key' => $row->unique ? 'unique keys' : 'indexes',
          'name' => $row->name,
        ];
      }
    }
    foreach ($indexes as $index) {
      $name = $index['name'];
      // Get index name without prefix.
      $index_name = substr($name, strlen($info['table']) + 1);
      $result = $this->connection->query('PRAGMA [' . $info['schema'] . '].index_info([' . $name . '])');
      foreach ($result as $row) {
        $schema[$index['schema_key']][$index_name][] = $row->name;
      }
    }
    return $schema;
  }

  /**
   * Returns the column definitions of a table, as SQLite stored them.
   *
   * SQLite has no pragma that returns the expression or the storage kind of a
   * generated column, so the CREATE TABLE statement kept in sqlite_master is
   * the only place to read them from.
   *
   * @param string $schema
   *   Name of the attached database holding the table.
   * @param string $table
   *   Prefixed name of the table.
   *
   * @return array<string, string>
   *   The definition text of each column, keyed by column name. Columns whose
   *   name cannot be read are omitted.
   */
  protected function getColumnDefinitions(string $schema, string $table): array {
    $statement = $this->connection->query('SELECT [sql] FROM [' . $schema . '].[sqlite_master] WHERE [type] = :type AND [name] = :name', [
      ':type' => 'table',
      ':name' => $table,
    ])->fetchField();
    if (!is_string($statement)) {
      return [];
    }

    $definitions = [];
    foreach ($this->splitColumnDefinitions($statement) as $definition) {
      // The column name is the first token, quoted or bare.
      if (($past = $this->skipQuotedRun($definition, 0)) !== NULL) {
        $quote = $definition[0] === '[' ? ']' : $definition[0];
        $name = str_replace($quote . $quote, $quote, substr($definition, 1, $past - 2));
      }
      elseif (preg_match('/^\S+/', $definition, $matches) === 1) {
        $name = $matches[0];
        // Drupal quotes column names, so a bare constraint keyword here
        // belongs to a table constraint rather than to a column.
        if (in_array(strtoupper($name), [
          'CHECK',
          'CONSTRAINT',
          'FOREIGN',
          'PRIMARY',
          'UNIQUE',
        ], TRUE)) {
          continue;
        }
      }
      else {
        continue;
      }
      $definitions[$name] = $definition;
    }
    return $definitions;
  }

  /**
   * Splits the column definition list of a CREATE TABLE statement.
   *
   * @param string $statement
   *   The CREATE TABLE statement.
   *
   * @return list<string>
   *   The comma separated parts of the definition list. Table constraints are
   *   included, since they are not distinguishable from columns here.
   */
  protected function splitColumnDefinitions(string $statement): array {
    $open = strpos($statement, '(');
    if ($open === FALSE) {
      return [];
    }

    $parts = [];
    $current = '';
    $depth = 0;
    $length = strlen($statement);
    for ($i = $open; $i < $length; $i++) {
      // Parentheses and commas inside a quoted run are just text.
      if (($past = $this->skipQuotedRun($statement, $i)) !== NULL) {
        $current .= substr($statement, $i, $past - $i);
        $i = $past - 1;
        continue;
      }
      // Commas and parentheses inside a comment are just text too.
      if (($past = $this->skipComment($statement, $i)) !== NULL) {
        $current .= substr($statement, $i, $past - $i);
        $i = $past - 1;
        continue;
      }
      $character = $statement[$i];
      if ($character === '(') {
        $depth++;
        // Skip the parenthesis that opens the definition list.
        if ($depth === 1) {
          continue;
        }
      }
      elseif ($character === ')') {
        $depth--;
        if ($depth === 0) {
          break;
        }
      }
      elseif ($character === ',' && $depth === 1) {
        $parts[] = trim($current);
        $current = '';
        continue;
      }
      $current .= $character;
    }
    $parts[] = trim($current);

    return array_values(array_filter($parts, fn (string $part): bool => $part !== ''));
  }

  /**
   * Returns the offset past a quoted run of SQL.
   *
   * @param string $sql
   *   The SQL to scan.
   * @param int $offset
   *   Offset to scan from.
   *
   * @return int|null
   *   Offset of the first character after the closing quote, or NULL if
   *   $offset does not open a quoted run or the run is unterminated.
   */
  protected function skipQuotedRun(string $sql, int $offset): ?int {
    $close = match ($sql[$offset] ?? '') {
      "'" => "'",
      '"' => '"',
      '`' => '`',
      '[' => ']',
      default => NULL,
    };
    if ($close === NULL) {
      return NULL;
    }

    $length = strlen($sql);
    for ($i = $offset + 1; $i < $length; $i++) {
      if ($sql[$i] !== $close) {
        continue;
      }
      // A doubled quote is an escaped one. Brackets have no escape form.
      if ($close !== ']' && ($sql[$i + 1] ?? '') === $close) {
        $i++;
        continue;
      }
      return $i + 1;
    }
    return NULL;
  }

  /**
   * Returns the offset past an SQL comment.
   *
   * @param string $sql
   *   The SQL to scan.
   * @param int $offset
   *   Offset to scan from.
   *
   * @return int|null
   *   Offset of the first character after the comment, or NULL if $offset does
   *   not open a comment or the comment is unterminated.
   */
  protected function skipComment(string $sql, int $offset): ?int {
    $opening = substr($sql, $offset, 2);
    if ($opening === '--') {
      $line_length = strcspn($sql, "\r\n", $offset + 2);
      $line_end = $offset + 2 + $line_length;
      return $line_end === strlen($sql) ? $line_end : $line_end + 1;
    }
    if ($opening === '/*') {
      $close = strpos($sql, '*/', $offset + 2);
      return $close === FALSE ? NULL : $close + 2;
    }
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function dropField($table, $field) {
    if (!$this->fieldExists($table, $field)) {
      return FALSE;
    }

    $old_schema = $this->introspectSchema($table);
    $new_schema = $old_schema;

    unset($new_schema['fields'][$field]);

    // Drop the primary key if the field to drop is part of it. This is
    // consistent with the behavior on PostgreSQL.
    // @see \Drupal\mysql\Driver\Database\mysql\Schema::dropField()
    if (isset($new_schema['primary key']) && in_array($field, $new_schema['primary key'], TRUE)) {
      unset($new_schema['primary key']);
    }

    // Handle possible index changes.
    foreach ($new_schema['indexes'] as $index => $fields) {
      foreach ($fields as $key => $field_name) {
        if ($field_name == $field) {
          unset($new_schema['indexes'][$index][$key]);
        }
      }
      // If this index has no more fields then remove it.
      if (empty($new_schema['indexes'][$index])) {
        unset($new_schema['indexes'][$index]);
      }
    }
    $this->alterTable($table, $old_schema, $new_schema);
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function changeField($table, $field, $field_new, $spec, $keys_new = []) {
    if (!$this->tableExists($table)) {
      throw new SchemaTableDoesNotExistException("Cannot change the definition of field '$table.$field': table doesn't exist.");
    }
    if (!$this->fieldExists($table, $field)) {
      throw new SchemaObjectDoesNotExistException("Cannot change the definition of field '$table.$field': field doesn't exist.");
    }
    if (($field != $field_new) && $this->fieldExists($table, $field_new)) {
      throw new SchemaObjectExistsException("Cannot rename field '$table.$field' to '$field_new': target field already exists.");
    }
    if (!empty($keys_new['primary key'])) {
      $this->validatePrimaryKeySchema($keys_new['primary key'], [$field_new => $spec]);
    }
    if (!empty($keys_new['unique keys'])) {
      foreach ($keys_new['unique keys'] as $key_fields) {
        $this->validateUniqueKeySchema($key_fields);
      }
    }

    $old_schema = $this->introspectSchema($table);
    $new_schema = $old_schema;

    // Map the old field to the new field.
    if ($field != $field_new) {
      $mapping[$field_new] = $field;
    }
    else {
      $mapping = [];
    }

    // Remove the previous definition and swap in the new one.
    unset($new_schema['fields'][$field]);
    $new_schema['fields'][$field_new] = $spec;

    // Map the former indexes to the new column name.
    $new_schema['primary key'] = $this->mapKeyDefinition($new_schema['primary key'], $mapping);
    foreach (['unique keys', 'indexes'] as $k) {
      foreach ($new_schema[$k] as &$key_definition) {
        $key_definition = $this->mapKeyDefinition($key_definition, $mapping);
      }
    }

    // Add in the keys from $keys_new.
    if (isset($keys_new['primary key'])) {
      $new_schema['primary key'] = $keys_new['primary key'];
    }
    foreach (['unique keys', 'indexes'] as $k) {
      if (!empty($keys_new[$k])) {
        $new_schema[$k] = $keys_new[$k] + $new_schema[$k];
      }
    }

    $this->alterTable($table, $old_schema, $new_schema, $mapping);
  }

  /**
   * Renames columns in an index definition according to a new mapping.
   *
   * @param array $key_definition
   *   The key definition.
   * @param array $mapping
   *   The new mapping.
   */
  protected function mapKeyDefinition(array $key_definition, array $mapping) {
    foreach ($key_definition as &$field) {
      // The key definition can be an array such as [$field, $length].
      if (is_array($field)) {
        $field = &$field[0];
      }

      $mapped_field = array_search($field, $mapping, TRUE);
      if ($mapped_field !== FALSE) {
        $field = $mapped_field;
      }
    }
    return $key_definition;
  }

  /**
   * {@inheritdoc}
   */
  public function addIndex($table, $name, $fields, array $spec) {
    if (!$this->tableExists($table)) {
      throw new SchemaTableDoesNotExistException("Cannot add index '$name' to table '$table': table doesn't exist.");
    }
    if ($this->indexExists($table, $name)) {
      throw new SchemaObjectExistsException("Cannot add index '$name' to table '$table': index already exists.");
    }

    $schema['indexes'][$name] = $fields;
    $statements = $this->createIndexSql($table, $schema);
    foreach ($statements as $statement) {
      $this->executeDdlStatement($statement);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function indexExists($table, $name) {
    $info = $this->getPrefixInfo($table);

    return $this->connection->query('PRAGMA [' . $info['schema'] . '].index_info([' . $info['table'] . '_' . $name . '])')->fetchField() != '';
  }

  /**
   * {@inheritdoc}
   */
  public function dropIndex($table, $name) {
    if (!$this->indexExists($table, $name)) {
      return FALSE;
    }

    $info = $this->getPrefixInfo($table);

    $this->executeDdlStatement('DROP INDEX [' . $info['schema'] . '].[' . $info['table'] . '_' . $name . ']');
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function addUniqueKey($table, $name, $fields) {
    $this->validateUniqueKeySchema($fields);
    if (!$this->tableExists($table)) {
      throw new SchemaTableDoesNotExistException("Cannot add unique key '$name' to table '$table': table doesn't exist.");
    }
    if ($this->indexExists($table, $name)) {
      throw new SchemaObjectExistsException("Cannot add unique key '$name' to table '$table': unique key already exists.");
    }

    $schema['unique keys'][$name] = $fields;
    $statements = $this->createIndexSql($table, $schema);
    foreach ($statements as $statement) {
      $this->executeDdlStatement($statement);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function dropUniqueKey($table, $name) {
    if (!$this->indexExists($table, $name)) {
      return FALSE;
    }

    $info = $this->getPrefixInfo($table);

    $this->executeDdlStatement('DROP INDEX [' . $info['schema'] . '].[' . $info['table'] . '_' . $name . ']');
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function addPrimaryKey($table, $fields) {
    if (!$this->tableExists($table)) {
      throw new SchemaTableDoesNotExistException("Cannot add primary key to table '$table': table doesn't exist.");
    }

    $old_schema = $this->introspectSchema($table);
    $new_schema = $old_schema;

    if (!empty($new_schema['primary key'])) {
      throw new SchemaObjectExistsException("Cannot add primary key to table '$table': primary key already exists.");
    }

    $new_schema['primary key'] = $fields;
    $this->validatePrimaryKeySchema($new_schema['primary key'], $new_schema['fields']);
    $this->alterTable($table, $old_schema, $new_schema);
  }

  /**
   * {@inheritdoc}
   */
  public function dropPrimaryKey($table) {
    $old_schema = $this->introspectSchema($table);
    $new_schema = $old_schema;

    if (empty($new_schema['primary key'])) {
      return FALSE;
    }

    unset($new_schema['primary key']);
    $this->alterTable($table, $old_schema, $new_schema);
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  protected function findPrimaryKeyColumns($table) {
    if (!$this->tableExists($table)) {
      return FALSE;
    }
    $schema = $this->introspectSchema($table);
    return $schema['primary key'];
  }

  /**
   * {@inheritdoc}
   */
  protected function introspectIndexSchema($table) {
    if (!$this->tableExists($table)) {
      throw new SchemaTableDoesNotExistException("The table $table doesn't exist.");
    }
    $schema = $this->introspectSchema($table);
    unset($schema['fields']);
    return $schema;
  }

  /**
   * {@inheritdoc}
   */
  public function findTables($table_expression) {
    $tables = [];

    // The SQLite implementation doesn't need to use the same filtering strategy
    // as the parent one because individually prefixed tables live in their own
    // schema (database), which means that neither the main database nor any
    // attached one will contain a prefixed table name, so we just need to loop
    // over all known schemas and filter by the user-supplied table expression.
    $attached_dbs = $this->connection->getAttachedDatabases();
    foreach ($attached_dbs as $schema) {
      // Can't use query placeholders for the schema because the query would
      // have to be :prefixsqlite_master, which does not work. We also need to
      // ignore the internal SQLite tables.
      $result = $this->connection->query("SELECT name FROM [" . $schema . "].sqlite_master WHERE type = :type AND name LIKE :table_name AND name NOT LIKE :pattern", [
        ':type' => 'table',
        ':table_name' => $table_expression,
        ':pattern' => 'sqlite_%',
      ]);
      $tables += $result->fetchAllKeyed(0, 0);
    }

    return $tables;
  }

}
