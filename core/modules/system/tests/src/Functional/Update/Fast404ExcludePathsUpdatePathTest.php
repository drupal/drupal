<?php

declare(strict_types=1);

namespace Drupal\Tests\system\Functional\Update;

use Drupal\FunctionalTests\Update\UpdatePathTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the update path for the deprecated fast_404.exclude_paths config.
 *
 * @see system_post_update_remove_fast_404_exclude_paths()
 */
#[Group('Update')]
#[RunTestsInSeparateProcesses]
#[IgnoreDeprecations]
class Fast404ExcludePathsUpdatePathTest extends UpdatePathTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setDatabaseDumpFiles(): void {
    $this->databaseDumpFiles = [
      __DIR__ . '/../../../../../system/tests/fixtures/update/drupal-11.3.0.bare.standard.php.gz',
    ];
  }

  /**
   * Tests that the default value is removed.
   */
  public function testDefaultValueRemoved(): void {
    $this->assertSame('/\/(?:styles|imagecache)\//', $this->config('system.performance')->get('fast_404.exclude_paths'));

    $this->runUpdates();

    $this->assertNull($this->config('system.performance')->get('fast_404.exclude_paths'));
  }

  /**
   * Tests that a custom value is kept and a message is shown.
   */
  public function testCustomValueKept(): void {
    $this->config('system.performance')
      ->set('fast_404.exclude_paths', '/\/custom\//')
      ->save();

    $this->runUpdates();

    $this->assertSession()->pageTextContains('The configuration system.performance:fast_404.exclude_paths is deprecated and is set to a non-default value.');
    $this->assertSame('/\/custom\//', $this->config('system.performance')->get('fast_404.exclude_paths'));
  }

}
