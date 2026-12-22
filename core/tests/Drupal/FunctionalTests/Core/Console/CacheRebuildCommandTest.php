<?php

declare(strict_types=1);

namespace Drupal\FunctionalTests\Core\Console;

use Composer\Autoload\ClassLoader;
use Drupal\Core\Command\CacheRebuildCommand;
use Drupal\Core\Command\DrupalApplication;
use Drupal\Tests\BrowserTestBase;
use Drupal\TestTools\ErrorHandler\BootstrapErrorHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Runner\ErrorHandler as PhpUnitErrorHandler;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Tests the cache:rebuild command.
 */
#[Group('Console')]
#[RunTestsInSeparateProcesses]
#[CoversClass(CacheRebuildCommand::class)]
class CacheRebuildCommandTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests the cache:rebuild command.
   */
  public function testConsoleCommand(): void {
    $class_loader = new ClassLoader();
    $application = new DrupalApplication($class_loader, []);
    $tester = new CommandTester($application->addCommand(new CacheRebuildCommand($class_loader)));
    $code = $tester->execute([]);
    $this->assertStringContainsString('All caches have been rebuilt.', $tester->getDisplay());
    $this->assertEquals(Command::SUCCESS, $code);
    $this->assertSame($this->siteDirectory, \Drupal::getContainer()->getParameter('site.path'));

    // Cache rebuild includes utility.inc, which sets an error handler. This
    // sets the error handler to the test bootstrap handler avoid a risky test
    // warning: "Test code or tested code removed error handlers other than its
    // own".
    set_error_handler(new BootstrapErrorHandler(PhpUnitErrorHandler::instance()));
  }

  /**
   * Tests selecting the site with DRUPAL_DEV_SITE_PATH.
   */
  #[IgnoreDeprecations]
  public function testSitePathEnvironmentVariable(): void {
    $this->expectUserDeprecationMessage('Selecting a site with the DRUPAL_DEV_SITE_PATH environment variable is deprecated in drupal:12.1.0 and is removed from drupal:13.0.0. Use --url or DRUPAL_URI, or in tests set HTTP_USER_AGENT to the value of drupal_generate_test_ua(). See https://www.drupal.org/node/3644142');
    $site_path = $this->siteDirectory . '/multisite';
    mkdir($site_path);
    copy($this->siteDirectory . '/settings.php', $site_path . '/settings.php');
    putenv('DRUPAL_DEV_SITE_PATH=' . $site_path);

    $class_loader = new ClassLoader();
    $application = new DrupalApplication($class_loader, []);
    $tester = new CommandTester($application->addCommand(new CacheRebuildCommand($class_loader)));
    $this->assertEquals(Command::SUCCESS, $tester->execute([]));
    $this->assertSame($site_path, \Drupal::getContainer()->getParameter('site.path'));

    // @see ::testConsoleCommand()
    set_error_handler(new BootstrapErrorHandler(PhpUnitErrorHandler::instance()));
  }

}
