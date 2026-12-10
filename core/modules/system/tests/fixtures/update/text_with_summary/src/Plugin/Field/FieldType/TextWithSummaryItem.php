<?php

declare(strict_types=1);

namespace Drupal\text_with_summary\Plugin\Field\FieldType;

use Drupal\Core\Field\Attribute\FieldType;
use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\DataDefinition;
use Drupal\text\Plugin\Field\FieldType\TextLongItem;

/**
 * Provides the field type for the Text With Summary upgrade test.
 */
#[FieldType(
  id: 'text_with_summary',
  label: new TranslatableMarkup('Long text with summary (deprecated)'),
  default_widget: 'text_textarea',
  default_formatter: 'text_default',
)]
final class TextWithSummaryItem extends TextLongItem {

  /**
   * {@inheritdoc}
   */
  public static function propertyDefinitions(FieldStorageDefinitionInterface $field_definition): array {
    $properties = parent::propertyDefinitions($field_definition);
    $properties['summary'] = DataDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Summary'));
    return $properties;
  }

  /**
   * {@inheritdoc}
   */
  public static function schema(FieldStorageDefinitionInterface $field_definition): array {
    $schema = parent::schema($field_definition);
    $schema['columns']['summary'] = [
      'type' => 'text',
      'size' => 'big',
    ];
    return $schema;
  }

}
