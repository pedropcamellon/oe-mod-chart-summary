<?php

/**
 * Config Module for Patient Chart Summary.
 * Called by Module Manager when clicking the gear icon.
 *
 * @package   OpenEMR
 * @link      http://www.open-emr.org
 * @author    Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

require_once dirname(__FILE__, 4) . '/globals.php';
require_once dirname(__FILE__) . '/vendor/autoload.php';

use OpenEMR\Core\ModulesClassLoader;

// Register the module namespace
$classLoader = new ModulesClassLoader($GLOBALS['fileroot']);
$classLoader->registerNamespaceIfNotExists("OpenEMR\\Modules\\ChartSummary\\", __DIR__ . DIRECTORY_SEPARATOR . 'src');

// Indicate this is the module configuration
$module_config = 1;

// Render the setup page
require_once dirname(__FILE__) . '/setup.php';
exit;
