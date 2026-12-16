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

class LbfListGenerator
{
    /**
     * @return list<array{form_id: string, form_name: string}>
     */
    public static function generateLbfList(): array
    {
        $activeLbfList = [];
        $sql = "SELECT `grp_form_id`, `grp_title` 
                FROM `layout_group_properties` 
                WHERE `grp_form_id` LIKE '%LBF%' AND `grp_group_id` = ''";

        $rows = SqlHelper::fetchRecords($sql);

        foreach ($rows as $row) {
            $activeLbfList[] = [
                'form_id' => $row['grp_form_id'],
                'form_name' => $row['grp_title']
            ];
        }

        return $activeLbfList;
    }
}
