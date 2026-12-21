<?php
/**
 * Idempotent migration for extended Repair Management module.
 * Run once via CLI: php database/migrate_repairs.php
 */
require_once __DIR__ . '/../config/database.php';

$db = get_db();

function add_column_if_missing(PDO $db, string $table, string $column, string $definition): void
{
    $stmt = $db->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    $stmt->execute([$table, $column]);
    if ((int)$stmt->fetchColumn() === 0) {
        $db->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
        echo "Added column {$table}.{$column}\n";
    }
}

add_column_if_missing($db, 'repairs', 'device_color', "VARCHAR(60) DEFAULT NULL AFTER `device_brand_model`");
add_column_if_missing($db, 'repairs', 'device_passcode', "VARCHAR(60) DEFAULT NULL AFTER `serial_imei`");
add_column_if_missing($db, 'repairs', 'accessories_received', "VARCHAR(255) DEFAULT NULL AFTER `device_passcode`");
add_column_if_missing($db, 'repairs', 'condition_notes', "TEXT DEFAULT NULL AFTER `accessories_received`");
add_column_if_missing($db, 'repairs', 'labour_charge', "DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `estimated_cost`");
add_column_if_missing($db, 'repairs', 'parts_total', "DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `labour_charge`");
add_column_if_missing($db, 'repairs', 'quoted_amount', "DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `parts_total`");
add_column_if_missing($db, 'repairs', 'approval_status', "ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending' AFTER `quoted_amount`");
add_column_if_missing($db, 'repairs', 'approved_at', "DATETIME DEFAULT NULL AFTER `approval_status`");
add_column_if_missing($db, 'repairs', 'approval_notes', "TEXT DEFAULT NULL AFTER `approved_at`");
add_column_if_missing($db, 'repairs', 'amount_paid', "DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `deposit_paid`");
add_column_if_missing($db, 'repairs', 'warranty_expires_at', "DATE DEFAULT NULL AFTER `warranty_days`");

$db->exec("
CREATE TABLE IF NOT EXISTS `repair_photos` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `repair_id` INT UNSIGNED NOT NULL,
  `file_path` VARCHAR(255) NOT NULL,
  `caption` VARCHAR(160) DEFAULT NULL,
  `uploaded_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_repair_photos_repair` (`repair_id`),
  CONSTRAINT `fk_repair_photos_repair` FOREIGN KEY (`repair_id`) REFERENCES `repairs`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_repair_photos_user` FOREIGN KEY (`uploaded_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
");

$db->exec("
CREATE TABLE IF NOT EXISTS `repair_parts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `repair_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED DEFAULT NULL,
  `part_name` VARCHAR(180) NOT NULL,
  `quantity` INT NOT NULL DEFAULT 1,
  `unit_cost` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `unit_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `line_total` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_repair_parts_repair` (`repair_id`),
  CONSTRAINT `fk_repair_parts_repair` FOREIGN KEY (`repair_id`) REFERENCES `repairs`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_repair_parts_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
");

$db->exec("
CREATE TABLE IF NOT EXISTS `repair_payments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `repair_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `payment_method` ENUM('cash','card','bank_transfer','mobile_money') NOT NULL DEFAULT 'cash',
  `reference` VARCHAR(80) DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_repair_payments_repair` (`repair_id`),
  CONSTRAINT `fk_repair_payments_repair` FOREIGN KEY (`repair_id`) REFERENCES `repairs`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_repair_payments_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
");

$db->exec("
CREATE TABLE IF NOT EXISTS `repair_notifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `repair_id` INT UNSIGNED NOT NULL,
  `channel` ENUM('sms','note') NOT NULL DEFAULT 'sms',
  `message` TEXT NOT NULL,
  `status` VARCHAR(40) NOT NULL DEFAULT 'sent',
  `sent_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_repair_notif_repair` (`repair_id`),
  CONSTRAINT `fk_repair_notif_repair` FOREIGN KEY (`repair_id`) REFERENCES `repairs`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_repair_notif_user` FOREIGN KEY (`sent_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
");

echo "Repair management migration complete.\n";
