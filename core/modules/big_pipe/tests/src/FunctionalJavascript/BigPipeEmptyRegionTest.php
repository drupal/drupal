<?php

declare(strict_types=1);

namespace Drupal\Tests\big_pipe\FunctionalJavascript;

use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests empty regions with BigPipe.
 */
#[Group('big_pipe')]
#[RunTestsInSeparateProcesses]
class BigPipeEmptyRegionTest extends WebDriverTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['big_pipe', 'block'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests that an empty BigPipe replacement hides the region.
   */
  public function testEmptyRegion(): void {
    $profile_path = 'user/' . $this->rootUser->id();
    $this->config('system.site')->set('page.front', '/' . $profile_path)->save();
    $this->drupalPlaceBlock('system_breadcrumb_block', [
      'id' => 'region_breadcrumb',
      'region' => 'sidebar_first',
    ]);
    $this->drupalLogin($this->rootUser);

    $assert_session = $this->assertSession();
    $region = '.layout-sidebar-first > [data-filter-empty-container]';

    $this->drupalGet($profile_path . '/edit');
    $this->assertNotNull($assert_session->waitForElementVisible('css', "$region #block-region-breadcrumb"));

    $this->drupalGet('<front>');
    $this->assertNotNull($assert_session->waitForElement('css', 'script[data-big-pipe-replacement-for-placeholder-with-id*="region_breadcrumb"]'));
    $this->assertTrue($assert_session->waitForElementRemoved('css', "$region [data-big-pipe-placeholder-id]"));
    $assert_session->elementExists('css', $region);
    $display = $this->getSession()->evaluateScript("window.getComputedStyle(document.querySelector('$region')).display");
    $this->assertSame('none', $display);
  }

}
