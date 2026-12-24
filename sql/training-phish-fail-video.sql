-- Run after training-reports-phishing.sql and a backup. Safe to run again.
-- Records which lesson each failed phishing test showed.

SET @step = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'training_phish_targets' AND column_name = 'fail_video') = 0,
  "ALTER TABLE training_phish_targets ADD COLUMN fail_video varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' AFTER teachable_at",
  'DO 0');
PREPARE step FROM @step;
EXECUTE step;
DEALLOCATE PREPARE step;

-- Tests failed before this column existed keep the lesson they were shown.
UPDATE training_phish_targets g
  JOIN (SELECT id, ROW_NUMBER() OVER (PARTITION BY company_id, person_id ORDER BY teachable_at, id) AS failure
        FROM training_phish_targets WHERE teachable_at IS NOT NULL) o ON o.id = g.id
SET g.fail_video = ELT((o.failure - 1) % 3 + 1,
  '/videos/phishing/01-Check-the-Sender.mp4',
  '/videos/phishing/02-Resist-the-Rush.mp4',
  '/videos/phishing/03-Verify-Shared-Files.mp4')
WHERE g.fail_video = '';
