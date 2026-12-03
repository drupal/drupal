<?php

declare(strict_types=1);

namespace Drupal\KernelTests\Core\Extension;

use Drupal\Core\Extension\ExtensionDiscovery;
use Drupal\Core\Extension\InfoParserInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\TestTools\Attribute\ShareEnvironment;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Tests that test extensions live in a standard location.
 */
#[Group('Extension')]
#[RunTestsInSeparateProcesses]
#[ShareEnvironment]
class TestExtensionLocationTest extends KernelTestBase {

  /**
   * Tests that core test extensions are in EXTENSION/tests/{modules,themes}.
   */
  #[TestWith(['module'])]
  #[TestWith(['theme'])]
  public function testTestExtensionLocation(string $type): void {
    $info_parser = \Drupal::service(InfoParserInterface::class);
    $outside_tests_subdirectory = [];
    $testing_package_outside_tests = [];
    $extensions = new ExtensionDiscovery($this->root)->scan($type, TRUE);
    foreach ($extensions as $extension) {
      $pathname = $extension->getPathname();
      if (!str_starts_with($pathname, 'core/')) {
        continue;
      }
      if (preg_match('#^core/(modules|themes)/[^/]+/tests/(?!(modules|themes)/)#', $pathname)) {
        $outside_tests_subdirectory[] = $pathname;
      }
      elseif (!str_contains($pathname, '/tests/') && ($info_parser->parse($pathname)['package'] ?? NULL) === 'Testing') {
        $testing_package_outside_tests[] = $pathname;
      }
    }
    $this->assertSame([], $outside_tests_subdirectory);
    $this->assertSame([], $testing_package_outside_tests);
  }

}
