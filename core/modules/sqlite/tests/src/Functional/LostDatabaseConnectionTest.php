<?php

declare(strict_types=1);

namespace Drupal\Tests\sqlite\Functional;

use Drupal\FunctionalTests\Bootstrap\LostDatabaseConnectionTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the error page when the SQLite connection is lost.
 */
#[Group('Database')]
#[RunTestsInSeparateProcesses]
class LostDatabaseConnectionTest extends LostDatabaseConnectionTestBase {

  /**
   * {@inheritdoc}
   */
  protected function getBrokenConnectionInfo(): array {
    // A missing database file redirects to the installer, so use an invalid one.
    $database = $this->siteDirectory . '/invalid.sqlite';
    file_put_contents($database, $this->randomString());
    return ['database' => $database];
  }

}
