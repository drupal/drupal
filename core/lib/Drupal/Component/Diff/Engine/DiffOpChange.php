<?php

namespace Drupal\Component\Diff\Engine;

/**
 * A diff operation to change lines.
 *
 * @private
 * @subpackage DifferenceEngine
 */
class DiffOpChange extends DiffOp {

  public function __construct($orig, $closing) {
    parent::__construct('change', $orig, $closing);
  }

}
