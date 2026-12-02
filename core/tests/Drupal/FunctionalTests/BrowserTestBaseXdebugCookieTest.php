<?php

declare(strict_types=1);

namespace Drupal\FunctionalTests;

use Behat\Mink\Session;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests that Xdebug cookies are copied to the Mink session.
 */
#[Group('browsertestbase')]
#[RunTestsInSeparateProcesses]
class BrowserTestBaseXdebugCookieTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function initMink(): Session {
    // Simulate a test run started with an Xdebug session cookie.
    \Drupal::requestStack()->push(Request::create('/', cookies: ['XDEBUG_SESSION' => 'drupal_test']));
    try {
      return parent::initMink();
    }
    finally {
      \Drupal::requestStack()->pop();
    }
  }

  /**
   * Tests that the Xdebug cookie is set on the Mink session.
   */
  public function testXdebugCookie(): void {
    // BrowserKit can only read cookies after a page has been visited.
    $this->drupalGet('core/misc/druplicon.png');
    $this->assertSame('drupal_test', $this->getSession()->getCookie('XDEBUG_SESSION'));
  }

}
