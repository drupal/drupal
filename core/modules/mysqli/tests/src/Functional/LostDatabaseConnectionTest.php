<?php

declare(strict_types=1);

namespace Drupal\Tests\mysqli\Functional;

use Drupal\FunctionalTests\Bootstrap\LostDatabaseConnectionTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the error page when the MySQLi connection is lost.
 */
#[Group('Database')]
#[RunTestsInSeparateProcesses]
class LostDatabaseConnectionTest extends LostDatabaseConnectionTestBase {
}
