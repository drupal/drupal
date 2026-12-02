<?php

declare(strict_types=1);

namespace Drupal\Tests\mysqli\Kernel\mysqli;

use Drupal\Tests\mysql\Kernel\mysql\SchemaTest as BaseMySqlTest;
use Drupal\TestTools\Attribute\ShareEnvironment;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests schema API for the MySQL driver.
 */
#[Group('Database')]
#[Group('#slow')]
#[RunTestsInSeparateProcesses]
#[ShareEnvironment(FALSE)]
class SchemaTest extends BaseMySqlTest {
}
