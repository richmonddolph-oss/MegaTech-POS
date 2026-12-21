<?php
/**
 * CLI/Browser migration script for MegaTech database.
 */
require_once __DIR__ . '/../config/database.php';

try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%s;charset=%s', DB_HOST, DB_PORT, DB_CHARSET),
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo->exec('USE `' . DB_NAME . '`');

    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $tables = ['activity_logs', 'preorders', 'repairs', 'purchase_items', 'purchases', 'sale_items', 'sales', 'suppliers', 'customers', 'products', 'brands', 'categories', 'settings', 'users'];
    foreach ($tables as $t) {
        $pdo->exec("DROP TABLE IF EXISTS `{$t}`");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

    $pdo->exec(file_get_contents(__DIR__ . '/schema.sql'));
    $pdo->exec(file_get_contents(__DIR__ . '/seed.sql'));

    $pdo->exec('USE `' . DB_NAME . '`');
    $hash = password_hash('admin123', PASSWORD_DEFAULT);
    $pdo->prepare('UPDATE users SET password_hash = ?')->execute([$hash]);

    $count = $pdo->query('SHOW TABLES')->rowCount();
    echo "MIGRATION_OK: database=" . DB_NAME . " tables={$count}\n";
} catch (Throwable $e) {
    fwrite(STDERR, "MIGRATION_ERROR: " . $e->getMessage() . "\n");
    exit(1);
}
