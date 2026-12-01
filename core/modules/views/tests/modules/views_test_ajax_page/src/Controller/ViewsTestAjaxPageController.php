<?php

declare(strict_types=1);

namespace Drupal\views_test_ajax_page\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Routing\Attribute\Route;

/**
 * Controller for testing Drupal.Views JS behavior.
 */
class ViewsTestAjaxPageController extends ControllerBase {

  /**
   * Provides a page that attaches the views.ajax library.
   *
   * Used to test Drupal.Views.parseQueryString() in the browser, without
   * requiring an actual AJAX view to be rendered.
   *
   * @return array<string, mixed>
   *   The render array.
   */
  #[Route(
    path: '/views_test_ajax_page/parse_query_string',
    name: 'views_test_ajax_page.parse_query_string',
    requirements: ['_access' => 'TRUE'],
    title: 'Views Ajax parseQueryString test page',
  )]
  public function parseQueryStringPage(): array {
    return [
      '#attached' => [
        'library' => ['views/views.ajax'],
      ],
    ];
  }

}
