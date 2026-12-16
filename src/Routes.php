<?php

/**
 * OpenEMR Patient Chart Summary dashboard
 *
 * @package   OpenEMR
 * @link      http://www.open-emr.org
 * @author    Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary;

/**
 * Routes class for the Patient Chart Summary module
 *
 * This class handles route generation following OpenEMR's routing conventions:
 * 1. Using full path including webroot
 * 2. Handling subdirectory installations
 * 3. Maintaining consistency with OpenEMR's globals.php
 * 4. Using MODULE_NAME constant for path construction
 */
class Routes
{
    // Module name constant
    public const MODULE_NAME = 'oe-module-chart-summary';

    /**
     * Get the base URL for the module
     *
     * @return string The base URL for the module
     */
    public static function getBaseUrl(): string
    {
        // Use $GLOBALS['webroot'] to handle subdirectory installations
        $webroot = $GLOBALS['webroot'] ?? '';

        return $webroot . '/interface/modules/custom_modules/' . self::MODULE_NAME;
    }

    /**
     * Get the URL for the module's public directory
     *
     * @return string The URL for the module's public directory
     */
    public static function getPublicUrl(): string
    {
        return self::getBaseUrl() . '/public';
    }

    /**
     * Get the URL for a specific action
     *
     * @param array<string, string|int> $params Additional query parameters
     * @return string The URL for the specified action
     */
    public static function getActionUrl(string $action, array $params = []): string
    {
        $url = self::getPublicUrl() . '/index.php?action=' . urlencode($action);

        // Add additional parameters
        foreach ($params as $key => $value) {
            $url .= '&' . urlencode($key) . '=' . urlencode($value);
        }

        return $url;
    }

    /**
     * Get the URL for the module's assets directory
     *
     * @param string $assetPath Optional path to a specific asset
     * @return string The URL for the module's assets directory or specific asset
     */
    public static function getAssetUrl(string $assetPath = ''): string
    {
        $url = self::getPublicUrl() . '/assets';

        if (!empty($assetPath)) {
            $url .= '/' . ltrim($assetPath, '/');
        }

        return $url;
    }

    /**
     * Get the URL for the module's API endpoints
     *
     * @param array<string, string|int> $params Additional query parameters
     * @return string The URL for the specified API endpoint
     */
    public static function getApiUrl(string $endpoint, array $params = []): string
    {
        return self::getActionUrl('api', array_merge(['endpoint' => $endpoint], $params));
    }

    /**
     * Get the URL for the module's configuration page
     *
     * @return string The URL for the module's configuration page
     */
    public static function getConfigUrl(): string
    {
        return self::getActionUrl('config');
    }

    /**
     * Get the URL for the module's summary page
     *
     * @param int $pid The patient ID
     * @return string The URL for the module's summary page
     */
    public static function getSummaryUrl(int $pid): string
    {
        return self::getActionUrl('summary', ['pid' => $pid]);
    }

    /**
     * Get the URL for the module's widget template
     *
     * @param int $pid The patient ID
     * @return string The URL for the module's widget template
     */
    public static function getWidgetUrl(int $pid): string
    {
        return self::getActionUrl('widget', ['pid' => $pid]);
    }

    /**
     * Get the URL for testing the OpenAI API connection
     *
     * @return string The URL for testing the OpenAI API connection
     */
    public static function getTestConnectionUrl(): string
    {
        return self::getActionUrl('test-connection');
    }

    /**
     * Get the URL for generating a patient summary
     *
     * @param int $pid The patient ID
     * @return string The URL for generating a patient summary
     */
    public static function getGenerateSummaryUrl(int $pid): string
    {
        return self::getActionUrl('generate-summary', ['pid' => $pid]);
    }

    /**
     * Get the URL for the forms configuration page
     * Returns relative path for use in OpenEMR menus
     * @return string The URL for the forms configuration page
     */
    public static function getFormsConfigUrl(): string
    {
        // Return relative path without webroot for menu items
        // OpenEMR menu system adds the webroot automatically
        return '/interface/modules/custom_modules/' . self::MODULE_NAME . '/public/index.php?action=forms-config';
    }

}
