<?php

declare(strict_types=1);

namespace Drupal\KernelTests\Core\Batch;

use Drupal\KernelTests\KernelTestBase;
use Drupal\TestTools\Attribute\ShareEnvironment;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests batch functionality.
 */
#[Group('Batch')]
#[RunTestsInSeparateProcesses]
#[ShareEnvironment]
class BatchKernelTest extends KernelTestBase {

  /**
   * Values recorded by the batch operation callback.
   *
   * @var string[]
   */
  protected static array $processed = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    require_once $this->root . '/core/includes/batch.inc';
  }

  /**
   * Tests _batch_needs_update().
   */
  public function testNeedsUpdate(): void {
    // Before ever being called, the return value should be FALSE.
    $this->assertEquals(FALSE, _batch_needs_update());

    // Set the value to TRUE.
    $this->assertEquals(TRUE, _batch_needs_update(TRUE));
    // Check that without a parameter TRUE is returned.
    $this->assertEquals(TRUE, _batch_needs_update());

    // Set the value to FALSE.
    $this->assertEquals(FALSE, _batch_needs_update(FALSE));
    $this->assertEquals(FALSE, _batch_needs_update());
  }

  /**
   * Tests batch_process() when the current request has no matched route.
   *
   * This is the situation for console commands, which never route a request.
   */
  public function testProcessWithoutRoute(): void {
    // KernelTestBase sets the '<none>' route on its request. Replace it with a
    // request that has not been routed.
    $request_stack = $this->container->get('request_stack');
    $session = $request_stack->pop()->getSession();
    $request = Request::create('/');
    $request->setSession($session);
    $request_stack->push($request);
    $this->assertNull(\Drupal::routeMatch()->getRouteObject());

    batch_set([
      'operations' => [[[static::class, 'batchOperation'], ['foo']]],
    ]);
    $batch =& batch_get();
    $batch['progressive'] = FALSE;
    batch_process();

    $this->assertSame(['foo'], static::$processed);
    $this->assertNull(batch_get());
  }

  /**
   * Batch operation callback that records its argument.
   *
   * @param string $value
   *   The value to record.
   */
  public static function batchOperation(string $value): void {
    static::$processed[] = $value;
  }

}
