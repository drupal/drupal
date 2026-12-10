<?php

/**
 * @file
 * Adds a legacy body field and enables the test module.
 */

use Drupal\Core\Database\Database;

$connection = Database::getConnection();

$body_table = [
  'description' => 'Data storage for node field body.',
  'fields' => [
    'bundle' => [
      'type' => 'varchar_ascii',
      'length' => 128,
      'not null' => TRUE,
      'default' => '',
    ],
    'deleted' => [
      'type' => 'int',
      'size' => 'tiny',
      'not null' => TRUE,
      'default' => 0,
    ],
    'entity_id' => [
      'type' => 'int',
      'unsigned' => TRUE,
      'not null' => TRUE,
    ],
    'revision_id' => [
      'type' => 'int',
      'unsigned' => TRUE,
      'not null' => TRUE,
    ],
    'langcode' => [
      'type' => 'varchar_ascii',
      'length' => 32,
      'not null' => TRUE,
      'default' => '',
    ],
    'delta' => [
      'type' => 'int',
      'unsigned' => TRUE,
      'not null' => TRUE,
    ],
    'body_value' => [
      'type' => 'text',
      'size' => 'big',
      'not null' => TRUE,
    ],
    'body_summary' => [
      'type' => 'text',
      'size' => 'big',
      'not null' => FALSE,
    ],
    'body_format' => [
      'type' => 'varchar_ascii',
      'length' => 255,
      'not null' => FALSE,
    ],
  ],
  'primary key' => ['entity_id', 'deleted', 'delta', 'langcode'],
  'indexes' => [
    'bundle' => ['bundle'],
    'revision_id' => ['revision_id'],
    'body_format' => ['body_format'],
  ],
];
$schema = $connection->schema();
$schema->createTable('node__body', $body_table);
$schema->createTable('node_revision__body', $body_table);

// Add a body and summary to the article in the standard database dump.
$article = $connection->select('node', 'n')
  ->fields('n', ['nid', 'vid', 'langcode'])
  ->condition('type', 'article')
  ->execute()
  ->fetchAssoc();
foreach (['node__body', 'node_revision__body'] as $table) {
  $connection->insert($table)
    ->fields([
      'bundle' => 'article',
      'entity_id' => $article['nid'],
      'revision_id' => $article['vid'],
      'langcode' => $article['langcode'],
      'delta' => 0,
      'body_value' => 'Original article body',
      'body_summary' => 'Original article summary',
      'body_format' => 'basic_html',
    ])
    ->execute();
}

$field_storage = [
  'uuid' => '61d16478-4c4a-467e-8829-5e7e8d1d720a',
  'langcode' => 'en',
  'status' => TRUE,
  'dependencies' => ['module' => ['node', 'text']],
  'id' => 'node.body',
  'field_name' => 'body',
  'entity_type' => 'node',
  'type' => 'text_with_summary',
  'settings' => [],
  'module' => 'text',
  'locked' => FALSE,
  'cardinality' => 1,
  'translatable' => TRUE,
  'indexes' => [],
  'persist_with_no_fields' => TRUE,
  'custom_storage' => FALSE,
];

$connection->merge('config')
  ->keys(['collection' => '', 'name' => 'field.storage.node.body'])
  ->fields([
    'collection' => '',
    'name' => 'field.storage.node.body',
    'data' => serialize($field_storage),
  ])
  ->execute();

$field_instance = [
  'uuid' => 'e2cf9ffc-2a71-40ea-842d-4566a6aab032',
  'langcode' => 'en',
  'status' => TRUE,
  'dependencies' => [
    'config' => ['field.storage.node.body', 'node.type.article'],
    'module' => ['text'],
  ],
  'id' => 'node.article.body',
  'field_name' => 'body',
  'entity_type' => 'node',
  'bundle' => 'article',
  'label' => 'Body',
  'description' => '',
  'required' => FALSE,
  'translatable' => TRUE,
  'default_value' => [],
  'default_value_callback' => '',
  'settings' => [
    'display_summary' => TRUE,
    'required_summary' => FALSE,
  ],
  'field_type' => 'text_with_summary',
];
$connection->merge('config')
  ->keys(['collection' => '', 'name' => 'field.field.node.article.body'])
  ->fields([
    'collection' => '',
    'name' => 'field.field.node.article.body',
    'data' => serialize($field_instance),
  ])
  ->execute();

// Enable the test module with an update pending.
$extensions = $connection->select('config')
  ->fields('config', ['data'])
  ->condition('collection', '')
  ->condition('name', 'core.extension')
  ->execute()
  ->fetchField();
$extensions = unserialize($extensions);
$extensions['module']['text_summary_update_test'] = 0;
ksort($extensions['module']);
$connection->update('config')
  ->fields(['data' => serialize($extensions)])
  ->condition('collection', '')
  ->condition('name', 'core.extension')
  ->execute();
$connection->insert('key_value')
  ->fields([
    'collection' => 'system.schema',
    'name' => 'text_summary_update_test',
    'value' => serialize(11000),
  ])
  ->execute();
