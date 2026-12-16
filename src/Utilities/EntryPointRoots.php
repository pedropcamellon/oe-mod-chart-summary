<?php

/**
 * @license GPL-3.0-only
 */

namespace OpenEMR\Modules\ChartSummary\Utilities;

use RuntimeException;

class EntryPointRoots
{
    public static function findModuleRoot(string $start): string
    {
        return self::findRoot($start, static function (string $directory): bool {
            $manifest = $directory . '/composer.json';
            if (!is_file($manifest) || !is_file($directory . '/moduleConfig.php') ||
                !is_file($directory . '/public/index.php')) {
                return false;
            }

            $data = json_decode((string) file_get_contents($manifest), true);
            return is_array($data) &&
                ($data['name'] ?? null) === 'pedropcamellon/oe-mod-chart-summary' &&
                ($data['type'] ?? null) === 'openemr-module';
        }, 'module');
    }

    public static function findOpenEmrRoot(string $start): string
    {
        return self::findRoot($start, static function (string $directory): bool {
            return is_file($directory . '/interface/globals.php') &&
                is_file($directory . '/src/Common/Logging/SystemLogger.php') &&
                is_file($directory . '/library/sql.inc.php');
        }, 'OpenEMR');
    }

    private static function findRoot(string $start, callable $matches, string $name): string
    {
        $directory = realpath($start);
        if ($directory === false || !is_dir($directory)) {
            throw new RuntimeException("Cannot discover {$name} root: starting directory does not exist: {$start}");
        }

        do {
            if ($matches($directory)) {
                return $directory;
            }
            $parent = dirname($directory);
            if ($parent === $directory) {
                break;
            }
            $directory = $parent;
        } while (true);

        throw new RuntimeException("Cannot discover {$name} root from {$start}");
    }
}
