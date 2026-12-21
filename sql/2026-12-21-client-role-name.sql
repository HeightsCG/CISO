-- Role 3 is the client portal role (ApiController::CLIENT_ROLE_ID). It was
-- named "User", which read as an ordinary staff role.
--
--     mysql <database> < sql/2026-12-21-client-role-name.sql

UPDATE user_roles SET role_name = 'Client' WHERE id = 3;
