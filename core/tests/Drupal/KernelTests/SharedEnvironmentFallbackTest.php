<?php

declare(strict_types=1);

namespace Drupal\KernelTests;

use Drupal\TestTools\Attribute\ShareEnvironment;
use Drupal\TestTools\Extension\SharedEnvironment\SharedEnvironmentAllocator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Process\Process;

/**
 * Tests a shared environment when no database was allocated for it.
 */
#[CoversClass(KernelTestBase::class)]
#[CoversClass(SharedEnvironmentAllocator::class)]
#[Group('PHPUnit')]
#[Group('Test')]
#[Group('KernelTests')]
#[RunTestsInSeparateProcesses]
#[ShareEnvironment]
class SharedEnvironmentFallbackTest extends KernelTestBase {

  /**
   * Tests that every test method builds the environment for itself.
   */
  public function testEnvironmentIsBuiltForEveryTestMethod(): void {
    $config = file_get_contents($this->root . '/core/phpunit.xml.dist');
    $extension = '<bootstrap class="' . SharedEnvironmentAllocator::class . '"/>';
    $this->assertStringContainsString($extension, $config);
    $this->assertStringContainsString('failOnWarning="true"', $config);
    // Without the extension, and with a warning not failing the test run.
    $config = str_replace([$extension, 'failOnWarning="true"'], ['', 'failOnWarning="false"'], $config);

    // The configuration file has to be next to the original one, because it
    // has paths relative to it.
    $config_file = tempnam($this->root . '/core', 'phpunit');
    try {
      file_put_contents($config_file, $config);
      $process = new Process([
        'vendor/bin/phpunit',
        '--configuration',
        $config_file,
        'core/tests/Drupal/KernelTests/SharedEnvironmentFallbackHelperTest.php',
      ]);
      $process->setWorkingDirectory($this->root)
        ->setTimeout(300)
        ->setIdleTimeout(300)
        ->run();
    }
    finally {
      unlink($config_file);
    }

    $output = $process->getOutput() . $process->getErrorOutput();
    // Both test methods passed: each found the environment that
    // ::setUpEnvironment() built.
    $this->assertSame(0, $process->getExitCode(), $output);
    $this->assertStringContainsString('Tests: 2', $output);
    $this->assertStringContainsString(SharedEnvironmentFallbackHelperTest::class . ' shares its environment between its test methods, but no database was allocated for the test class', $output);
  }

}
