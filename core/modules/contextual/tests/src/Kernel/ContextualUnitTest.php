<?php

declare(strict_types=1);

namespace Drupal\Tests\contextual\Kernel;

use Drupal\contextual\ContextualLinksSerializer;
use Drupal\contextual\Element\ContextualLinksPlaceholder;
use Drupal\KernelTests\KernelTestBase;
use Drupal\TestTools\Attribute\ShareEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests edge cases for converting between contextual links and IDs.
 */
#[Group('contextual')]
#[RunTestsInSeparateProcesses]
#[ShareEnvironment(FALSE)]
class ContextualUnitTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'contextual'];

  /**
   * Provides test cases for both test functions.
   *
   * Used in testContextualLinksToId() and testContextualIdToLinks().
   *
   * @return array[]
   *   Test cases.
   */
  public static function contextualLinksDataProvider(): array {
    $tests['one group, one dynamic path argument, no metadata'] = [
      [
        'node' => [
          'route_parameters' => [
            'node' => '14031991',
          ],
          'metadata' => ['langcode' => 'en'],
        ],
      ],
      'node:node=14031991:langcode=en',
      'stark',
    ];

    $tests['one group, multiple dynamic path arguments, no metadata'] = [
      [
        'foo' => [
          'route_parameters' => [
            0 => 'bar',
            'key' => 'baz',
            1 => 'qux',
          ],
          'metadata' => ['langcode' => 'en'],
        ],
      ],
      'foo:0=bar&key=baz&1=qux:langcode=en',
      'default_admin',
    ];

    $tests['one group, one dynamic path argument, metadata'] = [
      [
        'views_ui_edit' => [
          'route_parameters' => [
            'view' => 'promoted_content',
          ],
          'metadata' => [
            'location' => 'page',
            'display' => 'page_1',
            'langcode' => 'en',
          ],
        ],
      ],
      'views_ui_edit:view=promoted_content:location=page&display=page_1&langcode=en',
      'stark',
    ];

    $tests['multiple groups, multiple dynamic path arguments'] = [
      [
        'node' => [
          'route_parameters' => [
            'node' => '14031991',
          ],
          'metadata' => ['langcode' => 'en'],
        ],
        'foo' => [
          'route_parameters' => [
            0 => 'bar',
            'key' => 'baz',
            1 => 'qux',
          ],
          'metadata' => ['langcode' => 'en'],
        ],
        'edge' => [
          'route_parameters' => ['20011988'],
          'metadata' => ['langcode' => 'en'],
        ],
      ],
      'node:node=14031991:langcode=en|foo:0=bar&key=baz&1=qux:langcode=en|edge:0=20011988:langcode=en',
      'default_admin',
    ];

    return $tests;
  }

  /**
   * Tests the conversion from contextual links to IDs.
   *
   * @param array $links
   *   The #contextual_links property value array.
   * @param string $id
   *   The serialized representation of the passed links.
   * @param string $theme
   *   The name of the theme the placeholder should pass to the controller.
   *
   * @see \Drupal\contextual\ContextualLinksSerializer::linksToId()
   */
  #[DataProvider('contextualLinksDataProvider')]
  public function testContextualLinksToId(array $links, string $id, string $theme): void {
    $this->assertSame($id, $this->container->get(ContextualLinksSerializer::class)->linksToId($links));
  }

  /**
   * Tests the conversion from contextual ID to links.
   *
   * @param array $links
   *   The #contextual_links property value array.
   * @param string $id
   *   The serialized representation of the passed links.
   * @param string $theme
   *   The name of the theme the placeholder should pass to the controller.
   *
   * @see \Drupal\contextual\ContextualLinksSerializer::idToLinks()
   */
  #[DataProvider('contextualLinksDataProvider')]
  public function testContextualIdToLinks(array $links, string $id, string $theme): void {
    $this->assertSame($links, $this->container->get(ContextualLinksSerializer::class)->idToLinks($id));
  }

  /**
   * Tests the placeholder of contextual links in a specific theme.
   *
   * @param array $links
   *   The #contextual_links property value array.
   * @param string $id
   *   The serialized representation of the passed links.
   * @param string $theme
   *   The name of the theme the placeholder should pass to the controller.
   *
   * @see \Drupal\contextual\Element\ContextualLinksPlaceholder::preRenderPlaceholder
   */
  #[DataProvider('contextualLinksDataProvider')]
  public function testThemePlaceholder(array $links, string $id, string $theme): void {
    \Drupal::service('theme_installer')->install([$theme]);
    \Drupal::configFactory()->getEditable('system.theme')
      ->set('default', $theme)
      ->save();

    $element = [
      '#type' => 'contextual_links_placeholder',
      '#id' => $id,
      '#pre_render' => [
        ['Drupal\contextual\Element\ContextualLinksPlaceholder', 'preRenderPlaceholder'],
      ],
      '#defaults_loaded' => TRUE,
    ];
    $output = ContextualLinksPlaceholder::preRenderPlaceholder($element);

    $this->assertEquals($theme, $output['#attached']['drupalSettings']['contextual']['theme']);
  }

}
