<?php

namespace Drupal\Component\Diff\Engine;

/**
 * A diff operation.
 *
 * @private
 * @subpackage DifferenceEngine
 */
class DiffOp {

  /**
   * Constructor.
   *
   * @param string $type
   *   The type of operation.
   * @param string[]|false $orig
   *   An array of the original lines.
   * @param string[]|false $closing
   *   An array of the new lines.
   */
  public function __construct(
    public $type = NULL,
    public $orig = NULL,
    public $closing = NULL,
  ) {
  }

}
