<?php

declare(strict_types=1);

namespace Drupal\Tests\Core\Entity;

use Drupal\Core\Entity\EntityBase;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityResolverManager;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\entity_test\Entity\EntityTestRev;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Routing\Route;

/**
 * Tests Drupal\Core\Entity\EntityResolverManager.
 */
#[CoversClass(EntityResolverManager::class)]
#[Group('Entity')]
class EntityResolverManagerTest extends UnitTestCase {

  /**
   * The tested entity resolver manager.
   *
   * @var \Drupal\Core\Entity\EntityResolverManager
   */
  protected $entityResolverManager;

  /**
   * The entity type manager.
   */
  protected EntityTypeManagerInterface&Stub $entityTypeManager;

  /**
   * The mocked class resolver.
   *
   * @var \Drupal\Core\DependencyInjection\ClassResolverInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  protected $classResolver;

  /**
   * The mocked dependency injection container.
   */
  protected ContainerInterface&Stub $container;

  /**
   * {@inheritdoc}
   *
   * @see ::__construct
   */
  protected function setUp(): void {
    parent::setUp();

    $this->entityTypeManager = $this->createStub(EntityTypeManagerInterface::class);
    $this->container = $this->createStub(ContainerInterface::class);
    $this->classResolver = $this->getClassResolverStub();

    $this->entityResolverManager = new EntityResolverManager($this->entityTypeManager, $this->classResolver);
  }

  /**
   * Tests setRouteOptions() with no parameter.
   *
   * We don't have any entity type involved, so we don't need any upcasting.
   *
   * @see ::setRouteOptions
   * @see ::getControllerClass
   */
  #[DataProvider('providerTestSetRouteOptionsWithStandardRoute')]
  public function testSetRouteOptionsWithStandardRoute(string $controller): void {
    $route = new Route('/example', [
      '_controller' => $controller,
    ]);

    $defaults = $route->getDefaults();
    $this->entityResolverManager->setRouteOptions($route);
    $this->assertEquals($defaults, $route->getDefaults());
    $this->assertEmpty($route->getOption('parameters'));
  }

  /**
   * Data provider for testSetRouteOptionsWithStandardRoute.
   */
  public static function providerTestSetRouteOptionsWithStandardRoute(): array {
    return [
      ['Drupal\Tests\Core\Entity\BasicControllerClass::exampleControllerMethod'],
      ['Drupal\Tests\Core\Entity\test_function_controller'],
    ];
  }

  /**
   * Tests setRouteOptions() with a controller with a non entity argument.
   *
   * @see ::setRouteOptions
   * @see ::getControllerClass
   */
  #[DataProvider('providerTestSetRouteOptionsWithStandardRouteWithArgument')]
  public function testSetRouteOptionsWithStandardRouteWithArgument(string $controller): void {
    $route = new Route('/example/{argument}', [
      '_controller' => $controller,
      'argument' => 'test',
    ]);

    $defaults = $route->getDefaults();
    $this->entityResolverManager->setRouteOptions($route);
    $this->assertEquals($defaults, $route->getDefaults());
    $this->assertEmpty($route->getOption('parameters'));
  }

  /**
   * Data provider for testSetRouteOptionsWithStandardRouteWithArgument.
   */
  public static function providerTestSetRouteOptionsWithStandardRouteWithArgument(): array {
    return [
      ['Drupal\Tests\Core\Entity\BasicControllerClass::exampleControllerMethodWithArgument'],
      ['Drupal\Tests\Core\Entity\test_function_controller_with_argument'],
    ];
  }

  /**
   * Tests setRouteOptions() with a _content default.
   *
   * @see ::setRouteOptions
   * @see ::getControllerClass
   */
  #[DataProvider('providerTestSetRouteOptionsWithContentController')]
  public function testSetRouteOptionsWithContentController(string $controller): void {
    $route = new Route('/example/{argument}', [
      '_controller' => $controller,
      'argument' => 'test',
    ]);

    $defaults = $route->getDefaults();
    $this->entityResolverManager->setRouteOptions($route);
    $this->assertEquals($defaults, $route->getDefaults());
    $this->assertEmpty($route->getOption('parameters'));
  }

  /**
   * Data provider for testSetRouteOptionsWithContentController.
   */
  public static function providerTestSetRouteOptionsWithContentController(): array {
    return [
      ['Drupal\Tests\Core\Entity\BasicControllerClass::exampleControllerMethodWithArgument'],
      ['Drupal\Tests\Core\Entity\test_function_controller_with_argument'],
    ];
  }

  /**
   * Tests setRouteOptions() with an entity type parameter.
   *
   * @see ::setRouteOptions
   * @see ::getControllerClass
   * @see ::setParametersFromReflection
   */
  #[DataProvider('providerTestSetRouteOptionsWithEntityTypeNoUpcasting')]
  public function testSetRouteOptionsWithEntityTypeNoUpcasting(string $controller): void {
    $this->setupEntityTypes();

    $route = new Route('/example/{entity_test}', [
      '_controller' => $controller,
    ]);

    $defaults = $route->getDefaults();
    $this->entityResolverManager->setRouteOptions($route);
    $this->assertEquals($defaults, $route->getDefaults());
    $this->assertEmpty($route->getOption('parameters'));
  }

  /**
   * Data provider for testSetRouteOptionsWithEntityTypeNoUpcasting.
   */
  public static function providerTestSetRouteOptionsWithEntityTypeNoUpcasting(): array {
    return [
      ['Drupal\Tests\Core\Entity\BasicControllerClass::exampleControllerWithEntityNoUpcasting'],
      ['Drupal\Tests\Core\Entity\test_function_controller_no_upcasting'],
    ];
  }

  /**
   * Tests setRouteOptions() with an entity type parameter, upcasting.
   *
   * @see ::setRouteOptions
   * @see ::getControllerClass
   * @see ::setParametersFromReflection
   */
  #[DataProvider('providerTestSetRouteOptionsWithEntityTypeUpcasting')]
  public function testSetRouteOptionsWithEntityTypeUpcasting(string $controller): void {
    $this->setupEntityTypes();

    $route = new Route('/example/{entity_test}', [
      '_controller' => $controller,
    ]);

    $defaults = $route->getDefaults();
    $this->entityResolverManager->setRouteOptions($route);
    $this->assertEquals($defaults, $route->getDefaults());
    $parameters = $route->getOption('parameters');
    $this->assertEquals(['entity_test' => ['type' => 'entity:entity_test']], $parameters);
  }

  /**
   * Data provider for testSetRouteOptionsWithEntityTypeUpcasting.
   */
  public static function providerTestSetRouteOptionsWithEntityTypeUpcasting(): array {
    return [
      ['Drupal\Tests\Core\Entity\BasicControllerClass::exampleControllerWithEntityUpcasting'],
      ['Drupal\Tests\Core\Entity\test_function_controller_entity_upcasting'],
    ];
  }

  /**
   * Tests setRouteOptions() with an entity union type.
   *
   * @see ::setRouteOptions
   * @see ::getControllerClass
   * @see ::setParametersFromReflection
   */
  #[DataProvider('providerTestSetRouteOptionsWithUnionEntityType')]
  public function testSetRouteOptionsWithUnionEntityType(string $controller): void {
    $this->setupEntityTypes();

    $route = new Route('/example/{entity_test}', [
      '_controller' => $controller,
    ]);

    $defaults = $route->getDefaults();
    $this->entityResolverManager->setRouteOptions($route);
    $this->assertEquals($defaults, $route->getDefaults());
    $parameters = $route->getOption('parameters');
    // Entity route parameters can't be set for union types.
    $this->assertEquals(NULL, $parameters);
  }

  /**
   * Data provider for testSetRouteOptionsWithUnionEntityType.
   */
  public static function providerTestSetRouteOptionsWithUnionEntityType(): array {
    return [
      ['Drupal\Tests\Core\Entity\BasicControllerClass::exampleControllerWithEntityUnionType'],
      ['Drupal\Tests\Core\Entity\test_function_controller_entity_union_type'],
    ];
  }

  /**
   * Tests setRouteOptions() with an entity type parameter form.
   *
   * @see ::setRouteOptions
   * @see ::getControllerClass
   * @see ::setParametersFromReflection
   */
  public function testSetRouteOptionsWithEntityFormUpcasting(): void {
    $this->setupEntityTypes();

    $route = new Route('/example/{entity_test}', [
      '_form' => 'Drupal\Tests\Core\Entity\BasicForm',
    ]);

    $defaults = $route->getDefaults();
    $this->entityResolverManager->setRouteOptions($route);
    $this->assertEquals($defaults, $route->getDefaults());
    $parameters = $route->getOption('parameters');
    $this->assertEquals(['entity_test' => ['type' => 'entity:entity_test']], $parameters);
  }

  /**
   * Tests setRouteOptions() with entity form upcasting, no create method.
   *
   * @see ::setRouteOptions
   * @see ::getControllerClass
   * @see ::setParametersFromReflection
   */
  public function testSetRouteOptionsWithEntityUpcastingNoCreate(): void {
    $this->setupEntityTypes();

    $route = new Route('/example/{entity_test}', [
      '_form' => 'Drupal\Tests\Core\Entity\BasicFormNoContainerInjectionInterface',
    ]);

    $defaults = $route->getDefaults();
    $this->entityResolverManager->setRouteOptions($route);
    $this->assertEquals($defaults, $route->getDefaults());
    $parameters = $route->getOption('parameters');
    $this->assertEquals(['entity_test' => ['type' => 'entity:entity_test']], $parameters);
  }

  /**
   * Tests setRouteOptions() with a form parameter without interface.
   *
   * @see ::setRouteOptions
   * @see ::getControllerClass
   * @see ::setParametersFromReflection
   */
  public function testSetRouteOptionsWithEntityFormNoUpcasting(): void {
    $this->setupEntityTypes();

    $route = new Route('/example/{entity_test}', [
      '_form' => 'Drupal\Tests\Core\Entity\BasicFormNoUpcasting',
    ]);

    $defaults = $route->getDefaults();
    $this->entityResolverManager->setRouteOptions($route);
    $this->assertEquals($defaults, $route->getDefaults());
    $this->assertEmpty($route->getOption('parameters'));
  }

  /**
   * Tests setRouteOptions() with an _entity_view route.
   *
   * @see ::setRouteOptions
   * @see ::getControllerClass
   * @see ::setParametersFromReflection
   * @see ::setParametersFromEntityInformation
   */
  public function testSetRouteOptionsWithEntityViewRouteAndManualParameters(): void {
    $this->setupEntityTypes();
    $route = new Route('/example/{foo}',
      [
        '_entity_view' => 'entity_test.view',
      ],
      [],
      [
        'parameters' => [
          'foo' => [
            'type' => 'entity:entity_test',
          ],
        ],
      ]
    );

    $defaults = $route->getDefaults();
    $this->entityResolverManager->setRouteOptions($route);
    $this->assertEquals($defaults, $route->getDefaults());
    $parameters = $route->getOption('parameters');
    $this->assertEquals(['foo' => ['type' => 'entity:entity_test']], $parameters);
  }

  /**
   * Tests setRouteOptions() with an _entity_view route.
   *
   * @see ::setRouteOptions
   * @see ::getControllerClass
   * @see ::setParametersFromReflection
   * @see ::setParametersFromEntityInformation
   */
  public function testSetRouteOptionsWithEntityViewRoute(): void {
    $this->setupEntityTypes();
    $route = new Route('/example/{entity_test}', [
      '_entity_view' => 'entity_test.view',
    ]);

    $defaults = $route->getDefaults();
    $this->entityResolverManager->setRouteOptions($route);
    $this->assertEquals($defaults, $route->getDefaults());
    $parameters = $route->getOption('parameters');
    $this->assertEquals(['entity_test' => ['type' => 'entity:entity_test']], $parameters);
  }

  /**
   * Tests setRouteOptions() with an _entity_list route.
   *
   * @see ::setRouteOptions
   * @see ::getControllerClass
   * @see ::setParametersFromReflection
   * @see ::setParametersFromEntityInformation
   */
  public function testSetRouteOptionsWithEntityListRoute(): void {
    $this->setupEntityTypes();
    $route = new Route('/example/{entity_test}', [
      '_entity_list' => 'entity_test',
    ]);

    $defaults = $route->getDefaults();
    $this->entityResolverManager->setRouteOptions($route);
    $this->assertEquals($defaults, $route->getDefaults());
    $parameters = $route->getOption('parameters');
    $this->assertNull($parameters);
  }

  /**
   * Tests setRouteOptions() with an _entity_form route.
   *
   * @see ::setRouteOptions
   * @see ::getControllerClass
   * @see ::setParametersFromReflection
   * @see ::setParametersFromEntityInformation
   */
  public function testSetRouteOptionsWithEntityFormRoute(): void {
    $this->setupEntityTypes();
    $route = new Route('/example/{entity_test}', [
      '_entity_form' => 'entity_test.edit',
    ]);

    $defaults = $route->getDefaults();
    $this->entityResolverManager->setRouteOptions($route);
    $this->assertEquals($defaults, $route->getDefaults());
    $parameters = $route->getOption('parameters');
    $this->assertEquals(['entity_test' => ['type' => 'entity:entity_test']], $parameters);
  }

  /**
   * Tests an _entity_form route where a non-entity parameter is first.
   *
   * The {argument} preceding {entity_test} in route path, is upcasting with a
   * custom param converter.
   *
   * @see ::setRouteOptions
   * @see ::getControllerClass
   * @see ::setParametersFromReflection
   * @see ::setParametersFromEntityInformation
   */
  public function testSetRouteOptionsWithEntityFormRouteAndArgument(): void {
    $this->setupEntityTypes();
    $route = new Route('/example/{argument}/{entity_test}', [
      '_entity_form' => 'entity_test.edit',
    ]);
    // Add {argument} parameter configuration. In this case {argument} is
    // upcasted by a custom param converter 'argument_type'.
    $route->setOption('parameters', ['argument' => ['type' => 'argument_type']]);

    $defaults = $route->getDefaults();
    $this->entityResolverManager->setRouteOptions($route);
    $this->assertEquals($defaults, $route->getDefaults());
    $parameters = $route->getOption('parameters');
    $expect = [
      'argument' => ['type' => 'argument_type'],
      'entity_test' => ['type' => 'entity:entity_test'],
    ];
    $this->assertEquals($expect, $parameters);
  }

  /**
   * Tests setRouteOptions() with an _entity_form route for an add form.
   *
   * @see ::setRouteOptions
   * @see ::getControllerClass
   * @see ::setParametersFromReflection
   * @see ::setParametersFromEntityInformation
   */
  public function testSetRouteOptionsWithEntityAddFormRoute(): void {
    $this->setupEntityTypes();
    $route = new Route('/example/add', [
      '_entity_form' => 'entity_test.add',
    ]);

    $defaults = $route->getDefaults();
    $this->entityResolverManager->setRouteOptions($route);
    $this->assertEquals($defaults, $route->getDefaults());
    $this->assertFalse($route->hasOption('parameters'));
  }

  /**
   * Tests setRouteOptions() with an entity type added after a previous call.
   *
   * @see \Drupal\Core\Entity\EntityTypeManager::clearCachedDefinitions()
   */
  public function testSetRouteOptionsWithEntityTypeAddedLater(): void {
    $definitions = ['entity_test' => $this->createStub(EntityTypeInterface::class)];
    $this->entityTypeManager
      ->method('getDefinitions')
      ->willReturnCallback(function () use (&$definitions): array {
        return $definitions;
      });

    $route = new Route('/example/{entity_test}', [
      '_entity_form' => 'entity_test.edit',
    ]);
    $this->entityResolverManager->setRouteOptions($route);
    $this->assertEquals(['entity_test' => ['type' => 'entity:entity_test']], $route->getOption('parameters'));

    $definitions['entity_test_rev'] = $this->createStub(EntityTypeInterface::class);
    $route = new Route('/example/{entity_test_rev}', [
      '_entity_form' => 'entity_test_rev.edit',
    ]);
    $this->entityResolverManager->setRouteOptions($route);
    $this->assertEquals(['entity_test_rev' => ['type' => 'entity:entity_test_rev']], $route->getOption('parameters'));
  }

  /**
   * Creates the entity type manager mock returning entity type objects.
   */
  protected function setupEntityTypes(): void {
    $definition = $this->createStub(EntityTypeInterface::class);
    $definition
      ->method('getClass')
      ->willReturn('Drupal\Tests\Core\Entity\TestEntity');
    $definition
      ->method('isRevisionable')
      ->willReturn(FALSE);
    $revisionable_definition = $this->createStub(EntityTypeInterface::class);
    $revisionable_definition
      ->method('getClass')
      ->willReturn('Drupal\Tests\Core\Entity\TestEntity');
    $revisionable_definition
      ->method('isRevisionable')
      ->willReturn(TRUE);
    $this->entityTypeManager
      ->method('getDefinitions')
      ->willReturn([
        'entity_test' => $definition,
        'entity_test_rev' => $revisionable_definition,
      ]);
    $this->entityTypeManager
      ->method('getDefinition')
      ->willReturnCallback(function ($entity_type) use ($definition, $revisionable_definition): ?MockObject {
        if ($entity_type == 'entity_test') {
          return $definition;
        }
        elseif ($entity_type === 'entity_test_rev') {
          return $revisionable_definition;
        }
        else {
          return NULL;
        }
      });
  }

}

/**
 * A class containing all kind of different controller methods.
 */
class BasicControllerClass {

  public function exampleControllerMethod(): void {
  }

  public function exampleControllerMethodWithArgument($argument): void {
  }

  public function exampleControllerWithEntityNoUpcasting($entity_test): void {
  }

  public function exampleControllerWithEntityUpcasting(EntityInterface $entity_test): void {
  }

  public function exampleControllerWithEntityUnionType(EntityTest|EntityTestRev $entity_test): void {
  }

}

/**
 * A concrete entity.
 */
class TestEntity extends EntityBase {

}

/**
 * A basic form with a passed entity with an interface.
 *
 * @internal
 */
class BasicForm extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return '';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?EntityInterface $entity_test = NULL): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
  }

}

/**
 * A basic form with a passed entity without an interface.
 */
class BasicFormNoUpcasting extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return '';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, $entity_test = NULL): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
  }

}

/**
 * A basic form without a container injection interface implemented.
 */
class BasicFormNoContainerInjectionInterface implements FormInterface {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return '';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?EntityInterface $entity_test = NULL): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
  }

}

function test_function_controller(): void {
}

function test_function_controller_with_argument($argument): void {
}

function test_function_controller_no_upcasting($entity_test): void {
}

function test_function_controller_entity_upcasting(EntityInterface $entity_test): void {
}

function test_function_controller_entity_union_type(EntityTest|EntityTestRev $entity_test): void {
}
