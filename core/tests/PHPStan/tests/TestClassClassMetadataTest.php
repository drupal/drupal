<?php

declare(strict_types=1);

namespace Drupal\PHPStan\Tests;

// cspell:ignore analyse

use Drupal\PHPStan\Rules\TestClassClassMetadata;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests TestClassClassMetadata rule.
 *
 * @extends RuleTestCase<TestClassClassMetadata>
 */
#[Group('PHPStan')]
class TestClassClassMetadataTest extends RuleTestCase {

  /**
   * {@inheritdoc}
   */
  protected function getRule(): Rule {
    return new TestClassClassMetadata(
      self::getContainer()->getByType(ReflectionProvider::class),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function testRule(): void {
    $this->analyse(
      [__DIR__ . '/../fixtures/test-classes-with-metadata.php'],
      [
        [
          'Abstract test class Drupal\Tests\Core\Foo\BarTest must not add attribute PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses.',
          17,
        ],
        [
          'Abstract test class Drupal\Tests\Core\Foo\BarTest must not add annotation @group.',
          17,
        ],
        [
          'Abstract test class Drupal\Tests\Core\Foo\BarTest must not add annotation @coversNothing.',
          17,
        ],
        [
          'Test class Drupal\Tests\Core\Foo\ConcreteWithAnnotationTest must not add annotation @group.',
          35,
        ],
        [
          'Test class Drupal\Tests\Core\Foo\ConcreteWithAnnotationTest must have attribute \PHPUnit\Framework\Attributes\Group.',
          35,
        ],
        [
          'Test class Drupal\Tests\Core\Foo\TraitInClassAttributeTest must use attribute \PHPUnit\Framework\Attributes\CoversTrait, not \PHPUnit\Framework\Attributes\CoversClass, for trait Drupal\Tests\Core\Foo\FooTrait.',
          48,
        ],
        [
          'Test class Drupal\Tests\Core\Foo\TraitInClassAttributeTest must use attribute \PHPUnit\Framework\Attributes\UsesTrait, not \PHPUnit\Framework\Attributes\UsesClass, for trait Drupal\Tests\Core\Foo\FooTrait.',
          48,
        ],
      ]
    );

    // This is in a separate file to avoid autoloading the classes in the test
    // fixture.
    $this->analyse(
      [__DIR__ . '/../fixtures/test-classes-missing-attributes.php'],
      [
        [
          'Test class Drupal\Tests\Core\Foo\MissingAttributes must have attribute \PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses.',
          18,
        ],
        [
          'Test class Drupal\Tests\Core\Foo\MissingAttributes must have attribute \PHPUnit\Framework\Attributes\Group.',
          18,
        ],
        [
          'Test class Drupal\Tests\Core\Foo\MissingGroup must have attribute \PHPUnit\Framework\Attributes\Group.',
          21,
        ],
        [
          'Test class Drupal\Tests\Core\Foo\MissingRunTestsInSeparateProcesses must have attribute \PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses.',
          25,
        ],
        [
          'Kernel test class Drupal\Tests\Core\Foo\MissingRunTestsInSeparateProcesses must have attribute \Drupal\TestTools\Attribute\ShareEnvironment. Add #[ShareEnvironment], or #[ShareEnvironment(FALSE)] if the class cannot share its environment.',
          25,
        ],
      ]
    );

    // A kernel test class states once if it shares its environment. Opting in
    // and opting out both count. Other test classes do not state it.
    $this->analyse(
      [__DIR__ . '/../fixtures/test-classes-share-environment.php'],
      [
        [
          'Abstract test class Drupal\Tests\Core\Foo\AbstractSharingTest must not add attribute Drupal\TestTools\Attribute\ShareEnvironment. The attribute is not inherited, so declare it in concrete test classes only.',
          15,
        ],
        [
          'Kernel test class Drupal\Tests\Core\Foo\MissingShareEnvironment must have attribute \Drupal\TestTools\Attribute\ShareEnvironment. Add #[ShareEnvironment], or #[ShareEnvironment(FALSE)] if the class cannot share its environment.',
          19,
        ],
        [
          'Abstract test class Drupal\Tests\Core\Foo\AbstractNotSharingTest must not add attribute Drupal\TestTools\Attribute\ShareEnvironment. The attribute is not inherited, so declare it in concrete test classes only.',
          41,
        ],
        [
          'Kernel test class Drupal\Tests\Core\Foo\RepeatsShareEnvironment must add attribute Drupal\TestTools\Attribute\ShareEnvironment only once.',
          45,
        ],
        [
          'Test class Drupal\Tests\Core\Foo\BrowserTestSharingEnvironment must not add attribute Drupal\TestTools\Attribute\ShareEnvironment. Only kernel test classes can share their environment.',
          52,
        ],
      ]
    );

  }

}
