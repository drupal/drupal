<?php

/**
 * @file
 * Test fixture.
 */

use Drupal\Core\Database\Database;
use Drupal\Component\Serialization\Yaml;

$connection = Database::getConnection();

// Enable the block_test module.
$extensions = $connection->select('config')
  ->fields('config', ['data'])
  ->condition('collection', '')
  ->condition('name', 'core.extension')
  ->execute()
  ->fetchField();
$extensions = unserialize($extensions);
$extensions['module']['block_test'] = 0;
$connection->update('config')
  ->fields(['data' => serialize($extensions)])
  ->condition('collection', '')
  ->condition('name', 'core.extension')
  ->execute();

foreach (['olivero_syndicate', 'stark_syndicate', 'stark_custom_syndicate'] as $id) {
  $connection->insert('config')
    ->fields([
      'collection' => '',
      'name' => "block.block.$id",
      'data' => serialize(Yaml::decode(file_get_contents("core/modules/block/tests/fixtures/update/block.block.$id.yml"))),
    ])
    ->execute();
}
