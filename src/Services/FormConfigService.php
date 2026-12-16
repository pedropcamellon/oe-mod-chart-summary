<?php

/*
 * package   OpenEMR
 * link      http://www.open-emr.org
 * author    Pedro P. Camellon <pedropcamellon@gmail.com>
 * All rights reserved
 * Copyright (c) 2026 Pedro P. Camellon.
 */

// src/Service/FormConfigService.php

namespace OpenEMR\Modules\ChartSummary\Service;

class FormConfigService
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = $GLOBALS['pdo'];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getActiveForms(): array
    {
        $sql = "SELECT * FROM module_chart_summary_form_config WHERE is_active = 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * @param array{form_title: string, table_name: string, fields?: array<int|string, mixed>, is_active: bool|int} $config
     */
    public function saveFormConfig(string $formName, array $config): bool
    {
        $sql = "INSERT INTO module_chart_summary_form_config
                (form_name, form_title, table_name, config_json, is_active)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                form_title = VALUES(form_title),
                table_name = VALUES(table_name),
                config_json = VALUES(config_json),
                is_active = VALUES(is_active)";

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            $formName,
            $config['form_title'],
            $config['table_name'],
            json_encode($config['fields'] ?? []),
            $config['is_active'] ? 1 : 0
        ]);
    }
}
