-- Training directory sync: a Sync change type for failed runs and a clearly named
-- column for the encrypted Google admin email. Only touches tables this feature added.
-- Undo: ALTER TABLE training_directory_connections DROP COLUMN admin_subject_enc; and
-- restore the enum without 'Sync' after deleting rows whose change_type = 'Sync'.

ALTER TABLE training_directory_changes MODIFY change_type enum('Add','Update','Remove','Return','Sync') NOT NULL;

ALTER TABLE training_directory_connections ADD COLUMN admin_subject_enc text AFTER refresh_token_enc;

UPDATE training_directory_connections SET admin_subject_enc = refresh_token_enc, refresh_token_enc = NULL WHERE provider = 'Google' AND admin_subject_enc IS NULL AND refresh_token_enc IS NOT NULL
