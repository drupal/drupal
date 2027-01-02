<?php

declare(strict_types=1);

namespace Drupal\menu_test;

use Symfony\Component\HttpFoundation\Request;

/**
 * Controllers for testing the menu integration routing system.
 */
class TestControllers {

  /**
   * Returns page to be used as a login path.
   */
  public function testLogin(): array {
    return ['#markup' => 'This is TestControllers::testLogin.'];
  }

  /**
   * Prints out test data.
   */
  public function test1(): array {
    return ['#markup' => 'test1'];
  }

  /**
   * Prints out test data.
   */
  public function test2(): array {
    return ['#markup' => 'test2'];
  }

  /**
   * Prints out test data.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request.
   *
   * @return array
   *   Render array.
   */
  public function testSession(Request $request): array {
    $counter = $request->getSession()->get('menu_test', 0);
    $request->getSession()->set('menu_test', ++$counter);
    return ['#markup' => "Session menu_test is $counter"];
  }

  /**
   * Prints out test data.
   */
  public function testDerived(): array {
    return ['#markup' => 'testDerived'];
  }

  /**
   * Prints out test data.
   *
   * @param string|null $placeholder
   *   A placeholder for the return string.
   *
   * @return string
   *   The string for this route.
   */
  public function testDefaults($placeholder = NULL) {
    if ($placeholder) {
      return ['#markup' => "Sometimes there is a placeholder: '$placeholder'."];
    }
    else {
      return ['#markup' => 'Sometimes there is no placeholder.'];
    }
  }

  /**
   * Prints out test data with contextual links.
   */
  public function testContextual(): array {
    return [
      '#markup' => 'testContextual',
      'stuff' => [
        '#type' => 'contextual_links',
        '#contextual_links' => [
          'menu_test_menu' => [
            'route_parameters' => ['bar' => 1],
          ],
        ],
      ],
    ];
  }

}
