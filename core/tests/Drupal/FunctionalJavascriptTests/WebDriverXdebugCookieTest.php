<?php

declare(strict_types=1);

namespace Drupal\FunctionalJavascriptTests;

use Behat\Mink\Session;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests that Xdebug cookies are copied to the WebDriver session.
 */
#[Group('javascript')]
#[RunTestsInSeparateProcesses]
class WebDriverXdebugCookieTest extends WebDriverTestBase {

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
   * Tests that the Xdebug cookie is set on the WebDriver session.
   */
  public function testXdebugCookie(): void {
    $this->assertSame('drupal_test', $this->getSession()->getCookie('XDEBUG_SESSION'));
  }

}
