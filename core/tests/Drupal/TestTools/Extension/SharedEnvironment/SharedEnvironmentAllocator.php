<?php

declare(strict_types=1);

namespace Drupal\TestTools\Extension\SharedEnvironment;

use Drupal\Core\Database\Database;
use Drupal\Core\Test\TestDatabase;
use Drupal\TestTools\Attribute\ShareEnvironment;
use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Event\TestSuite\TestSuiteForTestClass;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;

/**
 * Allocates a database for each test class that shares its environment.
 *
 * This applies to a test class whose test methods run in separate processes.
 * All of them use the same database prefix. This extension runs in the test
 * runner process. It allocates the prefix when the test class starts, and
 * passes it in an environment variable, which the test method processes
 * inherit. When the test class finishes, the extension drops the tables of the
 * test class and releases the prefix.
 *
 * The extension skips a test class whose test methods do not run in separate
 * processes. Such a test class can run in a process other than the test
 * runner one, in which case the environment variable cannot be accessed.
 *
 * Without this extension, every test method of the test class builds the
 * environment for itself.
 *
 * @see \Drupal\TestTools\Attribute\ShareEnvironment
 * @see \Drupal\KernelTests\KernelTestBase::getTestDatabase()
 *
 * @internal
 */
final class SharedEnvironmentAllocator implements Extension {

  /**
   * The environment variable that passes the database to the test methods.
   */
  private const string ENVIRONMENT_VARIABLE = 'DRUPAL_TEST_SHARED_DATABASE';

  /**
   * The test databases allocated, keyed by test class.
   *
   * @var array<class-string, \Drupal\Core\Test\TestDatabase>
   */
  private array $databases = [];

  /**
   * Whether the configuration runs every test in a separate process.
   */
  private bool $processIsolation = FALSE;

  /**
   * {@inheritdoc}
   */
  public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void {
    $this->processIsolation = $configuration->processIsolation();
    $facade->registerSubscribers(
      new TestSuiteStartedSubscriber($this),
      new TestSuiteFinishedSubscriber($this),
      new TestSuiteSkippedSubscriber($this),
      new TestRunnerFinishedSubscriber($this),
    );
  }

  /**
   * Returns the database prefix allocated for a test class.
   *
   * @param class-string $class
   *   The test class.
   *
   * @return string|null
   *   The database prefix, or NULL if no prefix is allocated for the test
   *   class.
   */
  public static function getDatabasePrefix(string $class): ?string {
    $value = getenv(self::ENVIRONMENT_VARIABLE);
    if ($value === FALSE) {
      return NULL;
    }
    // The class is part of the value: a test method process that runs PHPUnit
    // again inherits the environment variable, and the test classes of that
    // inner test run must not use the database of the outer run.
    $database = json_decode($value, TRUE);
    return ($database['class'] ?? NULL) === $class ? $database['prefix'] : NULL;
  }

  /**
   * Allocates a database for a test class that shares its environment.
   *
   * @param \PHPUnit\Event\TestSuite\TestSuiteForTestClass $test_suite
   *   The test suite of the test class that starts.
   */
  public function allocate(TestSuiteForTestClass $test_suite): void {
    $class = $test_suite->className();
    if (isset($this->databases[$class]) || !ShareEnvironment::isEnabledFor($class) || !$this->runsInSeparateProcesses($test_suite)) {
      return;
    }
    // Test classes run one after the other. If a database is still allocated
    // it will belong to a test class that did not report that it finished.
    $this->releaseAll();

    // Lock the prefix while the test class is running so that concurrent test runners
    // cannot use the same prefix.
    $database = new TestDatabase(NULL, create_lock: TRUE);
    $this->databases[$class] = $database;
    putenv(self::ENVIRONMENT_VARIABLE . '=' . json_encode([
      'class' => $class,
      'prefix' => $database->getDatabasePrefix(),
    ]));
  }

  /**
   * Returns whether test methods of a test class run in separate processes.
   *
   * @param \PHPUnit\Event\TestSuite\TestSuiteForTestClass $test_suite
   *   The test suite of the test class.
   *
   * @return bool
   *   TRUE if at least one test method of the test class runs in a separate
   *   process. Such a test method runs in a child process of the test runner,
   *   while any other one runs in the test runner process itself, so all of
   *   them can access the environment variable.
   */
  private function runsInSeparateProcesses(TestSuiteForTestClass $test_suite): bool {
    if ($this->processIsolation) {
      return TRUE;
    }
    foreach ($test_suite->tests() as $test) {
      if (!$test instanceof TestMethod) {
        continue;
      }
      $metadata = $test->metadata();
      if ($metadata->isRunTestsInSeparateProcesses()->isNotEmpty() || $metadata->isRunInSeparateProcess()->isNotEmpty()) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Releases the database of a test class.
   *
   * @param class-string $class
   *   The test class that finished, or was skipped.
   */
  public function release(string $class): void {
    if (!isset($this->databases[$class])) {
      return;
    }
    $database = $this->databases[$class];
    unset($this->databases[$class]);
    putenv(self::ENVIRONMENT_VARIABLE);
    try {
      $this->dropTables($database->getDatabasePrefix());
    }
    finally {
      $database->releaseLock();
    }
  }

  /**
   * Releases all the databases still allocated.
   */
  public function releaseAll(): void {
    foreach (array_keys($this->databases) as $class) {
      $this->release($class);
    }
  }

  /**
   * Drops the tables that use a database prefix.
   *
   * @param string $prefix
   *   The database prefix.
   */
  private function dropTables(string $prefix): void {
    $db_url = getenv('SIMPLETEST_DB');
    if ($db_url === FALSE || $db_url === '') {
      return;
    }

    // The test runner process has no bootstrapped Drupal, so the connection is
    // set up from scratch. Database driver ".info.yml" files and classes are
    // resolved relative to the Drupal root, which is not necessarily the
    // working directory of the test runner, so change the working directory
    // explicitly.
    // @see _drupal_shutdown_function()
    $working_directory = getcwd();
    chdir(DRUPAL_ROOT);
    $key = self::class;
    try {
      $connection_info = Database::convertDbUrlToConnectionInfo($db_url, TRUE);
      $connection_info['prefix'] = $prefix;
      Database::addConnectionInfo($key, 'default', $connection_info);
      $schema = Database::getConnection('default', $key)->schema();
      foreach ($schema->findTables('%') as $table) {
        $schema->dropTable($table);
      }
    }
    finally {
      Database::removeConnection($key);
      if ($working_directory !== FALSE) {
        chdir($working_directory);
      }
    }
  }

}
