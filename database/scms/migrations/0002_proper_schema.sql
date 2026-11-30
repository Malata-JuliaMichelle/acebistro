-- Phase 3: Data-preserving SCMS schema remediation (PostgreSQL 16+)
-- 1. Normalize empty strings on nullable date/timestamp/FK columns before type/FK changes
UPDATE user_account SET locked_until = NULL WHERE locked_until IS NOT NULL AND btrim(locked_until) = '';
UPDATE user_account SET last_login_at = NULL WHERE last_login_at IS NOT NULL AND btrim(last_login_at) = '';
UPDATE inventory_batch SET po_id = NULL WHERE po_id IS NOT NULL AND btrim(po_id) = '';
UPDATE inventory_transaction SET po_id = NULL WHERE po_id IS NOT NULL AND btrim(po_id) = '';
UPDATE inventory_transaction SET user_id = NULL WHERE user_id IS NOT NULL AND btrim(user_id) = '';
UPDATE purchase_order SET expected_date = NULL WHERE expected_date IS NOT NULL AND btrim(expected_date) = '';
UPDATE purchase_order SET created_by = NULL WHERE created_by IS NOT NULL AND btrim(created_by) = '';
UPDATE customer_order SET user_id = NULL WHERE user_id IS NOT NULL AND btrim(user_id) = '';

-- 2. Convert INTEGER flags to BOOLEAN (preserving existing 0/1 data)
ALTER TABLE user_account
  ALTER COLUMN is_active DROP DEFAULT,
  ALTER COLUMN is_active TYPE boolean USING (is_active <> 0),
  ALTER COLUMN is_active SET DEFAULT true;

ALTER TABLE category
  ALTER COLUMN is_archived DROP DEFAULT,
  ALTER COLUMN is_archived TYPE boolean USING (is_archived <> 0),
  ALTER COLUMN is_archived SET DEFAULT false;

ALTER TABLE payment_method
  ALTER COLUMN is_enabled DROP DEFAULT,
  ALTER COLUMN is_enabled TYPE boolean USING (is_enabled <> 0),
  ALTER COLUMN is_enabled SET DEFAULT true;

ALTER TABLE supplier
  ALTER COLUMN is_active DROP DEFAULT,
  ALTER COLUMN is_active TYPE boolean USING (is_active <> 0),
  ALTER COLUMN is_active SET DEFAULT true;

ALTER TABLE ingredient
  ALTER COLUMN is_active DROP DEFAULT,
  ALTER COLUMN is_active TYPE boolean USING (is_active <> 0),
  ALTER COLUMN is_active SET DEFAULT true;

ALTER TABLE menu_item
  ALTER COLUMN availability DROP DEFAULT,
  ALTER COLUMN availability TYPE boolean USING (availability <> 0),
  ALTER COLUMN availability SET DEFAULT true,
  ALTER COLUMN is_active DROP DEFAULT,
  ALTER COLUMN is_active TYPE boolean USING (is_active <> 0),
  ALTER COLUMN is_active SET DEFAULT true;

-- 3. Convert date-like VARCHARs to DATE and TIMESTAMPTZ (preserving existing values)
ALTER TABLE user_account
  ALTER COLUMN locked_until TYPE timestamptz USING NULLIF(btrim(locked_until), '')::timestamptz,
  ALTER COLUMN last_login_at TYPE timestamptz USING NULLIF(btrim(last_login_at), '')::timestamptz,
  ALTER COLUMN created_at DROP DEFAULT,
  ALTER COLUMN created_at TYPE timestamptz USING COALESCE(NULLIF(btrim(created_at), '')::timestamptz, now()),
  ALTER COLUMN created_at SET DEFAULT now();

ALTER TABLE supplier_item
  ALTER COLUMN effective_date DROP DEFAULT,
  ALTER COLUMN effective_date TYPE date USING COALESCE(NULLIF(btrim(effective_date), '')::date, CURRENT_DATE),
  ALTER COLUMN effective_date SET DEFAULT CURRENT_DATE;

ALTER TABLE supplier_price_history
  ALTER COLUMN effective_date TYPE date USING effective_date::date;

ALTER TABLE inventory_batch
  ALTER COLUMN received_on TYPE date USING received_on::date,
  ALTER COLUMN expiry_date TYPE date USING expiry_date::date;

ALTER TABLE inventory_transaction
  ALTER COLUMN occurred_at TYPE timestamptz USING occurred_at::timestamptz,
  ALTER COLUMN occurred_at SET DEFAULT now();

ALTER TABLE purchase_order
  ALTER COLUMN order_date TYPE date USING order_date::date,
  ALTER COLUMN expected_date DROP DEFAULT,
  ALTER COLUMN expected_date DROP NOT NULL,
  ALTER COLUMN expected_date TYPE date USING NULLIF(btrim(expected_date), '')::date;

ALTER TABLE customer_order
  ALTER COLUMN ordered_at TYPE timestamptz USING ordered_at::timestamptz,
  ALTER COLUMN ordered_at SET DEFAULT now(),
  ALTER COLUMN order_date TYPE date USING order_date::date;

ALTER TABLE sales_summary
  ALTER COLUMN summary_date TYPE date USING summary_date::date;

-- 4. Add every missing Foreign Key across all *_id and user reference columns
ALTER TABLE inventory_batch
  ADD CONSTRAINT fk_inventory_batch_po FOREIGN KEY (po_id) REFERENCES purchase_order(po_id);

ALTER TABLE inventory_transaction
  ADD CONSTRAINT fk_inventory_transaction_po FOREIGN KEY (po_id) REFERENCES purchase_order(po_id),
  ADD CONSTRAINT fk_inventory_transaction_user FOREIGN KEY (user_id) REFERENCES user_account(user_id);

ALTER TABLE purchase_order
  ADD CONSTRAINT fk_purchase_order_created_by FOREIGN KEY (created_by) REFERENCES user_account(user_id);

ALTER TABLE customer_order
  ADD CONSTRAINT fk_customer_order_user FOREIGN KEY (user_id) REFERENCES user_account(user_id);

-- 5. Add CHECK constraints (non-negative quantities & prices, signed ledger rules, expiry >= received)
ALTER TABLE user_account
  ADD CONSTRAINT chk_user_account_failed_attempts CHECK (failed_attempts >= 0);

ALTER TABLE supplier
  ADD CONSTRAINT chk_supplier_lead_time CHECK (lead_time_days >= 0);

ALTER TABLE ingredient
  ADD CONSTRAINT chk_ingredient_non_negative CHECK (reorder_level >= 0 AND near_expiry_days >= 1 AND unit_cost >= 0);

ALTER TABLE supplier_item
  ADD CONSTRAINT chk_supplier_item_price CHECK (unit_price >= 0);

ALTER TABLE supplier_price_history
  ADD CONSTRAINT chk_supplier_price_history_prices CHECK ((old_price IS NULL OR old_price >= 0) AND new_price >= 0);

ALTER TABLE inventory_batch
  ADD CONSTRAINT chk_inventory_batch_quantities_and_dates CHECK (
    current_quantity >= 0 AND unit_cost >= 0 AND expiry_date >= received_on
  );

ALTER TABLE inventory_transaction
  ADD CONSTRAINT chk_inventory_transaction_values CHECK (
    (unit_cost IS NULL OR unit_cost >= 0)
    AND (
      (type = 'stock_in' AND quantity > 0)
      OR (type IN ('stock_out', 'wastage') AND quantity < 0)
      OR (type IN ('adjustment', 'count'))
    )
  );

ALTER TABLE menu_item
  ADD CONSTRAINT chk_menu_item_values CHECK (price >= 0 AND prep_minutes >= 1);

ALTER TABLE recipe_item
  ADD CONSTRAINT chk_recipe_item_quantity CHECK (quantity_used > 0);

ALTER TABLE purchase_order
  ADD CONSTRAINT chk_purchase_order_totals_and_dates CHECK (
    total_ordered >= 0 AND total_received >= 0 AND (expected_date IS NULL OR expected_date >= order_date)
  );

ALTER TABLE purchase_order_line
  ADD CONSTRAINT chk_purchase_order_line_values CHECK (
    quantity_ordered > 0 AND quantity_received >= 0 AND unit_cost >= 0 AND (price_paid IS NULL OR price_paid >= 0)
  );

ALTER TABLE customer_order
  ADD CONSTRAINT chk_customer_order_total CHECK (total >= 0);

ALTER TABLE sales_summary
  ADD CONSTRAINT chk_sales_summary_values CHECK (
    orders >= 0 AND sales >= 0 AND cancelled_orders >= 0 AND cash_sales >= 0
  );

-- 6. Add indexes on all FKs and list filter/sort columns
CREATE INDEX idx_user_account_role_active ON user_account (role, is_active);
CREATE INDEX idx_category_kind_archived ON category (kind, is_archived);
CREATE INDEX idx_supplier_active_name ON supplier (is_active, name);
CREATE INDEX idx_ingredient_preferred_supplier ON ingredient (preferred_supplier_id);
CREATE INDEX idx_ingredient_active_category_name ON ingredient (is_active, category, name);
CREATE INDEX idx_supplier_item_ingredient ON supplier_item (ingredient_id);
CREATE INDEX idx_supplier_price_history_supplier ON supplier_price_history (supplier_id, effective_date DESC);
CREATE INDEX idx_supplier_price_history_ingredient ON supplier_price_history (ingredient_id, effective_date DESC);
CREATE INDEX idx_inventory_batch_fifo ON inventory_batch (ingredient_id, expiry_date ASC, batch_id ASC);
CREATE INDEX idx_inventory_batch_po ON inventory_batch (po_id);
CREATE INDEX idx_inventory_txn_ingredient_occurred ON inventory_transaction (ingredient_id, occurred_at DESC);
CREATE INDEX idx_inventory_txn_type_occurred ON inventory_transaction (type, occurred_at DESC);
CREATE INDEX idx_inventory_txn_po ON inventory_transaction (po_id);
CREATE INDEX idx_inventory_txn_user ON inventory_transaction (user_id);
CREATE INDEX idx_menu_item_active_category ON menu_item (is_active, category, availability);
CREATE INDEX idx_recipe_item_ingredient ON recipe_item (ingredient_id);
CREATE INDEX idx_purchase_order_supplier_status ON purchase_order (supplier_id, status);
CREATE INDEX idx_purchase_order_status_expected ON purchase_order (status, expected_date);
CREATE INDEX idx_purchase_order_order_date ON purchase_order (order_date DESC);
CREATE INDEX idx_purchase_order_created_by ON purchase_order (created_by);
CREATE INDEX idx_purchase_order_line_ingredient ON purchase_order_line (ingredient_id);
CREATE INDEX idx_customer_order_date_status ON customer_order (order_date DESC, status, order_type);
CREATE INDEX idx_customer_order_ordered_at ON customer_order (ordered_at DESC);
CREATE INDEX idx_customer_order_user ON customer_order (user_id);

-- 7. PostgreSQL sequences for concurrency-safe ID generation (synced with any existing rows)
CREATE SEQUENCE scms_user_id_seq START WITH 1 INCREMENT BY 1;
CREATE SEQUENCE scms_category_ing_seq START WITH 1 INCREMENT BY 1;
CREATE SEQUENCE scms_category_menu_seq START WITH 1 INCREMENT BY 1;
CREATE SEQUENCE scms_unit_id_seq START WITH 1 INCREMENT BY 1;
CREATE SEQUENCE scms_payment_id_seq START WITH 1 INCREMENT BY 1;
CREATE SEQUENCE scms_supplier_id_seq START WITH 1 INCREMENT BY 1;
CREATE SEQUENCE scms_ingredient_id_seq START WITH 1 INCREMENT BY 1;
CREATE SEQUENCE scms_price_history_id_seq START WITH 1 INCREMENT BY 1;
CREATE SEQUENCE scms_batch_id_seq START WITH 1 INCREMENT BY 1;
CREATE SEQUENCE scms_transaction_id_seq START WITH 1 INCREMENT BY 1;
CREATE SEQUENCE scms_menu_item_id_seq START WITH 1 INCREMENT BY 1;
CREATE SEQUENCE scms_purchase_order_id_seq START WITH 1 INCREMENT BY 1;
CREATE SEQUENCE scms_customer_order_id_seq START WITH 1 INCREMENT BY 1;

SELECT setval('scms_user_id_seq', COALESCE((SELECT MAX(substring(user_id FROM '[0-9]+$')::bigint) FROM user_account WHERE user_id ~ '^USR-[0-9]+$'), 0) + 1, false);
SELECT setval('scms_category_ing_seq', COALESCE((SELECT MAX(substring(category_id FROM '[0-9]+$')::bigint) FROM category WHERE category_id ~ '^CAT-I[0-9]+$'), 0) + 1, false);
SELECT setval('scms_category_menu_seq', COALESCE((SELECT MAX(substring(category_id FROM '[0-9]+$')::bigint) FROM category WHERE category_id ~ '^CAT-M[0-9]+$'), 0) + 1, false);
SELECT setval('scms_unit_id_seq', COALESCE((SELECT MAX(substring(unit_id FROM '[0-9]+$')::bigint) FROM unit WHERE unit_id ~ '^UNT-[0-9]+$'), 0) + 1, false);
SELECT setval('scms_payment_id_seq', COALESCE((SELECT MAX(substring(payment_id FROM '[0-9]+$')::bigint) FROM payment_method WHERE payment_id ~ '^PAY-[0-9]+$'), 0) + 1, false);
SELECT setval('scms_supplier_id_seq', COALESCE((SELECT MAX(substring(supplier_id FROM '[0-9]+$')::bigint) FROM supplier WHERE supplier_id ~ '^SUP-[0-9]+$'), 0) + 1, false);
SELECT setval('scms_ingredient_id_seq', COALESCE((SELECT MAX(substring(ingredient_id FROM '[0-9]+$')::bigint) FROM ingredient WHERE ingredient_id ~ '^ING-[0-9]+$'), 0) + 1, false);
SELECT setval('scms_price_history_id_seq', COALESCE((SELECT MAX(substring(history_id FROM '[0-9]+$')::bigint) FROM supplier_price_history WHERE history_id ~ '^SPH-[0-9]+$'), 0) + 1, false);
SELECT setval('scms_batch_id_seq', COALESCE((SELECT MAX(substring(batch_id FROM '[0-9]+$')::bigint) FROM inventory_batch WHERE batch_id ~ '^B-[0-9]+$'), 0) + 1, false);
SELECT setval('scms_transaction_id_seq', COALESCE((SELECT MAX(substring(transaction_id FROM '[0-9]+$')::bigint) FROM inventory_transaction WHERE transaction_id ~ '^TXN-[0-9]+$'), 0) + 1, false);
SELECT setval('scms_menu_item_id_seq', COALESCE((SELECT MAX(substring(item_id FROM '[0-9]+$')::bigint) FROM menu_item WHERE item_id ~ '^MNU-[0-9]+$'), 0) + 1, false);
SELECT setval('scms_purchase_order_id_seq', COALESCE((SELECT MAX(substring(po_id FROM '[0-9]+$')::bigint) FROM purchase_order WHERE po_id ~ '^PO-[0-9]{4}-[0-9]+$'), 0) + 1, false);
SELECT setval('scms_customer_order_id_seq', COALESCE((SELECT MAX(substring(order_id FROM '[0-9]+$')::bigint) FROM customer_order WHERE order_id ~ '^ORD-[0-9]+$'), 0) + 1, false);

ALTER TABLE user_account ALTER COLUMN user_id SET DEFAULT ('USR-' || lpad(nextval('scms_user_id_seq')::text, 2, '0'));
ALTER TABLE unit ALTER COLUMN unit_id SET DEFAULT ('UNT-' || nextval('scms_unit_id_seq')::text);
ALTER TABLE payment_method ALTER COLUMN payment_id SET DEFAULT ('PAY-' || nextval('scms_payment_id_seq')::text);
ALTER TABLE supplier ALTER COLUMN supplier_id SET DEFAULT ('SUP-' || lpad(nextval('scms_supplier_id_seq')::text, 2, '0'));
ALTER TABLE ingredient ALTER COLUMN ingredient_id SET DEFAULT ('ING-' || lpad(nextval('scms_ingredient_id_seq')::text, 2, '0'));
ALTER TABLE supplier_price_history ALTER COLUMN history_id SET DEFAULT ('SPH-' || lpad(nextval('scms_price_history_id_seq')::text, 4, '0'));
ALTER TABLE inventory_batch ALTER COLUMN batch_id SET DEFAULT ('B-' || lpad(nextval('scms_batch_id_seq')::text, 4, '0'));
ALTER TABLE inventory_transaction ALTER COLUMN transaction_id SET DEFAULT ('TXN-' || lpad(nextval('scms_transaction_id_seq')::text, 4, '0'));
ALTER TABLE menu_item ALTER COLUMN item_id SET DEFAULT ('MNU-' || lpad(nextval('scms_menu_item_id_seq')::text, 2, '0'));
ALTER TABLE purchase_order ALTER COLUMN po_id SET DEFAULT ('PO-2026-' || lpad(nextval('scms_purchase_order_id_seq')::text, 4, '0'));
ALTER TABLE customer_order ALTER COLUMN order_id SET DEFAULT ('ORD-' || lpad(nextval('scms_customer_order_id_seq')::text, 5, '0'));
