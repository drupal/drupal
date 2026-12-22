<?php

declare(strict_types=1);

namespace Drupal\Tests\Core\Command;

use Composer\Autoload\ClassLoader;
use Drupal\Core\Command\DrupalApplication;
use Drupal\Tests\UnitTestCase;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Tests the Drupal console application.
 */
#[Group('Command')]
#[CoversClass(DrupalApplication::class)]
class DrupalApplicationTest extends UnitTestCase {

  /**
   * Tests that the URI selects the site path.
   *
   * This test is run in a separate process since finding the site path defines
   * DRUPAL_ROOT.
   */
  #[RunInSeparateProcess]
  #[TestWith(['http://localhost', 'sites/default'])]
  #[TestWith(['https://dev', 'sites/dev'])]
  #[TestWith(['dev', 'sites/dev'])]
  #[TestWith(['https://www.example.org:8888', 'sites/example'])]
  #[TestWith(['https://www.example.org/subdir', 'sites/www.example.org.subdir'])]
  #[TestWith(['www.example.org/subdir', 'sites/www.example.org.subdir'])]
  public function testGetSitePath(string $uri, string $expected): void {
    $sites_php = <<<'EOD'
<?php
$sites['8888.www.example.org'] = 'example';
EOD;
    $vfs_root = vfsStream::setup('drupal_root', NULL, [
      'sites' => [
        'sites.php' => $sites_php,
        'dev' => ['settings.php' => 'test'],
        'example' => ['settings.php' => 'test'],
        'www.example.org.subdir' => ['settings.php' => 'test'],
      ],
    ]);

    $application = new DrupalApplication(new ClassLoader(), ['DRUPAL_URI' => $uri]);
    $this->assertSame($expected, $application->getSitePath($vfs_root->url()));
  }

}
