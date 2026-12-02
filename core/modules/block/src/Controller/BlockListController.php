<?php

namespace Drupal\block\Controller;

use Drupal\Core\Entity\Controller\EntityListController;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\Routing\Attribute\Route;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Defines a controller to list blocks.
 */
class BlockListController extends EntityListController {

  /**
   * Constructs the BlockListController.
   *
   * @param \Drupal\Core\Extension\ThemeHandlerInterface $themeHandler
   *   The theme handler.
   */
  public function __construct(
    protected ThemeHandlerInterface $themeHandler,
  ) {
  }

  /**
   * Shows the block administration page.
   *
   * @param string|null $theme
   *   Theme key of block list.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The current request.
   *
   * @return array
   *   A render array as expected by
   *   \Drupal\Core\Render\RendererInterface::render().
   */
  #[Route(
    path: '/admin/structure/block',
    name: 'block.admin_display',
    title: new TranslatableMarkup('Block layout'),
    requirements: ['_permission' => 'administer blocks'],
  )]
  #[Route(
    path: '/admin/structure/block/list/{theme}',
    name: 'block.admin_display_theme',
    title: new TranslatableMarkup('Block layout'),
    requirements: [
      '_access_theme' => 'TRUE',
      '_permission' => 'administer blocks',
    ],
  )]
  public function listing($theme = NULL, ?Request $request = NULL) {
    $theme = $theme ?: $this->config('system.theme')->get('default');
    if (!$this->themeHandler->hasUi($theme)) {
      throw new NotFoundHttpException();
    }

    return $this->entityTypeManager()->getListBuilder('block')->render($theme, $request);
  }

}
