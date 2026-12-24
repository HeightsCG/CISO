-- Run after a backup. Safe to run again: anything already in place is skipped.
-- Adds the phishing tables and the recorded score of each finished training.

SET @step = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'training_sends' AND column_name = 'correct_count') = 0,
  "ALTER TABLE training_sends ADD COLUMN correct_count int unsigned DEFAULT NULL AFTER finished_at",
  'DO 0');
PREPARE step FROM @step;
EXECUTE step;
DEALLOCATE PREPARE step;

SET @step = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'training_sends' AND column_name = 'question_count') = 0,
  "ALTER TABLE training_sends ADD COLUMN question_count int unsigned DEFAULT NULL AFTER correct_count",
  'DO 0');
PREPARE step FROM @step;
EXECUTE step;
DEALLOCATE PREPARE step;

SET @step = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'training_sends' AND column_name = 'pass_score') = 0,
  "ALTER TABLE training_sends ADD COLUMN pass_score tinyint unsigned DEFAULT NULL AFTER question_count",
  'DO 0');
PREPARE step FROM @step;
EXECUTE step;
DEALLOCATE PREPARE step;

SET @step = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'training_sends' AND column_name = 'assessment_result') = 0,
  "ALTER TABLE training_sends ADD COLUMN assessment_result enum('Passed','Failed') COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER pass_score",
  'DO 0');
PREPARE step FROM @step;
EXECUTE step;
DEALLOCATE PREPARE step;

-- Scores finished trainings that have no recorded result yet, from their saved answers.
UPDATE training_sends s
  JOIN (SELECT send_id, company_id, SUM(is_correct = 1) AS correct, COUNT(*) AS total
        FROM training_answers GROUP BY send_id, company_id) a ON a.send_id = s.id AND a.company_id = s.company_id
  LEFT JOIN training_settings c ON c.company_id = s.company_id AND c.client_id = s.client_id AND c.setting_key = 'pass_score'
  LEFT JOIN training_settings f ON f.company_id = s.company_id AND f.client_id = 0 AND f.setting_key = 'pass_score'
SET s.correct_count = a.correct,
    s.question_count = a.total,
    s.pass_score = CAST(COALESCE(c.setting_value, f.setting_value, '80') AS UNSIGNED),
    s.assessment_result = CASE WHEN ROUND(a.correct / a.total * 100) >= CAST(COALESCE(c.setting_value, f.setting_value, '80') AS UNSIGNED) THEN 'Passed' ELSE 'Failed' END
WHERE s.finished_at IS NOT NULL AND s.assessment_result IS NULL;

CREATE TABLE IF NOT EXISTS `training_phish_templates` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `company_id` bigint unsigned NOT NULL,
  `template_name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `template_description` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `sender_name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `sender_email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `email_subject` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `email_body` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `lure_kind` enum('Link Click','Credential Capture') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Link Click',
  `teachable_html` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `remediation_module_id` bigint unsigned DEFAULT NULL,
  `template_status` enum('Draft','Published') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Draft',
  `created_by` bigint unsigned NOT NULL DEFAULT '0',
  `date_created` datetime NOT NULL,
  `date_updated` datetime NOT NULL,
  `deleted` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `idx_tpt_company` (`company_id`,`deleted`,`template_status`),
  KEY `idx_tpt_module` (`remediation_module_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `training_phish_campaigns` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `company_id` bigint unsigned NOT NULL,
  `campaign_name` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `campaign_description` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `created_by` bigint unsigned NOT NULL DEFAULT '0',
  `updated_by` bigint unsigned NOT NULL DEFAULT '0',
  `date_created` datetime NOT NULL,
  `date_updated` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_tpca_company` (`company_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `training_phish_campaign_months` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `company_id` bigint unsigned NOT NULL,
  `campaign_id` bigint unsigned NOT NULL,
  `month_number` int unsigned NOT NULL,
  `template_id` bigint unsigned DEFAULT NULL,
  `date_created` datetime NOT NULL,
  `date_updated` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_tpcm_campaign` (`campaign_id`,`month_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `training_phish_assignments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `company_id` bigint unsigned NOT NULL,
  `client_id` bigint unsigned NOT NULL,
  `campaign_id` bigint unsigned NOT NULL,
  `start_month` char(7) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `send_day` tinyint unsigned NOT NULL DEFAULT '15',
  `assignment_status` enum('Active','Paused','Completed') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Active',
  `paused_month` char(7) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `paused_months` int unsigned NOT NULL DEFAULT '0',
  `completed_at` datetime DEFAULT NULL,
  `created_by` bigint unsigned NOT NULL DEFAULT '0',
  `date_created` datetime NOT NULL,
  `date_updated` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_tpa_client` (`company_id`,`client_id`),
  KEY `idx_tpa_campaign` (`campaign_id`,`assignment_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `training_phish_tests` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `company_id` bigint unsigned NOT NULL,
  `client_id` bigint unsigned NOT NULL,
  `phish_assignment_id` bigint unsigned DEFAULT NULL,
  `month_number` int unsigned NOT NULL DEFAULT '0',
  `calendar_month` char(7) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `template_id` bigint unsigned NOT NULL,
  `test_name` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `sender_name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `sender_email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `email_subject` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `email_body` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `lure_kind` enum('Link Click','Credential Capture') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Link Click',
  `teachable_html` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `remediation_module_id` bigint unsigned DEFAULT NULL,
  `delivery_provider` enum('Microsoft','Google') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `test_status` enum('Sending','Done') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Sending',
  `started_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `created_by` bigint unsigned NOT NULL DEFAULT '0',
  `date_created` datetime NOT NULL,
  `date_updated` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tpt_month` (`phish_assignment_id`,`month_number`),
  KEY `idx_tpc_company` (`company_id`,`client_id`),
  KEY `idx_tpc_status` (`test_status`,`started_at`),
  KEY `idx_tpc_template` (`template_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `training_phish_targets` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `company_id` bigint unsigned NOT NULL,
  `test_id` bigint unsigned NOT NULL,
  `client_id` bigint unsigned NOT NULL,
  `person_id` bigint unsigned NOT NULL,
  `person_name` varchar(250) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `phish_token` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `delivered_at` datetime DEFAULT NULL,
  `deliver_error` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `opened_at` datetime DEFAULT NULL,
  `clicked_at` datetime DEFAULT NULL,
  `credential_at` datetime DEFAULT NULL,
  `teachable_at` datetime DEFAULT NULL,
  `remediation_send_id` bigint unsigned DEFAULT NULL,
  `date_created` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tpg_token` (`phish_token`),
  UNIQUE KEY `uq_tpg_person` (`test_id`,`person_id`),
  KEY `idx_tpg_company` (`company_id`,`test_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
