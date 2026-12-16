<?php

/**
 * OpenEMR Patient Chart Summary SQL helpers.
 *
 * @author Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Utilities;

class SqlHelper
{
    /**
     * @param array<array-key, mixed> $binds
     * @return list<array<string, mixed>>
     */
    public static function fetchRecords(string $sql, array $binds = []): array
    {
        $result = \sqlStatementThrowException($sql, $binds);
        $records = [];

        while ($record = \sqlFetchArray($result)) {
            $records[] = $record;
        }

        return $records;
    }

    /**
     * @param array<array-key, mixed> $binds
     * @return mixed
     */
    public static function fetchSingleValue(string $sql, string $column, array $binds = [])
    {
        $record = \sqlQuery($sql, $binds);
        if (!is_array($record) || empty($record[$column])) {
            return null;
        }

        return $record[$column];
    }
}
