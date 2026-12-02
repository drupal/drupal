<?php

/**
 * @file
 * Contains post-update hooks for Package Manager.
 */

/**
 * Removes unused configuration keys from package_manager.settings.
 */
function package_manager_post_update_delete_unneeded_configuration(): void {
  $settings = \Drupal::configFactory()
    ->getEditable('package_manager.settings')
    ->clear('additional_trusted_composer_plugins')
    ->clear('include_unknown_files_in_project_root');

  if ($settings->get('log')) {
    $settings->save();
  }
  else {
    $settings->delete();
  }
}
