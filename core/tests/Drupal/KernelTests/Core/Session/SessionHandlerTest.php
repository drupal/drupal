<?php

declare(strict_types=1);

namespace Drupal\KernelTests\Core\Session;

use Drupal\Component\Utility\Crypt;
use Drupal\Core\Database\Database;
use Drupal\Core\Session\SessionHandler;
use Drupal\KernelTests\KernelTestBase;
use Drupal\TestTools\Attribute\ShareEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the default session handler.
 */
#[CoversClass(SessionHandler::class)]
#[Group('Session')]
#[RunTestsInSeparateProcesses]
#[ShareEnvironment]
class SessionHandlerTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected function resetEnvironment(): void {
    parent::resetEnvironment();
    Database::getConnection()->schema()->dropTable('sessions');
  }

  /**
   * Tests that a session that was read can be updated.
   */
  public function testWriteSessionThatWasRead(): void {
    $this->createSessionHandler()->write('id', 'data');

    $handler = $this->createSessionHandler();
    $this->assertSame('data', $handler->read('id'));
    $this->assertTrue($handler->write('id', 'new data'));

    $this->assertSame('new data', $this->getStoredSession('id'));
  }

  /**
   * Tests that a session destroyed since it was read is not recreated.
   */
  public function testWriteDoesNotRecreateSessionDestroyedSinceRead(): void {
    $this->createSessionHandler()->write('id', 'data');

    $handler = $this->createSessionHandler();
    $this->assertSame('data', $handler->read('id'));

    // Use a second handler to simulate a logout in a concurrent request.
    $this->createSessionHandler()->destroy('id');
    $this->assertFalse($this->getStoredSession('id'));

    $this->assertTrue($handler->write('id', 'new data'));
    $this->assertFalse($this->getStoredSession('id'));
  }

  /**
   * Tests that a session that did not exist when it was read is created.
   */
  public function testWriteCreatesNewSession(): void {
    $handler = $this->createSessionHandler();
    $this->assertSame('', $handler->read('id'));
    $this->assertTrue($handler->write('id', 'data'));
    $this->assertSame('data', $this->getStoredSession('id'));
  }

  /**
   * Tests destroying a session without reading it first.
   */
  public function testDestroyWithoutRead(): void {
    $this->createSessionHandler()->write('id', 'data');
    $this->assertTrue($this->createSessionHandler()->destroy('id'));
    $this->assertFalse($this->getStoredSession('id'));
  }

  /**
   * Creates a session handler, as used by a single request.
   */
  protected function createSessionHandler(): SessionHandler {
    return new SessionHandler(
      $this->container->get('request_stack'),
      Database::getConnection(),
      $this->container->get('datetime.time'),
    );
  }

  /**
   * Gets the stored data for a session ID, or FALSE if there is no session.
   */
  protected function getStoredSession(string $session_id): string|false {
    return Database::getConnection()->select('sessions', 's')
      ->fields('s', ['session'])
      ->condition('sid', Crypt::hashBase64($session_id))
      ->execute()
      ->fetchField();
  }

}
