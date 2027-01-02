<?php

namespace Drupal\Component\Plugin;

use Drupal\Component\Plugin\Definition\PluginDefinitionInterface;

/**
 * Base class for plugins wishing to support metadata inspection.
 */
abstract class PluginBase implements PluginInspectionInterface, DerivativeInspectionInterface {

  /**
   * A string which is used to separate base plugin IDs from the derivative ID.
   */
  const DERIVATIVE_SEPARATOR = ':';

  /**
   * Constructs a \Drupal\Component\Plugin\PluginBase object.
   *
   * @param array $configuration
   *   A configuration array containing information about the plugin instance.
   *   If the plugin is being created by calling
   *   \Drupal\Component\Plugin\Factory\FactoryInterface::createInstance(),
   *   this is the configuration array passed to that method.
   *
   *   When using an interface like
   *   \Drupal\Component\Plugin\ConfigurableInterface, this is where the
   *   configuration should be stored.
   *
   *   Plugin configuration is optional, so plugin implementations must provide
   *   their own setters and getters.
   * @param string $pluginId
   *   The plugin ID for the plugin instance.
   * @param \Drupal\Component\Plugin\Definition\PluginDefinitionInterface|array $pluginDefinition
   *   The plugin implementation definition.
   *
   * @see https://www.drupal.org/docs/8/api/plugin-api/plugin-definitions
   */
  public function __construct(
    protected /* array */ $configuration,
    protected /* string */ $pluginId,
    protected /* PluginDefinitionInterface|array */ $pluginDefinition,
  ) {
    assert(is_array($configuration));
    assert(is_string($pluginId));
    assert(is_array($pluginDefinition) || $pluginDefinition instanceof PluginDefinitionInterface);
  }

  /**
   * {@inheritdoc}
   */
  public function getPluginId() {
    return $this->pluginId;
  }

  /**
   * {@inheritdoc}
   */
  public function getBaseId() {
    $plugin_id = $this->getPluginId();
    if (strpos($plugin_id, static::DERIVATIVE_SEPARATOR)) {
      [$plugin_id] = explode(static::DERIVATIVE_SEPARATOR, $plugin_id, 2);
    }
    return $plugin_id;
  }

  /**
   * {@inheritdoc}
   */
  public function getDerivativeId() {
    $plugin_id = $this->getPluginId();
    $derivative_id = NULL;
    if (strpos($plugin_id, static::DERIVATIVE_SEPARATOR)) {
      [, $derivative_id] = explode(static::DERIVATIVE_SEPARATOR, $plugin_id, 2);
    }
    return $derivative_id;
  }

  /**
   * {@inheritdoc}
   */
  public function getPluginDefinition() {
    return $this->pluginDefinition;
  }

}
