<?php
/**
 * Idempotent migration for SMS Integration module.
 * Creates sms_templates and sms_logs tables and seeds default templates.
 */
require_once __DIR__ . '/../config/database.php';

$db = get_db();

$db->exec("
CREATE TABLE IF NOT EXISTS `sms_templates` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(60) NOT NULL UNIQUE,
  `name` VARCHAR(120) NOT NULL,
  `body` TEXT NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
");

$db->exec("
CREATE TABLE IF NOT EXISTS `sms_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `recipient` VARCHAR(30) NOT NULL,
  `sender_id` VARCHAR(20) DEFAULT NULL,
  `provider` VARCHAR(30) NOT NULL DEFAULT 'log',
  `template_slug` VARCHAR(60) DEFAULT NULL,
  `message` TEXT NOT NULL,
  `entity_type` VARCHAR(40) DEFAULT NULL,
  `entity_id` INT UNSIGNED DEFAULT NULL,
  `status` ENUM('queued','sent','delivered','failed') NOT NULL DEFAULT 'queued',
  `provider_ref` VARCHAR(100) DEFAULT NULL,
  `delivery_report` VARCHAR(255) DEFAULT NULL,
  `attempts` INT UNSIGNED NOT NULL DEFAULT 1,
  `credits_used` INT UNSIGNED NOT NULL DEFAULT 1,
  `error_message` TEXT DEFAULT NULL,
  `sent_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_sms_logs_status` (`status`),
  INDEX `idx_sms_logs_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
");

$defaults = [
    [
        'slug' => 'sales_receipt',
        'name' => 'Automatic Sales Receipt',
        'body' => 'Thank you for shopping at {business_name}! Receipt #{invoice_number} Total: {amount}. We appreciate your business.',
    ],
    [
        'slug' => 'payment_confirmation',
        'name' => 'Payment Confirmation',
        'body' => 'Hello {customer_name}, we have received your payment of {amount} ({reference}). Thank you for choosing {business_name}.',
    ],
    [
        'slug' => 'repair_update',
        'name' => 'Repair Status Notification',
        'body' => 'Hello {customer_name}, your {device} (Ticket {ticket_number}) status is now: {status}. Contact {business_phone} for enquiries.',
    ],
    [
        'slug' => 'preorder_update',
        'name' => 'Pre-Order Notification',
        'body' => 'Hello {customer_name}, update on your pre-order {preorder_number} ({item}): status is now {status}. Balance due: {balance}.',
    ],
    [
        'slug' => 'payment_reminder',
        'name' => 'Payment Reminder',
        'body' => 'Friendly reminder from {business_name}: you have an outstanding balance of {amount} for {reference}. Thank you.',
    ],
];

$stmt = $db->prepare('INSERT IGNORE INTO sms_templates (slug, name, body, is_active) VALUES (?, ?, ?, 1)');
foreach ($defaults as $tpl) {
    $stmt->execute([$tpl['slug'], $tpl['name'], $tpl['body']]);
}

if (PHP_SAPI === 'cli') {
    echo "SMS integration migration complete.\n";
}
