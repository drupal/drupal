<?php

namespace Drupal\Component\Diff\Engine;

/**
 * A diff operation to delete lines.
 *
 * @private
 * @subpackage DifferenceEngine
 */
class DiffOpDelete extends DiffOp {

  public function __construct($lines) {
    parent::__construct('delete', $lines, FALSE);
  }

}
