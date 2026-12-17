<?php

/**
 * @file
 * Post update functions for System.
 */

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Implements hook_removed_post_updates().
 */
function system_removed_post_updates(): array {
  return [
    'system_post_update_recalculate_configuration_entity_dependencies' => '9.0.0',
    'system_post_update_add_region_to_entity_displays' => '9.0.0',
    'system_post_update_hashes_clear_cache' => '9.0.0',
    'system_post_update_timestamp_plugins' => '9.0.0',
    'system_post_update_classy_message_library' => '9.0.0',
    'system_post_update_field_type_plugins' => '9.0.0',
    'system_post_update_field_formatter_entity_schema' => '9.0.0',
    'system_post_update_fix_jquery_extend' => '9.0.0',
    'system_post_update_change_action_plugins' => '9.0.0',
    'system_post_update_change_delete_action_plugins' => '9.0.0',
    'system_post_update_language_item_callback' => '9.0.0',
    'system_post_update_extra_fields' => '9.0.0',
    'system_post_update_states_clear_cache' => '9.0.0',
    'system_post_update_add_expand_all_items_key_in_system_menu_block' => '9.0.0',
    'system_post_update_clear_menu_cache' => '9.0.0',
    'system_post_update_layout_plugin_schema_change' => '9.0.0',
    'system_post_update_entity_reference_autocomplete_match_limit' => '9.0.0',
    'system_post_update_extra_fields_form_display' => '10.0.0',
    'system_post_update_uninstall_simpletest' => '10.0.0',
    'system_post_update_uninstall_entity_reference_module' => '10.0.0',
    'system_post_update_entity_revision_metadata_bc_cleanup' => '10.0.0',
    'system_post_update_uninstall_classy' => '10.0.0',
    'system_post_update_uninstall_stable' => '10.0.0',
    'system_post_update_claro_dropbutton_variants' => '10.0.0',
    'system_post_update_schema_version_int' => '10.0.0',
    'system_post_update_delete_rss_settings' => '10.0.0',
    'system_post_update_remove_key_value_expire_all_index' => '10.0.0',
    'system_post_update_service_advisory_settings' => '10.0.0',
    'system_post_update_delete_authorize_settings' => '10.0.0',
    'system_post_update_sort_all_config' => '10.0.0',
    'system_post_update_enable_provider_database_driver' => '10.0.0',
    'system_post_update_linkset_settings' => '11.0.0',
    'system_post_update_enable_password_compatibility' => '11.0.0',
    'system_post_update_remove_asset_entries' => '11.0.0',
    'system_post_update_remove_asset_query_string' => '11.0.0',
    'system_post_update_add_description_to_entity_view_mode' => '11.0.0',
    'system_post_update_add_description_to_entity_form_mode' => '11.0.0',
    'system_post_update_set_blank_log_url_to_null' => '11.0.0',
    'system_post_update_mailer_dsn_settings' => '11.0.0',
    'system_post_update_mailer_structured_dsn_settings' => '11.0.0',
    'system_post_update_amend_config_sync_readme_url' => '11.0.0',
    'system_post_update_mail_notification_setting' => '11.0.0',
    'system_post_update_set_cron_logging_setting_to_boolean' => '11.0.0',
    'system_post_update_move_development_settings_to_keyvalue' => '11.0.0',
    'system_post_update_add_langcode_to_all_translatable_config' => '11.0.0',
    'system_post_update_convert_empty_country_and_timezone_settings_to_null' => '12.0.0',
    'system_post_update_sdc_uninstall' => '12.0.0',
    'system_post_update_remove_rss_cdata_subscriber' => '12.0.0',
    'system_post_update_remove_path_key' => '12.0.0',
    'system_post_update_convert_empty_description_entity_form_modes_to_null' => '12.0.0',
    'system_post_update_delete_rss_config' => '12.0.0',
  ];
}

/**
 * Migrate to new compress setting.
 */
function system_post_update_migrate_compress_setting(): void {
  $performanceConfig = \Drupal::configFactory()->getEditable('system.performance');
  $performanceConfig->set('css.compress', (bool) $performanceConfig->get('css.gzip'));
  $performanceConfig->set('js.compress', (bool) $performanceConfig->get('js.gzip'));
  $performanceConfig->clear('css.gzip');
  $performanceConfig->clear('js.gzip');
  $performanceConfig->save();
}

/**
 * Remove non-admin routes state key.
 */
function system_post_update_remove_non_admin_routes_state(): void {
  \Drupal::state()->delete('routing.non_admin_routes');
}

/**
 * Remove the admin_compact_mode config.
 */
function system_post_update_clear_admin_compact_mode_config(): void {
  $config = \Drupal::configFactory()->getEditable('system.site');
  $config->clear('admin_compact_mode');
  $config->save();
}

/**
 * Mark the installation as finished on sites with incomplete install state.
 */
function system_post_update_mark_installation_finished(): void {
  $state = \Drupal::state();
  if ($state->get('install_task') !== 'done') {
    $state->set('install_task', 'done');
  }
  if (!$state->get('install_time')) {
    $state->set('install_time', \Drupal::time()->getRequestTime());
  }
}

/**
 * Removes the deprecated fast_404.exclude_paths setting.
 */
function system_post_update_remove_fast_404_exclude_paths(): ?TranslatableMarkup {
  $config = \Drupal::configFactory()->getEditable('system.performance');
  $exclude_paths = $config->get('fast_404.exclude_paths');
  if ($exclude_paths === NULL) {
    return NULL;
  }
  // Only remove the default value. A custom value is kept, so the site
  // behavior does not change, until support is removed in Drupal 13.
  if ($exclude_paths !== '/\/(?:styles|imagecache)\//') {
    return t('The configuration system.performance:fast_404.exclude_paths is deprecated and is set to a non-default value. Support for it will be removed in Drupal 13.0.0. Use fast_404.paths instead. See https://www.drupal.org/node/3643962.');
  }
  $config->clear('fast_404.exclude_paths');
  $config->save();
  return NULL;
}
