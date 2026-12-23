-- Training rebuild: one module = a title, one video and one or two multiple choice
-- questions. Programs are a numbered list of months, each pointing at a module. A client
-- is assigned programs with a start month. People belong to a client and get one email
-- a month with a link to that month's training (training_sends), and their answers are
-- kept in training_answers.
--
-- Converts existing content first, then drops everything the rebuild no longer reads:
--   modules       keep the title and the best two questions of the current draft
--                 (Knowledge Check questions only, never the Final Assessment or the Year
--                 in Review lesson; questions without {{TAGS}} first, then scenario
--                 questions, then the longer prompt). Everything else in a module goes.
--                 Every module is Draft until a video is uploaded. The month 12 module is
--                 renamed "Insider Risk and Office Security". Onboarding, assessment and
--                 track modules, deleted modules and per-program copies are removed (a
--                 program month that used a copy now uses the library module it came from).
--   programs      templates (12 and 36 months) and client programs become plain programs.
--                 Month 0 (onboarding), Assessment and Certificate slots are removed, and
--                 each month keeps its first module. A launched client program also becomes
--                 a client assignment with the same id and the same start month.
--   people        training_learners becomes training_people (one Name field). Learner
--                 sign-in accounts (role Learner) and the Learner role are deleted.
--   answers       every completed monthly module becomes a training_sends row, and its
--                 last quiz attempt becomes training_answers rows (question and chosen
--                 answer copied as text). Final Assessment answers are not kept.
--   emails        training_email_log is kept as the email history.
--   settings      firm settings only: Send Day, Send Time, Due Window, Email Subject and
--                 Email Message. Merge fields are renamed to the new list.
--
-- Destructive. Undo: restore the backup taken before this ran
-- (ciso-dev-backup-before-fix-training-20261221.sql.gz, outside the repo), for example
-- the training_* tables, user_accounts rows with role_id 4 and user_roles row 4. There is
-- no statement-level undo for the dropped tables and columns:
--   dropped tables   training_assignments, training_certificates, training_completions,
--                    training_directory_changes, training_enrollments,
--                    training_exercise_results, training_history, training_job_runs,
--                    training_module_versions, training_program_slots,
--                    training_program_types, training_progress, training_quiz_attempts,
--                    training_signoffs, training_tracks
--   training_modules         module_key, program_type_id, module_role, module_level, topics,
--                            standards, summary, review_status, draft_content,
--                            draft_version_number, published_version_id,
--                            client_program_id, copied_from_module_id, deleted
--   training_programs        client_id, program_kind, template_key, program_type_id,
--                            start_date, length_months, program_status,
--                            onboarding_enabled, source_program_id, previous_program_id,
--                            renewal_state, renewal_note, launched_at, launched_by, deleted
--                            (title renamed program_name)
--   training_learners        renamed training_people; user_id, first_name, last_name,
--                            department, job_title, manager_learner_id, is_manager,
--                            learner_status, removed_reason, updated_by
--                            (learner_source renamed person_source)
--   training_email_log       assignment_ids (learner_id renamed person_id)
--   training_settings        setting_scope, scope_id
--   training_directory_connections  refresh_token_enc, include_mode, include_groups,
--                            excluded_ids, exclude_service_accounts, program_id,
--                            last_sync_status, deleted (access_token_enc renamed
--                            access_token, admin_subject_enc renamed admin_email)

CREATE TABLE IF NOT EXISTS training_questions (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  module_id bigint unsigned NOT NULL,
  question_number tinyint unsigned NOT NULL,
  question_text varchar(1000) COLLATE utf8mb4_unicode_ci NOT NULL,
  choices text COLLATE utf8mb4_unicode_ci NOT NULL,
  correct_choice tinyint unsigned NOT NULL DEFAULT '0',
  explanation varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  date_created datetime NOT NULL,
  date_updated datetime NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tq_number (module_id, question_number),
  KEY idx_tq_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_program_months (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  program_id bigint unsigned NOT NULL,
  month_number int unsigned NOT NULL,
  module_id bigint unsigned DEFAULT NULL,
  date_created datetime NOT NULL,
  date_updated datetime NOT NULL,
  PRIMARY KEY (id),
  KEY idx_tpm_program (program_id, month_number),
  KEY idx_tpm_module (module_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_client_programs (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  client_id bigint unsigned NOT NULL,
  program_id bigint unsigned NOT NULL,
  start_month char(7) COLLATE utf8mb4_unicode_ci NOT NULL,
  assignment_status enum('Active','Paused','Completed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Active',
  paused_month char(7) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  paused_months int unsigned NOT NULL DEFAULT '0',
  completed_at datetime DEFAULT NULL,
  created_by bigint unsigned NOT NULL DEFAULT '0',
  date_created datetime NOT NULL,
  date_updated datetime NOT NULL,
  PRIMARY KEY (id),
  KEY idx_tcp_client (company_id, client_id),
  KEY idx_tcp_program (program_id),
  KEY idx_tcp_status (assignment_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_sends (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  client_id bigint unsigned NOT NULL,
  person_id bigint unsigned NOT NULL,
  client_program_id bigint unsigned NOT NULL,
  month_number int unsigned NOT NULL,
  module_id bigint unsigned DEFAULT NULL,
  module_title varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  calendar_month char(7) COLLATE utf8mb4_unicode_ci NOT NULL,
  send_token char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  due_at datetime NOT NULL,
  emailed_at datetime DEFAULT NULL,
  video_done_at datetime DEFAULT NULL,
  finished_at datetime DEFAULT NULL,
  date_created datetime NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tsend_token (send_token),
  UNIQUE KEY uq_tsend_month (client_program_id, person_id, month_number),
  KEY idx_tsend_person (person_id),
  KEY idx_tsend_company (company_id, client_id, calendar_month)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_answers (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  company_id bigint unsigned NOT NULL,
  send_id bigint unsigned NOT NULL,
  question_id bigint unsigned DEFAULT NULL,
  question_number tinyint unsigned NOT NULL,
  question_text varchar(1000) COLLATE utf8mb4_unicode_ci NOT NULL,
  chosen_text varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  is_correct tinyint(1) NOT NULL DEFAULT '0',
  date_created datetime NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tans_number (send_id, question_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

UPDATE training_program_slots s
  JOIN training_modules c ON c.id = s.module_id
  JOIN training_modules src ON src.id = c.copied_from_module_id AND src.company_id = c.company_id AND src.deleted = 0 AND src.client_program_id IS NULL
SET s.module_id = src.id
WHERE c.client_program_id IS NOT NULL;

UPDATE training_assignments a
  JOIN training_modules c ON c.id = a.module_id
  JOIN training_modules src ON src.id = c.copied_from_module_id AND src.company_id = c.company_id AND src.deleted = 0 AND src.client_program_id IS NULL
SET a.module_id = src.id
WHERE c.client_program_id IS NOT NULL;

DELETE c FROM training_modules c
  JOIN training_modules src ON src.id = c.copied_from_module_id AND src.company_id = c.company_id AND src.deleted = 0 AND src.client_program_id IS NULL
WHERE c.client_program_id IS NOT NULL;

DELETE FROM training_modules
WHERE deleted = 1
   OR module_role IN ('onboarding', 'assessment', 'track')
   OR title LIKE '%Final Assessment%'
   OR title LIKE '%Year in Review%';

UPDATE training_modules
SET title = 'Insider Risk and Office Security'
WHERE module_key = 'core-m12' OR title = 'Insider Risk, Office Security and Year Review';

INSERT INTO training_questions (company_id, module_id, question_number, question_text, choices, correct_choice, explanation, date_created, date_updated)
SELECT ranked.company_id, ranked.module_id, ranked.rn, ranked.prompt, ranked.choice_texts, ranked.correct_index, ranked.explanation, NOW(), NOW()
FROM (
  SELECT picked.*,
    ROW_NUMBER() OVER (PARTITION BY picked.module_id ORDER BY picked.score DESC, picked.item_no, picked.q_no) AS rn
  FROM (
    SELECT m.id AS module_id,
      m.company_id,
      it.item_no,
      q.q_no,
      TRIM(q.prompt) AS prompt,
      JSON_EXTRACT(q.choices, '$[*].text') AS choice_texts,
      (SELECT MIN(c.n) - 1 FROM JSON_TABLE(q.choices, '$[*]' COLUMNS (n FOR ORDINALITY, ok JSON PATH '$.correct')) c WHERE c.ok = CAST('true' AS JSON)) AS correct_index,
      (SELECT COUNT(*) FROM JSON_TABLE(q.choices, '$[*]' COLUMNS (ok JSON PATH '$.correct')) c WHERE c.ok = CAST('true' AS JSON)) AS correct_count,
      TRIM(LEFT(q.explanation, 500)) AS explanation,
      (CASE WHEN CONCAT(q.prompt, q.choices, q.explanation) LIKE '%{{%' THEN 0 ELSE 1000 END)
        + (CASE WHEN q.prompt LIKE '%What do you do%' OR q.prompt LIKE '%What should you do%' THEN 300 ELSE 0 END)
        + LEAST(CHAR_LENGTH(q.prompt), 200) AS score
    FROM training_modules m,
      JSON_TABLE(CASE WHEN JSON_VALID(m.draft_content) THEN m.draft_content ELSE '{}' END, '$.items[*]' COLUMNS (
        item_no FOR ORDINALITY,
        item_type varchar(30) PATH '$.type',
        item_title varchar(250) PATH '$.title',
        questions JSON PATH '$.questions'
      )) it,
      JSON_TABLE(it.questions, '$[*]' COLUMNS (
        q_no FOR ORDINALITY,
        prompt varchar(1000) PATH '$.prompt',
        explanation varchar(1000) PATH '$.explanation',
        lesson int PATH '$.lesson',
        choices JSON PATH '$.choices'
      )) q
    WHERE it.item_type = 'quiz'
      AND IFNULL(it.item_title, '') NOT LIKE '%Final Assessment%'
      AND (q.lesson IS NULL OR q.lesson < 1 OR IFNULL(JSON_UNQUOTE(JSON_EXTRACT(m.draft_content, CONCAT('$.items[', q.lesson - 1, '].title'))), '') NOT LIKE '%Year in Review%')
      AND TRIM(IFNULL(q.prompt, '')) <> ''
      AND TRIM(IFNULL(q.explanation, '')) <> ''
      AND JSON_LENGTH(q.choices) BETWEEN 2 AND 6
  ) picked
  WHERE picked.correct_count = 1
) ranked
WHERE ranked.rn <= 2;

UPDATE training_questions
SET question_text = REPLACE(REPLACE(REPLACE(question_text, '{{REPORTING_CONTACT}}', 'your security contact'), '{{EMERGENCY_CONTACT}}', 'your emergency contact'), '{{COMPANY_NAME}}', 'your company'),
    choices = REPLACE(REPLACE(REPLACE(choices, '{{REPORTING_CONTACT}}', 'your security contact'), '{{EMERGENCY_CONTACT}}', 'your emergency contact'), '{{COMPANY_NAME}}', 'your company'),
    explanation = REPLACE(REPLACE(REPLACE(explanation, '{{REPORTING_CONTACT}}', 'your security contact'), '{{EMERGENCY_CONTACT}}', 'your emergency contact'), '{{COMPANY_NAME}}', 'your company')
WHERE CONCAT(question_text, choices, explanation) LIKE '%{{%';

UPDATE training_modules SET module_status = 'Draft';

ALTER TABLE training_modules
  DROP INDEX uq_tm_key,
  DROP INDEX idx_tm_custom,
  MODIFY module_status enum('Draft','Published') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Draft',
  ADD COLUMN video_key varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' AFTER module_status,
  ADD COLUMN video_name varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' AFTER video_key,
  ADD COLUMN video_type varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' AFTER video_name,
  ADD COLUMN video_size bigint unsigned NOT NULL DEFAULT '0' AFTER video_type;

DELETE FROM training_programs WHERE deleted = 1;

INSERT INTO training_program_months (company_id, program_id, month_number, module_id, date_created, date_updated)
WITH RECURSIVE month_numbers (n) AS (
  SELECT 1
  UNION ALL
  SELECT n + 1 FROM month_numbers WHERE n < 120
)
SELECT p.company_id, p.id, mn.n,
  (SELECT s.module_id
     FROM training_program_slots s
     JOIN training_modules m ON m.id = s.module_id AND m.company_id = p.company_id
    WHERE s.program_id = p.id AND s.deleted = 0 AND s.slot_kind = 'Module' AND s.month_number = mn.n
    ORDER BY s.slot_order, s.id
    LIMIT 1),
  NOW(), NOW()
FROM training_programs p
JOIN month_numbers mn ON mn.n <= GREATEST(p.length_months, IFNULL((SELECT MAX(s2.month_number) FROM training_program_slots s2 WHERE s2.program_id = p.id AND s2.deleted = 0 AND s2.slot_kind = 'Module'), 0));

INSERT INTO training_client_programs (id, company_id, client_id, program_id, start_month, assignment_status, paused_month, paused_months, completed_at, created_by, date_created, date_updated)
SELECT p.id, p.company_id, p.client_id, p.id, DATE_FORMAT(p.start_date, '%Y-%m'),
  CASE
    WHEN p.client_id = 0 THEN 'Completed'
    WHEN p.program_status = 'Paused' THEN 'Paused'
    WHEN p.program_status IN ('Completed', 'Archived') THEN 'Completed'
    ELSE 'Active'
  END,
  CASE WHEN p.client_id <> 0 AND p.program_status = 'Paused' THEN
    COALESCE(
      (SELECT DATE_FORMAT(COALESCE(CONVERT_TZ(MAX(h.date_created), IFNULL(@training_store_timezone, 'UTC'), COALESCE((SELECT NULLIF(cz.timezone, '') FROM companies cz WHERE cz.id = p.client_id), (SELECT NULLIF(fz.timezone, '') FROM companies fz WHERE fz.id = p.company_id), 'UTC')), MAX(h.date_created)), '%Y-%m')
       FROM training_history h
       WHERE h.company_id = p.company_id
         AND h.entity_type = 'program'
         AND h.entity_id = p.id
         AND h.history_action = 'Paused'),
      DATE_FORMAT(COALESCE(CONVERT_TZ(p.date_updated, IFNULL(@training_store_timezone, 'UTC'), COALESCE((SELECT NULLIF(cz.timezone, '') FROM companies cz WHERE cz.id = p.client_id), (SELECT NULLIF(fz.timezone, '') FROM companies fz WHERE fz.id = p.company_id), 'UTC')), p.date_updated), '%Y-%m')
    )
  ELSE NULL END,
  IFNULL((
    SELECT SUM(GREATEST(0, PERIOD_DIFF(
      DATE_FORMAT(COALESCE(CONVERT_TZ((
        SELECT hr.date_created
        FROM training_history hr
        WHERE hr.company_id = hp.company_id
          AND hr.entity_type = 'program'
          AND hr.entity_id = hp.entity_id
          AND hr.history_action = 'Resumed'
          AND hr.id > hp.id
        ORDER BY hr.id ASC
        LIMIT 1
      ), IFNULL(@training_store_timezone, 'UTC'), COALESCE((SELECT NULLIF(cz.timezone, '') FROM companies cz WHERE cz.id = p.client_id), (SELECT NULLIF(fz.timezone, '') FROM companies fz WHERE fz.id = p.company_id), 'UTC')), (
        SELECT hr.date_created
        FROM training_history hr
        WHERE hr.company_id = hp.company_id
          AND hr.entity_type = 'program'
          AND hr.entity_id = hp.entity_id
          AND hr.history_action = 'Resumed'
          AND hr.id > hp.id
        ORDER BY hr.id ASC
        LIMIT 1
      )), '%Y%m'),
      GREATEST(DATE_FORMAT(COALESCE(CONVERT_TZ(hp.date_created, IFNULL(@training_store_timezone, 'UTC'), COALESCE((SELECT NULLIF(cz.timezone, '') FROM companies cz WHERE cz.id = p.client_id), (SELECT NULLIF(fz.timezone, '') FROM companies fz WHERE fz.id = p.company_id), 'UTC')), hp.date_created), '%Y%m'), DATE_FORMAT(p.start_date, '%Y%m'))
    )))
    FROM training_history hp
    WHERE hp.company_id = p.company_id
      AND hp.entity_type = 'program'
      AND hp.entity_id = p.id
      AND hp.history_action = 'Paused'
  ), 0),
  CASE WHEN p.client_id = 0 OR p.program_status IN ('Completed', 'Archived') THEN p.date_updated ELSE NULL END,
  p.created_by, p.date_created, NOW()
FROM training_programs p
WHERE p.program_kind = 'Program'
  AND p.program_status <> 'Draft'
  AND p.start_date IS NOT NULL
  AND (p.client_id = 0 OR EXISTS (SELECT 1 FROM companies c WHERE c.id = p.client_id AND c.parent_company_id = p.company_id));

ALTER TABLE training_programs
  DROP INDEX uq_tp_template_key,
  DROP INDEX idx_tp_status,
  CHANGE title program_name varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL;

RENAME TABLE training_learners TO training_people;

ALTER TABLE training_people
  ADD COLUMN person_name varchar(250) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' AFTER client_id,
  CHANGE learner_source person_source enum('Manual','CSV','Microsoft','Google') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Manual';

UPDATE training_people
SET person_name = TRIM(CONCAT(first_name, ' ', last_name)),
    removed_at = CASE WHEN learner_status = 'Removed' THEN IFNULL(removed_at, date_updated) ELSE NULL END;

INSERT INTO training_sends (id, company_id, client_id, person_id, client_program_id, month_number, module_id, module_title, calendar_month, send_token, due_at, emailed_at, video_done_at, finished_at, date_created)
SELECT a.id, a.company_id, a.client_id, a.learner_id, a.program_id, a.month_number, m.id,
  LEFT(COALESCE(m.title, v.title, ''), 150),
  a.calendar_month,
  SHA2(CONCAT(a.id, '-', UUID(), '-', RAND()), 256),
  a.due_at,
  (SELECT MIN(e.date_created) FROM training_email_log e WHERE e.learner_id = a.learner_id AND e.calendar_month = a.calendar_month),
  a.completed_at,
  a.completed_at,
  a.assigned_at
FROM training_assignments a
JOIN training_client_programs cp ON cp.id = a.program_id
JOIN training_people pe ON pe.id = a.learner_id
LEFT JOIN training_modules m ON m.id = a.module_id
LEFT JOIN training_module_versions v ON v.id = a.module_version_id
WHERE a.assignment_kind = 'Module'
  AND a.assignment_status = 'Completed'
  AND a.completed_at IS NOT NULL
  AND a.id = (SELECT MIN(a2.id) FROM training_assignments a2 WHERE a2.program_id = a.program_id AND a2.learner_id = a.learner_id AND a2.month_number = a.month_number AND a2.assignment_kind = 'Module' AND a2.assignment_status = 'Completed');

INSERT INTO training_answers (company_id, send_id, question_id, question_number, question_text, chosen_text, is_correct, date_created)
SELECT x.company_id, x.send_id, NULL,
  ROW_NUMBER() OVER (PARTITION BY x.send_id ORDER BY x.item_index, x.k),
  LEFT(x.prompt, 1000),
  LEFT(IFNULL(JSON_UNQUOTE(JSON_EXTRACT(x.choices, CONCAT('$[', x.chosen, '].text'))), ''), 500),
  CASE WHEN JSON_EXTRACT(x.choices, CONCAT('$[', x.chosen, '].correct')) = CAST('true' AS JSON) THEN 1 ELSE 0 END,
  x.date_created
FROM (
  SELECT qa.company_id, s.id AS send_id, qa.item_index, q.k, q.prompt, q.choices,
    JSON_EXTRACT(qa.answers, CONCAT('$[', q.k - 1, ']')) AS chosen,
    qa.date_created
  FROM training_quiz_attempts qa
  JOIN training_sends s ON s.id = qa.assignment_id
  JOIN training_module_versions v ON v.id = qa.module_version_id,
  JSON_TABLE(CASE WHEN JSON_VALID(v.content) THEN JSON_EXTRACT(v.content, CONCAT('$.items[', qa.item_index, '].questions')) ELSE '[]' END, '$[*]' COLUMNS (
    k FOR ORDINALITY,
    prompt varchar(1000) PATH '$.prompt',
    choices JSON PATH '$.choices'
  )) q
  WHERE qa.entry_type = 'Attempt'
    AND JSON_VALID(qa.answers)
    AND IFNULL(JSON_UNQUOTE(JSON_EXTRACT(v.content, CONCAT('$.items[', qa.item_index, '].title'))), '') NOT LIKE '%Final Assessment%'
    AND qa.id = (SELECT MAX(qa2.id) FROM training_quiz_attempts qa2 WHERE qa2.assignment_id = qa.assignment_id AND qa2.item_index = qa.item_index AND qa2.entry_type = 'Attempt')
) x
WHERE x.chosen IS NOT NULL AND JSON_TYPE(x.chosen) = 'INTEGER';

UPDATE training_answers
SET question_text = REPLACE(REPLACE(REPLACE(question_text, '{{REPORTING_CONTACT}}', 'your security contact'), '{{EMERGENCY_CONTACT}}', 'your emergency contact'), '{{COMPANY_NAME}}', 'your company'),
    chosen_text = REPLACE(REPLACE(REPLACE(chosen_text, '{{REPORTING_CONTACT}}', 'your security contact'), '{{EMERGENCY_CONTACT}}', 'your emergency contact'), '{{COMPANY_NAME}}', 'your company')
WHERE CONCAT(question_text, chosen_text) LIKE '%{{%';

ALTER TABLE training_email_log
  DROP INDEX uq_tel_learner_month,
  CHANGE learner_id person_id bigint unsigned NOT NULL,
  DROP COLUMN assignment_ids,
  ADD KEY idx_tel_person (person_id, calendar_month);

DELETE FROM training_settings
WHERE setting_scope <> 'Firm'
   OR setting_key NOT IN ('send_day', 'send_time', 'due_window_days', 'email_subject', 'email_message');

UPDATE training_settings
SET setting_value = REPLACE(REPLACE(REPLACE(REPLACE(setting_value, '{{TRAINING_LIST}}', '{{TRAINING_LINK}}'), '{{COMPANY_NAME}}', '{{CLIENT_NAME}}'), 'Sign in to complete it by', 'Watch the video and answer the questions by'), 'Each link opens after you sign in.', '')
WHERE setting_key IN ('email_subject', 'email_message');

ALTER TABLE training_settings
  DROP INDEX uq_ts_scope_key,
  DROP COLUMN setting_scope,
  DROP COLUMN scope_id,
  ADD UNIQUE KEY uq_ts_key (company_id, setting_key);

DELETE FROM training_directory_connections WHERE deleted = 1 OR connection_status = 'Disconnected';

ALTER TABLE training_directory_connections
  CHANGE access_token_enc access_token text COLLATE utf8mb4_unicode_ci,
  CHANGE admin_subject_enc admin_email varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  MODIFY connection_status enum('Pending Approval','Connected','Error') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pending Approval',
  DROP COLUMN refresh_token_enc,
  DROP COLUMN include_mode,
  DROP COLUMN include_groups,
  DROP COLUMN excluded_ids,
  DROP COLUMN exclude_service_accounts,
  DROP COLUMN program_id,
  DROP COLUMN last_sync_status,
  DROP COLUMN deleted;

UPDATE training_people p
LEFT JOIN training_directory_connections dc ON dc.id = p.directory_connection_id
SET p.directory_connection_id = NULL
WHERE p.directory_connection_id IS NOT NULL AND dc.id IS NULL;

DELETE FROM user_accounts WHERE role_id = 4;

DELETE FROM user_roles WHERE id = 4 AND role_name = 'Learner';

ALTER TABLE training_modules
  DROP COLUMN module_key,
  DROP COLUMN program_type_id,
  DROP COLUMN module_role,
  DROP COLUMN module_level,
  DROP COLUMN topics,
  DROP COLUMN standards,
  DROP COLUMN summary,
  DROP COLUMN review_status,
  DROP COLUMN draft_content,
  DROP COLUMN draft_version_number,
  DROP COLUMN published_version_id,
  DROP COLUMN client_program_id,
  DROP COLUMN copied_from_module_id,
  DROP COLUMN deleted;

ALTER TABLE training_programs
  DROP COLUMN client_id,
  DROP COLUMN program_kind,
  DROP COLUMN template_key,
  DROP COLUMN program_type_id,
  DROP COLUMN start_date,
  DROP COLUMN length_months,
  DROP COLUMN program_status,
  DROP COLUMN onboarding_enabled,
  DROP COLUMN source_program_id,
  DROP COLUMN previous_program_id,
  DROP COLUMN renewal_state,
  DROP COLUMN renewal_note,
  DROP COLUMN launched_at,
  DROP COLUMN launched_by,
  DROP COLUMN deleted;

ALTER TABLE training_people
  DROP INDEX idx_tl_user,
  DROP COLUMN user_id,
  DROP COLUMN first_name,
  DROP COLUMN last_name,
  DROP COLUMN department,
  DROP COLUMN job_title,
  DROP COLUMN manager_learner_id,
  DROP COLUMN is_manager,
  DROP COLUMN learner_status,
  DROP COLUMN removed_reason,
  DROP COLUMN updated_by;

DROP TABLE IF EXISTS training_assignments, training_certificates, training_completions, training_directory_changes, training_enrollments, training_exercise_results, training_history, training_job_runs, training_module_versions, training_program_slots, training_program_types, training_progress, training_quiz_attempts, training_signoffs, training_tracks;

-- Training settings belong to each client, not the whole firm.
ALTER TABLE training_settings
    ADD client_id bigint unsigned NOT NULL DEFAULT 0 AFTER company_id,
    DROP INDEX uq_ts_key,
    ADD UNIQUE KEY uq_ts_key (company_id, client_id, setting_key);
