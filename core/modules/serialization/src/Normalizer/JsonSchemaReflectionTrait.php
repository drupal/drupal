<?php

declare(strict_types=1);

namespace Drupal\serialization\Normalizer;

use Drupal\Core\Serialization\Attribute\JsonSchema;
use JsonSchema\Constraints\Factory;
use JsonSchema\Exception\ExceptionInterface;
use JsonSchema\Uri\Retrievers\PredefinedArray;
use JsonSchema\Uri\UriRetriever;
use JsonSchema\Validator;

/**
 * Interface for using reflection with the JSON object.
 */
trait JsonSchemaReflectionTrait {

  /**
   * Get a JSON Schema based on method reflection.
   *
   * When $nullable is TRUE, NULL is validated against the declared schema and
   * the null option is only added when NULL doesn't pass. A schema the
   * validator can't read on its own, like one with a $ref into a document the
   * schema isn't part of yet, keeps the null option.
   *
   * @param object $object
   *   Object to reflect.
   * @param string $method
   *   Method to reflect.
   * @param array $fallback
   *   Fallback. Defaults to an empty array, which is a matches-all schema.
   * @param bool $nullable
   *   If a schema is returned from reflection, whether it should accept null.
   *
   * @return array
   *   JSON Schema.
   */
  protected function getJsonSchemaForMethod(mixed $object, string $method, array $fallback = [], bool $nullable = FALSE): array {
    $schemas = [];
    if ((is_object($object) || class_exists($object)) && method_exists($object, $method)) {
      $reflection = new \ReflectionMethod($object, $method);
      $schemas = $reflection->getAttributes(JsonSchema::class);
    }
    if (count($schemas) === 0) {
      return $fallback;
    }
    $schemas = array_map(fn ($attribute) => $attribute->newInstance()->getJsonSchema(), $schemas);
    $schema = count($schemas) === 1 ? $schemas[0] : ['oneOf' => $schemas];
    // A oneOf rejects a value that more than one option matches, so the null
    // option is only added when the schema doesn't already accept NULL. The
    // null option joins the declared schemas in one flat oneOf.
    return $nullable && !self::acceptsNull($schema)
      ? ['oneOf' => [...$schemas, ['type' => 'null']]]
      : $schema;
  }

  /**
   * Determines whether NULL validates against a JSON Schema.
   *
   * @param array $schema
   *   A JSON Schema.
   *
   * @return bool
   *   TRUE if NULL validates. FALSE if it doesn't, or if the validator can't
   *   read the schema on its own.
   */
  private static function acceptsNull(array $schema): bool {
    // By default, the validator fetches a $ref to another document, over HTTP
    // or from disk, each time a schema is built, and a host that doesn't
    // respond delays building it. An empty PredefinedArray throws
    // ResourceNotFoundException for every URI instead, so acceptsNull()
    // returns FALSE and the null option is added.
    $uri_retriever = new UriRetriever();
    $uri_retriever->setUriRetriever(new PredefinedArray([]));
    $validator = new Validator(new Factory(NULL, $uri_retriever));
    // validate() takes the value by reference.
    $value = NULL;
    try {
      $validator->validate($value, Validator::arrayToObjectRecursive($schema));
    }
    catch (ExceptionInterface | \UnexpectedValueException) {
      // The validator can't read this schema on its own: a $ref it can't
      // resolve or fetch, or a type it doesn't know. A type list with an
      // unknown entry throws the SPL exception, which doesn't implement the
      // library's interface. Keep the null option, as before this check.
      return FALSE;
    }
    return $validator->isValid();
  }

}
