
#IfNotTable module_chart_summary_summaries
CREATE TABLE IF NOT EXISTS `module_chart_summary_summaries` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) NOT NULL,
  `pid` bigint(20) NOT NULL,
  `patient_uuid` varchar(255) DEFAULT NULL,
  `summary_text` text,
  `generated_date` datetime NOT NULL,
  `expires_date` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uuid` (`uuid`),
  KEY `pid` (`pid`),
  KEY `patient_uuid` (`patient_uuid`)
);
#EndIf

#IfNotTable module_chart_summary_form_config
CREATE TABLE IF NOT EXISTS `module_chart_summary_form_config` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `form_name` varchar(255) NOT NULL COMMENT 'Internal form identifier',
  `form_title` varchar(255) NOT NULL COMMENT 'Human-readable form name',
  `table_name` varchar(255) NOT NULL COMMENT 'Database table where form data is stored',
  `is_active` tinyint(1) DEFAULT 1 COMMENT 'Whether this form is active for summarization',
  `config_json` longtext COMMENT 'JSON configuration for field mappings and business rules',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `form_name` (`form_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
#EndIf

#IfNotTable module_chart_summary_form_fields
CREATE TABLE IF NOT EXISTS `module_chart_summary_form_fields` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `form_id` int(11) NOT NULL COMMENT 'Reference to module_chart_summary_form_config.id',
  `field_id` varchar(255) NOT NULL COMMENT 'Field identifier from the form',
  `field_name` varchar(255) NOT NULL COMMENT 'Human-readable field name',
  `field_type` varchar(50) NOT NULL COMMENT 'Data type (text, number, date, etc.)',
  `is_required` tinyint(1) DEFAULT 0 COMMENT 'Whether this field is required',
  `include_in_summary` tinyint(1) DEFAULT 1 COMMENT 'Whether to include this field in summaries',
  `business_rule` text DEFAULT NULL COMMENT 'Business rule/description for AI context',
  `clinical_significance` enum('high','medium','low') DEFAULT 'medium' COMMENT 'Clinical importance level',
  `data_category` varchar(100) DEFAULT NULL COMMENT 'Category of clinical data',
  `summary_priority` int(3) DEFAULT 50 COMMENT 'Priority for summary inclusion (1-100)',
  `created_at` timestamp DEFAULT current_timestamp(),
  `updated_at` timestamp DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `form_field` (`form_id`, `field_id`),
  CONSTRAINT `fk_form_config` FOREIGN KEY (`form_id`)
    REFERENCES `module_chart_summary_form_config` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
#EndIf

#IfNotTable module_chart_summary_selected_forms
CREATE TABLE IF NOT EXISTS `module_chart_summary_selected_forms` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `form_type` VARCHAR(50) NOT NULL COMMENT 'Type of form: lbf or registered',
  `form_identifier` VARCHAR(255) NOT NULL COMMENT 'form_id for LBF or directory for registered forms',
  `form_name` VARCHAR(255) DEFAULT NULL COMMENT 'Display name of the form',
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `date_modified` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_form` (`form_type`, `form_identifier`)
) ENGINE=InnoDB COMMENT='Stores selected forms for Patient Chart Summary patient data collection';
#EndIf

#IfNotTable module_chart_summary_forms_config
CREATE TABLE IF NOT EXISTS `module_chart_summary_forms_config` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `option_name` VARCHAR(100) NOT NULL,
  `option_value` TEXT NOT NULL,
  `date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `date_modified` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `option_name` (`option_name`)
) ENGINE=InnoDB COMMENT='Stores form-specific configuration options for Patient Chart Summary';
#EndIf

#IfNotTable module_chart_summary_provider_settings
CREATE TABLE IF NOT EXISTS `module_chart_summary_provider_settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `provider` varchar(64) NOT NULL,
  `setting_key` varchar(64) NOT NULL,
  `setting_value` text NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `provider_setting` (`provider`, `setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
#EndIf

#IfNotTable module_chart_summary_config
CREATE TABLE IF NOT EXISTS `module_chart_summary_config` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `provider` varchar(64) NOT NULL DEFAULT 'local' COMMENT 'Selected summary provider',
  `openai_api_key` text DEFAULT NULL COMMENT 'OpenAI API key',
  `openai_model` varchar(64) NOT NULL DEFAULT '' COMMENT 'OpenAI model to use',
  `local_base_url` varchar(512) NOT NULL DEFAULT 'http://localhost:11434/v1' COMMENT 'OpenAI-compatible local API base URL',
  `local_model` varchar(255) NOT NULL DEFAULT '' COMMENT 'Model name served locally',
  `local_api_key` text DEFAULT NULL COMMENT 'Optional local provider API key',
  `cache_ttl` int(9) DEFAULT 3600 COMMENT 'Cache time-to-live in seconds',
  `verify_ssl` tinyint(1) DEFAULT 1 COMMENT 'Verify SSL certificates',
  `last_updated` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Stores AI provider configuration for Patient Chart Summary';
#EndIf

#IfMissingColumn module_chart_summary_config provider
ALTER TABLE `module_chart_summary_config`
  ADD COLUMN `provider` varchar(64) NOT NULL DEFAULT 'openai' COMMENT 'Selected summary provider';
ALTER TABLE `module_chart_summary_config`
  ALTER COLUMN `provider` SET DEFAULT 'local';
#EndIf

#IfMissingColumn module_chart_summary_config local_base_url
ALTER TABLE `module_chart_summary_config`
  ADD COLUMN `local_base_url` varchar(512) NOT NULL DEFAULT 'http://localhost:11434/v1' COMMENT 'OpenAI-compatible local API base URL';
#EndIf

#IfMissingColumn module_chart_summary_config local_model
ALTER TABLE `module_chart_summary_config`
  ADD COLUMN `local_model` varchar(255) NOT NULL DEFAULT '' COMMENT 'Model name served locally';
#EndIf

#IfMissingColumn module_chart_summary_config local_api_key
ALTER TABLE `module_chart_summary_config`
  ADD COLUMN `local_api_key` text DEFAULT NULL COMMENT 'Optional local provider API key';
#EndIf

-- Add version tracking
INSERT INTO `module_configuration`
    (`module_id`, `field_name`, `field_value`)
VALUES
    ('chart_summary', 'form_config_version', '1.0.0')
ON DUPLICATE KEY UPDATE `field_value` = '1.0.0';
