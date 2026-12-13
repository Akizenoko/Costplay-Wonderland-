ALTER TABLE cart_items
  ADD COLUMN selected_size VARCHAR(50) DEFAULT NULL AFTER product_id;

ALTER TABLE order_items
  ADD COLUMN selected_size VARCHAR(50) DEFAULT NULL AFTER product_id;

ALTER TABLE rental_items
  ADD COLUMN selected_size VARCHAR(50) DEFAULT NULL AFTER product_id;

CREATE TABLE IF NOT EXISTS product_size_options (
  product_size_id INT AUTO_INCREMENT PRIMARY KEY,
  product_id INT NOT NULL,
  size_label VARCHAR(50) NOT NULL,
  stock_quantity INT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_product_size (product_id, size_label),
  FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE
);

INSERT IGNORE INTO product_size_options (product_id, size_label, stock_quantity)
SELECT product_id, size, stock_quantity
FROM products
WHERE size IS NOT NULL AND TRIM(size) <> '';
