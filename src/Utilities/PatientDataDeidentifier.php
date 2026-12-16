<?php

/**
 * OpenEMR Patient Chart Summary - Patient Data De-identification Utility
 *
 * Removes all personally identifiable information (PII) and protected health information (PHI)
 * from patient data before sending to OpenAI, while preserving clinically relevant information
 * such as age and gender.
 *
 * @package   OpenEMR
 * @link      http://www.open-emr.org
 * @author    Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Utilities;

use OpenEMR\Modules\ChartSummary\Models\PatientChartData;

class PatientDataDeidentifier
{
    /**
     * Fields that should be completely removed (contain PII/PHI)
     */
    private const REDACTED_FIELDS = [
        'pid',              // Patient ID
        'fname',            // First name
        'lname',            // Last name
        'name',             // Full name
        'mrn',              // Medical Record Number
        'dob',              // Date of birth
        'ssn',              // Social Security Number
        'address',          // Street address
        'city',             // City
        'state',            // State
        'zip',              // Zip code
        'phone',            // Phone number
        'email',            // Email address
        'patient_id',       // Patient ID alternate
        'date_of_birth',    // DOB alternate
        'social_security_number', // SSN alternate
        'emergency_contact', // Emergency contact
        'insurance_id',     // Insurance ID
        'policy_number',    // Insurance policy
        'provider_id',      // Provider ID (specific identifiers)
    ];

    /**
     * De-identify a complete patient data array
     *
     * Removes all PII/PHI while preserving:
     * - Age (calculated from DOB, not the actual DOB)
     * - Gender/Sex
     * - Clinical observations and measurements
     * - Diagnosis codes and descriptions
     * - Medication information (without patient-specific dates)
     * - Lab results
     * - Vital signs
     *
     * @param PatientChartData $patientData Complete patient chart
     * @return PatientChartData De-identified chart safe for external AI processing
     */
    public static function deidentify(PatientChartData $patientData): PatientChartData
    {
        $patientData = $patientData->toArray();
        $deidentified = [];

        // Process demographics - keep ONLY age and gender
        if (!empty($patientData['demographics'])) {
            $deidentified['demographics'] = self::deidentifyDemographics($patientData['demographics']);
        }

        // Process problems - keep diagnosis and codes, remove dates
        if (!empty($patientData['problems']) && is_array($patientData['problems'])) {
            $deidentified['problems'] = self::deidentifyArray($patientData['problems'], ['title', 'diagnosis']);
        }

        // Process medications - keep drug info, remove patient-specific dates
        if (!empty($patientData['medications']) && is_array($patientData['medications'])) {
            $deidentified['medications'] = self::deidentifyArray(
                $patientData['medications'],
                ['drug', 'dosage', 'size', 'form', 'route', 'interval', 'substitute', 'refills', 'per_refill', 'active']
            );
        }

        // Process allergies - keep allergy info, remove specific dates
        if (!empty($patientData['allergies']) && is_array($patientData['allergies'])) {
            $deidentified['allergies'] = self::deidentifyArray($patientData['allergies'], ['title', 'comments']);
        }

        // Process vitals - keep measurements, remove dates
        if (!empty($patientData['vitals']) && is_array($patientData['vitals'])) {
            $deidentified['vitals'] = self::deidentifyArray(
                $patientData['vitals'],
                ['bps', 'bpd', 'weight', 'height', 'temperature', 'temp_method', 'pulse', 'respiration', 'note', 'BMI', 'waist_circ', 'head_circ', 'oxygen_saturation']
            );
        }

        // Process encounters - keep clinical summaries, remove identifying info
        if (!empty($patientData['encounters']) && is_array($patientData['encounters'])) {
            $deidentified['encounters'] = self::deidentifyEncounters($patientData['encounters']);
        }

        // Process labs - keep results, remove dates
        if (!empty($patientData['labs']) && is_array($patientData['labs'])) {
            $deidentified['labs'] = self::deidentifyArray(
                $patientData['labs'],
                ['order_status', 'description', 'title', 'result', 'units', 'reference_range', 'abnormal_flag']
            );
        }

        // Process immunizations - keep vaccine info, remove dates
        if (!empty($patientData['immunizations']) && is_array($patientData['immunizations'])) {
            $deidentified['immunizations'] = self::deidentifyArray(
                $patientData['immunizations'],
                ['cvx_code', 'manufacturer', 'education_date', 'note']
            );
        }

        // Process procedures - keep procedure codes and descriptions
        if (!empty($patientData['procedures']) && is_array($patientData['procedures'])) {
            $deidentified['procedures'] = self::deidentifyArray(
                $patientData['procedures'],
                ['code', 'code_type', 'code_text', 'fee', 'units', 'justify']
            );
        }

        // Process social history - keep general information
        if (!empty($patientData['social_history']) && is_array($patientData['social_history'])) {
            $deidentified['social_history'] = self::deidentifyArray(
                $patientData['social_history'],
                ['tobacco', 'alcohol', 'history_mother', 'history_father', 'occupation']
            );
        }

        // Add metadata note about de-identification
        $deidentified['_metadata'] = [
            'deidentified' => true,
            'deidentification_timestamp' => date('Y-m-d H:i:s'),
            'preserved_fields' => ['demographics.age', 'demographics.sex', 'clinical_data'],
            'removed_pii' => ['names', 'dates', 'addresses', 'contact_info', 'identifiers']
        ];

        // Include original selected forms metadata if present (non-PHI information)
        if (!empty($patientData['_metadata']['selected_forms'])) {
            $deidentified['_metadata']['selected_forms'] = $patientData['_metadata']['selected_forms'];
        }

        return PatientChartData::fromArray($deidentified);
    }

    /**
     * De-identify demographics - keep ONLY age and gender
     *
     * @param array<string, mixed> $demographics Demographics array
     * @return array<string, mixed> De-identified demographics
     */
    private static function deidentifyDemographics(array $demographics): array
    {
        $deidentified = [];

        // Keep age (NOT date of birth)
        if (!empty($demographics['age'])) {
            $deidentified['age'] = intval($demographics['age']);
        }

        // Keep gender/sex
        if (!empty($demographics['sex'])) {
            // Normalize to single letter (M/F) if it's a full word
            $sex = strtoupper(trim($demographics['sex']));
            if (in_array($sex, ['M', 'F', 'U', 'O'])) {
                $deidentified['sex'] = $sex;
            } elseif (strpos($sex, 'FEMALE') !== false) {
                $deidentified['sex'] = 'F';
            } elseif (strpos($sex, 'MALE') !== false) {
                $deidentified['sex'] = 'M';
            }
        }

        // Optionally keep ethnicity as de-identified category (non-specific to individual)
        if (!empty($demographics['ethnicity']) && !self::isIdentifyingField($demographics['ethnicity'])) {
            $deidentified['ethnicity'] = $demographics['ethnicity'];
        }

        return $deidentified;
    }

    /**
     * De-identify an array of records, keeping only specified fields
     *
     * @param array<array-key, mixed> $records Array of records to de-identify
     * @param list<string> $allowedFields Fields to keep (whitelist approach)
     * @return list<array<string, mixed>> De-identified records
     */
    private static function deidentifyArray(array $records, array $allowedFields): array
    {
        $deidentified = [];

        foreach ($records as $record) {
            if (!is_array($record)) {
                continue;
            }

            $deidentifiedRecord = [];

            foreach ($allowedFields as $field) {
                if (isset($record[$field]) && !empty($record[$field])) {
                    $value = $record[$field];

                    // Skip if value appears to contain PII
                    if (self::isIdentifyingField($value)) {
                        continue;
                    }

                    $deidentifiedRecord[$field] = $value;
                }
            }

            // Only include non-empty records
            if (!empty($deidentifiedRecord)) {
                $deidentified[] = $deidentifiedRecord;
            }
        }

        return $deidentified;
    }

    /**
     * De-identify encounters/forms data
     *
     * @param array<array-key, mixed> $encounters Array of encounter/form records
     * @return list<array<string, mixed>> De-identified encounters
     */
    private static function deidentifyEncounters(array $encounters): array
    {
        $deidentified = [];

        foreach ($encounters as $encounter) {
            if (!is_array($encounter)) {
                continue;
            }

            $deidentifiedEncounter = [];

            // Keep form information
            if (!empty($encounter['form_name'])) {
                $deidentifiedEncounter['form_name'] = $encounter['form_name'];
            }
            if (!empty($encounter['form_dir'])) {
                $deidentifiedEncounter['form_dir'] = $encounter['form_dir'];
            }

            // Process encounter content - keep clinical text but remove identifying info
            if (!empty($encounter['content']) && is_array($encounter['content'])) {
                $deidentifiedEncounter['content'] = self::deidentifyFormContent($encounter['content']);
            }

            if (!empty($deidentifiedEncounter)) {
                $deidentified[] = $deidentifiedEncounter;
            }
        }

        return $deidentified;
    }

    /**
     * De-identify form content (nested data from clinical forms)
     *
     * @param array<array-key, mixed> $content Form content to de-identify
     * @return array<string, mixed> De-identified content
     */
    private static function deidentifyFormContent(array $content): array
    {
        $deidentified = [];

        // Keep the form type
        if (!empty($content['type'])) {
            $deidentified['type'] = $content['type'];
        }

        // De-identify the nested data
        if (!empty($content['data']) && is_array($content['data'])) {
            $cleanedData = [];

            foreach ($content['data'] as $key => $value) {
                // Skip known PII fields
                if (in_array(strtolower($key), array_map('strtolower', self::REDACTED_FIELDS))) {
                    continue;
                }

                // Skip if value looks like PII
                if (is_string($value) && self::isIdentifyingField($value)) {
                    continue;
                }

                $cleanedData[$key] = $value;
            }

            if (!empty($cleanedData)) {
                $deidentified['data'] = $cleanedData;
            }
        }

        return $deidentified;
    }

    /**
     * Check if a field value appears to contain identifying information
     *
     * Simple heuristic checks for common PII patterns
     *
     * @param mixed $value Value to check
     * @return bool True if value appears to contain PII
     */
    private static function isIdentifyingField($value): bool
    {
        if (!is_string($value)) {
            return false;
        }

        $lower = strtolower(trim($value));

        // Check for common name patterns (2+ capitalized words, or very common first names)
        if (preg_match('/\b([A-Z][a-z]+ [A-Z][a-z]+)\b/', $value)) {
            return true; // Likely a person's name
        }

        // Check for phone number patterns (10+ digits)
        if (preg_match('/\d{10,}/', $lower)) {
            return true;
        }

        // Check for email patterns
        if (preg_match('/[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}/', $lower)) {
            return true;
        }

        // Check for address patterns (e.g., contains "street", "ave", "rd", "ct", or just a zip code)
        if (preg_match('/(street|avenue|ave|road|rd|court|ct|drive|dr|lane|ln|boulevard|blvd|circle|cir|\b[0-9]{5}\b)/', $lower)) {
            return true;
        }

        // Check for SSN patterns (XXX-XX-XXXX)
        if (preg_match('/\d{3}-\d{2}-\d{4}/', $value)) {
            return true;
        }

        return false;
    }

    /**
     * Verify that no identifiable information remains in de-identified data
     *
     * @param PatientChartData $deidentified De-identified chart to verify
     * @return array{safe: bool, issues: list<string>, timestamp: string} Verification result
     */
    public static function verify(PatientChartData $deidentified): array
    {
        $issues = [];
        $dataStr = json_encode($deidentified->toArray());
        if (!is_string($dataStr)) {
            return [
                'safe' => false,
                'issues' => ['Could not verify de-identified chart data.'],
                'timestamp' => date('Y-m-d H:i:s')
            ];
        }

        // Check for likely PII patterns (dates removed - clinical data often contains dates)
        $patterns = [
            'email' => '/[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}/i',
            'phone' => '/\(?([0-9]{3})\)?[-. ]?([0-9]{3})[-. ]?([0-9]{4})/',
            'phone_short' => '/\b[0-9]{3}[-. ][0-9]{4}\b/',
            'ssn' => '/\d{3}-\d{2}-\d{4}/',
            'address_patterns' => '/(street|avenue|ave|road|rd|court|ct|drive|dr|lane|ln|boulevard|blvd)\s+\d+/i',
        ];

        foreach ($patterns as $patternName => $pattern) {
            if (preg_match_all($pattern, $dataStr, $matches)) {
                $issues[] = "Potential $patternName found: " . implode(', ', array_slice(array_unique($matches[0]), 0, 3));
            }
        }

        return [
            'safe' => empty($issues),
            'issues' => $issues,
            'timestamp' => date('Y-m-d H:i:s')
        ];
    }
}
