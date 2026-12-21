-- Timesheets: staff log hours against a client and, optionally, one of its
-- assessments, and unbilled hours are pulled into a draft invoice. Additive:
--
--     mysql <database> < sql/2026-12-21-timesheets.sql
--
-- time_entries holds one live row per user, client, assessment and day.
-- assessment_id 0 is time against the client with no assessment. minutes is
-- the whole time for that day. bill_rate_cents is the hourly rate when the row
-- was last saved: the client's rate when it has one, otherwise the user's.
-- invoice_id is NULL until the time is billed, and goes back to NULL when that
-- invoice is deleted or voided.
--
-- user_accounts.bill_rate_cents is the user's default hourly rate.
-- clients.client_bill_rate_cents, when set, is used instead for that client.

CREATE TABLE IF NOT EXISTS time_entries (
    id bigint unsigned NOT NULL AUTO_INCREMENT,
    company_id bigint unsigned NOT NULL,
    user_id bigint unsigned NOT NULL,
    client_id bigint unsigned NOT NULL,
    assessment_id bigint unsigned NOT NULL DEFAULT 0,
    entry_date date NOT NULL,
    minutes int unsigned NOT NULL,
    entry_notes varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
    bill_rate_cents int unsigned NOT NULL DEFAULT 0,
    invoice_id bigint unsigned NULL DEFAULT NULL,
    created_by bigint unsigned NOT NULL DEFAULT 0,
    updated_by bigint unsigned NOT NULL DEFAULT 0,
    date_created datetime NOT NULL,
    date_updated datetime NOT NULL,
    deleted tinyint(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_time_entries_week (company_id, user_id, entry_date),
    KEY idx_time_entries_billing (company_id, client_id, invoice_id),
    KEY idx_time_entries_invoice (invoice_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE user_accounts
    ADD COLUMN bill_rate_cents int unsigned NULL DEFAULT NULL;

ALTER TABLE clients
    ADD COLUMN client_bill_rate_cents int unsigned NULL DEFAULT NULL;
