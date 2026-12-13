ALTER TABLE user_accounts
  ADD COLUMN suspension_reason TEXT DEFAULT NULL AFTER is_active,
  ADD COLUMN suspended_at DATETIME DEFAULT NULL AFTER suspension_reason;
