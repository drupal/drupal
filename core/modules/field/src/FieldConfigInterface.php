<?php

namespace Drupal\field;

use Drupal\Core\Field\FieldConfigInterface as CoreFieldConfigInterface;

/**
 * Provides an interface defining a field entity.
 */
interface FieldConfigInterface extends CoreFieldConfigInterface {

  /**
   * Gets the deleted flag of the field.
   *
   * @return bool
   *   Returns TRUE if the field is deleted.
   */
  public function isDeleted();

}
