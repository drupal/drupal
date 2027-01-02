<?php

declare(strict_types=1);

namespace Drupal\router_test;

use Drupal\Core\Controller\ControllerBase;
use Drupal\user\UserInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Test controllers that are intended to be wrapped in a main controller.
 */
class TestContent extends ControllerBase {

  /**
   * Constructs a TestContent instance.
   */
  public function __construct(
    protected HttpKernelInterface $httpKernel,
  ) {
  }

  /**
   * Provides example content for testing route enhancers.
   */
  public function test1(): array {
    return ['#markup' => 'abcde'];
  }

  /**
   * Provides example content for route specific authentication.
   *
   * @return array
   *   A markup array with the user name of the current logged in user.
   */
  public function test11(): array {
    $account = $this->currentUser();
    return ['#markup' => $account->getAccountName()];
  }

  public function testAccount(UserInterface $user): array {
    $current_user_name = $this->currentUser()->getAccountName();
    $this->currentUser()->setAccount($user);
    return ['#markup' => $current_user_name . ':' . $user->getAccountName()];
  }

  /**
   * Uses a subrequest to determine the content.
   */
  public function subrequestTest(UserInterface $user) {
    $request = \Drupal::request();
    $request = Request::create('/router_test/test13/' . $user->id(), 'GET', $request->query->all(), $request->cookies->all(), [], $request->server->all());

    return $this->httpKernel->handle($request, HttpKernelInterface::SUB_REQUEST);
  }

}
