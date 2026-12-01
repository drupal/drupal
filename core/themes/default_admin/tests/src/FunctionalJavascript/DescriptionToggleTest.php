<?php

declare(strict_types=1);

namespace Drupal\Tests\default_admin\FunctionalJavascript;

use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the form description toggle.
 */
#[Group('default_admin')]
#[RunTestsInSeparateProcesses]
final class DescriptionToggleTest extends WebDriverTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'default_admin';

  /**
   * Tests that the help icon button expands and collapses the description.
   */
  public function testDescriptionToggle(): void {
    $this->config('default_admin.settings')->set('show_description_toggle', TRUE)->save();
    $this->config('system.performance')->set('js.preprocess', TRUE)->save();
    $this->drupalLogin($this->drupalCreateUser());

    $this->drupalGet('user/' . $this->loggedInUser->id() . '/edit');
    $assert = $this->assertSession();
    $toggle = $assert->elementExists('css', '.help-icon__description-toggle');
    $description = $assert->elementExists('css', '.form-item__description', $toggle->getParent()->getParent());
    // The aria-expanded attribute is added by the JavaScript behavior.
    $this->assertSame('false', $toggle->getAttribute('aria-expanded'));
    $this->assertTrue($description->hasClass('visually-hidden'));

    $toggle->click();
    $this->assertSame('true', $toggle->getAttribute('aria-expanded'));
    $this->assertFalse($description->hasClass('visually-hidden'));

    $toggle->click();
    $this->assertSame('false', $toggle->getAttribute('aria-expanded'));
    $this->assertTrue($description->hasClass('visually-hidden'));
  }

}
