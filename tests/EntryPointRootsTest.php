<?php

/**
 * @license GPL-3.0-only
 */

namespace OpenEMR\Modules\ChartSummary\Tests;

use OpenEMR\Modules\ChartSummary\Utilities\EntryPointRoots;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once __DIR__ . '/../src/Utilities/EntryPointRoots.php';

class EntryPointRootsTest extends TestCase
{
    private $fixture;
    private $openEmrRoot;
    private $moduleRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture = __DIR__ . '/.entry-point-roots-' . bin2hex(random_bytes(6));
        $this->openEmrRoot = $this->fixture . '/openemr';
        $this->moduleRoot = $this->openEmrRoot . '/interface/modules/custom_modules/nested/module';

        $this->writeFile($this->openEmrRoot . '/interface/globals.php');
        $this->writeFile($this->openEmrRoot . '/src/Common/Logging/SystemLogger.php');
        $this->writeFile($this->openEmrRoot . '/library/sql.inc.php');
        $this->writeFile($this->moduleRoot . '/composer.json', json_encode([
            'name' => 'pedropcamellon/oe-mod-chart-summary',
            'type' => 'openemr-module'
        ]));
        $this->writeFile($this->moduleRoot . '/moduleConfig.php');
        $this->writeFile($this->moduleRoot . '/public/index.php');
        $this->writeFile($this->moduleRoot . '/vendor/autoload.php');
    }

    protected function tearDown(): void
    {
        if (is_dir($this->fixture)) {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->fixture, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($files as $file) {
                if ($file->isDir()) {
                    rmdir($file->getPathname());
                } else {
                    unlink($file->getPathname());
                }
            }
            rmdir($this->fixture);
        }
        parent::tearDown();
    }

    public function testFindsRootsPastUnrelatedFilesAndIncompleteMarkers(): void
    {
        // Arrange
        $start = $this->moduleRoot . '/public/deeper';
        $this->writeFile($start . '/vendor/autoload.php');
        $this->writeFile($start . '/composer.json', json_encode([
            'name' => 'pedropcamellon/oe-mod-chart-summary',
            'type' => 'openemr-module'
        ]));
        $this->writeFile($this->moduleRoot . '/interface/globals.php');
        $this->writeFile($this->moduleRoot . '/globals.php');

        // Act
        $moduleRoot = EntryPointRoots::findModuleRoot($start);
        $openEmrRoot = EntryPointRoots::findOpenEmrRoot($this->moduleRoot);

        // Assert
        $this->assertSame($this->moduleRoot, $moduleRoot);
        $this->assertSame($this->openEmrRoot, $openEmrRoot);
    }

    public function testRejectsWrongModuleIdentityDespiteOtherMarkers(): void
    {
        // Arrange
        $start = $this->moduleRoot . '/public/deeper';
        $this->writeFile($start . '/composer.json', '{"name":"other/module","type":"openemr-module"}');
        $this->writeFile($start . '/moduleConfig.php');
        $this->writeFile($start . '/public/index.php');
        $this->writeFile($start . '/vendor/autoload.php');

        // Act
        $moduleRoot = EntryPointRoots::findModuleRoot($start);

        // Assert
        $this->assertSame($this->moduleRoot, $moduleRoot);
    }

    public function testMissingModuleAutoloaderDoesNotSelectAnUnrelatedOne(): void
    {
        // Arrange
        unlink($this->moduleRoot . '/vendor/autoload.php');
        $start = $this->moduleRoot . '/public/deeper';
        $this->writeFile($start . '/vendor/autoload.php');

        // Act
        $moduleRoot = EntryPointRoots::findModuleRoot($start);

        // Assert
        $this->assertSame($this->moduleRoot, $moduleRoot);
        $this->assertFileDoesNotExist($this->moduleRoot . '/vendor/autoload.php');
    }

    public function testMissingModuleRootFailsAtFilesystemRoot(): void
    {
        // Arrange
        $root = $this->filesystemRoot();

        // Assert
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Cannot discover module root');

        // Act
        EntryPointRoots::findModuleRoot($root);
    }

    public function testMissingOpenEmrRootFailsAtFilesystemRoot(): void
    {
        // Arrange
        $root = $this->filesystemRoot();

        // Assert
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Cannot discover OpenEMR root');

        // Act
        EntryPointRoots::findOpenEmrRoot($root);
    }

    public function testNonexistentStartingDirectoryFailsExplicitly(): void
    {
        // Arrange

        // Assert
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('starting directory does not exist');

        // Act
        EntryPointRoots::findModuleRoot($this->fixture . '/missing');
    }

    private function writeFile(string $path, string $contents = ''): void
    {
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $contents);
    }

    private function filesystemRoot(): string
    {
        $directory = $this->fixture;
        while (dirname($directory) !== $directory) {
            $directory = dirname($directory);
        }
        return $directory;
    }
}
