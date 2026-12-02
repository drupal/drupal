<?php

declare(strict_types=1);

namespace Drupal\package_manager\EventSubscriber;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\State\StateInterface;
use Drupal\package_manager\Event\PostCreateEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Maintains state for the long-lived sandbox directory.
 *
 * - Records the timestamp when a sandbox is created (used by cron to determine
 *   when a sandbox is stale and can be removed).
 *
 * @internal
 *    This is an internal part of Package Manager and may be changed or removed
 *    at any time without warning. External code should not interact with this
 *    class.
 */
final class LongLivedSandboxSubscriber implements EventSubscriberInterface {

  /**
   * The state key which holds the last time a create event ran.
   *
   * @var string
   */
  public const STATE_KEY = 'package_manager.last_create_event';

  public function __construct(
    private readonly StateInterface $state,
    private readonly TimeInterface $time,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      PostCreateEvent::class => 'updateLastCreatedTime',
    ];
  }

  /**
   * Updates state with the last time a create event ran.
   */
  public function updateLastCreatedTime(): void {
    $this->state->set(static::STATE_KEY, $this->time->getCurrentTime());
  }

}
