<?php

/**
 * @author Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Tests;

use OpenEMR\Modules\ChartSummary\Controllers\SummaryActionController;
use OpenEMR\Modules\ChartSummary\Models\SummaryResult;
use OpenEMR\Modules\ChartSummary\Services\SummaryService;
use PHPUnit\Framework\TestCase;

class SummaryActionControllerTest extends TestCase
{
    public function testSummaryResponseKeepsMarkdownAndAddsSafeRenderedHtml(): void
    {
        $summaryMarkdown = "# Summary\n\n<script>alert(1)</script>\n\n[x](javascript:alert%281%29)";
        $summaryService = $this->createMock(SummaryService::class);
        $summaryService->method('getPatientSummary')
            ->with(1)
            ->willReturn(SummaryResult::success($summaryMarkdown));
        $_GET = ['pid' => '1'];

        ob_start();
        (new SummaryActionController($summaryService))->getSummary();
        $response = json_decode((string) ob_get_clean(), true);

        $this->assertSame($summaryMarkdown, $response['summary']);
        $this->assertStringContainsString('<h1>Summary</h1>', $response['summary_html']);
        $this->assertStringNotContainsString('<script', $response['summary_html']);
        $this->assertStringNotContainsString('javascript:', $response['summary_html']);
        $this->assertStringNotContainsString('href=', $response['summary_html']);
    }
}
