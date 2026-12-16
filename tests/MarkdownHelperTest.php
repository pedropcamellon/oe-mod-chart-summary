<?php

/**
 * @author Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Tests;

use OpenEMR\Modules\ChartSummary\Helpers\MarkdownHelper;
use PHPUnit\Framework\TestCase;

class MarkdownHelperTest extends TestCase
{
    public function testRendersMarkdownFormatting(): void
    {
        $html = MarkdownHelper::toHtml("# Summary\n\n- **Problem:** Stable");

        $this->assertStringContainsString('<h1>Summary</h1>', $html);
        $this->assertStringContainsString('<li><strong>Problem:</strong> Stable</li>', $html);
    }

    public function testStripsRawHtmlAndScriptElements(): void
    {
        $html = MarkdownHelper::toHtml('<script>alert(1)</script><img src=x onerror=alert(1)> **Safe**');

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('onerror', $html);
        $this->assertStringContainsString('<strong>Safe</strong>', $html);
    }

    public function testDisablesJavascriptLinks(): void
    {
        $html = MarkdownHelper::toHtml('[click](javascript:alert%281%29)');

        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('href=', $html);
        $this->assertStringContainsString('click', $html);
    }

    public function testStripsLegacyRawHtmlWhileKeepingItsText(): void
    {
        $html = MarkdownHelper::toHtml('<h3>Older summary</h3><script>alert(1)</script>');

        $this->assertStringNotContainsString('<h3>', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringContainsString('Older summary', $html);
    }
}
