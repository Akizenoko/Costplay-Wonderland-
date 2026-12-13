CREATE TABLE IF NOT EXISTS user_payment_preferences (
  user_id       INT PRIMARY KEY,
  default_method VARCHAR(40) NOT NULL,
  updated_at    DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES user_accounts(user_id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS order_messages (
  message_id INT AUTO_INCREMENT PRIMARY KEY,
  order_id   INT NOT NULL,
  sender_id  INT NOT NULL,
  message    VARCHAR(2000) NOT NULL,
  read_at    DATETIME DEFAULT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_order_messages_order_created (order_id, created_at),
  FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE,
  FOREIGN KEY (sender_id) REFERENCES user_accounts(user_id) ON DELETE CASCADE
);
