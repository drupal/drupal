<?php

declare(strict_types=1);

namespace Drupal\TestTools\Extension\SharedEnvironment;

use PHPUnit\Event\TestRunner\Finished;
use PHPUnit\Event\TestRunner\FinishedSubscriber;

/**
 * Releases the databases still allocated when the test run ends.
 *
 * @internal
 */
final class TestRunnerFinishedSubscriber implements FinishedSubscriber {

  public function __construct(
    private readonly SharedEnvironmentAllocator $allocator,
  ) {
  }

  public function notify(Finished $event): void {
    $this->allocator->releaseAll();
  }

}
