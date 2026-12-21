-- Clients become companies. There is one table of organisations: a firm has
-- parent_company_id 0, a client has the id of the firm it belongs to.
--
--     mysql <database> < sql/2026-12-21-merge-clients-into-companies.sql
--
-- Take a backup first: the ALTER statements commit as they run, so a failure
-- part-way cannot be rolled back. Every client row is copied into companies with a new
-- id, then every client_id in assessments, evidence, evidence_folders,
-- invoices, subscriptions and time_entries is re-pointed to that new id. Those
-- columns keep their name: client_id is now the id of the client's companies
-- row, and company_id is still the firm.
--
-- A client portal account's company_id becomes its client's company, so
-- user_accounts.client_id is dropped. The account type still says which kind
-- of company it is: staff belong to a firm, portal users to a client.

ALTER TABLE companies
    ADD COLUMN parent_company_id bigint unsigned NOT NULL DEFAULT 0 AFTER id,
    ADD COLUMN contact_name varchar(200) NOT NULL DEFAULT '' AFTER country,
    ADD COLUMN contact_title varchar(200) NOT NULL DEFAULT '' AFTER contact_name,
    ADD COLUMN contact_email varchar(255) NOT NULL DEFAULT '' AFTER contact_title,
    ADD COLUMN contact_phone varchar(60) NOT NULL DEFAULT '' AFTER contact_email,
    ADD COLUMN billing_name varchar(200) NOT NULL DEFAULT '' AFTER contact_phone,
    ADD COLUMN billing_title varchar(200) NOT NULL DEFAULT '' AFTER billing_name,
    ADD COLUMN billing_email varchar(255) NOT NULL DEFAULT '' AFTER billing_title,
    ADD COLUMN billing_phone varchar(60) NOT NULL DEFAULT '' AFTER billing_email,
    ADD COLUMN stripe_customer_id varchar(64) DEFAULT NULL AFTER billing_phone,
    ADD COLUMN client_bill_rate_cents int unsigned DEFAULT NULL AFTER stripe_customer_id,
    ADD COLUMN legacy_client_id bigint unsigned DEFAULT NULL,
    ADD UNIQUE KEY uq_companies_stripe_customer (stripe_customer_id),
    ADD KEY idx_companies_parent (parent_company_id, deleted);

INSERT INTO companies (
    parent_company_id,
    company_name,
    address_1,
    address_2,
    city,
    state,
    postal_code,
    country,
    contact_name,
    contact_title,
    contact_email,
    contact_phone,
    billing_name,
    billing_title,
    billing_email,
    billing_phone,
    stripe_customer_id,
    stripe_livemode,
    client_bill_rate_cents,
    stripe_requirements,
    logo_path,
    email_domain,
    created_by,
    updated_by,
    date_created,
    date_updated,
    deleted,
    legacy_client_id
)
SELECT
    cl.company_id,
    cl.company_name,
    cl.address_1,
    cl.address_2,
    cl.city,
    cl.state,
    cl.postal_code,
    cl.country,
    cl.contact_name,
    cl.contact_title,
    cl.contact_email,
    cl.contact_phone,
    cl.billing_name,
    cl.billing_title,
    cl.billing_email,
    cl.billing_phone,
    cl.stripe_customer_id,
    cl.stripe_livemode,
    cl.client_bill_rate_cents,
    '',
    '',
    '',
    cl.created_by,
    cl.updated_by,
    cl.date_created,
    cl.date_updated,
    cl.deleted,
    cl.id
FROM
    clients cl
ORDER BY
    cl.id;

UPDATE assessments t JOIN companies c ON c.legacy_client_id = t.client_id SET t.client_id = c.id;
UPDATE evidence t JOIN companies c ON c.legacy_client_id = t.client_id SET t.client_id = c.id;
UPDATE evidence_folders t JOIN companies c ON c.legacy_client_id = t.client_id SET t.client_id = c.id;
UPDATE invoices t JOIN companies c ON c.legacy_client_id = t.client_id SET t.client_id = c.id;
UPDATE subscriptions t JOIN companies c ON c.legacy_client_id = t.client_id SET t.client_id = c.id;
UPDATE time_entries t JOIN companies c ON c.legacy_client_id = t.client_id SET t.client_id = c.id;

ALTER TABLE user_accounts DROP CHECK chk_user_client;

UPDATE user_accounts u
    JOIN companies c ON c.legacy_client_id = u.client_id
SET
    u.company_id = c.id
WHERE
    u.user_type = 'portal';

ALTER TABLE user_accounts
    DROP COLUMN client_id,
    ADD CONSTRAINT chk_user_role CHECK (
        (user_type = 'portal' AND role_id = 3)
        OR
        (user_type = 'staff' AND role_id <> 3)
    );

ALTER TABLE companies DROP COLUMN legacy_client_id;

DROP TABLE clients;
