<?php

declare(strict_types=1);

namespace Drupal\TestTools\Extension\SharedEnvironment;

use PHPUnit\Event\TestSuite\Finished;
use PHPUnit\Event\TestSuite\FinishedSubscriber;
use PHPUnit\Event\TestSuite\TestSuiteForTestClass;

/**
 * Releases the database of a test class that finished.
 *
 * @internal
 */
final class TestSuiteFinishedSubscriber implements FinishedSubscriber {

  public function __construct(
    private readonly SharedEnvironmentAllocator $allocator,
  ) {
  }

  public function notify(Finished $event): void {
    $test_suite = $event->testSuite();
    if ($test_suite instanceof TestSuiteForTestClass) {
      $this->allocator->release($test_suite->className());
    }
  }

}
