CREATE TABLE IF NOT EXISTS support_conversations (
  conversation_id INT AUTO_INCREMENT PRIMARY KEY,
  customer_id INT NOT NULL UNIQUE,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (customer_id) REFERENCES user_accounts(user_id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS support_messages (
  support_message_id INT AUTO_INCREMENT PRIMARY KEY,
  conversation_id INT NOT NULL,
  sender_id INT NOT NULL,
  message VARCHAR(2000) NOT NULL,
  read_at DATETIME DEFAULT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_support_messages_conversation_created (conversation_id, created_at),
  FOREIGN KEY (conversation_id) REFERENCES support_conversations(conversation_id) ON DELETE CASCADE,
  FOREIGN KEY (sender_id) REFERENCES user_accounts(user_id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS hidden_order_chats (
  user_id INT NOT NULL,
  order_id INT NOT NULL,
  last_hidden_message_id INT NOT NULL DEFAULT 0,
  hidden_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, order_id),
  FOREIGN KEY (user_id) REFERENCES user_accounts(user_id) ON DELETE CASCADE,
  FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS hidden_support_chats (
  user_id INT NOT NULL,
  conversation_id INT NOT NULL,
  last_hidden_message_id INT NOT NULL DEFAULT 0,
  hidden_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, conversation_id),
  FOREIGN KEY (user_id) REFERENCES user_accounts(user_id) ON DELETE CASCADE,
  FOREIGN KEY (conversation_id) REFERENCES support_conversations(conversation_id) ON DELETE CASCADE
);
