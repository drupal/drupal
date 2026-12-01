<?php

namespace Drupal\Core\TypedData;

/**
 * An interface for typed data objects that can be traversed.
 *
 * @template I of int|string
 * @template T of \Drupal\Core\TypedData\TypedDataInterface
 * @extends \Traversable<I, T>
 */
interface TraversableTypedDataInterface extends TypedDataInterface, \Traversable {

  /**
   * React to changes to a child property or item.
   *
   * Note that this is invoked after any changes have been applied.
   *
   * @param string|int $name
   *   The name of the property or the delta of the list item which is changed.
   */
  public function onChange($name);

}
