<?php

declare(strict_types=1);

namespace Drupal\Tests\Core\Test;

use Drupal\KernelTests\AssertContentTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests Drupal\KernelTests\AssertContentTrait.
 */
#[CoversTrait(AssertContentTrait::class)]
#[Group('Test')]
class AssertContentTraitTest extends UnitTestCase {

  use AssertContentTrait;

  /**
   * Tests get text content.
   */
  public function testGetTextContent(): void {

    $raw_content = <<<EOT

<Head>
<style>
@import url("foo.css");
</style>
</head>
<body>
bar
</body>
EOT;
    $this->setRawContent($raw_content);
    $this->assertStringNotContainsString('foo', $this->getTextContent());
    $this->assertStringNotContainsString('<body>', $this->getTextContent());
    $this->assertStringContainsString('bar', $this->getTextContent());
  }

  /**
   * Tests ::getRawContent without initialization.
   */
  public function testGetRawContentWithoutInitialization(): void {
    $this->expectException(\LogicException::class);
    $this->expectExceptionMessageIs('The content property has not been initialized. Ensure that a request has been performed before making content assertions.');
    $this->getRawContent();
  }

  /**
   * Tests ::getRawContent with empty content.
   */
  public function testGetRawContentWithEmptyContent(): void {
    $this->setRawContent('');
    self::assertSame('', $this->getRawContent());
  }

  /**
   * Tests ::getDrupalSettings without initialization.
   */
  public function testGetDrupalSettingsWithoutInitialization(): void {
    $this->expectException(\LogicException::class);
    $this->expectExceptionMessageIs('The Drupal settings have not been initialized. Ensure that a request has been performed before accessing Drupal settings.');
    $this->getDrupalSettings();
  }

  /**
   * Tests ::getDrupalSettings with empty settings.
   */
  public function testGetDrupalSettingsWithEmptySettings(): void {
    $this->setDrupalSettings([]);
    self::assertSame([], $this->getDrupalSettings());
  }

  /**
   * Tests ::getDrupalSettings.
   */
  public function testGetDrupalSettingsWithInitializedSettings(): void {
    $settings = [
      'path' => [
        'baseUrl' => '/',
      ],
    ];
    $this->setDrupalSettings($settings);
    self::assertSame($settings, $this->getDrupalSettings());
  }

}
