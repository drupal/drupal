<?php

declare(strict_types=1);

namespace Drupal\theme_test;

use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Controller routines for theme test routes.
 */
class ThemeTestController extends ControllerBase {

  /**
   * Adds stylesheets to test theme .info.yml property processing.
   *
   * @return array
   *   A render array containing custom stylesheets.
   */
  public function testInfoStylesheets(): array {
    return [
      '#attached' => [
        'library' => [
          'theme_test/theme_stylesheets_override_and_remove_test',
        ],
      ],
    ];
  }

  /**
   * Tests template overriding based on filename.
   *
   * @return array
   *   A render array containing a theme override.
   */
  public function testTemplate(): array {
    return ['#markup' => \Drupal::theme()->render('theme_test_template_test', [])];
  }

  /**
   * Tests the inline template functionality.
   *
   * @return array
   *   A render array containing an inline template.
   */
  public function testInlineTemplate(): array {
    $element = [];
    $element['test'] = [
      '#type' => 'inline_template',
      '#template' => 'test-with-context {{ llama }}',
      '#context' => ['llama' => 'social'],
    ];
    return $element;
  }

  /**
   * Calls a theme hook suggestion.
   *
   * @return array
   *   A markup array with an HTML string containing the themed output.
   */
  public function testSuggestion(): array {
    return ['#markup' => \Drupal::theme()->render(['theme_test__suggestion', 'theme_test'], [])];
  }

  /**
   * Tests themed output generated in a request listener.
   *
   * @return array
   *   A markup array with content in theme_test_output GLOBAL.
   */
  public function testRequestListener(): array {
    return ['#markup' => $GLOBALS['theme_test_output']];
  }

  /**
   * Menu callback for testing suggestion alter hooks with template files.
   */
  public function suggestionProvided(): array {
    return ['#theme' => 'theme_test_suggestion_provided'];
  }

  /**
   * Menu callback for testing suggestion alter hooks with template files.
   */
  public function suggestionAlter(): array {
    return ['#theme' => 'theme_test_suggestions'];
  }

  /**
   * Menu callback for testing hook_theme_suggestions_alter().
   */
  public function generalSuggestionAlter(): array {
    return ['#theme' => 'theme_test_general_suggestions'];
  }

  /**
   * Menu callback for testing suggestion alter hooks with specific suggestions.
   */
  public function specificSuggestionAlter(): array {
    return ['#theme' => 'theme_test_specific_suggestions__variant'];
  }

  /**
   * Controller to ensure that no theme is initialized.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   The json response with the theme initialized information.
   */
  public function nonHtml() {
    $theme_initialized = \Drupal::theme()->hasActiveTheme();
    return new JsonResponse(['theme_initialized' => $theme_initialized]);
  }

  /**
   * Controller for testing preprocess functions with theme suggestions.
   */
  public function preprocessSuggestions(): array {
    return [
      [
        '#theme' => 'theme_test_preprocess_suggestions',
        '#foo' => 'suggestion',
      ],
      [
        '#theme' => 'theme_test_preprocess_suggestions',
        '#foo' => 'kitten',
      ],
      [
        '#theme' => 'theme_test_preprocess_suggestions',
        '#foo' => 'monkey',
      ],
      ['#theme' => 'theme_test_preprocess_suggestions__kitten__flamingo'],
    ];
  }

  /**
   * Controller for testing callable preprocess functions.
   */
  public function preprocessCallback(): array {
    return [
      '#theme' => 'theme_test_preprocess_callback',
    ];
  }

}
