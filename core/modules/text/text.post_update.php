<?php

/**
 * @file
 * Contains post update hooks for the text module.
 */

use Drupal\Core\Config\Entity\ConfigEntityUpdater;

/**
 * Implements hook_removed_post_updates().
 */
function text_removed_post_updates(): array {
  return [
    'text_post_update_add_required_summary_flag' => '9.0.0',
    'text_post_update_add_required_summary_flag_form_display' => '10.0.0',
    'text_post_update_allowed_formats' => '11.0.0',
  ];
}

/**
 * Moved to text_post_update_update_field_storage_dependencies_for_drupal_12().
 */
function text_post_update_update_field_storage_dependencies(): void {
}

/**
 * Update field storage dependencies after text_with_summary install.
 */
function text_post_update_update_field_storage_dependencies_for_drupal_12(array &$sandbox): void {
  _text_update_summary_dependencies($sandbox, 'field_storage_config', function ($field_storage) {
    /** @var \Drupal\field\FieldStorageConfigInterface $field_storage */
    if ($field_storage->getType() === 'text_with_summary' && $field_storage->getTypeProvider() === 'text') {
      $field_storage->set('module', 'text_with_summary');
      return TRUE;
    }
    return FALSE;
  });
}

/**
 * Moved to text_post_update_update_field_dependencies_for_drupal_12().
 */
function text_post_update_update_field_dependencies(): void {
}

/**
 * Update field dependencies after text_with_summary install.
 */
function text_post_update_update_field_dependencies_for_drupal_12(array &$sandbox): void {
  _text_update_summary_dependencies($sandbox, 'field_config');
}

/**
 * Moved to text_post_update_update_form_display_dependencies_for_drupal_12().
 */
function text_post_update_update_form_display_dependencies(): void {
}

/**
 * Update form display dependencies after text_with_summary install.
 */
function text_post_update_update_form_display_dependencies_for_drupal_12(array &$sandbox): void {
  _text_update_summary_dependencies($sandbox, 'entity_form_display');
}

/**
 * Moved to text_post_update_update_view_display_dependencies_for_drupal_12().
 */
function text_post_update_update_view_display_dependencies(): void {
}

/**
 * Update view display dependencies after text_with_summary install.
 */
function text_post_update_update_view_display_dependencies_for_drupal_12(array &$sandbox): void {
  _text_update_summary_dependencies($sandbox, 'entity_view_display');
}

/**
 * Moved to text_post_update_update_view_dependencies_for_drupal_12().
 */
function text_post_update_update_view_dependencies(): void {
}

/**
 * Update view dependencies after text_with_summary install.
 */
function text_post_update_update_view_dependencies_for_drupal_12(array &$sandbox): void {
  if (!\Drupal::moduleHandler()->moduleExists('views')) {
    return;
  }
  _text_update_summary_dependencies($sandbox, 'view');
}

/**
 * Updates configuration dependencies after the field provider is installed.
 */
function _text_update_summary_dependencies(array &$sandbox, string $entity_type_id, ?callable $callback = NULL): void {
  if (\Drupal::moduleHandler()->moduleExists('text_with_summary')) {
    \Drupal::classResolver(ConfigEntityUpdater::class)->update($sandbox, $entity_type_id, $callback);
  }
}
