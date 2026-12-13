ALTER TABLE stores
  ADD COLUMN id_type VARCHAR(40) DEFAULT NULL AFTER application_agreed_at,
  ADD COLUMN id_document_path VARCHAR(255) DEFAULT NULL AFTER id_type;
