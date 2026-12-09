<?php

namespace Drupal\Core\DependencyInjection;

/**
 * Provides a standard BC layer for deprecating service properties.
 *
 * When a class removes a service property, this trait lets subclasses
 * continue to read it. On each read, __get() triggers an E_USER_DEPRECATED
 * notice and returns the service from the container. This gives maintainers of
 * contrib and custom subclasses time to inject the service themselves.
 *
 * To deprecate an injected service property:
 * - Use this trait and import its DeprecatedServiceProperty type in the class
 *   PHPDoc with @phpstan-import-type.
 * - Declare $deprecatedProperties as an array keyed by the removed property
 *   names, and annotate it with @var array<string, DeprecatedServiceProperty>.
 * - Set 'service_id' to the service ID or alias the class injected. For
 *   example, if the class injected FileSystemInterface::class, use that alias
 *   and not 'file_system'. A site can point the alias at a different service.
 * - If there is a change record, set 'change_record' to its URL.
 * - Set 'removed_version' to the major release version in which backwards
 *   compatibility will be removed. Contributed projects use their Drupal.org
 *   project name in place of 'drupal', for example 'book:' or 'tour:'.
 *
 *   @code
 *   use Drupal\Core\File\FileSystemInterface;
 *
 *   protected array $deprecatedProperties = [
 *     'fileSystem' => [
 *       'service_id' => FileSystemInterface::class,
 *       'deprecation_version' => 'drupal:11.3.0',
 *       'removed_version' => 'drupal:13.0.0',
 *       'change_record' => 'https://www.drupal.org/node/3530869',
 *     ],
 *   ];
 *   @endcode
 * - If the class defines or inherits __get(), alias the trait method as
 *   getDeprecatedProperty. Start the class's own __get() with this check:
 *   @code
 *   if (($service = $this->getDeprecatedProperty($name)) !== NULL) {
 *     return $service;
 *   }
 *   @endcode
 *   After the check, run the existing logic, or call parent::__get() if the
 *   method is inherited.
 * - Remove the property. For the constructor parameter and the remaining
 *   steps, see "Injected service properties" on the "How to deprecate"
 *   handbook page.
 *
 * Setting a property's entry to a plain service ID string is deprecated in
 * drupal:11.5.0 and removed from drupal:13.0.0.
 *
 * @see https://www.drupal.org/core/deprecation#how-injected-service
 *
 * @phpstan-type DeprecatedServiceProperty array{
 *   service_id: non-empty-string,
 *   deprecation_version: non-empty-string,
 *   removed_version: non-empty-string,
 *   change_record?: non-empty-string
 * }
 *
 * @todo In https://www.drupal.org/node/3642960, refine PHPStan checks and
 *   enforce them for all classes using this trait.
 */
trait DeprecatedServicePropertyTrait {

  /**
   * Returns a removed property's service, triggering a deprecation notice.
   *
   * @param string $name
   *   The name of the property being read.
   *
   * @return object|null
   *   The service object, or NULL if $name is not in $deprecatedProperties.
   *
   * @throws \LogicException
   *   If the class does not define $deprecatedProperties.
   */
  public function __get(string $name): mixed {
    if (!isset($this->deprecatedProperties)) {
      throw new \LogicException('When using this trait, the deprecatedProperties property must be defined.');
    }

    // PHP also calls __get() for inaccessible properties that are not in
    // $deprecatedProperties. Return NULL so the class's own __get() can
    // handle them.
    $info = $this->deprecatedProperties[$name] ?? NULL;
    if ($info === NULL) {
      return NULL;
    }

    // @todo Remove legacy format in drupal:13.0.0.
    //   See https://www.drupal.org/node/3587854.
    if (is_string($info)) {
      $class_name = static::class;
      @trigger_error("Using a service ID string for $class_name::\$deprecatedProperties['$name'] is deprecated in drupal:11.5.0 and is removed from drupal:13.0.0. Use an array with service_id, deprecation_version, and removed_version instead. See https://www.drupal.org/node/3642994", E_USER_DEPRECATED);
      // A string entry has no deprecation or removal version, so the message
      // leaves them out.
      // phpcs:ignore Drupal.Semantics.FunctionTriggerError
      @trigger_error("The property $name ($info service) is deprecated in $class_name.", E_USER_DEPRECATED);
      return \Drupal::service($info);
    }

    [
      'service_id' => $service_id,
      'deprecation_version' => $deprecation_version,
      'removed_version' => $removed_version,
    ] = $info;

    $class_property = static::class . '::$' . $name;
    $message = "Accessing $class_property (service: $service_id) is deprecated in $deprecation_version and is removed from $removed_version.";
    if (isset($info['change_record'])) {
      $message .= ' See ' . $info['change_record'];
    }

    // phpcs:ignore Drupal.Semantics.FunctionTriggerError
    @trigger_error($message, E_USER_DEPRECATED);
    return \Drupal::service($service_id);
  }

}
