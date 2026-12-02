<?php

declare(strict_types=1);

namespace Drupal\TestTools\Extension\SharedEnvironment;

use PHPUnit\Event\TestSuite\Started;
use PHPUnit\Event\TestSuite\StartedSubscriber;
use PHPUnit\Event\TestSuite\TestSuiteForTestClass;

/**
 * Allocates the database of a test class that starts.
 *
 * @internal
 */
final class TestSuiteStartedSubscriber implements StartedSubscriber {

  public function __construct(
    private readonly SharedEnvironmentAllocator $allocator,
  ) {
  }

  public function notify(Started $event): void {
    $test_suite = $event->testSuite();
    if ($test_suite instanceof TestSuiteForTestClass) {
      $this->allocator->allocate($test_suite);
    }
  }

}
