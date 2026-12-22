<?php

declare(strict_types=1);

namespace Drupal\Core\Command;

use Composer\Autoload\ClassLoader;
use Drupal\Core\DrupalKernel;
use Drupal\Core\Site\Settings;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\HelpCommand;
use Symfony\Component\Console\Command\ListCommand;
use Symfony\Component\Console\Exception\CommandNotFoundException;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Customize the Symfony Application for Drupal.
 *
 * @ingroup console_commands
 */
class DrupalApplication extends Application {

  /**
   * Flag to remember if Drupal has already been bootstrapped.
   */
  protected bool $booted = FALSE;

  /**
   * Constructs a DrupalApplication object.
   *
   * @param \Composer\Autoload\ClassLoader $classloader
   *   The class loader.
   * @param array $context
   *   The runtime context, usually the environment variables. The following
   *   keys are used when bootstrapping Drupal:
   *   - kernel.class: (optional) The kernel class to boot. It must extend
   *     \Drupal\Core\DrupalKernel. Defaults to \Drupal\Core\DrupalKernel.
   *   - kernel.environment: (optional) The kernel environment. Defaults to
   *     'prod'.
   *   - kernel.allow_dumping: (optional) FALSE to stop the container from
   *     being written to or read from disk. Defaults to TRUE.
   *   - DRUPAL_URI: (optional) The base URL, used when the --url option is not
   *     given. Defaults to 'http://localhost'.
   */
  public function __construct(
    protected ClassLoader $classloader,
    protected array $context,
  ) {
    parent::__construct('Drupal', \Drupal::VERSION);
  }

  /**
   * {@inheritdoc}
   */
  protected function getDefaultInputDefinition(): InputDefinition {
    $definition = parent::getDefaultInputDefinition();
    $definition->addOption(new InputOption('url', NULL, InputOption::VALUE_REQUIRED, 'A base URL (e.g. example.com). Used for building links, selecting a multi-site, etc.'));
    return $definition;
  }

  /**
   * {@inheritdoc}
   */
  protected function getDefaultCommands(): array {
    $default_commands = parent::getDefaultCommands();

    // Commands registered here are available even if Drupal does not boot.
    // Only register commands here that do not need to bootstrap Drupal.
    $default_commands[] = new QuickStartCommand();
    $default_commands[] = new InstallCommand($this->classloader);
    $default_commands[] = new CacheRebuildCommand($this->classloader);
    $default_commands[] = new ServerCommand($this->classloader);
    $default_commands[] = new GenerateTheme();

    return $default_commands;
  }

  /**
   * {@inheritdoc}
   */
  public function find(string $name): Command {
    try {
      $command = parent::find($name);
      if ($command instanceof ListCommand || $command instanceof HelpCommand) {
        $this->bootstrap();
      }
      return $command;
    }
    catch (CommandNotFoundException $e) {
      if (!$this->bootstrap()) {
        throw $e;
      }
      return parent::find($name);
    }
  }

  /**
   * Bootstraps Drupal in a way that is appropriate for console commands.
   */
  protected function bootstrap(): bool {
    if ($this->booted) {
      return TRUE;
    }
    // Validate outside of the try block below, so that a wrong kernel class is
    // reported instead of being treated as a site that cannot be bootstrapped.
    $kernel_class = $this->context['kernel.class'] ?? DrupalKernel::class;
    if (!is_string($kernel_class) || !is_a($kernel_class, DrupalKernel::class, TRUE)) {
      throw new \InvalidArgumentException(sprintf('The "kernel.class" context value must be the name of a class that extends %s, %s given.', DrupalKernel::class, is_string($kernel_class) ? '"' . $kernel_class . '"' : get_debug_type($kernel_class)));
    }
    try {
      $request = Request::create($this->getUri());

      // Discovery can get out of whack if cleared caches and try to run this
      // command without a web request priming discovery.
      chdir(\DRUPAL_ROOT);
      $kernel = new $kernel_class($this->context['kernel.environment'] ?? 'prod', $this->classloader, $this->context['kernel.allow_dumping'] ?? TRUE);
      // We tried calling `DrupalKernel::bootEnvironment()` right here to setup
      // some common environment and PHP initialization steps. However, that
      // method also calls `set_error_handler('_drupal_error_handler')` which
      // creates problems when running commands inside of tests. Since
      // `bootEnvironment()` has a static flag to only happen once, it's hard to
      // restore the previous error handler after running commands, and we don't
      // want to make tests responsible for restoring the error handler.
      // @todo Refactor `bootEnvironment()' so that we can use the parts we need
      // but leave the error handler alone.
      // @see https://www.drupal.org/node/2690035
      // Define the DRUPAL_TEST_IN_CHILD_SITE based on if we're inside a test.
      DrupalKernel::setupDrupalTestInChildSite($kernel->getAppRoot());
      $kernel->setSitePath($this->getSitePath());
      Settings::initialize($kernel->getAppRoot(), $kernel->getSitePath(), $this->classloader);
      $kernel->boot();

      $container = $kernel->getContainer();
      $container->get('request_stack')->push($request);
      // Set base URL - needed when in a subdir e.g. http://example.com/subdir.
      $container->get('router.request_context')->setBaseUrl($request->getPathInfo());

      // This sets things up, esp loadLegacyIncludes().
      $kernel->preHandle($request);

      // Adds commands as part of installed modules.
      $this->addDrupalCommands($container);

      // Dispatch standard console events.
      $this->setDispatcher($container->get('event_dispatcher'));
    }
    catch (\Throwable) {
      return FALSE;
    }
    $this->booted = TRUE;
    return TRUE;
  }

  /**
   * Gets the URI for the request.
   *
   * @return string
   *   The base URL for this request.
   */
  public function getUri(): string {
    $argv = new ArgvInput();
    $uri = $argv->getParameterOption('--url') ?: $this->context['DRUPAL_URI'] ?? 'http://localhost';
    // Without a scheme, the host would be parsed as a path.
    return str_contains($uri, '://') ? $uri : 'http://' . $uri;
  }

  /**
   * Gets the site path for the request.
   *
   * @param string|null $app_root
   *   (optional) The path to the application root. Defaults to the Drupal root.
   *
   * @return string
   *   The site path, relative to the Drupal root. For example, 'sites/default'.
   */
  public function getSitePath(?string $app_root = NULL): string {
    if ($site_path = getenv('DRUPAL_DEV_SITE_PATH')) {
      @trigger_error('Selecting a site with the DRUPAL_DEV_SITE_PATH environment variable is deprecated in drupal:12.1.0 and is removed from drupal:13.0.0. Use --url or DRUPAL_URI, or in tests set HTTP_USER_AGENT to the value of drupal_generate_test_ua(). See https://www.drupal.org/node/3644142', E_USER_DEPRECATED);
      return $site_path;
    }
    $uri = $this->getUri();
    // DrupalKernel::findSitePath() matches on the host and the script path.
    $script_name = rtrim((string) parse_url($uri, PHP_URL_PATH), '/') . '/index.php';
    return DrupalKernel::findSitePath(Request::create($uri, server: ['SCRIPT_NAME' => $script_name]), TRUE, $app_root);
  }

  /**
   * Discovers commands that are provided by installed modules.
   */
  protected function addDrupalCommands(ContainerInterface $container): void {
    $this->setCommandLoader($container->get('console.command_loader'));
    // Add commands that don't use an attribute, relying solely on configure().
    if ($container->hasParameter('console.command.ids')) {
      foreach ($container->getParameter('console.command.ids') as $id) {
        $this->addCommand($container->get($id));
      }
    }
  }

}
