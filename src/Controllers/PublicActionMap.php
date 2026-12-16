<?php

/**
 * Action-to-handler map for the public module entry point.
 *
 * @license GPL-3.0-only
 */

namespace OpenEMR\Modules\ChartSummary\Controllers;

class PublicActionMap
{
    /**
     * @return array<string, array{
     *     0: PublicPageActionController|ConfigurationActionController|SummaryActionController|FormsActionController,
     *     1: string
     * }>
     */
    public static function create(
        PublicPageActionController $pages,
        ConfigurationActionController $configuration,
        SummaryActionController $summaries,
        FormsActionController $forms
    ): array {
        return [
            'home' => [$pages, 'home'],
            'config' => [$pages, 'config'],
            'save-config' => [$configuration, 'saveConfig'],
            'test-connection' => [$configuration, 'testConnection'],
            'get-summary' => [$summaries, 'getSummary'],
            'generate-summary' => [$summaries, 'generateSummary'],
            'summary' => [$pages, 'summary'],
            'widget' => [$pages, 'widget'],
            'forms-config' => [$forms, 'showConfig'],
            'get-lbf-forms' => [$forms, 'getLbfForms'],
            'get-registered-forms' => [$forms, 'getRegisteredForms'],
            'save-forms-config' => [$forms, 'saveConfig']
        ];
    }
}
