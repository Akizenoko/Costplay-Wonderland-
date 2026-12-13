ALTER TABLE stores
  ADD COLUMN owner_full_name VARCHAR(120) DEFAULT NULL AFTER store_slug,
  ADD COLUMN social_link VARCHAR(255) DEFAULT NULL AFTER owner_full_name;
