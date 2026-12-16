<?php

/**
 * @author Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Tests;

use OpenEMR\Modules\ChartSummary\Models\ModuleSchema;
use OpenEMR\Modules\ChartSummary\Setup;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

class SetupTest extends TestCase
{
    /**
     * @dataProvider setupOperations
     */
    public function testInstallAndUpgradeUseSchemaInitialization(string $operation, bool $result): void
    {
        $schema = $this->createMock(ModuleSchema::class);
        $schema->expects($this->once())->method('initializeTables')->willReturn($result);

        $setup = new Setup();
        $schemaProperty = new ReflectionProperty(Setup::class, 'moduleSchema');
        $schemaProperty->setAccessible(true);
        $schemaProperty->setValue($setup, $schema);

        $actual = $operation === 'install' ? $setup->install() : $setup->upgrade('1.0', '2.0');
        $this->assertSame($result, $actual);
    }

    public function setupOperations(): array
    {
        return [
            ['install', true],
            ['install', false],
            ['upgrade', true],
            ['upgrade', false]
        ];
    }
}
