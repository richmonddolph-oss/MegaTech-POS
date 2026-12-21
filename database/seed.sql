-- MegaTech Nexus Seed Data
USE `MegaTech`;

-- Default Users (Password for all seeded users: admin123)
INSERT INTO `users` (`full_name`, `username`, `email`, `password_hash`, `role`, `phone`) VALUES
('System Administrator', 'admin', 'admin@megatechnexus.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', '+1-555-0100'),
('Marcus Vance', 'manager', 'marcus@megatechnexus.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'manager', '+1-555-0101'),
('Elena Rostova', 'cashier', 'elena@megatechnexus.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'cashier', '+1-555-0102'),
('Devon Brooks', 'tech', 'devon@megatechnexus.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'technician', '+1-555-0103')
ON DUPLICATE KEY UPDATE `username` = `username`;

-- Note: The above bcrypt hash is Laravel's standard hash for 'password'.
-- Our setup.php script will also allow resetting/creating the admin user with 'admin123'.

-- Settings
INSERT INTO `settings` (`setting_key`, `setting_value`) VALUES
('business_name', 'MegaTech Nexus'),
('business_tagline', 'Smartphones • Laptops • Repairs • Pre-Orders'),
('business_phone', '+1 (555) 234-8900'),
('business_email', 'sales@megatechnexus.com'),
('business_address', '420 Innovation Blvd, Suite 100, Tech District'),
('currency_symbol', 'GH₵'),
('tax_rate', '7.5'),
('receipt_footer', 'Thank you for shopping at MegaTech Nexus! Warranty claims require original invoice.')
ON DUPLICATE KEY UPDATE `setting_key` = `setting_key`;

-- Categories
INSERT INTO `categories` (`name`, `slug`, `description`) VALUES
('Smartphones', 'smartphones', 'Flagship and budget smartphones'),
('Laptops', 'laptops', 'Ultrabooks, gaming laptops, and workstations'),
('Tablets', 'tablets', 'iPads, Android tablets, and 2-in-1 devices'),
('Smartwatches', 'smartwatches', 'Fitness trackers and smartwatches'),
('Accessories', 'accessories', 'Chargers, cases, earbuds, cables, and more')
ON DUPLICATE KEY UPDATE `slug` = `slug`;

-- Brands
INSERT INTO `brands` (`name`) VALUES
('Apple'), ('Samsung'), ('Dell'), ('HP'), ('Lenovo'), ('Google'), ('Sony'), ('Anker'), ('Garmin')
ON DUPLICATE KEY UPDATE `name` = `name`;

-- Products
INSERT INTO `products` (`category_id`, `brand_id`, `sku`, `barcode`, `name`, `cost_price`, `selling_price`, `stock_qty`, `min_stock_level`, `warranty_months`, `track_serial`) VALUES
(1, 1, 'MTN-IP16P-256', '195949123456', 'iPhone 16 Pro 256GB Natural Titanium', 899.00, 1099.00, 12, 3, 12, 1),
(1, 2, 'MTN-S24U-512', '887276789012', 'Samsung Galaxy S24 Ultra 512GB', 980.00, 1299.00, 8, 3, 12, 1),
(1, 6, 'MTN-PX9P-128', '840244700012', 'Google Pixel 9 Pro 128GB Obsidian', 720.00, 999.00, 6, 3, 12, 1),
(2, 1, 'MTN-MBA13-M3', '195949222333', 'MacBook Air 13" M3 16GB/512GB', 1050.00, 1299.00, 7, 2, 12, 1),
(2, 3, 'MTN-XPS15-9530', '884116400111', 'Dell XPS 15 Core i7 16GB/1TB OLED', 1320.00, 1699.00, 4, 2, 12, 1),
(2, 5, 'MTN-TPX1C-G12', '197530112233', 'Lenovo ThinkPad X1 Carbon Gen 12', 1250.00, 1599.00, 3, 2, 24, 1),
(3, 1, 'MTN-IPAD-PRO11', '195949333444', 'iPad Pro 11" M4 256GB Wi-Fi', 790.00, 999.00, 9, 3, 12, 1),
(3, 2, 'MTN-TABS9-256', '887276555666', 'Samsung Galaxy Tab S9 256GB', 580.00, 799.00, 5, 2, 12, 1),
(4, 1, 'MTN-AWU2-49', '195949444555', 'Apple Watch Ultra 2 49mm Titanium', 610.00, 799.00, 6, 2, 12, 1),
(4, 9, 'MTN-GMF7P-47', '753759311223', 'Garmin Fenix 7 Pro Solar', 550.00, 749.00, 2, 3, 12, 1),
(5, 1, 'MTN-APP2-USBC', '195949555666', 'AirPods Pro (2nd Gen) USB-C', 165.00, 249.00, 22, 6, 12, 0),
(5, 8, 'MTN-ANK-65W', '194644123456', 'Anker Nano II 65W GaN Charger', 28.00, 49.99, 35, 10, 18, 0),
(5, 7, 'MTN-SNY-XM5', '027242925670', 'Sony WH-1000XM5 Headphones', 240.00, 349.00, 11, 4, 12, 0),
(5, 8, 'MTN-ANK-20K', '194644789012', 'Anker 20,000mAh 87W Power Bank', 35.00, 64.99, 4, 8, 18, 0)
ON DUPLICATE KEY UPDATE `sku` = `sku`;

-- Customers
INSERT INTO `customers` (`full_name`, `phone`, `email`, `address`, `loyalty_points`, `total_spent`) VALUES
('Walk-in Customer', '000-000-0000', NULL, NULL, 0, 0.00),
('Liam Henderson', '+1-555-3011', 'liam.h@example.com', '84 Oak Street, Apt 4B', 240, 2398.00),
('Sophia Chen', '+1-555-3012', 'sophia.chen@example.com', '219 Maple Ave', 130, 1299.00),
('Noah Patel', '+1-555-3013', 'noah.patel@example.com', '15 Tech Park Dr', 90, 899.00)
ON DUPLICATE KEY UPDATE `phone` = `phone`;

-- Suppliers
INSERT INTO `suppliers` (`company_name`, `contact_name`, `phone`, `email`, `address`) VALUES
('Apex Mobile Distribution', 'Rachel Kim', '+1-800-555-0144', 'orders@apexmobile.example', '900 Logistics Way, Chicago'),
('Global Silicon Wholesale', 'David Okafor', '+1-800-555-0188', 'supply@globalsilicon.example', '1200 Port Blvd, Miami'),
('Anker Direct Partner', 'Jessica Wu', '+1-800-555-0199', 'b2b@ankerpartner.example', '450 Harbor St, Seattle')
ON DUPLICATE KEY UPDATE `company_name` = `company_name`;

-- Sample Repairs
INSERT INTO `repairs` (`ticket_number`, `customer_id`, `technician_id`, `device_type`, `device_brand_model`, `serial_imei`, `issue_description`, `estimated_cost`, `deposit_paid`, `status`, `promised_date`) VALUES
('RPR-2026-0001', 2, 4, 'smartphone', 'iPhone 15 Pro Max', '356789101234567', 'Cracked OLED display, touch still responsive', 289.00, 100.00, 'in_repair', DATE_ADD(CURDATE(), INTERVAL 2 DAY)),
('RPR-2026-0002', 3, 4, 'laptop', 'MacBook Pro 14" M2', 'C02X1234MD6R', 'Battery drains rapidly, needs replacement', 199.00, 50.00, 'ready', CURDATE()),
('RPR-2026-0003', 4, 4, 'tablet', 'iPad Air 5th Gen', 'DMPX9876Q1GC', 'USB-C charging port loose / intermittent', 129.00, 0.00, 'diagnosing', DATE_ADD(CURDATE(), INTERVAL 4 DAY))
ON DUPLICATE KEY UPDATE `ticket_number` = `ticket_number`;

-- Sample Pre-Orders
INSERT INTO `preorders` (`preorder_number`, `customer_id`, `product_id`, `item_description`, `quantity`, `unit_price`, `total_amount`, `deposit_paid`, `balance_due`, `expected_date`, `status`, `user_id`) VALUES
('PRE-2026-0001', 2, 1, 'iPhone 16 Pro 256GB Natural Titanium', 1, 1099.00, 1099.00, 300.00, 799.00, DATE_ADD(CURDATE(), INTERVAL 7 DAY), 'ordered', 1),
('PRE-2026-0002', 3, NULL, 'Samsung Galaxy S25 Ultra 1TB (Pre-Release)', 1, 1499.00, 1499.00, 500.00, 999.00, DATE_ADD(CURDATE(), INTERVAL 14 DAY), 'pending', 1)
ON DUPLICATE KEY UPDATE `preorder_number` = `preorder_number`;
