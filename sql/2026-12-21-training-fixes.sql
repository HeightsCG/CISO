-- Training fixes: the tenant a Microsoft admin actually approved (directory connections
-- may only read a directory whose tenant matches it), and one row per quiz attempt
-- number so two submits at once cannot both count. Corrections share the attempt number
-- of the row they correct, so only Attempt rows are made unique (attempt_slot is NULL
-- for Corrections). Set-password links already stored in logged emails and invite
-- history are replaced with a label. Only touches tables this feature added.
-- Undo: ALTER TABLE training_quiz_attempts DROP INDEX uq_tqa_attempt, DROP COLUMN attempt_slot;
-- ALTER TABLE training_directory_connections DROP COLUMN consented_tenant;

ALTER TABLE training_directory_connections ADD COLUMN consented_tenant varchar(255) DEFAULT NULL AFTER tenant_ref;

ALTER TABLE training_quiz_attempts ADD COLUMN attempt_slot int unsigned GENERATED ALWAYS AS (IF(entry_type = 'Attempt', attempt_number, NULL)) STORED AFTER attempt_number;

ALTER TABLE training_quiz_attempts ADD UNIQUE KEY uq_tqa_attempt (assignment_id, item_index, attempt_slot);

UPDATE training_email_log SET body = REGEXP_REPLACE(body, 'https?://[^"<> ]*/account/reset/token/[0-9a-f]{64}', '[Set Password Link]') WHERE body LIKE '%/account/reset/token/%';

UPDATE training_history SET details = JSON_REMOVE(details, '$.body') WHERE history_action LIKE 'Invite Email%' AND JSON_VALID(details) AND JSON_CONTAINS_PATH(details, 'one', '$.body')
