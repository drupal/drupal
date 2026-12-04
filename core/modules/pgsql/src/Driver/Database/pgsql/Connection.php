<?php

namespace Drupal\pgsql\Driver\Database\pgsql;

use Drupal\Core\Database\Connection as DatabaseConnection;
use Drupal\Core\Database\Database;
use Drupal\Core\Database\DatabaseAccessDeniedException;
use Drupal\Core\Database\DatabaseNotFoundException;
use Drupal\Core\Database\StatementInterface;
use Drupal\Core\Database\StatementWrapperIterator;
use Drupal\Core\Database\SupportsTemporaryTablesInterface;
use Drupal\Core\Database\Transaction\TransactionManagerInterface;
use Pdo\Pgsql;

// cSpell:ignore ilike sslcert uncast

/**
 * @addtogroup database
 * @{
 */

/**
 * PostgreSQL implementation of \Drupal\Core\Database\Connection.
 */
class Connection extends DatabaseConnection implements SupportsTemporaryTablesInterface {

  /**
   * The name by which to obtain a lock for retrieve the next insert id.
   */
  const POSTGRESQL_NEXTID_LOCK = 1000;

  /**
   * Error code for "Unknown database" error.
   */
  const DATABASE_NOT_FOUND = 7;

  /**
   * Error code for "Connection failure" errors.
   *
   * Technically this is an internal error code that will only be shown in the
   * PDOException message. It will need to get extracted.
   */
  const CONNECTION_FAILURE = '08006';

  /**
   * {@inheritdoc}
   */
  protected $statementWrapperClass = StatementWrapperIterator::class;

  /**
   * A map of condition operators to PostgreSQL operators.
   *
   * In PostgreSQL, 'LIKE' is case-sensitive. ILIKE should be used for
   * case-insensitive statements. PostgreSQL doesn't automatically cast
   * fields to the right type for these operators, so the fields are cast
   * to text.
   *
   * @var string[][]
   */
  protected static $postgresqlConditionOperatorMap = [
    'LIKE' => ['operator' => 'ILIKE', 'field_suffix' => '::text'],
    'LIKE BINARY' => ['operator' => 'LIKE', 'field_suffix' => '::text'],
    'NOT LIKE' => ['operator' => 'NOT ILIKE', 'field_suffix' => '::text'],
    'REGEXP' => ['operator' => '~*', 'field_suffix' => '::text'],
    'NOT REGEXP' => ['operator' => '!~*', 'field_suffix' => '::text'],
    // Identity entries, so that conditions built with PostgreSQL operators
    // directly also get the field cast. For example, Views' StringFilter
    // maps 'LIKE' to 'ILIKE' itself before adding the condition.
    'ILIKE' => ['operator' => 'ILIKE', 'field_suffix' => '::text'],
    'NOT ILIKE' => ['operator' => 'NOT ILIKE', 'field_suffix' => '::text'],
    '~*' => ['operator' => '~*', 'field_suffix' => '::text'],
    '!~*' => ['operator' => '!~*', 'field_suffix' => '::text'],
  ];

  /**
   * {@inheritdoc}
   */
  protected $transactionalDDLSupport = TRUE;

  /**
   * {@inheritdoc}
   */
  protected $identifierQuotes = ['"', '"'];

  /**
   * An array of transaction savepoints.
   *
   * The main use for this array is to store information about transaction
   * savepoints opened to to mimic MySql's InnoDB functionality, which provides
   * an inherent savepoint before any query in a transaction.
   *
   * @var array<string,\Drupal\Core\Database\Transaction>
   *
   * @see ::addSavepoint()
   * @see ::releaseSavepoint()
   * @see ::rollbackSavepoint()
   *
   * @deprecated in drupal:11.4.0 and is removed from drupal:13.0.0. Use
   *   TransactionManager to start a transaction then call ::commitOrRelease()
   *   or ::rollback() on it.
   *
   * @see https://www.drupal.org/node/3524461
   */
  protected array $savepoints = [];

  /**
   * Constructs a connection object.
   */
  public function __construct(Pgsql $connection, array $connection_options) {
    // Sanitize the schema name here, so we do not have to do it in other
    // functions.
    if (isset($connection_options['schema']) && ($connection_options['schema'] !== 'public')) {
      $connection_options['schema'] = preg_replace('/[^A-Za-z0-9_]+/', '', $connection_options['schema']);
    }

    // We need to set the connectionOptions before the parent, because setPrefix
    // needs this.
    $this->connectionOptions = $connection_options;

    parent::__construct($connection, $connection_options);

    // Execute PostgreSQL init_commands.
    if (isset($connection_options['init_commands'])) {
      $this->connection->exec(implode('; ', $connection_options['init_commands']));
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function setPrefix($prefix) {
    assert(is_string($prefix), 'The \'$prefix\' argument to ' . __METHOD__ . '() must be a string');
    $this->prefix = $prefix;

    // Add the schema name if it is not set to public, otherwise it will use the
    // default schema name.
    $quoted_schema = '';
    if (isset($this->connectionOptions['schema']) && ($this->connectionOptions['schema'] !== 'public')) {
      $quoted_schema = $this->identifierQuotes[0] . $this->connectionOptions['schema'] . $this->identifierQuotes[1] . '.';
    }

    $this->tablePlaceholderReplacements = [
      $quoted_schema . $this->identifierQuotes[0] . str_replace('.', $this->identifierQuotes[1] . '.' . $this->identifierQuotes[0], $prefix),
      $this->identifierQuotes[1],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public static function open(#[\SensitiveParameter] array &$connection_options = []) {
    // Default to TCP connection on port 5432.
    if (empty($connection_options['port'])) {
      $connection_options['port'] = 5432;
    }

    // PostgreSQL in trust mode doesn't require a password to be supplied.
    if (empty($connection_options['password'])) {
      $connection_options['password'] = NULL;
    }
    // If the password contains a backslash it is treated as an escape character
    // http://bugs.php.net/bug.php?id=53217
    // so backslashes in the password need to be doubled up.
    // The bug was reported against pdo_pgsql 1.0.2, backslashes in passwords
    // will break on this doubling up when the bug is fixed, so check the
    // version.
    // "elseif (phpversion('pdo_pgsql') < 'version_this_was_fixed_in') {".
    else {
      $connection_options['password'] = str_replace('\\', '\\\\', $connection_options['password']);
    }

    $connection_options['database'] = (!empty($connection_options['database']) ? $connection_options['database'] : 'template1');
    $dsn = static::buildDsn($connection_options);

    // Allow PDO options to be overridden.
    $connection_options += [
      'pdo' => [],
    ];
    $connection_options['pdo'] += [
      \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
      // Prepared statements are most effective for performance when queries
      // are recycled (used several times). However, if they are not re-used,
      // prepared statements become inefficient. Since most of Drupal's
      // prepared queries are not re-used, it should be faster to emulate
      // the preparation than to actually ready statements for re-use. If in
      // doubt, reset to FALSE and measure performance.
      \PDO::ATTR_EMULATE_PREPARES => TRUE,
      // Convert numeric values to strings when fetching.
      \PDO::ATTR_STRINGIFY_FETCHES => TRUE,
    ];

    try {
      $pgsql = new Pgsql($dsn, $connection_options['username'], $connection_options['password'], $connection_options['pdo']);
    }
    catch (\PDOException $e) {
      if (static::getSQLState($e) == static::CONNECTION_FAILURE) {
        if (str_contains($e->getMessage(), 'password authentication failed for user')) {
          throw new DatabaseAccessDeniedException($e->getMessage(), $e->getCode(), $e);
        }
        elseif (str_contains($e->getMessage(), 'database') && str_contains($e->getMessage(), 'does not exist')) {
          throw new DatabaseNotFoundException($e->getMessage(), $e->getCode(), $e);
        }
      }
      throw $e;
    }

    return $pgsql;
  }

  /**
   * Builds a PostgreSQL DSN from the connection options.
   *
   * @param array $connection_options
   *   An associative array of connection options.
   *
   * @return string
   *   A PostgreSQL DSN.
   */
  protected static function buildDsn(array $connection_options): string {
    // Force PostgreSQL to use the UTF-8 character set by default.
    $parameters = [
      'host' => $connection_options['host'],
      'dbname' => $connection_options['database'],
      'port' => $connection_options['port'],
      'client_encoding' => 'UTF8',
    ];
    if (!empty($connection_options['sslmode'])) {
      $parameters['sslmode'] = $connection_options['sslmode'];
    }
    if (!empty($connection_options['sslcert'])) {
      $parameters['sslcert'] = $connection_options['sslcert'];
    }
    if (!empty($connection_options['sslkey'])) {
      $parameters['sslkey'] = $connection_options['sslkey'];
    }
    if (!empty($connection_options['sslrootcert'])) {
      $parameters['sslrootcert'] = $connection_options['sslrootcert'];
    }

    $parts = [];
    foreach ($parameters as $name => $value) {
      $parts[] = $name . '=' . static::quoteDsnValue($value);
    }

    return 'pgsql:' . implode(' ', $parts);
  }

  /**
   * Quotes and escapes a PostgreSQL DSN parameter value.
   *
   * @param string|int $value
   *   The connection option value. Base connection settings declare most
   *   values as strings, while the port may be a string or an integer.
   *
   * @return string
   *   The quoted and escaped value, safe for use in a PostgreSQL DSN.
   */
  protected static function quoteDsnValue(string|int $value): string {
    $value = (string) $value;

    return "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], $value) . "'";
  }

  /**
   * {@inheritdoc}
   */
  public function query($query, array $args = [], $options = []) {
    $options += $this->defaultOptions();

    // The PDO PostgreSQL driver has a bug which doesn't type cast booleans
    // correctly when parameters are bound using associative arrays.
    // @see http://bugs.php.net/bug.php?id=48383
    foreach ($args as &$value) {
      if (is_bool($value)) {
        $value = (int) $value;
      }
    }

    // We need to wrap queries with a savepoint if:
    // - Currently in a transaction.
    // - A 'mimic_implicit_commit' does not exist already.
    // - The query is not a savepoint query.
    if (
      $this->inTransaction() &&
      !$this->transactionManager()->has('mimic_implicit_commit') &&
      !(is_string($query) && (
        stripos($query, 'ROLLBACK TO SAVEPOINT ') === 0 ||
        stripos($query, 'RELEASE SAVEPOINT ') === 0 ||
        stripos($query, 'SAVEPOINT ') === 0
      ))
    ) {
      // Create a savepoint so we can rollback a failed query. This is so we can
      // mimic MySQL and SQLite transactions which don't fail if a single query
      // fails. This is important for tables that are created on demand. For
      // example, \Drupal\Core\Cache\DatabaseBackend.
      $savepoint = $this->startTransaction('mimic_implicit_commit');
      try {
        $return = parent::query($query, $args, $options);
        $savepoint->commitOrRelease();
      }
      catch (\Exception $e) {
        $savepoint->rollback();
        throw $e;
      }
    }
    else {
      $return = parent::query($query, $args, $options);
    }

    return $return;
  }

  /**
   * {@inheritdoc}
   */
  public function prepareStatement(string $query, array $options, bool $allow_row_count = FALSE): StatementInterface {
    // PostgreSQL doesn't automatically cast fields to the right type for the
    // (I)LIKE and regex operators. Query builder queries get a '::text'
    // type-cast when their conditions are compiled (see
    // static::$postgresqlConditionOperatorMap), but queries passed as raw SQL
    // strings may still contain uncast fields, so add the type-cast here. The
    // guard skips the rewrite for the many queries that use neither operator.
    // The optional '::text' in the pattern makes the rewrite idempotent, so
    // fields that are already cast are not cast again.
    if (stripos($query, 'LIKE') !== FALSE || str_contains($query, '~*')) {
      $rewritten = preg_replace('/ ([^ ]+?)(?:::text)? +(I*LIKE|NOT +I*LIKE|~\*|!~\*) /i', ' ${1}::text ${2} ', $query);
      if ($rewritten !== $query) {
        @trigger_error('Relying on the PostgreSQL database driver to add a ::text type-cast to fields used with LIKE and regular expression operators in SQL passed as a string is deprecated in drupal:11.5.0 and is removed from drupal:13.0.0. Add the ::text cast to the field explicitly or use the query builder. See https://www.drupal.org/node/3615418', E_USER_DEPRECATED);
        $query = $rewritten;
      }
    }
    return parent::prepareStatement($query, $options, $allow_row_count);
  }

  /**
   * {@inheritdoc}
   */
  public function queryRange($query, $from, $count, array $args = [], array $options = []) {
    return $this->query($query . ' LIMIT ' . (int) $count . ' OFFSET ' . (int) $from, $args, $options);
  }

  /**
   * {@inheritdoc}
   */
  public function queryTemporary($query, array $args = [], array $options = []) {
    $tablename = 'db_temporary_' . bin2hex(random_bytes(12));
    $this->query('CREATE TEMPORARY TABLE {' . $tablename . '} AS ' . $query, $args, $options);
    return $tablename;
  }

  /**
   * {@inheritdoc}
   */
  public function driver() {
    return 'pgsql';
  }

  /**
   * {@inheritdoc}
   */
  public function databaseType() {
    return 'pgsql';
  }

  /**
   * Overrides \Drupal\Core\Database\Connection::createDatabase().
   *
   * @param string $database
   *   The name of the database to create.
   *
   * @throws \Drupal\Core\Database\DatabaseNotFoundException
   */
  public function createDatabase($database) {
    // Escape the database name.
    $database = Database::getConnection()->escapeDatabase($database);
    $db_created = FALSE;

    // Try to determine the proper locales for character classification and
    // collation. If we could determine locales other than 'en_US', try creating
    // the database with these first.
    $ctype = setlocale(LC_CTYPE, 0);
    $collate = setlocale(LC_COLLATE, 0);
    if ($ctype && $collate) {
      try {
        $this->connection->exec("CREATE DATABASE $database WITH TEMPLATE template0 ENCODING='UTF8' LC_CTYPE='$ctype.UTF-8' LC_COLLATE='$collate.UTF-8'");
        $db_created = TRUE;
      }
      catch (\Exception $e) {
        // It might be that the server is remote and does not support the
        // locale and collation of the webserver, so we will try again.
      }
    }

    // Otherwise fall back to creating the database using the 'en_US' locales.
    if (!$db_created) {
      try {
        $this->connection->exec("CREATE DATABASE $database WITH TEMPLATE template0 ENCODING='UTF8' LC_CTYPE='en_US.UTF-8' LC_COLLATE='en_US.UTF-8'");
      }
      catch (\Exception $e) {
        // If the database can't be created with the 'en_US' locale either,
        // we're finally throwing an exception.
        throw new DatabaseNotFoundException($e->getMessage());
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function mapConditionOperator($operator) {
    return static::$postgresqlConditionOperatorMap[$operator] ?? NULL;
  }

  /**
   * Creates the appropriate sequence name for a given table and serial field.
   *
   * This method should only be called by the driver's code.
   *
   * @param string $table
   *   The table name to use for the sequence.
   * @param string $field
   *   The field name to use for the sequence.
   *
   * @return string
   *   A table prefix-parsed string for the sequence name.
   *
   * @internal
   */
  public function makeSequenceName($table, $field) {
    $sequence_name = $this->prefixTables('{' . $table . '}_' . $field . '_seq');
    // Remove identifier quotes as we are constructing a new name from a
    // prefixed and quoted table name.
    return str_replace($this->identifierQuotes, '', $sequence_name);
  }

  /**
   * {@inheritdoc}
   */
  public function getFullQualifiedTableName($table) {
    $options = $this->getConnectionOptions();
    $schema = $options['schema'] ?? 'public';

    // The fully qualified table name in PostgreSQL is in the form of
    // <database>.<schema>.<table>.
    return $options['database'] . '.' . $schema . '.' . $this->getPrefix() . $table;
  }

  /**
   * Add a new savepoint with a unique name.
   *
   * The main use for this method is to mimic InnoDB functionality, which
   * provides an inherent savepoint before any query in a transaction.
   *
   * @param string $savepoint_name
   *   A string representing the savepoint name. By default,
   *   "mimic_implicit_commit" is used.
   *
   * @deprecated in drupal:11.4.0 and is removed from drupal:13.0.0. Use
   *   TransactionManager to start a transaction then call ::commitOrRelease()
   *   or ::rollback() on it.
   *
   * @see https://www.drupal.org/node/3524461
   */
  public function addSavepoint($savepoint_name = 'mimic_implicit_commit') {
    @trigger_error(__METHOD__ . '() is deprecated in drupal:11.4.0 and is removed from drupal:13.0.0. Use TransactionManager to start a transaction then call ::commitOrRelease() or ::rollback() on it. See https://www.drupal.org/node/3524461', E_USER_DEPRECATED);
    if ($this->inTransaction()) {
      $this->savepoints[$savepoint_name] = $this->startTransaction($savepoint_name);
    }
  }

  /**
   * Release a savepoint by name.
   *
   * @param string $savepoint_name
   *   A string representing the savepoint name. By default,
   *   "mimic_implicit_commit" is used.
   *
   * @deprecated in drupal:11.4.0 and is removed from drupal:13.0.0. Use
   *   TransactionManager to start a transaction then call ::commitOrRelease()
   *   or ::rollback() on it.
   *
   * @see https://www.drupal.org/node/3524461
   */
  public function releaseSavepoint($savepoint_name = 'mimic_implicit_commit') {
    @trigger_error(__METHOD__ . '() is deprecated in drupal:11.4.0 and is removed from drupal:13.0.0. Use TransactionManager to start a transaction then call ::commitOrRelease() or ::rollback() on it. See https://www.drupal.org/node/3524461', E_USER_DEPRECATED);
    if ($this->inTransaction() && $this->transactionManager()->has($savepoint_name)) {
      unset($this->savepoints[$savepoint_name]);
    }
  }

  /**
   * Rollback a savepoint by name if it exists.
   *
   * @param string $savepoint_name
   *   A string representing the savepoint name. By default,
   *   "mimic_implicit_commit" is used.
   *
   * @deprecated in drupal:11.4.0 and is removed from drupal:13.0.0. Use
   *   TransactionManager to start a transaction then call ::commitOrRelease()
   *   or ::rollback() on it.
   *
   * @see https://www.drupal.org/node/3524461
   */
  public function rollbackSavepoint($savepoint_name = 'mimic_implicit_commit') {
    @trigger_error(__METHOD__ . '() is deprecated in drupal:11.4.0 and is removed from drupal:13.0.0. Use TransactionManager to start a transaction then call ::commitOrRelease() or ::rollback() on it. See https://www.drupal.org/node/3524461', E_USER_DEPRECATED);
    if ($this->inTransaction() && $this->transactionManager()->has($savepoint_name)) {
      $this->savepoints[$savepoint_name]->rollBack();
      unset($this->savepoints[$savepoint_name]);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function hasJson(): bool {
    try {
      return (bool) $this->query('SELECT JSON_TYPEOF(\'1\')');
    }
    catch (\Exception) {
      return FALSE;
    }
  }

  /**
   * {@inheritdoc}
   */
  public function exceptionHandler() {
    return new ExceptionHandler();
  }

  /**
   * {@inheritdoc}
   */
  public function select($table, $alias = NULL, array $options = []) {
    return new Select($this, $table, $alias, $options);
  }

  /**
   * {@inheritdoc}
   */
  public function insert($table, array $options = []) {
    return new Insert($this, $table, $options);
  }

  /**
   * {@inheritdoc}
   */
  public function merge($table, array $options = []) {
    return new Merge($this, $table, $options);
  }

  /**
   * {@inheritdoc}
   */
  public function upsert($table, array $options = []) {
    return new Upsert($this, $table, $options);
  }

  /**
   * {@inheritdoc}
   */
  public function update($table, array $options = []) {
    return new Update($this, $table, $options);
  }

  /**
   * {@inheritdoc}
   */
  public function delete($table, array $options = []) {
    return new Delete($this, $table, $options);
  }

  /**
   * {@inheritdoc}
   */
  public function truncate($table, array $options = []) {
    return new Truncate($this, $table, $options);
  }

  /**
   * {@inheritdoc}
   */
  public function schema() {
    if (empty($this->schema)) {
      $this->schema = new Schema($this);
    }
    return $this->schema;
  }

  /**
   * {@inheritdoc}
   */
  protected function driverTransactionManager(): TransactionManagerInterface {
    return new TransactionManager($this);
  }

}

/**
 * @} End of "addtogroup database".
 */
