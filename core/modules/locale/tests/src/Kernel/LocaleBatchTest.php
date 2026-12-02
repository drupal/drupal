<?php

declare(strict_types=1);

namespace Drupal\Tests\locale\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\locale\File\LocaleFile;
use Drupal\locale\File\LocaleFileManager;
use Drupal\locale\File\RemoteFileInfo;
use Drupal\locale\File\RemoteFileStatus;
use Drupal\locale\LocaleFetch;
use Drupal\locale\LocaleTranslationSource;
use Drupal\locale\Model\SourceType;
use Drupal\TestTools\Attribute\ShareEnvironment;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests locale batches.
 */
#[Group('locale')]
#[RunTestsInSeparateProcesses]
#[ShareEnvironment(FALSE)]
class LocaleBatchTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'locale',
    'language',
  ];

  /**
   * Checks that the import batch finishes if the translation has already been imported.
   */
  public function testBuildProjects(): void {
    $this->installConfig(['locale']);
    $this->installSchema('locale', ['locale_file']);
    $this->container->get('module_handler')->loadInclude('locale', 'batch.inc');

    \Drupal::database()->insert('locale_file')
      ->fields([
        'project' => 'drupal',
        'langcode' => 'en',
        'filename' => 'drupal.po',
        'version' => \Drupal::VERSION,
        'timestamp' => time(),
      ])
      ->execute();

    $context = [];
    \Drupal::service(LocaleFetch::class)->batchImport('drupal', 'en', [], $context);
    $this->assertEquals(1, $context['finished']);
    $this->assertEquals('Ignoring already imported translation for drupal.', $context['message']);
  }

  /**
   * Tests English translations skip default drupal.org pattern.
   */
  public function testEnglishTranslationSkipsDefaultPattern(): void {
    $this->installConfig(['locale', 'language']);
    $this->installSchema('locale', ['locales_source', 'locales_target', 'locale_file']);
    $this->container->get('module_handler')->loadInclude('locale', 'batch.inc');

    // Create source matching default drupal.org pattern.
    $source = new LocaleTranslationSource(
      project: 'test_module',
      langcode: 'en',
    );
    $source->version = '1.0.0';
    $source->files[SourceType::Remote->value] = new LocaleFile('test_module-1.0.0.en.po', 'https://ftp.drupal.org/files/translations/all/test_module/test_module-1.0.0.en.po', '');

    \Drupal::keyValue('locale.translation_status')->setMultiple(['test_module' => ['en' => $source]]);

    // The remote file must not be requested.
    $file_manager = $this->createMock(LocaleFileManager::class);
    $file_manager->expects($this->never())->method('checkRemoteFileStatus');
    $this->container->set(LocaleFileManager::class, $file_manager);

    $context = ['results' => []];
    \Drupal::service(LocaleFetch::class)->batchStatusCheck(
      'test_module',
      'en',
      ['use_remote' => TRUE, 'finish_feedback' => TRUE],
      $context
    );

    // Should be marked as failed (skipped) for English default pattern.
    $this->assertContains('test_module', $context['results']['failed_files']);
    $this->assertCount(0, $context['results']['files'] ?? []);
  }

  /**
   * Tests non-English languages do not skip default drupal.org pattern.
   */
  public function testNonEnglishLanguagesUnaffected(): void {
    $this->installConfig(['locale', 'language']);
    $this->installSchema('locale', ['locales_source', 'locales_target', 'locale_file']);
    $this->container->get('module_handler')->loadInclude('locale', 'batch.inc');

    // Create source matching default drupal.org pattern.
    $source = new LocaleTranslationSource(
      project: 'test_module',
      langcode: 'de',
    );
    $source->version = '1.0.0';
    $source->files[SourceType::Remote->value] = new LocaleFile('test_module-1.0.0.en.po', 'https://ftp.drupal.org/files/translations/all/test_module/test_module-1.0.0.en.po', '');

    \Drupal::keyValue('locale.translation_status')->setMultiple(['test_module' => ['de' => $source]]);

    $remote_file_info = new RemoteFileInfo();
    $remote_file_info->status = RemoteFileStatus::Missing;
    $file_manager = $this->createMock(LocaleFileManager::class);
    $file_manager->expects($this->once())
      ->method('checkRemoteFileStatus')
      ->with('https://ftp.drupal.org/files/translations/all/test_module/test_module-1.0.0.en.po')
      ->willReturn($remote_file_info);
    $this->container->set(LocaleFileManager::class, $file_manager);

    $context = ['results' => []];
    \Drupal::service(LocaleFetch::class)->batchStatusCheck(
      'test_module',
      'de',
      ['use_remote' => TRUE, 'finish_feedback' => TRUE],
      $context
    );

    $this->assertContains('test_module', $context['results']['files']);
    $this->assertCount(0, $context['results']['failed_files'] ?? []);
  }

}
