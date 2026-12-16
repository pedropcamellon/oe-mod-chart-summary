<?php

/**
 * @author Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Tests;

use PHPUnit\Framework\TestCase;

class HomePageTemplateTest extends TestCase
{
    public function testHomeTemplateExtendsBaseAndLinksToAvailableSettingsPages(): void
    {
        $templatePath = dirname(__DIR__) . '/templates/home.html.twig';
        $templateContents = file_get_contents($templatePath);

        $this->assertIsString($templateContents);
        $this->assertStringContainsString('{% extends "base.html.twig" %}', $templateContents);
        $this->assertStringContainsString('{{ configUrl|e(\'html_attr\') }}', $templateContents);
        $this->assertStringContainsString('{{ formsConfigUrl|e(\'html_attr\') }}', $templateContents);
        $this->assertStringContainsString('{{ module_version|e }}', $templateContents);
    }
}
