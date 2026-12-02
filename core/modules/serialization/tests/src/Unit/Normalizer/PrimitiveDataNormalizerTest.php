<?php

declare(strict_types=1);

namespace Drupal\Tests\serialization\Unit\Normalizer;

use Drupal\Core\Serialization\Attribute\JsonSchema;
use Drupal\Core\TypedData\DataDefinition;
use Drupal\Core\TypedData\Plugin\DataType\BooleanData;
use Drupal\Core\TypedData\Plugin\DataType\DecimalData;
use Drupal\Core\TypedData\Plugin\DataType\DurationIso8601;
use Drupal\Core\TypedData\Plugin\DataType\Email;
use Drupal\Core\TypedData\Plugin\DataType\FloatData;
use Drupal\Core\TypedData\Plugin\DataType\IntegerData;
use Drupal\Core\TypedData\Plugin\DataType\StringData;
use Drupal\Core\TypedData\Plugin\DataType\Uri;
use Drupal\serialization\Normalizer\PrimitiveDataNormalizer;
use Drupal\Tests\serialization\Traits\JsonSchemaTestTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests Drupal\serialization\Normalizer\PrimitiveDataNormalizer.
 */
#[CoversClass(PrimitiveDataNormalizer::class)]
#[Group('serialization')]
class PrimitiveDataNormalizerTest extends UnitTestCase {

  use JsonSchemaTestTrait;

  /**
   * The TypedDataNormalizer instance.
   *
   * @var \Drupal\serialization\Normalizer\TypedDataNormalizer
   */
  protected $normalizer;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->normalizer = new PrimitiveDataNormalizer();
  }

  /**
   * Tests supports normalization.
   */
  #[DataProvider('dataProviderPrimitiveData')]
  public function testSupportsNormalization($primitive_data, $expected): void {
    $this->assertTrue($this->normalizer->supportsNormalization($primitive_data));
  }

  /**
   * Tests supports normalization fail.
   */
  public function testSupportsNormalizationFail(): void {
    // Test that an object not implementing PrimitiveInterface fails.
    $this->assertFalse($this->normalizer->supportsNormalization(new \stdClass()));
  }

  /**
   * Tests normalize.
   */
  #[DataProvider('dataProviderPrimitiveData')]
  public function testNormalize($primitive_data, $expected): void {
    $this->assertSame($expected, $this->normalizer->normalize($primitive_data));
  }

  /**
   * Data provider for testNormalize().
   */
  public static function dataProviderPrimitiveData(): array {
    $data = [];

    $definition = DataDefinition::createFromDataType('string');
    $string = new StringData($definition, 'string');
    $string->setValue('test');

    $data['string'] = [$string, 'test'];

    $definition = DataDefinition::createFromDataType('string');
    $string = new StringData($definition, 'string');
    $string->setValue(NULL);

    $data['string-null'] = [$string, NULL];

    $definition = DataDefinition::createFromDataType('integer');
    $integer = new IntegerData($definition, 'integer');
    $integer->setValue(5);

    $data['integer'] = [$integer, 5];

    $definition = DataDefinition::createFromDataType('integer');
    $integer = new IntegerData($definition, 'integer');
    $integer->setValue(NULL);

    $data['integer-null'] = [$integer, NULL];

    $definition = DataDefinition::createFromDataType('boolean');
    $boolean = new BooleanData($definition, 'boolean');
    $boolean->setValue(TRUE);

    $data['boolean'] = [$boolean, TRUE];

    $definition = DataDefinition::createFromDataType('boolean');
    $boolean = new BooleanData($definition, 'boolean');
    $boolean->setValue(NULL);

    $data['boolean-null'] = [$boolean, NULL];

    return $data;
  }

  /**
   * Tests the JSON Schema for optional and required data.
   */
  #[DataProvider('providerTestJsonSchemaNullable')]
  public function testJsonSchemaNullable(bool $required, array $expected): void {
    $string = new StringData(DataDefinition::createFromDataType('string')->setRequired($required));

    $this->assertSame($expected, $this->normalizer->normalize($string, 'json_schema'));
  }

  /**
   * Data provider for ::testJsonSchemaNullable().
   */
  public static function providerTestJsonSchemaNullable(): array {
    $not_nullable = ['type' => 'string'];
    $nullable = ['oneOf' => [$not_nullable, ['type' => 'null']]];
    return [
      'optional string: nullable' => [FALSE, $nullable],
      'required string: not nullable' => [TRUE, $not_nullable],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public static function jsonSchemaDataProvider(): array {
    $email = new Email(DataDefinition::createFromDataType('email'));
    $email->setValue('test@example.com');
    $float = new FloatData(DataDefinition::createFromDataType('float'));
    $float->setValue(9.99);
    $uri = new Uri(DataDefinition::createFromDataType('uri'));
    $uri->setValue('https://example.com');
    $decimal = new DecimalData(DataDefinition::createFromDataType('decimal'));
    $decimal->setValue('9.99');
    // TimeSpan normalizes to an integer, however Iso8601 matches a format.
    $duration = new DurationIso8601(DataDefinition::createFromDataType('duration_iso8601'));
    $duration->setValue('P1D');

    return [
      'email' => [$email],
      'float' => [$float],
      'uri' => [$uri],
      'decimal' => [$decimal],
      'duration' => [$duration],
      ...array_map(fn (array $value): array => [$value[0]], static::dataProviderPrimitiveData()),
      // Each of these declares a schema that already accepts NULL, each in a
      // different way. The value is NULL and optional, so the schema built for
      // it must accept NULL too.
      'declares null in an enum' => [
        new class(DataDefinition::createFromDataType('string')) extends StringData {

          /**
           * {@inheritdoc}
           */
          #[JsonSchema(['enum' => ['a', NULL]])]
          public function getCastedValue() {
            return parent::getCastedValue();
          }

        },
      ],
      'declares a null const' => [
        new class(DataDefinition::createFromDataType('string')) extends StringData {

          /**
           * {@inheritdoc}
           */
          #[JsonSchema(['const' => NULL])]
          public function getCastedValue() {
            return parent::getCastedValue();
          }

        },
      ],
      'declares a oneOf with a null option' => [
        new class(DataDefinition::createFromDataType('string')) extends StringData {

          /**
           * {@inheritdoc}
           */
          #[JsonSchema(['oneOf' => [['type' => 'string'], ['type' => 'null']]])]
          public function getCastedValue() {
            return parent::getCastedValue();
          }

        },
      ],
      'declares an anyOf with a null option' => [
        new class(DataDefinition::createFromDataType('string')) extends StringData {

          /**
           * {@inheritdoc}
           */
          #[JsonSchema(['anyOf' => [['type' => 'string'], ['type' => 'null']]])]
          public function getCastedValue() {
            return parent::getCastedValue();
          }

        },
      ],
      'declares a schema that accepts null without naming it' => [
        new class(DataDefinition::createFromDataType('string')) extends StringData {

          /**
           * {@inheritdoc}
           */
          #[JsonSchema(['not' => ['type' => 'integer']])]
          public function getCastedValue() {
            return parent::getCastedValue();
          }

        },
      ],
    ];
  }

  /**
   * Tests the shape of the schema built for optional and required values.
   *
   * The null option is added only when the declared schema does not already
   * accept NULL, and it joins the declared schemas in one flat oneOf.
   */
  #[DataProvider('nullableSchemaDataProvider')]
  public function testNullableSchema(StringData $data, array $expected): void {
    $this->assertSame($expected, $this->normalizer->normalize($data, 'json_schema'));
  }

  /**
   * Data provider for testNullableSchema().
   */
  public static function nullableSchemaDataProvider(): array {
    return [
      'a type gets the null option' => [
        new class(DataDefinition::createFromDataType('string')) extends StringData {

          /**
           * {@inheritdoc}
           */
          #[JsonSchema(['type' => 'string'])]
          public function getCastedValue() {
            return parent::getCastedValue();
          }

        },
        ['oneOf' => [['type' => 'string'], ['type' => 'null']]],
      ],
      'a required type gets no null option' => [
        new class(DataDefinition::createFromDataType('string')->setRequired(TRUE)) extends StringData {

          /**
           * {@inheritdoc}
           */
          #[JsonSchema(['type' => 'string'])]
          public function getCastedValue() {
            return parent::getCastedValue();
          }

        },
        ['type' => 'string'],
      ],
      'an enum with null is left alone' => [
        new class(DataDefinition::createFromDataType('string')) extends StringData {

          /**
           * {@inheritdoc}
           */
          #[JsonSchema(['enum' => ['a', NULL]])]
          public function getCastedValue() {
            return parent::getCastedValue();
          }

        },
        ['enum' => ['a', NULL]],
      ],
      'a null const is left alone' => [
        new class(DataDefinition::createFromDataType('string')) extends StringData {

          /**
           * {@inheritdoc}
           */
          #[JsonSchema(['const' => NULL])]
          public function getCastedValue() {
            return parent::getCastedValue();
          }

        },
        ['const' => NULL],
      ],
      'a oneOf with a null option is left alone' => [
        new class(DataDefinition::createFromDataType('string')) extends StringData {

          /**
           * {@inheritdoc}
           */
          #[JsonSchema(['oneOf' => [['type' => 'string'], ['type' => 'null']]])]
          public function getCastedValue() {
            return parent::getCastedValue();
          }

        },
        ['oneOf' => [['type' => 'string'], ['type' => 'null']]],
      ],
      'an anyOf with a null option is left alone' => [
        new class(DataDefinition::createFromDataType('string')) extends StringData {

          /**
           * {@inheritdoc}
           */
          #[JsonSchema(['anyOf' => [['type' => 'string'], ['type' => 'null']]])]
          public function getCastedValue() {
            return parent::getCastedValue();
          }

        },
        ['anyOf' => [['type' => 'string'], ['type' => 'null']]],
      ],
      'a not that accepts null is left alone' => [
        new class(DataDefinition::createFromDataType('string')) extends StringData {

          /**
           * {@inheritdoc}
           */
          #[JsonSchema(['not' => ['type' => 'integer']])]
          public function getCastedValue() {
            return parent::getCastedValue();
          }

        },
        ['not' => ['type' => 'integer']],
      ],
      'repeated schemas join the null option in one flat oneOf' => [
        new class(DataDefinition::createFromDataType('string')) extends StringData {

          /**
           * {@inheritdoc}
           */
          #[JsonSchema(['type' => 'string'])]
          #[JsonSchema(['type' => 'integer'])]
          public function getCastedValue() {
            return parent::getCastedValue();
          }

        },
        ['oneOf' => [['type' => 'string'], ['type' => 'integer'], ['type' => 'null']]],
      ],
      'repeated schemas that accept null get no null option' => [
        new class(DataDefinition::createFromDataType('string')) extends StringData {

          /**
           * {@inheritdoc}
           */
          #[JsonSchema(['type' => 'string'])]
          #[JsonSchema(['enum' => [1, NULL]])]
          public function getCastedValue() {
            return parent::getCastedValue();
          }

        },
        ['oneOf' => [['type' => 'string'], ['enum' => [1, NULL]]]],
      ],
      'a required repeated schema stays a flat oneOf' => [
        new class(DataDefinition::createFromDataType('string')->setRequired(TRUE)) extends StringData {

          /**
           * {@inheritdoc}
           */
          #[JsonSchema(['type' => 'string'])]
          #[JsonSchema(['type' => 'integer'])]
          public function getCastedValue() {
            return parent::getCastedValue();
          }

        },
        ['oneOf' => [['type' => 'string'], ['type' => 'integer']]],
      ],
      // The validator can't resolve a $ref into a document the schema isn't
      // part of yet, so it can't tell whether NULL passes. The schema keeps
      // the null option, as on a site without this check.
      'a $ref the validator cannot resolve keeps the null option' => [
        new class(DataDefinition::createFromDataType('string')) extends StringData {

          /**
           * {@inheritdoc}
           */
          #[JsonSchema(['$ref' => '#/definitions/foo'])]
          public function getCastedValue() {
            return parent::getCastedValue();
          }

        },
        ['oneOf' => [['$ref' => '#/definitions/foo'], ['type' => 'null']]],
      ],
      // Only an optional value's schema is checked for NULL, so a required
      // value's schema is returned as declared, even one the validator can't
      // read on its own.
      'a required $ref is left alone' => [
        new class(DataDefinition::createFromDataType('string')->setRequired(TRUE)) extends StringData {

          /**
           * {@inheritdoc}
           */
          #[JsonSchema(['$ref' => '#/definitions/foo'])]
          public function getCastedValue() {
            return parent::getCastedValue();
          }

        },
        ['$ref' => '#/definitions/foo'],
      ],
      // An optional value's schema the validator can't read keeps the null
      // option, whichever exception the validator throws: an unknown type, an
      // unknown entry in a type list, or a $ref it can't fetch. The $ref is
      // relative, so it resolves against the validator's own base URI and no
      // request leaves the test.
      'an unknown type keeps the null option' => [
        new class(DataDefinition::createFromDataType('string')) extends StringData {

          /**
           * {@inheritdoc}
           */
          #[JsonSchema(['type' => 'text'])]
          public function getCastedValue() {
            return parent::getCastedValue();
          }

        },
        ['oneOf' => [['type' => 'text'], ['type' => 'null']]],
      ],
      'a type list with an unknown type keeps the null option' => [
        new class(DataDefinition::createFromDataType('string')) extends StringData {

          /**
           * {@inheritdoc}
           */
          #[JsonSchema(['type' => ['text', 'null']])]
          public function getCastedValue() {
            return parent::getCastedValue();
          }

        },
        ['oneOf' => [['type' => ['text', 'null']], ['type' => 'null']]],
      ],
      'a $ref to a file that does not exist keeps the null option' => [
        new class(DataDefinition::createFromDataType('string')) extends StringData {

          /**
           * {@inheritdoc}
           */
          #[JsonSchema(['$ref' => 'missing.json'])]
          public function getCastedValue() {
            return parent::getCastedValue();
          }

        },
        ['oneOf' => [['$ref' => 'missing.json'], ['type' => 'null']]],
      ],
      // The document accepts NULL, so this row fails if acceptsNull() fetches
      // it: NULL would pass, and the null option would be dropped.
      'a $ref to a document that accepts null keeps the null option' => [
        new class(DataDefinition::createFromDataType('string')) extends StringData {

          /**
           * {@inheritdoc}
           */
          #[JsonSchema(['$ref' => 'data://application/schema+json,{"type":"null"}'])]
          public function getCastedValue() {
            return parent::getCastedValue();
          }

        },
        ['oneOf' => [['$ref' => 'data://application/schema+json,{"type":"null"}'], ['type' => 'null']]],
      ],
    ];
  }

}
