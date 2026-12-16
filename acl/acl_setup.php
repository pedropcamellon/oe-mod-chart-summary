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

use OpenEMR\Common\Acl\AclExtended;
use OpenEMR\Gacl\GaclApi;

$sectionName = 'chart_summary';
$sectionTitle = 'Patient Chart Summary';

AclExtended::addObjectSectionAcl($sectionName, $sectionTitle);

AclExtended::addObjectAcl($sectionName, $sectionTitle, 'chart_summary_configure', 'Configure Patient Chart Summary');
AclExtended::addObjectAcl($sectionName, $sectionTitle, 'chart_summary_view', 'View Patient Summaries');
AclExtended::addObjectAcl($sectionName, $sectionTitle, 'chart_summary_generate', 'Generate Patient Summaries');

$administratorsWriteAcl = AclExtended::getAclIdNumber('Administrators', 'write');
$physiciansWriteAcl = AclExtended::getAclIdNumber('Physicians', 'write');
$cliniciansWriteAcl = AclExtended::getAclIdNumber('Clinicians', 'write');

AclExtended::updateAcl(
    $administratorsWriteAcl,
    'Administrators',
    $sectionName,
    $sectionTitle,
    'chart_summary_configure',
    'Configure Patient Chart Summary',
    'write'
);
AclExtended::updateAcl(
    $administratorsWriteAcl,
    'Administrators',
    $sectionName,
    $sectionTitle,
    'chart_summary_view',
    'View Patient Summaries',
    'write'
);
AclExtended::updateAcl(
    $administratorsWriteAcl,
    'Administrators',
    $sectionName,
    $sectionTitle,
    'chart_summary_generate',
    'Generate Patient Summaries',
    'write'
);

AclExtended::updateAcl(
    $physiciansWriteAcl,
    'Physicians',
    $sectionName,
    $sectionTitle,
    'chart_summary_view',
    'View Patient Summaries',
    'write'
);
AclExtended::updateAcl(
    $physiciansWriteAcl,
    'Physicians',
    $sectionName,
    $sectionTitle,
    'chart_summary_generate',
    'Generate Patient Summaries',
    'write'
);

AclExtended::updateAcl(
    $cliniciansWriteAcl,
    'Clinicians',
    $sectionName,
    $sectionTitle,
    'chart_summary_view',
    'View Patient Summaries',
    'write'
);
AclExtended::updateAcl(
    $cliniciansWriteAcl,
    'Clinicians',
    $sectionName,
    $sectionTitle,
    'chart_summary_generate',
    'Generate Patient Summaries',
    'write'
);

$aclApi = new GaclApi();
$sectionId = $aclApi->get_object_section_section_id($sectionTitle, $sectionName, 'ACO');
if (!$sectionId) {
    throw new \RuntimeException('Unable to verify the Patient Chart Summary ACL section.');
}

$permissionAssignments = [
    ['Administrators', 'chart_summary_configure'],
    ['Administrators', 'chart_summary_view'],
    ['Administrators', 'chart_summary_generate'],
    ['Physicians', 'chart_summary_view'],
    ['Physicians', 'chart_summary_generate'],
    ['Clinicians', 'chart_summary_view'],
    ['Clinicians', 'chart_summary_generate'],
];

foreach ($permissionAssignments as [$groupTitle, $objectName]) {
    if (!$aclApi->get_object_id($sectionName, $objectName, 'ACO')) {
        throw new \RuntimeException('Unable to verify a Patient Chart Summary ACL object.');
    }

    $matchingAclIds = $aclApi->search_acl($sectionName, $objectName, false, false, $groupTitle, false, false, false, 'write');
    if (!is_array($matchingAclIds) || count($matchingAclIds) !== 1) {
        throw new \RuntimeException('Unable to verify Patient Chart Summary permissions for ' . $groupTitle . '.');
    }
}
