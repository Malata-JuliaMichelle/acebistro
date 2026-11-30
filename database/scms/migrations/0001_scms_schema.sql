-- Ace Bistro SCMS Database Schema (PostgreSQL 16+)
-- Covers all proposal ERD tables and all "Beyond the proposal" tables listed in docs/BACKEND-HANDOFF.md.

CREATE TABLE IF NOT EXISTS user_account (
  user_id VARCHAR(64) PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  username VARCHAR(128) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role VARCHAR(32) NOT NULL CHECK (role IN ('admin', 'cashier', 'kitchen', 'inventory', 'procurement')),
  is_active INTEGER NOT NULL DEFAULT 1,
  failed_attempts INTEGER NOT NULL DEFAULT 0,
  locked_until VARCHAR(64),
  last_login_at VARCHAR(64),
  created_at VARCHAR(64) NOT NULL DEFAULT '2026-11-01T08:00:00'
);

CREATE TABLE IF NOT EXISTS setting (
  setting_key VARCHAR(128) PRIMARY KEY,
  setting_value VARCHAR(1000) NOT NULL
);

CREATE TABLE IF NOT EXISTS category (
  category_id VARCHAR(64) PRIMARY KEY,
  kind VARCHAR(32) NOT NULL CHECK (kind IN ('ingredient', 'menu')),
  name VARCHAR(255) NOT NULL,
  is_archived INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS unit (
  unit_id VARCHAR(64) PRIMARY KEY,
  name VARCHAR(128) NOT NULL UNIQUE,
  description VARCHAR(255) NOT NULL DEFAULT ''
);

CREATE TABLE IF NOT EXISTS payment_method (
  payment_id VARCHAR(64) PRIMARY KEY,
  method_name VARCHAR(128) NOT NULL,
  label VARCHAR(128) NOT NULL,
  is_enabled INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS supplier (
  supplier_id VARCHAR(64) PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  contact VARCHAR(255) NOT NULL DEFAULT '',
  phone VARCHAR(64) NOT NULL DEFAULT '',
  email VARCHAR(255) NOT NULL DEFAULT '',
  address VARCHAR(500) NOT NULL DEFAULT '',
  lead_time_days INTEGER NOT NULL DEFAULT 1,
  notes VARCHAR(1000) NOT NULL DEFAULT '',
  is_active INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS ingredient (
  ingredient_id VARCHAR(64) PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  category VARCHAR(128) NOT NULL,
  unit VARCHAR(64) NOT NULL,
  reorder_level NUMERIC(12,3) NOT NULL DEFAULT 0,
  near_expiry_days INTEGER NOT NULL DEFAULT 3,
  preferred_supplier_id VARCHAR(64) REFERENCES supplier(supplier_id),
  unit_cost NUMERIC(12,2) NOT NULL DEFAULT 0,
  is_active INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS supplier_item (
  supplier_id VARCHAR(64) NOT NULL REFERENCES supplier(supplier_id),
  ingredient_id VARCHAR(64) NOT NULL REFERENCES ingredient(ingredient_id),
  unit_price NUMERIC(12,2) NOT NULL,
  effective_date VARCHAR(32) NOT NULL DEFAULT '2026-10-25',
  PRIMARY KEY (supplier_id, ingredient_id)
);

CREATE TABLE IF NOT EXISTS supplier_price_history (
  history_id VARCHAR(64) PRIMARY KEY,
  supplier_id VARCHAR(64) NOT NULL REFERENCES supplier(supplier_id),
  ingredient_id VARCHAR(64) NOT NULL REFERENCES ingredient(ingredient_id),
  effective_date VARCHAR(32) NOT NULL,
  old_price NUMERIC(12,2),
  new_price NUMERIC(12,2) NOT NULL
);

CREATE TABLE IF NOT EXISTS inventory_batch (
  batch_id VARCHAR(64) PRIMARY KEY,
  ingredient_id VARCHAR(64) NOT NULL REFERENCES ingredient(ingredient_id),
  current_quantity NUMERIC(12,3) NOT NULL DEFAULT 0,
  unit_cost NUMERIC(12,2) NOT NULL DEFAULT 0,
  received_on VARCHAR(32) NOT NULL,
  expiry_date VARCHAR(32) NOT NULL,
  po_id VARCHAR(64)
);

CREATE TABLE IF NOT EXISTS inventory_transaction (
  transaction_id VARCHAR(64) PRIMARY KEY,
  occurred_at VARCHAR(64) NOT NULL,
  ingredient_id VARCHAR(64) NOT NULL REFERENCES ingredient(ingredient_id),
  type VARCHAR(32) NOT NULL CHECK (type IN ('stock_in', 'stock_out', 'wastage', 'adjustment', 'count')),
  quantity NUMERIC(12,3) NOT NULL,
  unit_cost NUMERIC(12,2),
  reason VARCHAR(255) NOT NULL DEFAULT '',
  note VARCHAR(1000) NOT NULL DEFAULT '',
  po_id VARCHAR(64),
  user_id VARCHAR(64)
);

CREATE TABLE IF NOT EXISTS menu_item (
  item_id VARCHAR(64) PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  category VARCHAR(128) NOT NULL,
  price NUMERIC(12,2) NOT NULL DEFAULT 0,
  prep_minutes INTEGER NOT NULL DEFAULT 10,
  availability INTEGER NOT NULL DEFAULT 1,
  image_path VARCHAR(255) NOT NULL DEFAULT 'assets/img/dishes/placeholder.svg',
  is_active INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS recipe_item (
  item_id VARCHAR(64) NOT NULL REFERENCES menu_item(item_id),
  ingredient_id VARCHAR(64) NOT NULL REFERENCES ingredient(ingredient_id),
  quantity_used NUMERIC(12,4) NOT NULL,
  note VARCHAR(255) NOT NULL DEFAULT '',
  PRIMARY KEY (item_id, ingredient_id)
);

CREATE TABLE IF NOT EXISTS purchase_order (
  po_id VARCHAR(64) PRIMARY KEY,
  supplier_id VARCHAR(64) NOT NULL REFERENCES supplier(supplier_id),
  order_date VARCHAR(32) NOT NULL,
  expected_date VARCHAR(32) NOT NULL DEFAULT '',
  status VARCHAR(32) NOT NULL CHECK (status IN ('draft', 'sent', 'partial', 'received', 'cancelled')),
  notes VARCHAR(1000) NOT NULL DEFAULT '',
  created_by VARCHAR(64),
  total_ordered NUMERIC(12,2) NOT NULL DEFAULT 0,
  total_received NUMERIC(12,2) NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS purchase_order_line (
  po_id VARCHAR(64) NOT NULL REFERENCES purchase_order(po_id),
  ingredient_id VARCHAR(64) NOT NULL REFERENCES ingredient(ingredient_id),
  quantity_ordered NUMERIC(12,3) NOT NULL,
  quantity_received NUMERIC(12,3) NOT NULL DEFAULT 0,
  unit_cost NUMERIC(12,2) NOT NULL,
  price_paid NUMERIC(12,2),
  PRIMARY KEY (po_id, ingredient_id)
);

CREATE TABLE IF NOT EXISTS customer_order (
  order_id VARCHAR(64) PRIMARY KEY,
  ordered_at VARCHAR(64) NOT NULL,
  order_date VARCHAR(32) NOT NULL,
  order_type VARCHAR(32) NOT NULL CHECK (order_type IN ('dine-in', 'take-out')),
  status VARCHAR(32) NOT NULL CHECK (status IN ('completed', 'cancelled')),
  payment_method VARCHAR(64) NOT NULL DEFAULT 'Cash',
  total NUMERIC(12,2) NOT NULL DEFAULT 0,
  user_id VARCHAR(64),
  lines_summary VARCHAR(1000) NOT NULL DEFAULT '',
  lines_data VARCHAR(2000) NOT NULL DEFAULT ''
);

CREATE TABLE IF NOT EXISTS sales_summary (
  summary_date VARCHAR(32) PRIMARY KEY,
  orders INTEGER NOT NULL DEFAULT 0,
  sales NUMERIC(12,2) NOT NULL DEFAULT 0,
  cancelled_orders INTEGER NOT NULL DEFAULT 0,
  cash_sales NUMERIC(12,2) NOT NULL DEFAULT 0
);
