ALTER TABLE stores
  ADD COLUMN suspension_reason TEXT DEFAULT NULL AFTER is_active,
  ADD COLUMN suspended_at DATETIME DEFAULT NULL AFTER suspension_reason;

CREATE TABLE IF NOT EXISTS user_reports (
  report_id INT AUTO_INCREMENT PRIMARY KEY,
  reporter_id INT NOT NULL,
  target_type ENUM('account','store') NOT NULL,
  target_id INT NOT NULL,
  reason VARCHAR(120) NOT NULL,
  details TEXT,
  status ENUM('pending','dismissed','actioned') NOT NULL DEFAULT 'pending',
  admin_decision TEXT,
  reviewed_by INT DEFAULT NULL,
  reviewed_at DATETIME DEFAULT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_user_reports_status_created (status, created_at),
  INDEX idx_user_reports_target (target_type, target_id),
  FOREIGN KEY (reporter_id) REFERENCES user_accounts(user_id) ON DELETE CASCADE,
  FOREIGN KEY (reviewed_by) REFERENCES user_accounts(user_id) ON DELETE SET NULL
);
