CREATE TABLE IF NOT EXISTS hidden_order_history (
  user_id INT NOT NULL,
  order_id INT NOT NULL,
  hidden_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, order_id),
  FOREIGN KEY (user_id) REFERENCES user_accounts(user_id) ON DELETE CASCADE,
  FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE
);
