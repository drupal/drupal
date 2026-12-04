<?php

declare(strict_types=1);

namespace Drupal\FunctionalJavascriptTests\Core\Htmx;

use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that HTMX only sends requests to URLs inside of Drupal.
 */
#[Group('Htmx')]
#[RunTestsInSeparateProcesses]
class HtmxLocalUrlTest extends WebDriverTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'test_htmx',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests that requests to URLs outside of Drupal are not sent.
   */
  public function testRequestsOutsideDrupal(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'access content',
    ]));
    $this->drupalGet('htmx-test-attachments/outside');

    // The page always has a button for an external URL. When Drupal is
    // installed in a sub-folder, it also has buttons for URLs on the same host
    // that are outside of Drupal.
    // @see \Drupal\test_htmx\Controller\HtmxTestAttachmentsController::outside()
    $outside = ['external'];
    if (base_path() !== '/') {
      $outside[] = 'outside';
      $outside[] = 'outside-dot-segment';
    }
    foreach ($outside as $name) {
      $this->assertSession()->elementExists('css', "[data-htmx-test-url=\"$name\"]")->click();
    }

    // Only the request for the local button is sent.
    $this->assertSession()->elementExists('css', '[data-htmx-test-url="local"]')->click();
    $this->assertSession()->assertExpectedAjaxRequest(1);
    $this->assertSession()->elementExists('css', '.htmx-test-container .ajax-content');

    // Each request to the same host that was not sent throws an error, like
    // ajax.js does. Other hosts are already blocked by htmx itself, because
    // htmx.config.selfRequestsOnly is TRUE by default.
    $errors = $this->getSession()->evaluateScript("JSON.parse(sessionStorage.getItem('js_testing_log_test.errors') || JSON.stringify([]))");
    $this->assertCount(count($outside) - 1, $errors);
    foreach ($errors as $error) {
      $this->assertStringContainsString('The callback URL is not local and not trusted', $error);
    }
    // Remove the expected errors so that they do not fail the test.
    $this->getSession()->executeScript("sessionStorage.removeItem('js_testing_log_test.errors')");
  }

}
