<?php

/**
 * Class to be called from Laminas Module Manager for reporting management actions.
 * Example is if the module is enabled, disabled or unregistered etc.
 *
 * The class is in the Laminas "Installer\Controller" namespace.
 * Currently, register isn't supported of which support should be a part of install.
 * If an error needs to be reported to user, return description of error.
 * However, whatever action trapped here has already occurred in Manager.
 * Catch any exceptions because chances are they will be overlooked in Laminas module.
 * Report them in the return value.
 *
 * @package   OpenEMR Modules
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

/*
 * Do not declare a namespace
 * If you want Laminas manager to set namespace set it in getModuleNamespace
 * otherwise uncomment below and set path.
 *
 * */

/*
    $classLoader = new \OpenEMR\Core\ModulesClassLoader($GLOBALS['fileroot']);
    $classLoader->registerNamespaceIfNotExists("OpenEMR\\Modules\\ChartSummary\\", __DIR__ . DIRECTORY_SEPARATOR . 'src');
*/

use OpenEMR\Core\AbstractModuleActionListener;
use OpenEMR\Modules\ChartSummary\Services\ModuleService;

/* Allows maintenance of background tasks depending on Module Manager action. */

class ModuleManagerListener extends AbstractModuleActionListener
{
    private const MODULE_NAMESPACE = 'OpenEMR\\Modules\\ChartSummary\\';
    private const MODULE_CONFIGURATION_ID = 'chart_summary';
    private const MODULE_TABLES = [
        'module_chart_summary_config',
        'module_chart_summary_summaries',
        'module_chart_summary_selected_forms',
        'module_chart_summary_forms_config',
        'module_chart_summary_form_config',
        'module_chart_summary_form_fields'
    ];
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * @param        $methodName
     * @param        $modId
     * @param string $currentActionStatus
     * @return string On method success a $currentAction status should be returned or error string.
     */
    public function moduleManagerAction($methodName, $modId, string $currentActionStatus = 'Success'): string
    {
        if (method_exists(self::class, $methodName)) {
            return $this->$methodName($modId, $currentActionStatus);
        } else {
            // no reason to report action method is missing.
            return $currentActionStatus;
        }
    }

    /**
     * Required method to return namespace
     * If namespace isn't provided return empty string
     * and register namespace at top of this script..
     *
     * @return string
     */
    public static function getModuleNamespace(): string
    {
        // Module Manager will register this namespace.
        return self::MODULE_NAMESPACE;
    }

    /**
     * Required method to return this class object
     * so it will be instantiated in Laminas Manager.
     *
     * @return ModuleManagerListener
     */
    public static function initListenerSelf(): ModuleManagerListener
    {
        return new self();
    }

    /**
     * @param $modId
     * @param $currentActionStatus
     * @return mixed
     */
    private function install($modId, $currentActionStatus): mixed
    {
        // Run ACL setup to register permissions
        $outputBufferLevel = ob_get_level();
        ob_start();
        try {
            require_once(__DIR__ . '/acl/acl_setup.php');
            ob_end_clean();
            error_log("Patient Chart Summary: ACL permissions installed successfully");
        } catch (\Throwable $e) {
            while (ob_get_level() > $outputBufferLevel) {
                ob_end_clean();
            }
            error_log("Patient Chart Summary: Error setting up ACL: " . $e->getMessage());
            return "Install failed while setting up ACL permissions: " . $e->getMessage();
        }

        $modService = new ModuleService();
        /* setting the active ui flag here will allow the config button to show
         * before enable. This is a good thing because it allows the user to
         * configure the module before enabling it. However, if the module is disabled
         * this flag is reset by MM.
        */
        $modService::setModuleState($modId, '0', '1');
        return $currentActionStatus;
    }

    /**
     * @param $modId
     * @param $currentActionStatus
     * @return mixed
     */
    private function help_requested($modId, $currentActionStatus): mixed
    {
        // must call a script that implements a dialog to show help.
        if (file_exists(__DIR__ . '/show_help.php')) {
            include __DIR__ . '/show_help.php';
        }
        return $currentActionStatus;
    }

    /**
     * @param $modId
     * @param $currentActionStatus
     * @return mixed
     */
    private function preenable($modId, $currentActionStatus): mixed
    {
        return $currentActionStatus;
    }

    /**
     * @param $modId
     * @param $currentActionStatus
     * @return mixed
     */
    private function enable($modId, $currentActionStatus): mixed
    {
        $modService = new ModuleService();
        if ($modService->isChartSummaryConfigured()) {
            $modService::setModuleState($modId, '1', '0');
            return $currentActionStatus;
        }
        $modService::setModuleState($modId, '1', '1');
        return xlt("Patient Chart Summary is not configured. Please configure the module in Module Setup.");
    }

    /**
     * @param $modId
     * @param $currentActionStatus
     * @return mixed
     */
    private function disable($modId, $currentActionStatus): mixed
    {
        // allow config button to show before enable.
        ModuleService::setModuleState($modId, '0', '1');
        return $currentActionStatus;
    }

    /**
     * @param $modId
     * @param $currentActionStatus
     * @return mixed
     */
    private function unregister($modId, $currentActionStatus): mixed
    {
        try {
            // Remove ACL permissions first
            require_once(__DIR__ . '/acl/acl_remove.php');
            error_log("Patient Chart Summary: ACL permissions removed successfully");

            // Remove any background services if they exist
            $sql = "DELETE FROM `background_services` WHERE `name` LIKE 'ChartSummary%'";
            \sqlStatementThrowException($sql, []);

            // Drop all module tables on unregister
            foreach (self::MODULE_TABLES as $table) {
                $sql = "DROP TABLE IF EXISTS `" . escape_table_name($table) . "`";
                \sqlStatementThrowException($sql, []);
                error_log("Patient Chart Summary: Dropped table $table on unregister");
            }

            // Remove module configuration entries
            $sql = "DELETE FROM `module_configuration` WHERE `module_id` = ?";
            \sqlStatementThrowException($sql, [self::MODULE_CONFIGURATION_ID]);

            error_log("Patient Chart Summary: Successfully cleaned up all tables, ACL permissions, and configuration on unregister");
        } catch (\Throwable $e) {
            error_log("Patient Chart Summary: Error during unregister cleanup: " . $e->getMessage());
            return "Error during unregister: " . $e->getMessage();
        }

        return $currentActionStatus;
    }

    /**
     * @param $modId
     * @param $currentActionStatus
     * @return mixed
     */
    private function reset_module($modId, $currentActionStatus): mixed
    {
        $modService = new ModuleService();
        $logMessage = ''; // Initialize an empty string to store log messages

        if (!$modService::getModuleState($modId)) {
            // Delete module-specific configuration from the custom config table
            foreach (self::MODULE_TABLES as $table) {
                $sql = "DROP TABLE IF EXISTS `" . escape_table_name($table) . "`";
                \sqlStatementThrowException($sql, []);
                $logMessage .= "DROP TABLE `$table`: Success\n";
            }

            error_log(text($logMessage));
        }

        return $currentActionStatus;
    }
}
