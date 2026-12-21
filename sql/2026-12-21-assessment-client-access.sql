ALTER TABLE assessments
    ADD COLUMN client_view_dashboard TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN client_view_controls TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN client_view_vault TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN client_view_poam TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN client_edit_results TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN client_add_comments TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN client_manage_evidence TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN client_edit_poam TINYINT(1) NOT NULL DEFAULT 1;
