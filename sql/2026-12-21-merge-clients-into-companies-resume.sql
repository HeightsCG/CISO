-- Finishes sql/2026-12-21-merge-clients-into-companies.sql on a database where
-- its first ALTER TABLE companies already ran and nothing after it did.
--
--     mysql <database> < sql/2026-12-21-merge-clients-into-companies-resume.sql

START TRANSACTION;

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

COMMIT;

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
