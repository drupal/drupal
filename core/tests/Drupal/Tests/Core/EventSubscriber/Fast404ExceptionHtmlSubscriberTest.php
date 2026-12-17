<?php

declare(strict_types=1);

namespace Drupal\Tests\Core\EventSubscriber;

use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Drupal\Core\EventSubscriber\Fast404ExceptionHtmlSubscriber;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Tests Drupal\Core\EventSubscriber\Fast404ExceptionHtmlSubscriber.
 */
#[CoversClass(Fast404ExceptionHtmlSubscriber::class)]
#[Group('EventSubscriber')]
class Fast404ExceptionHtmlSubscriberTest extends UnitTestCase {

  /**
   * Tests that the deprecated fast_404.exclude_paths config is still honored.
   */
  #[IgnoreDeprecations]
  public function testExcludePathsDeprecation(): void {
    $this->expectUserDeprecationMessage("The 'system.performance:fast_404.exclude_paths' config is deprecated in drupal:12.1.0 and is removed from drupal:13.0.0. Use the fast_404.paths config instead. See https://www.drupal.org/node/3643962");

    $subscriber = $this->createSubscriber('/\/excluded\//');

    // An excluded path does not get a fast 404 response.
    $event = $this->createEvent('/excluded/file.png');
    $subscriber->on404($event);
    $this->assertNull($event->getResponse());

    // Other paths matching fast_404.paths still get a fast 404 response.
    $event = $this->createEvent('/other/file.png');
    $subscriber->on404($event);
    $this->assertSame(404, $event->getResponse()->getStatusCode());
  }

  /**
   * Tests that no deprecation is triggered without fast_404.exclude_paths.
   */
  public function testWithoutExcludePaths(): void {
    $subscriber = $this->createSubscriber(NULL);

    $event = $this->createEvent('/excluded/file.png');
    $subscriber->on404($event);
    $this->assertSame(404, $event->getResponse()->getStatusCode());
  }

  /**
   * Creates the subscriber with a stubbed system.performance config.
   *
   * @param string|null $exclude_paths
   *   The value of fast_404.exclude_paths, or NULL if it is not set.
   *
   * @return \Drupal\Core\EventSubscriber\Fast404ExceptionHtmlSubscriber
   *   The subscriber.
   */
  protected function createSubscriber(?string $exclude_paths): Fast404ExceptionHtmlSubscriber {
    $fast_404 = [
      'enabled' => TRUE,
      'paths' => '/\.(?:txt|png|gif|jpe?g|css|js|ico|swf|flv|cgi|bat|pl|dll|exe|asp)$/i',
      'html' => '<!DOCTYPE html><html><head><title>404 Not Found</title></head><body><h1>Not Found</h1><p>The requested URL "@path" was not found on this server.</p></body></html>',
    ];
    if ($exclude_paths !== NULL) {
      $fast_404['exclude_paths'] = $exclude_paths;
    }
    $config_factory = $this->getConfigFactoryStub([
      'system.performance' => ['fast_404' => $fast_404],
    ]);
    return new Fast404ExceptionHtmlSubscriber($config_factory, $this->createStub(CacheTagsInvalidatorInterface::class));
  }

  /**
   * Creates a 404 exception event for a path.
   *
   * @param string $path
   *   The request path.
   *
   * @return \Symfony\Component\HttpKernel\Event\ExceptionEvent
   *   The event.
   */
  protected function createEvent(string $path): ExceptionEvent {
    return new ExceptionEvent(
      $this->createStub(HttpKernelInterface::class),
      Request::create($path),
      HttpKernelInterface::MAIN_REQUEST,
      new NotFoundHttpException(),
    );
  }

}
