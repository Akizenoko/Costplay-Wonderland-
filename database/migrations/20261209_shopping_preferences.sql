CREATE TABLE user_shopping_preferences (
  user_id INT PRIMARY KEY,
  listing_preference ENUM('any','purchase','rental','both') NOT NULL DEFAULT 'any',
  completed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES user_accounts(user_id) ON DELETE CASCADE
);

CREATE TABLE user_media_preferences (
  user_id INT NOT NULL,
  media_id INT NOT NULL,
  PRIMARY KEY (user_id, media_id),
  FOREIGN KEY (user_id) REFERENCES user_accounts(user_id) ON DELETE CASCADE,
  FOREIGN KEY (media_id) REFERENCES media_titles(media_id) ON DELETE CASCADE
);
