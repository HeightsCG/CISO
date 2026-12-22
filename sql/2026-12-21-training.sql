-- Training section. Additive only: new training_* tables and one new built-in role.
-- Undo: DROP the training_* tables and DELETE FROM user_roles WHERE id = 4 AND role_name = 'Learner'.

INSERT INTO user_roles (id, role_name, created_by, updated_by, date_created, date_updated, deleted)
SELECT 4, 'Learner', 1, 1, NOW(), NOW(), 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM user_roles WHERE id = 4 OR role_name = 'Learner');

CREATE TABLE IF NOT EXISTS training_program_types (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  type_name varchar(120) NOT NULL,
  type_description varchar(500) NOT NULL DEFAULT '',
  sort_order int NOT NULL DEFAULT 0,
  created_by bigint unsigned NOT NULL DEFAULT 0,
  updated_by bigint unsigned NOT NULL DEFAULT 0,
  date_created datetime NOT NULL,
  date_updated datetime NOT NULL,
  deleted tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_tpt_company (company_id, deleted)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_settings (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  setting_scope enum('Firm','Template','Program','Client') NOT NULL,
  scope_id bigint unsigned NOT NULL DEFAULT 0,
  setting_key varchar(64) NOT NULL,
  setting_value mediumtext NOT NULL,
  updated_by bigint unsigned NOT NULL DEFAULT 0,
  date_updated datetime NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ts_scope_key (company_id, setting_scope, scope_id, setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_modules (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  module_key varchar(80) NOT NULL,
  program_type_id bigint unsigned NOT NULL DEFAULT 0,
  title varchar(150) NOT NULL,
  module_role enum('monthly','onboarding','assessment','track') NOT NULL DEFAULT 'monthly',
  module_level enum('Foundational','Intermediate','Advanced') NOT NULL DEFAULT 'Foundational',
  topics text NOT NULL,
  standards text NOT NULL,
  summary varchar(1000) NOT NULL DEFAULT '',
  module_status enum('Draft','Published','Archived') NOT NULL DEFAULT 'Draft',
  review_status enum('Needs Review','Reviewed') NOT NULL DEFAULT 'Needs Review',
  draft_content longtext NOT NULL,
  draft_version_number int unsigned NOT NULL DEFAULT 1,
  published_version_id bigint unsigned DEFAULT NULL,
  client_program_id bigint unsigned DEFAULT NULL,
  copied_from_module_id bigint unsigned DEFAULT NULL,
  created_by bigint unsigned NOT NULL DEFAULT 0,
  updated_by bigint unsigned NOT NULL DEFAULT 0,
  date_created datetime NOT NULL,
  date_updated datetime NOT NULL,
  deleted tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tm_key (company_id, module_key),
  KEY idx_tm_company (company_id, deleted, module_status),
  KEY idx_tm_custom (client_program_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_module_versions (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  module_id bigint unsigned NOT NULL,
  version_number int unsigned NOT NULL,
  title varchar(150) NOT NULL,
  content longtext NOT NULL,
  content_hash char(64) NOT NULL,
  change_note varchar(500) NOT NULL DEFAULT '',
  published_by bigint unsigned NOT NULL DEFAULT 0,
  date_published datetime NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tmv_number (module_id, version_number),
  KEY idx_tmv_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_programs (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  client_id bigint unsigned NOT NULL DEFAULT 0,
  program_kind enum('Program','Template') NOT NULL DEFAULT 'Program',
  template_key varchar(80) DEFAULT NULL,
  title varchar(200) NOT NULL,
  program_type_id bigint unsigned NOT NULL DEFAULT 0,
  start_date date DEFAULT NULL,
  length_months int unsigned NOT NULL DEFAULT 12,
  program_status enum('Draft','Scheduled','Active','Paused','Completed','Archived') NOT NULL DEFAULT 'Draft',
  onboarding_enabled tinyint(1) NOT NULL DEFAULT 1,
  source_program_id bigint unsigned DEFAULT NULL,
  previous_program_id bigint unsigned DEFAULT NULL,
  renewal_state enum('None','Prepared','Waiting','Launched','Not Needed') NOT NULL DEFAULT 'None',
  renewal_note varchar(1000) NOT NULL DEFAULT '',
  launched_at datetime DEFAULT NULL,
  launched_by bigint unsigned DEFAULT NULL,
  created_by bigint unsigned NOT NULL DEFAULT 0,
  updated_by bigint unsigned NOT NULL DEFAULT 0,
  date_created datetime NOT NULL,
  date_updated datetime NOT NULL,
  deleted tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tp_template_key (company_id, template_key),
  KEY idx_tp_company (company_id, client_id, deleted),
  KEY idx_tp_status (program_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_tracks (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  program_id bigint unsigned NOT NULL,
  track_name varchar(120) NOT NULL,
  match_departments varchar(1000) NOT NULL DEFAULT '',
  match_job_titles varchar(1000) NOT NULL DEFAULT '',
  date_created datetime NOT NULL,
  deleted tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_tt_program (program_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_program_slots (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  program_id bigint unsigned NOT NULL,
  month_number int unsigned NOT NULL,
  slot_order int unsigned NOT NULL DEFAULT 0,
  slot_kind enum('Module','Assessment','Certificate') NOT NULL DEFAULT 'Module',
  module_id bigint unsigned DEFAULT NULL,
  track_id bigint unsigned DEFAULT NULL,
  is_required tinyint(1) NOT NULL DEFAULT 1,
  slot_title varchar(200) NOT NULL DEFAULT '',
  date_created datetime NOT NULL,
  date_updated datetime NOT NULL,
  deleted tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_tps_program (program_id, deleted, month_number, slot_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_learners (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  client_id bigint unsigned NOT NULL DEFAULT 0,
  user_id bigint unsigned DEFAULT NULL,
  first_name varchar(120) NOT NULL,
  last_name varchar(120) NOT NULL,
  email varchar(255) NOT NULL,
  department varchar(200) NOT NULL DEFAULT '',
  job_title varchar(200) NOT NULL DEFAULT '',
  manager_learner_id bigint unsigned DEFAULT NULL,
  is_manager tinyint(1) NOT NULL DEFAULT 0,
  learner_source enum('Manual','CSV','Microsoft','Google') NOT NULL DEFAULT 'Manual',
  directory_connection_id bigint unsigned DEFAULT NULL,
  directory_id varchar(255) DEFAULT NULL,
  learner_status enum('Active','Paused','Removed') NOT NULL DEFAULT 'Active',
  removed_at datetime DEFAULT NULL,
  removed_reason varchar(500) NOT NULL DEFAULT '',
  created_by bigint unsigned NOT NULL DEFAULT 0,
  updated_by bigint unsigned NOT NULL DEFAULT 0,
  date_created datetime NOT NULL,
  date_updated datetime NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tl_email (company_id, client_id, email),
  UNIQUE KEY uq_tl_directory (company_id, client_id, directory_id),
  KEY idx_tl_user (user_id),
  KEY idx_tl_status (company_id, client_id, learner_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_enrollments (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  client_id bigint unsigned NOT NULL DEFAULT 0,
  program_id bigint unsigned NOT NULL,
  learner_id bigint unsigned NOT NULL,
  track_id bigint unsigned DEFAULT NULL,
  cycle_number int unsigned NOT NULL DEFAULT 1,
  enrolled_on date NOT NULL,
  onboarding_assigned_at datetime DEFAULT NULL,
  next_month_number int unsigned NOT NULL DEFAULT 1,
  last_assigned_calendar_month char(7) DEFAULT NULL,
  enrollment_status enum('Active','Paused','Removed','Completed') NOT NULL DEFAULT 'Active',
  completed_at datetime DEFAULT NULL,
  end_action_taken varchar(40) NOT NULL DEFAULT '',
  date_created datetime NOT NULL,
  date_updated datetime NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_te_cycle (program_id, learner_id, cycle_number),
  KEY idx_te_learner (learner_id),
  KEY idx_te_company (company_id, client_id, enrollment_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_assignments (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  client_id bigint unsigned NOT NULL DEFAULT 0,
  program_id bigint unsigned NOT NULL,
  enrollment_id bigint unsigned NOT NULL,
  learner_id bigint unsigned NOT NULL,
  slot_id bigint unsigned DEFAULT NULL,
  module_id bigint unsigned DEFAULT NULL,
  module_version_id bigint unsigned DEFAULT NULL,
  assignment_kind enum('Onboarding','Module','Assessment','Certificate') NOT NULL DEFAULT 'Module',
  cycle_number int unsigned NOT NULL DEFAULT 1,
  month_number int unsigned NOT NULL DEFAULT 0,
  calendar_month char(7) NOT NULL,
  assigned_at datetime NOT NULL,
  due_at datetime NOT NULL,
  assignment_status enum('Assigned','In Progress','Completed','Cancelled') NOT NULL DEFAULT 'Assigned',
  started_at datetime DEFAULT NULL,
  completed_at datetime DEFAULT NULL,
  best_score decimal(5,2) DEFAULT NULL,
  date_updated datetime NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ta_slot (enrollment_id, slot_id, assignment_kind),
  KEY idx_ta_learner (learner_id, assignment_status),
  KEY idx_ta_company (company_id, client_id, program_id),
  KEY idx_ta_month (calendar_month)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_progress (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  assignment_id bigint unsigned NOT NULL,
  learner_id bigint unsigned NOT NULL,
  item_index int unsigned NOT NULL,
  item_state varchar(20) NOT NULL DEFAULT 'Viewed',
  state_data mediumtext NOT NULL,
  date_updated datetime NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tpr_item (assignment_id, item_index)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_completions (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  client_id bigint unsigned NOT NULL DEFAULT 0,
  assignment_id bigint unsigned NOT NULL,
  learner_id bigint unsigned NOT NULL,
  module_version_id bigint unsigned DEFAULT NULL,
  entry_type enum('Completion','Correction') NOT NULL DEFAULT 'Completion',
  completion_result enum('Completed','Voided','Reinstated') NOT NULL DEFAULT 'Completed',
  score decimal(5,2) DEFAULT NULL,
  corrects_id bigint unsigned DEFAULT NULL,
  reason varchar(1000) NOT NULL DEFAULT '',
  created_by bigint unsigned NOT NULL DEFAULT 0,
  date_created datetime NOT NULL,
  PRIMARY KEY (id),
  KEY idx_tc_assignment (assignment_id),
  KEY idx_tc_learner (learner_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_exercise_results (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  assignment_id bigint unsigned NOT NULL,
  learner_id bigint unsigned NOT NULL,
  module_version_id bigint unsigned DEFAULT NULL,
  item_index int unsigned NOT NULL,
  exercise_type varchar(30) NOT NULL,
  response mediumtext NOT NULL,
  file_key varchar(500) NOT NULL DEFAULT '',
  file_name varchar(255) NOT NULL DEFAULT '',
  outcome varchar(30) NOT NULL DEFAULT 'Submitted',
  entry_type enum('Result','Correction') NOT NULL DEFAULT 'Result',
  corrects_id bigint unsigned DEFAULT NULL,
  reason varchar(1000) NOT NULL DEFAULT '',
  created_by bigint unsigned NOT NULL DEFAULT 0,
  date_created datetime NOT NULL,
  PRIMARY KEY (id),
  KEY idx_ter_assignment (assignment_id, item_index),
  KEY idx_ter_learner (learner_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_quiz_attempts (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  assignment_id bigint unsigned NOT NULL,
  learner_id bigint unsigned NOT NULL,
  module_version_id bigint unsigned DEFAULT NULL,
  item_index int unsigned NOT NULL,
  attempt_number int unsigned NOT NULL,
  question_order text NOT NULL,
  answers mediumtext NOT NULL,
  correct_count int unsigned NOT NULL DEFAULT 0,
  question_count int unsigned NOT NULL DEFAULT 0,
  score decimal(5,2) NOT NULL DEFAULT 0,
  passing_score decimal(5,2) NOT NULL DEFAULT 0,
  passed tinyint(1) NOT NULL DEFAULT 0,
  entry_type enum('Attempt','Correction') NOT NULL DEFAULT 'Attempt',
  corrects_id bigint unsigned DEFAULT NULL,
  reason varchar(1000) NOT NULL DEFAULT '',
  created_by bigint unsigned NOT NULL DEFAULT 0,
  date_created datetime NOT NULL,
  PRIMARY KEY (id),
  KEY idx_tqa_assignment (assignment_id, item_index),
  KEY idx_tqa_learner (learner_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_signoffs (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  assignment_id bigint unsigned NOT NULL,
  learner_id bigint unsigned NOT NULL,
  module_version_id bigint unsigned DEFAULT NULL,
  item_index int unsigned NOT NULL,
  policy_text text NOT NULL,
  signed_name varchar(250) NOT NULL DEFAULT '',
  ip_address varchar(64) NOT NULL DEFAULT '',
  entry_type enum('Signoff','Correction') NOT NULL DEFAULT 'Signoff',
  corrects_id bigint unsigned DEFAULT NULL,
  reason varchar(1000) NOT NULL DEFAULT '',
  created_by bigint unsigned NOT NULL DEFAULT 0,
  date_created datetime NOT NULL,
  PRIMARY KEY (id),
  KEY idx_tso_assignment (assignment_id, item_index),
  KEY idx_tso_learner (learner_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_certificates (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  client_id bigint unsigned NOT NULL DEFAULT 0,
  program_id bigint unsigned NOT NULL,
  enrollment_id bigint unsigned NOT NULL,
  learner_id bigint unsigned NOT NULL,
  assignment_id bigint unsigned DEFAULT NULL,
  certificate_number varchar(40) NOT NULL,
  certificate_title varchar(250) NOT NULL,
  period_label varchar(120) NOT NULL DEFAULT '',
  issued_at datetime NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tcert_number (certificate_number),
  KEY idx_tcert_learner (learner_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_email_log (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  client_id bigint unsigned NOT NULL DEFAULT 0,
  learner_id bigint unsigned NOT NULL,
  calendar_month char(7) NOT NULL,
  to_email varchar(255) NOT NULL,
  subject varchar(300) NOT NULL,
  body mediumtext NOT NULL,
  assignment_ids text NOT NULL,
  delivery_status enum('Logged','Sent','Failed') NOT NULL DEFAULT 'Logged',
  delivery_note varchar(500) NOT NULL DEFAULT '',
  date_created datetime NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tel_learner_month (learner_id, calendar_month)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_directory_connections (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  client_id bigint unsigned NOT NULL DEFAULT 0,
  provider enum('Microsoft','Google') NOT NULL,
  tenant_ref varchar(255) NOT NULL DEFAULT '',
  connection_status enum('Pending Approval','Connected','Error','Disconnected') NOT NULL DEFAULT 'Pending Approval',
  state_token char(64) DEFAULT NULL,
  access_token_enc text,
  refresh_token_enc text,
  token_expires_at datetime DEFAULT NULL,
  include_mode enum('Everyone','Groups') NOT NULL DEFAULT 'Everyone',
  include_groups text NOT NULL,
  excluded_ids text NOT NULL,
  exclude_service_accounts tinyint(1) NOT NULL DEFAULT 1,
  program_id bigint unsigned DEFAULT NULL,
  last_sync_at datetime DEFAULT NULL,
  last_sync_status varchar(40) NOT NULL DEFAULT '',
  last_error varchar(1000) NOT NULL DEFAULT '',
  created_by bigint unsigned NOT NULL DEFAULT 0,
  updated_by bigint unsigned NOT NULL DEFAULT 0,
  date_created datetime NOT NULL,
  date_updated datetime NOT NULL,
  deleted tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tdc_state (state_token),
  KEY idx_tdc_company (company_id, client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_directory_changes (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  client_id bigint unsigned NOT NULL DEFAULT 0,
  connection_id bigint unsigned NOT NULL,
  sync_run varchar(40) NOT NULL,
  learner_id bigint unsigned DEFAULT NULL,
  directory_id varchar(255) NOT NULL,
  change_type enum('Add','Update','Remove','Return') NOT NULL,
  change_status enum('Applied','Held','Approved','Rejected','Failed') NOT NULL DEFAULT 'Applied',
  details text NOT NULL,
  decided_by bigint unsigned DEFAULT NULL,
  decided_at datetime DEFAULT NULL,
  date_created datetime NOT NULL,
  PRIMARY KEY (id),
  KEY idx_tdch_connection (connection_id, change_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_job_runs (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  job_name varchar(60) NOT NULL,
  run_key varchar(120) NOT NULL,
  run_status enum('Running','Finished','Failed') NOT NULL DEFAULT 'Running',
  summary text NOT NULL,
  started_at datetime NOT NULL,
  finished_at datetime DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_tjr_job (job_name, run_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_history (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  client_id bigint unsigned NOT NULL DEFAULT 0,
  entity_type varchar(40) NOT NULL,
  entity_id bigint unsigned NOT NULL,
  history_action varchar(60) NOT NULL,
  details mediumtext NOT NULL,
  changed_by bigint unsigned NOT NULL DEFAULT 0,
  date_created datetime NOT NULL,
  PRIMARY KEY (id),
  KEY idx_th_entity (company_id, entity_type, entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
