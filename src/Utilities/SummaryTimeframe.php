<?php

/**
 * OpenEMR Patient Chart Summary - Summary timeframe validation
 *
 * @package   OpenEMR
 * @link      http://www.open-emr.org
 * @author    Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Utilities;

use InvalidArgumentException;

class SummaryTimeframe
{
    public const ALL = 'all';

    private const SQL_INTERVALS = [
        '3 months' => '3 MONTH',
        '6 months' => '6 MONTH',
        '1 year' => '1 YEAR',
        '2 years' => '2 YEAR',
        '5 years' => '5 YEAR',
        self::ALL => null,
    ];

    /**
     * Return the supported timeframe or fail when it is missing or unsupported.
     *
     * @param mixed $timeframe Requested timeframe
     * @throws InvalidArgumentException When the timeframe is absent or not supported
     */
    public static function requireSupported($timeframe): string
    {
        if ($timeframe === null || !is_string($timeframe) || trim($timeframe) === '') {
            throw new InvalidArgumentException(
                'A timeframe is required. Select a timeframe (' . implode(', ', array_keys(self::SQL_INTERVALS)) . ') and try again.'
            );
        }

        $normalizedTimeframe = strtolower(trim($timeframe));
        if (!array_key_exists($normalizedTimeframe, self::SQL_INTERVALS)) {
            throw new InvalidArgumentException(
                'The timeframe is not supported. Select one of: ' . implode(', ', array_keys(self::SQL_INTERVALS)) . '.'
            );
        }

        return $normalizedTimeframe;
    }

    /**
     * @return string SQL date expression, or an empty string when all data is requested
     */
    public static function toSqlStartDate(string $timeframe): string
    {
        $sqlInterval = self::SQL_INTERVALS[self::requireSupported($timeframe)];

        return $sqlInterval === null ? '' : 'DATE_SUB(CURDATE(), INTERVAL ' . $sqlInterval . ')';
    }
}
