ALTER TABLE orders
  ADD COLUMN cancellation_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER payment_method;
