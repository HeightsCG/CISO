ALTER TABLE invoice_items ADD COLUMN time_entry_ids varchar(2000) NOT NULL DEFAULT '' AFTER service_id;
