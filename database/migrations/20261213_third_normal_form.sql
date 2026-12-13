-- ============================================================
-- Normalize Costplay Wonderland to Third Normal Form (3NF)
-- Run once on an existing installation (MariaDB / MySQL).
-- Fresh installs already use the normalized schema.
-- ============================================================
USE costplay_wonderland;

-- ─────────────────────────────────────────────────────────────
-- 1) customer_profiles.first_name / last_name / phone duplicate
--    user_accounts (same user_id -> same facts -> update anomalies).
--    Backfill user_accounts, then drop the copies.
-- ─────────────────────────────────────────────────────────────
UPDATE user_accounts u
JOIN customer_profiles cp ON cp.user_id = u.user_id
SET u.first_name = COALESCE(u.first_name, cp.first_name),
    u.last_name  = COALESCE(u.last_name,  cp.last_name),
    u.phone      = COALESCE(u.phone,      cp.phone);

ALTER TABLE customer_profiles
  DROP COLUMN first_name,
  DROP COLUMN last_name,
  DROP COLUMN phone;

-- ─────────────────────────────────────────────────────────────
-- 2) stores.owner_full_name is fully determined by stores.user_id
--    -> read it from user_accounts through the foreign key.
-- ─────────────────────────────────────────────────────────────
ALTER TABLE stores DROP COLUMN owner_full_name;

-- ─────────────────────────────────────────────────────────────
-- 3) return_records.rental_id is determined by rental_item_id
--    (rental_item -> rental), a transitive dependency on a non-key
--    attribute. Drop it and keep the FK to rental_items.
-- ─────────────────────────────────────────────────────────────
SET @fk := (SELECT CONSTRAINT_NAME
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'return_records'
              AND COLUMN_NAME = 'rental_id'
              AND REFERENCED_TABLE_NAME IS NOT NULL
            LIMIT 1);
SET @sql := IF(@fk IS NULL, 'DO 0', CONCAT('ALTER TABLE return_records DROP FOREIGN KEY `', @fk, '`'));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
ALTER TABLE return_records DROP COLUMN rental_id;

-- ─────────────────────────────────────────────────────────────
-- 4) 1NF: products.images and reviews.images hold repeating groups
--    (JSON arrays) in a single column; products.tags likewise.
--    Move gallery images into their own table.
-- ─────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS product_images (
  product_image_id INT AUTO_INCREMENT PRIMARY KEY,
  product_id       INT NOT NULL,
  image_url        VARCHAR(255) NOT NULL,
  sort_order       INT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_product_image (product_id, image_url),
  KEY idx_product_images (product_id, sort_order),
  FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE
);

-- Expand each JSON gallery array into rows (main_image stays in products).
INSERT IGNORE INTO product_images (product_id, image_url, sort_order)
SELECT p.product_id,
       JSON_UNQUOTE(JSON_EXTRACT(p.images, CONCAT('$[', n.i, ']'))) AS image_url,
       n.i
FROM products p
JOIN (SELECT 0 AS i UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
      UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
      UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14
      UNION ALL SELECT 15 UNION ALL SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19) n
  ON n.i < JSON_LENGTH(COALESCE(p.images, '[]'))
WHERE p.images IS NOT NULL
  AND JSON_VALID(p.images)
  AND JSON_UNQUOTE(JSON_EXTRACT(p.images, CONCAT('$[', n.i, ']'))) <> ''
  AND JSON_UNQUOTE(JSON_EXTRACT(p.images, CONCAT('$[', n.i, ']'))) <> COALESCE(p.main_image, '');

ALTER TABLE products DROP COLUMN images, DROP COLUMN tags;
ALTER TABLE reviews  DROP COLUMN images;

-- ─────────────────────────────────────────────────────────────
-- 5) rental_items.subtotal = daily_rate * days_count (one costume
--    unit per row) -> a non-key attribute depending on other
--    non-key attributes. Compute it in queries instead.
-- ─────────────────────────────────────────────────────────────
ALTER TABLE rental_items DROP COLUMN subtotal;
