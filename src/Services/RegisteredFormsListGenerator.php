<?php

/*
 * package   OpenEMR
 * link      http://www.open-emr.org
 * author    Pedro P. Camellon <pedropcamellon@gmail.com>
 * All rights reserved
 * Copyright (c) 2026 Pedro P. Camellon.
 */

namespace OpenEMR\Modules\ChartSummary\Services;

use OpenEMR\Modules\ChartSummary\Utilities\SqlHelper;

class RegisteredFormsListGenerator
{
    /**
     * @return list<array{name: string, directory: string}>
     */
    public static function generateRegisteredFormsList(): array
    {
        $registeredFormsList = [];
        $sql = "SELECT name, directory
                FROM `registry`
                WHERE name
                          NOT IN (
                                  'New Encounter Form',
                                  'New Group Encounter Form',
                                  'Misc Billing Options HCFA',
                                  'Fee Sheet',
                                  'Lab Requisition',
                                  'new Questionnaire',
                                  'Procedure Order'
                                 ) AND state = 1";

        $rows = SqlHelper::fetchRecords($sql);

        foreach ($rows as $row) {
            $registeredFormsList[] = [
                'name' => $row['name'],
                'directory' => $row['directory']
            ];
        }

        return $registeredFormsList;
    }
}
