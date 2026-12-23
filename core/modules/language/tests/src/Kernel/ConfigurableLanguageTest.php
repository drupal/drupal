<?php

declare(strict_types=1);

namespace Drupal\Tests\language\Kernel;

use Drupal\Core\Language\LanguageInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\TestTools\Attribute\ShareEnvironment;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the ConfigurableLanguage entity.
 *
 * @see \Drupal\language\Entity\ConfigurableLanguage.
 */
#[Group('language')]
#[RunTestsInSeparateProcesses]
#[ShareEnvironment]
class ConfigurableLanguageTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['language'];

  /**
   * Tests configurable language name methods.
   */
  public function testName(): void {
    $name = $this->randomMachineName();
    $language_code = $this->randomMachineName(2);
    $configurableLanguage = new ConfigurableLanguage(['label' => $name, 'id' => $language_code], 'configurable_language');
    $this->assertEquals($name, $configurableLanguage->getName());
    $this->assertEquals('Test language', $configurableLanguage->setName('Test language')->getName());
  }

  /**
   * Tests that deleting the selected language resets the configuration.
   */
  public function testDeleteSelectedLanguage(): void {
    $this->installConfig(['language']);
    ConfigurableLanguage::create(['id' => 'custom', 'label' => 'Custom'])->save();
    ConfigurableLanguage::createFromLangcode('fr')->save();
    $this->config('language.negotiation')->set('selected_langcode', 'custom')->save();

    ConfigurableLanguage::load('fr')->delete();
    $this->assertSame('custom', $this->config('language.negotiation')->get('selected_langcode'));

    ConfigurableLanguage::load('custom')->delete();
    $this->assertSame(LanguageInterface::LANGCODE_SITE_DEFAULT, $this->config('language.negotiation')->get('selected_langcode'));
  }

}
