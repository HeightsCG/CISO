ALTER TABLE user_accounts
    ADD COLUMN mfa_totp_secret varchar(64) DEFAULT NULL,
    ADD COLUMN mfa_totp_last_step bigint unsigned DEFAULT NULL,
    ADD COLUMN mfa_email_code char(64) DEFAULT NULL,
    ADD COLUMN mfa_email_expires datetime DEFAULT NULL,
    ADD COLUMN mfa_email_sent_at datetime DEFAULT NULL;
