<?php

declare(strict_types=1);

namespace Drupal\Tests\dynamic_page_cache\Kernel;

use Drupal\Core\DependencyInjection\ServiceModifierInterface;
use Drupal\dynamic_page_cache\EventSubscriber\DynamicPageCacheSubscriber;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\Traits\Core\Cache\PageCachePolicyTrait;
use Drupal\TestTools\Attribute\ShareEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the headers of responses served from the dynamic page cache.
 */
#[CoversClass(DynamicPageCacheSubscriber::class)]
#[Group('dynamic_page_cache')]
#[RunTestsInSeparateProcesses]
#[ShareEnvironment(FALSE)]
class DynamicPageCacheHeadersTest extends KernelTestBase implements ServiceModifierInterface {

  use PageCachePolicyTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'dynamic_page_cache', 'test_page_test'];

  /**
   * Tests that a cache hit is sent with the time of the request.
   */
  public function testDateOnCacheHit(): void {
    $http_kernel = $this->container->get('http_kernel');
    $http_kernel->handle(Request::create('/test-page'));

    $request_time = 1234567890;
    $request = Request::create('/test-page', server: ['REQUEST_TIME' => $request_time]);
    $response = $http_kernel->handle($request);
    $this->assertSame('HIT', $response->headers->get(DynamicPageCacheSubscriber::HEADER));
    $this->assertSame($request_time, $response->getDate()->getTimestamp());
  }

}
