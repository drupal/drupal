<?php

declare(strict_types=1);

namespace Drupal\TestTools\Extension\SharedEnvironment;

use PHPUnit\Event\TestSuite\Skipped;
use PHPUnit\Event\TestSuite\SkippedSubscriber;
use PHPUnit\Event\TestSuite\TestSuiteForTestClass;

/**
 * Releases the database of a test class that was skipped.
 *
 * @internal
 */
final class TestSuiteSkippedSubscriber implements SkippedSubscriber {

  public function __construct(
    private readonly SharedEnvironmentAllocator $allocator,
  ) {
  }

  public function notify(Skipped $event): void {
    // PHPUnit reports a test class that is skipped as a whole, for example
    // because a method that runs before its first test calls markTestSkipped(),
    // as skipped instead of finished.
    $test_suite = $event->testSuite();
    if ($test_suite instanceof TestSuiteForTestClass) {
      $this->allocator->release($test_suite->className());
    }
  }

}
