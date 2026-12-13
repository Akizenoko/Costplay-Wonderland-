CREATE TABLE media_types (
  media_type_id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(30) NOT NULL UNIQUE
);

INSERT INTO media_types (name) VALUES ('anime'),('manga'),('game'),('movie'),('series'),('other');

ALTER TABLE media_titles ADD COLUMN media_type_id INT NULL;
UPDATE media_titles mt
JOIN media_types t ON t.name = mt.media_type
SET mt.media_type_id = t.media_type_id;
ALTER TABLE media_titles
  MODIFY media_type_id INT NOT NULL,
  ADD CONSTRAINT fk_media_titles_type FOREIGN KEY (media_type_id) REFERENCES media_types(media_type_id) ON DELETE RESTRICT,
  DROP COLUMN media_type;
