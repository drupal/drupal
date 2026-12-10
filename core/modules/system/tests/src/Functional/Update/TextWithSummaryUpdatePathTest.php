<?php

declare(strict_types=1);

namespace Drupal\Tests\system\Functional\Update;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\FunctionalTests\Update\UpdatePathTestBase;
use Drupal\node\Entity\Node;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Tests the update path for the removed text_with_summary field type.
 */
#[Group('Update')]
#[RunTestsInSeparateProcesses]
#[IgnoreDeprecations]
class TextWithSummaryUpdatePathTest extends UpdatePathTestBase {

  /**
   * {@inheritdoc}
   */
  protected function setDatabaseDumpFiles(): void {
    if ($this->name() === 'testUpdateWithDownloadedModule') {
      (new Filesystem())->mirror(
        __DIR__ . '/../../../fixtures/update/text_with_summary',
        $this->siteDirectory . '/modules/text_with_summary',
      );
    }
    $this->databaseDumpFiles = [
      __DIR__ . '/../../../../../system/tests/fixtures/update/drupal-11.3.0.bare.standard.php.gz',
    ];
    if (!($this->providedData()[0] ?? FALSE)) {
      $this->databaseDumpFiles[] = __DIR__ . '/../../../fixtures/update/add-text-with-summary-storage.php';
    }
  }

  /**
   * Tests the requirement when the field provider has not been downloaded.
   */
  public function testMissingContribModule(): void {
    $this->writeSettings([
      'settings' => [
        'update_free_access' => (object) [
          'value' => TRUE,
          'required' => TRUE,
        ],
      ],
    ]);
    $this->drupalGet($this->updateUrl, ['external' => TRUE]);

    $this->assertSession()->pageTextContains('Missing text_with_summary field type');
    $this->assertSession()->pageTextContains('The text_with_summary field type has been moved to a contributed module.');
    $this->assertSession()->pageTextContains('composer require drupal/text_with_summary');
    $this->assertSession()->linkNotExists('Continue');
  }

  /**
   * Tests that updates enable the downloaded field provider.
   */
  #[TestWith([FALSE], 'Drupal 11.3')]
  #[TestWith([TRUE], 'Fresh Drupal 11.5 installation')]
  public function testUpdateWithDownloadedModule(bool $installedOnDrupal115): void {
    if ($installedOnDrupal115) {
      // A fresh 11.5 installation registers the Text updates without running
      // them. The legacy body field was created after installation.
      \Drupal::service('update.update_hook_registry')->setInstalledVersion('text', 11001);
      \Drupal::service('update.post_update_registry')->registerInvokedUpdates([
        'text_post_update_update_field_dependencies',
        'text_post_update_update_field_storage_dependencies',
        'text_post_update_update_form_display_dependencies',
        'text_post_update_update_view_dependencies',
        'text_post_update_update_view_display_dependencies',
      ]);
      $storage = FieldStorageConfig::create([
        'field_name' => 'body',
        'entity_type' => 'node',
        'type' => 'text_with_summary',
      ]);
      $storage->save();
      FieldConfig::create([
        'field_storage' => $storage,
        'bundle' => 'article',
        'label' => 'Body',
      ])->save();
      $article = Node::load(1);
      $this->assertNotNull($article);
      $article->set('body', [
        'value' => 'Original article body',
        'summary' => 'Original article summary',
        'format' => 'basic_html',
      ])->save();
    }

    $this->assertFalse(\Drupal::moduleHandler()->moduleExists('text_with_summary'));
    $this->runUpdates();

    if (!$installedOnDrupal115) {
      $columns = \Drupal::keyValue('text_summary_update_test')->get('body_columns');
      $this->assertContains('summary', $columns);
    }
    $this->assertTrue(\Drupal::moduleHandler()->moduleExists('text_with_summary'));
    $definition = \Drupal::service('plugin.manager.field.field_type')->getDefinition('text_with_summary');
    $this->assertSame('text_with_summary', $definition['provider']);

    $article = Node::load(1);
    $this->assertNotNull($article);
    $body = $article->get('body')->first();
    $this->assertNotNull($body);
    $this->assertSame('Original article body', $body->get('value')->getValue());
    $this->assertSame('Original article summary', $body->get('summary')->getValue());

    $storage = $this->config('field.storage.node.body');
    $this->assertSame('text_with_summary', $storage->get('type'));
    $this->assertSame('text_with_summary', $storage->get('module'));
    $this->assertContains('text_with_summary', $storage->get('dependencies.module'));
    $field = $this->config('field.field.node.article.body');
    $this->assertContains('text_with_summary', $field->get('dependencies.module'));
  }

}
