ALTER TABLE stores
  ADD COLUMN application_agreed_at DATETIME DEFAULT NULL AFTER social_link;
