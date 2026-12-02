<?php

declare(strict_types=1);

namespace Drupal\Tests\system\Kernel\Theme;

use Drupal\Core\Theme\ThemeInitializationInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\TestTools\Attribute\ShareEnvironment;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests theme file extension deprecations.
 */
#[Group('Theme')]
#[RunTestsInSeparateProcesses]
#[ShareEnvironment(FALSE)]
class ThemeDeprecationTest extends KernelTestBase {

  /**
   * Tests that .theme deprecations are emitted.
   */
  #[IgnoreDeprecations]
  public function testThemeExtensionDeprecation(): void {
    \Drupal::service('theme_installer')->install(['test_theme_discovery_deprecation']);
    \Drupal::theme()->setActiveTheme(\Drupal::service(ThemeInitializationInterface::class)->initTheme('test_theme_discovery_deprecation'));
    $this->expectUserDeprecationMessage('Code in test_theme_discovery_deprecation.theme is deprecated in drupal:11.5.0 and must be converted before drupal:13.0.0. Use classes instead. See https://www.drupal.org/node/3581222');
  }

}
