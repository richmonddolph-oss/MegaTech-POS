<?php
/**
 * MegaTech Nexus — Helper Utilities
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function get_settings(): array
{
    static $settings = null;
    if ($settings !== null) {
        return $settings;
    }
    try {
        $rows = get_db()->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
        $settings = [];
        foreach ($rows as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
    } catch (Throwable $e) {
        $settings = [
            'business_name'   => 'MegaTech Nexus',
            'currency_symbol' => 'GH₵',
            'tax_rate'        => '7.5',
            'receipt_footer'  => 'Thank you for shopping at MegaTech Nexus!',
        ];
    }
    return $settings;
}

function setting(string $key, string $default = ''): string
{
    $settings = get_settings();
    return $settings[$key] ?? $default;
}

function money($amount): string
{
    return setting('currency_symbol', 'GH₵') . number_format((float)$amount, 2);
}

function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

function generate_code(string $prefix, string $table, string $column): string
{
    $year = date('Y');
    $stmt = get_db()->prepare("SELECT COUNT(*) FROM `{$table}` WHERE `{$column}` LIKE ?");
    $stmt->execute(["{$prefix}-{$year}-%"]);
    $next = ((int)$stmt->fetchColumn()) + 1;
    return sprintf('%s-%s-%04d', $prefix, $year, $next);
}

function log_activity(?int $userId, string $action, ?string $entityType = null, ?int $entityId = null, ?string $details = null): void
{
    try {
        $stmt = get_db()->prepare(
            'INSERT INTO activity_logs (user_id, action, entity_type, entity_id, details, ip_address) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId,
            $action,
            $entityType,
            $entityId,
            $details,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (Throwable $e) {
        // Non-blocking audit log
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(?string $token): bool
{
    return !empty($_SESSION['csrf_token']) && is_string($token) && hash_equals($_SESSION['csrf_token'], $token);
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function redirect(string $path): void
{
    if (headers_sent()) {
        echo '<script>window.location.href=' . json_encode($path) . ';</script>';
        echo '<noscript><meta http-equiv="refresh" content="0;url=' . e($path) . '"></noscript>';
        exit;
    }
    if (ob_get_level() > 0) {
        ob_end_clean();
    }
    header("Location: {$path}");
    exit;
}

function status_badge_class(string $status): string
{
    return match ($status) {
        'paid', 'received', 'delivered', 'fulfilled', 'active' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        'ready', 'arrived', 'ordered' => 'bg-blue-50 text-blue-700 border-blue-200',
        'in_repair', 'diagnosing', 'partial' => 'bg-amber-50 text-amber-700 border-amber-200',
        'waiting_parts', 'pending' => 'bg-slate-100 text-slate-700 border-slate-200',
        'cancelled', 'refunded' => 'bg-rose-50 text-rose-700 border-rose-200',
        default => 'bg-slate-100 text-slate-700 border-slate-200',
    };
}
