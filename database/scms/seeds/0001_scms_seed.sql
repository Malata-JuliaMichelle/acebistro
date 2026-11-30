-- Ace Bistro SCMS Demo Reference Seed Data (PostgreSQL 16+)
-- Master records (settings, categories, units, payment methods, suppliers, ingredients, menu items, recipes)
-- with stock, orders, and transactions starting at zero.
-- Demo staff accounts are created by Gfh\Core\Scms\ScmsDemoSeeder with random one-time passwords.

INSERT INTO setting (setting_key, setting_value) VALUES ('business_name', 'Ace Bistro') ON CONFLICT (setting_key) DO NOTHING;
INSERT INTO setting (setting_key, setting_value) VALUES ('contact_number', '0917 555 0142') ON CONFLICT (setting_key) DO NOTHING;
INSERT INTO setting (setting_key, setting_value) VALUES ('address', '12 Rizal Street, Talisay City, Negros Occidental') ON CONFLICT (setting_key) DO NOTHING;
INSERT INTO setting (setting_key, setting_value) VALUES ('default_near_expiry_days', '3') ON CONFLICT (setting_key) DO NOTHING;
INSERT INTO setting (setting_key, setting_value) VALUES ('safety_stock_days', '1') ON CONFLICT (setting_key) DO NOTHING;
INSERT INTO setting (setting_key, setting_value) VALUES ('critical_threshold_pct', '50') ON CONFLICT (setting_key) DO NOTHING;
INSERT INTO setting (setting_key, setting_value) VALUES ('well_stocked_multiple', '2') ON CONFLICT (setting_key) DO NOTHING;

INSERT INTO category (category_id, kind, name) VALUES ('CAT-I1', 'ingredient', 'Meat & Seafood') ON CONFLICT (category_id) DO NOTHING;
INSERT INTO category (category_id, kind, name) VALUES ('CAT-I2', 'ingredient', 'Dairy & Eggs') ON CONFLICT (category_id) DO NOTHING;
INSERT INTO category (category_id, kind, name) VALUES ('CAT-I3', 'ingredient', 'Produce') ON CONFLICT (category_id) DO NOTHING;
INSERT INTO category (category_id, kind, name) VALUES ('CAT-I4', 'ingredient', 'Dry Goods & Condiments') ON CONFLICT (category_id) DO NOTHING;
INSERT INTO category (category_id, kind, name) VALUES ('CAT-I5', 'ingredient', 'Beverages') ON CONFLICT (category_id) DO NOTHING;
INSERT INTO category (category_id, kind, name) VALUES ('CAT-M1', 'menu', 'Rice Meals') ON CONFLICT (category_id) DO NOTHING;
INSERT INTO category (category_id, kind, name) VALUES ('CAT-M2', 'menu', 'Snacks & Noodles') ON CONFLICT (category_id) DO NOTHING;
INSERT INTO category (category_id, kind, name) VALUES ('CAT-M3', 'menu', 'Beverages') ON CONFLICT (category_id) DO NOTHING;
INSERT INTO category (category_id, kind, name) VALUES ('CAT-M4', 'menu', 'Desserts') ON CONFLICT (category_id) DO NOTHING;

INSERT INTO unit (unit_id, name, description) VALUES ('UNT-1', 'kg', 'Kilogram') ON CONFLICT (unit_id) DO NOTHING;
INSERT INTO unit (unit_id, name, description) VALUES ('UNT-2', 'L', 'Litre') ON CONFLICT (unit_id) DO NOTHING;
INSERT INTO unit (unit_id, name, description) VALUES ('UNT-3', 'tray (30 pcs)', 'Egg tray, 30 pieces') ON CONFLICT (unit_id) DO NOTHING;
INSERT INTO unit (unit_id, name, description) VALUES ('UNT-4', 'bottles', 'Bottled drinks, counted one by one') ON CONFLICT (unit_id) DO NOTHING;
INSERT INTO unit (unit_id, name, description) VALUES ('UNT-5', 'pc', 'Single piece, used in recipes (1 egg = 1/30 tray)') ON CONFLICT (unit_id) DO NOTHING;

INSERT INTO payment_method (payment_id, method_name, label) VALUES ('PAY-1', 'Cash', 'Cash') ON CONFLICT (payment_id) DO NOTHING;
INSERT INTO payment_method (payment_id, method_name, label) VALUES ('PAY-2', 'Other', 'E-wallet') ON CONFLICT (payment_id) DO NOTHING;

-- 5 Suppliers
INSERT INTO supplier (supplier_id, name, contact, phone, email, address, lead_time_days, notes) VALUES ('SUP-01', 'Mercado Fresh Meats', 'Rudy Alcantara', '0917 555 0101', 'sales@mercadofresh.example', 'Public Market, Stall 14', 1, 'Fresh pork, beef and chicken deliveries every morning.') ON CONFLICT (supplier_id) DO NOTHING;
INSERT INTO supplier (supplier_id, name, contact, phone, email, address, lead_time_days, notes) VALUES ('SUP-02', 'Blue Harbor Seafood', 'Nena Gatchalian', '0917 555 0102', 'orders@blueharbor.example', 'Fish Port Complex, Unit 6', 1, 'Milkfish and shrimp caught daily.') ON CONFLICT (supplier_id) DO NOTHING;
INSERT INTO supplier (supplier_id, name, contact, phone, email, address, lead_time_days, notes) VALUES ('SUP-03', 'Green Valley Produce', 'Edwin Bautista', '0917 555 0103', 'edwin@greenvalley.example', 'Farmers Terminal, Row C', 1, 'Vegetables and farm eggs.') ON CONFLICT (supplier_id) DO NOTHING;
INSERT INTO supplier (supplier_id, name, contact, phone, email, address, lead_time_days, notes) VALUES ('SUP-04', 'Golden Grain Trading', 'Maribel Tan', '0917 555 0104', 'orders@goldengrain.example', 'Warehouse 3, Industrial Road', 2, 'Rice, flour, noodles, cooking oil and dry condiments.') ON CONFLICT (supplier_id) DO NOTHING;
INSERT INTO supplier (supplier_id, name, contact, phone, email, address, lead_time_days, notes) VALUES ('SUP-05', 'Metro Beverage & Dairy Distributors', 'Allan Soriano', '0917 555 0105', 'accounts@metrobev.example', 'Distribution Center, Bay 2', 3, 'Dairy, coffee beans and bottled drinks.') ON CONFLICT (supplier_id) DO NOTHING;

-- 25 Ingredients & Supplier Price Links
INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-01', 'Chicken breast', 'Meat & Seafood', 'kg', 21, 3, 'SUP-01', 215) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-01', 'ING-01', 215, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-02', 'Pork belly', 'Meat & Seafood', 'kg', 7.5, 3, 'SUP-01', 330) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-01', 'ING-02', 330, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-03', 'Ground beef', 'Meat & Seafood', 'kg', 12, 3, 'SUP-01', 380) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-01', 'ING-03', 380, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-04', 'Bangus (milkfish)', 'Meat & Seafood', 'kg', 5, 3, 'SUP-02', 190) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-02', 'ING-04', 190, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-05', 'Shrimp', 'Meat & Seafood', 'kg', 1.5, 3, 'SUP-02', 420) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-02', 'ING-05', 420, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-06', 'Eggs', 'Dairy & Eggs', 'tray (30 pcs)', 7, 5, 'SUP-03', 264) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-03', 'ING-06', 264, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-05', 'ING-06', 285, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-07', 'Fresh milk', 'Dairy & Eggs', 'L', 11, 3, 'SUP-05', 95) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-05', 'ING-07', 95, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-08', 'Butter', 'Dairy & Eggs', 'kg', 1, 5, 'SUP-05', 520) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-05', 'ING-08', 520, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-09', 'Cheese', 'Dairy & Eggs', 'kg', 2.5, 5, 'SUP-05', 420) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-05', 'ING-09', 420, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-10', 'Onion', 'Produce', 'kg', 5, 3, 'SUP-03', 90) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-03', 'ING-10', 90, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-04', 'ING-10', 100, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-11', 'Garlic', 'Produce', 'kg', 2, 3, 'SUP-03', 160) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-03', 'ING-11', 160, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-04', 'ING-11', 168, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-12', 'Tomato', 'Produce', 'kg', 2, 3, 'SUP-03', 70) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-03', 'ING-12', 70, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-13', 'Cabbage', 'Produce', 'kg', 2, 3, 'SUP-03', 65) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-03', 'ING-13', 65, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-14', 'Potato', 'Produce', 'kg', 15, 5, 'SUP-03', 85) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-03', 'ING-14', 85, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-15', 'Rice', 'Dry Goods & Condiments', 'kg', 65, 14, 'SUP-04', 56) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-04', 'ING-15', 56, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-16', 'All-purpose flour', 'Dry Goods & Condiments', 'kg', 4, 14, 'SUP-04', 48) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-04', 'ING-16', 48, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-17', 'Pancit canton noodles', 'Dry Goods & Condiments', 'kg', 5, 14, 'SUP-04', 120) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-04', 'ING-17', 120, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-18', 'Cooking oil', 'Dry Goods & Condiments', 'L', 20, 14, 'SUP-04', 98) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-04', 'ING-18', 98, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-05', 'ING-18', 104, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-19', 'Soy sauce', 'Dry Goods & Condiments', 'L', 4, 14, 'SUP-04', 60) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-04', 'ING-19', 60, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-20', 'Vinegar', 'Dry Goods & Condiments', 'L', 2.5, 14, 'SUP-04', 45) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-04', 'ING-20', 45, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-21', 'Salt', 'Dry Goods & Condiments', 'kg', 0.5, 14, 'SUP-04', 25) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-04', 'ING-21', 25, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-22', 'Sugar', 'Dry Goods & Condiments', 'kg', 2, 14, 'SUP-04', 75) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-04', 'ING-22', 75, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-05', 'ING-22', 78, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-23', 'Coffee beans', 'Beverages', 'kg', 1.5, 14, 'SUP-05', 480) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-05', 'ING-23', 480, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-24', 'Cola (355 ml bottle)', 'Beverages', 'bottles', 66, 14, 'SUP-05', 18) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-05', 'ING-24', 18, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

INSERT INTO ingredient (ingredient_id, name, category, unit, reorder_level, near_expiry_days, preferred_supplier_id, unit_cost) VALUES ('ING-25', 'Bottled water (500 ml)', 'Beverages', 'bottles', 48, 14, 'SUP-05', 9) ON CONFLICT (ingredient_id) DO NOTHING;
INSERT INTO supplier_item (supplier_id, ingredient_id, unit_price, effective_date) VALUES ('SUP-05', 'ING-25', 9, '2026-10-25') ON CONFLICT (supplier_id, ingredient_id) DO NOTHING;

-- 15 Menu Items & Recipes
INSERT INTO menu_item (item_id, name, category, price, prep_minutes, image_path) VALUES ('MNU-01', 'Chicken Adobo Rice Meal', 'Rice Meals', 120, 12, 'assets/img/dishes/mnu-01.svg') ON CONFLICT (item_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-01', 'ING-01', 0.18, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-01', 'ING-19', 0.03, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-01', 'ING-20', 0.02, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-01', 'ING-11', 0.01, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-01', 'ING-10', 0.02, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-01', 'ING-18', 0.02, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-01', 'ING-15', 0.20, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;

INSERT INTO menu_item (item_id, name, category, price, prep_minutes, image_path) VALUES ('MNU-02', 'Pork Sisig Rice Meal', 'Rice Meals', 140, 15, 'assets/img/dishes/mnu-02.svg') ON CONFLICT (item_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-02', 'ING-02', 0.20, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-02', 'ING-10', 0.05, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-02', 'ING-06', 0.0333, '= 1 egg (1 egg = 1/30 tray)') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-02', 'ING-18', 0.02, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-02', 'ING-21', 0.002, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-02', 'ING-15', 0.20, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;

INSERT INTO menu_item (item_id, name, category, price, prep_minutes, image_path) VALUES ('MNU-03', 'Beef Tapsilog', 'Rice Meals', 135, 12, 'assets/img/dishes/mnu-03.svg') ON CONFLICT (item_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-03', 'ING-03', 0.15, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-03', 'ING-06', 0.0333, '= 1 egg (1 egg = 1/30 tray)') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-03', 'ING-11', 0.01, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-03', 'ING-19', 0.02, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-03', 'ING-20', 0.01, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-03', 'ING-18', 0.03, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-03', 'ING-15', 0.20, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;

INSERT INTO menu_item (item_id, name, category, price, prep_minutes, image_path) VALUES ('MNU-04', 'Fried Bangus Rice Meal', 'Rice Meals', 150, 15, 'assets/img/dishes/mnu-04.svg') ON CONFLICT (item_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-04', 'ING-04', 0.25, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-04', 'ING-18', 0.05, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-04', 'ING-15', 0.20, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-04', 'ING-20', 0.02, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-04', 'ING-11', 0.01, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;

INSERT INTO menu_item (item_id, name, category, price, prep_minutes, image_path) VALUES ('MNU-05', 'Garlic Butter Shrimp Rice Meal', 'Rice Meals', 220, 12, 'assets/img/dishes/mnu-05.svg') ON CONFLICT (item_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-05', 'ING-05', 0.15, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-05', 'ING-08', 0.03, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-05', 'ING-11', 0.02, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-05', 'ING-18', 0.02, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-05', 'ING-15', 0.20, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;

INSERT INTO menu_item (item_id, name, category, price, prep_minutes, image_path) VALUES ('MNU-06', 'Fried Chicken Rice Meal', 'Rice Meals', 130, 15, 'assets/img/dishes/mnu-06.svg') ON CONFLICT (item_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-06', 'ING-01', 0.25, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-06', 'ING-16', 0.05, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-06', 'ING-06', 0.0333, '= 1 egg (1 egg = 1/30 tray)') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-06', 'ING-18', 0.10, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-06', 'ING-15', 0.20, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-06', 'ING-21', 0.003, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;

INSERT INTO menu_item (item_id, name, category, price, prep_minutes, image_path) VALUES ('MNU-07', 'Beef Giniling Rice Meal', 'Rice Meals', 125, 12, 'assets/img/dishes/mnu-07.svg') ON CONFLICT (item_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-07', 'ING-03', 0.12, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-07', 'ING-14', 0.08, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-07', 'ING-12', 0.05, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-07', 'ING-10', 0.03, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-07', 'ING-11', 0.01, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-07', 'ING-15', 0.20, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;

INSERT INTO menu_item (item_id, name, category, price, prep_minutes, image_path) VALUES ('MNU-08', 'Pancit Canton', 'Snacks & Noodles', 110, 10, 'assets/img/dishes/mnu-08.svg') ON CONFLICT (item_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-08', 'ING-17', 0.12, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-08', 'ING-01', 0.05, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-08', 'ING-13', 0.06, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-08', 'ING-10', 0.02, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-08', 'ING-11', 0.01, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-08', 'ING-19', 0.02, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-08', 'ING-18', 0.02, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;

INSERT INTO menu_item (item_id, name, category, price, prep_minutes, image_path) VALUES ('MNU-09', 'Cheeseburger with Fries', 'Snacks & Noodles', 165, 12, 'assets/img/dishes/mnu-09.svg') ON CONFLICT (item_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-09', 'ING-03', 0.15, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-09', 'ING-16', 0.03, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-09', 'ING-09', 0.03, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-09', 'ING-06', 0.0333, '= 1 egg (1 egg = 1/30 tray)') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-09', 'ING-14', 0.20, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-09', 'ING-18', 0.10, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;

INSERT INTO menu_item (item_id, name, category, price, prep_minutes, image_path) VALUES ('MNU-10', 'French Fries', 'Snacks & Noodles', 80, 8, 'assets/img/dishes/mnu-10.svg') ON CONFLICT (item_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-10', 'ING-14', 0.25, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-10', 'ING-18', 0.10, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-10', 'ING-21', 0.002, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;

INSERT INTO menu_item (item_id, name, category, price, prep_minutes, image_path) VALUES ('MNU-11', 'Cheese Omelette', 'Snacks & Noodles', 95, 8, 'assets/img/dishes/mnu-11.svg') ON CONFLICT (item_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-11', 'ING-06', 0.10, '= 3 eggs (1 egg = 1/30 tray)') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-11', 'ING-09', 0.03, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-11', 'ING-08', 0.01, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-11', 'ING-12', 0.03, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-11', 'ING-10', 0.02, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;

INSERT INTO menu_item (item_id, name, category, price, prep_minutes, image_path) VALUES ('MNU-12', 'Iced Coffee', 'Beverages', 85, 4, 'assets/img/dishes/mnu-12.svg') ON CONFLICT (item_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-12', 'ING-23', 0.02, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-12', 'ING-07', 0.12, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-12', 'ING-22', 0.02, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;

INSERT INTO menu_item (item_id, name, category, price, prep_minutes, image_path) VALUES ('MNU-13', 'Cola', 'Beverages', 40, 1, 'assets/img/dishes/mnu-13.svg') ON CONFLICT (item_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-13', 'ING-24', 1.00, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;

INSERT INTO menu_item (item_id, name, category, price, prep_minutes, image_path) VALUES ('MNU-14', 'Bottled Water', 'Beverages', 25, 1, 'assets/img/dishes/mnu-14.svg') ON CONFLICT (item_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-14', 'ING-25', 1.00, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;

INSERT INTO menu_item (item_id, name, category, price, prep_minutes, image_path) VALUES ('MNU-15', 'Leche Flan', 'Desserts', 80, 3, 'assets/img/dishes/mnu-15.svg') ON CONFLICT (item_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-15', 'ING-06', 0.0667, '= 2 eggs (1 egg = 1/30 tray)') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-15', 'ING-07', 0.15, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
INSERT INTO recipe_item (item_id, ingredient_id, quantity_used, note) VALUES ('MNU-15', 'ING-22', 0.06, '') ON CONFLICT (item_id, ingredient_id) DO NOTHING;
