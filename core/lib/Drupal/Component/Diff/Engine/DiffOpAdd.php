<?php

namespace Drupal\Component\Diff\Engine;

/**
 * A diff operation to add lines.
 *
 * @private
 * @subpackage DifferenceEngine
 */
class DiffOpAdd extends DiffOp {

  public function __construct($lines) {
    parent::__construct('add', FALSE, $lines);
  }

}
