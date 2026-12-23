<?php

declare(strict_types=1);

namespace Drupal\FunctionalTests\Bootstrap;

use Drupal\Core\Database\Database;
use Drupal\Tests\BrowserTestBase;

/**
 * Base class for driver specific tests of a lost database connection.
 *
 * Driver specific tests should be created in the
 * \Drupal\Tests\my_driver\Functional namespace, and their execution will only
 * occur when the database driver of the SUT is named 'my_driver'.
 */
abstract class LostDatabaseConnectionTestBase extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function prepareEnvironment(): void {
    parent::prepareEnvironment();

    $driver = Database::getConnectionInfo()['default']['driver'];
    $expected_driver = explode('\\', static::class)[2];
    if ($driver !== $expected_driver) {
      $this->markTestSkipped("This test only runs for the database driver '$expected_driver'. Current database driver is '$driver'.");
    }
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Let the test check the error page instead of the test HTTP client
    // throwing the error.
    $settings_filename = $this->siteDirectory . '/settings.php';
    chmod($settings_filename, 0777);
    file_put_contents($settings_filename, "\ndefine('SIMPLETEST_COLLECT_ERRORS', FALSE);\n", FILE_APPEND);
  }

  /**
   * Tests the case when the database connection is gone.
   */
  public function testLostDatabaseConnection(): void {
    $settings = [];
    foreach ($this->getBrokenConnectionInfo() as $key => $value) {
      $settings['databases']['default']['default'][$key] = (object) [
        'value' => $value,
        'required' => TRUE,
      ];
    }
    $this->writeSettings($settings);

    $this->drupalGet('');
    $this->assertSession()->statusCodeEquals(500);
    $this->assertSession()->pageTextContains('The website encountered an unexpected error. Try again later.');
    $error_log = $this->siteDirectory . '/error.log';
    $this->assertFileExists($error_log);
    $this->assertStringContainsString('Database::openConnection', file_get_contents($error_log));
  }

  /**
   * Returns connection info overrides that make the connection fail.
   *
   * @return array
   *   Connection info keys and values to put in settings.php.
   */
  protected function getBrokenConnectionInfo(): array {
    return [
      'username' => $this->randomMachineName(16),
      'password' => $this->randomMachineName(16),
    ];
  }

}
