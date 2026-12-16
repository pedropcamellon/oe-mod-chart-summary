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

use OpenEMR\Gacl\GaclApi;

$aclApi = new GaclApi();
$sectionId = $aclApi->get_object_section_section_id('Patient Chart Summary', 'chart_summary', 'ACO');

if ($sectionId !== false && !$aclApi->del_object_section($sectionId, 'ACO', true)) {
    throw new RuntimeException('Unable to remove the Patient Chart Summary ACL section.');
}
