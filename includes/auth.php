<?php
/**
 * MegaTech Nexus — Authentication & RBAC
 */

require_once __DIR__ . '/helpers.php';

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    static $user = null;
    if ($user !== null) {
        return $user;
    }
    try {
        $stmt = get_db()->prepare('SELECT id, full_name, username, email, role, phone, is_active FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$_SESSION['user_id']]);
        $row = $stmt->fetch();
        if (!$row || !(int)$row['is_active']) {
            session_destroy();
            return null;
        }
        $user = $row;
        return $user;
    } catch (Throwable $e) {
        return null;
    }
}

function require_auth(): array
{
    $user = current_user();
    if (!$user) {
        redirect('login.php');
    }
    return $user;
}

function require_role(array $roles): array
{
    $user = require_auth();
    if (!in_array($user['role'], $roles, true)) {
        flash('error', 'You do not have permission to access that page.');
        redirect('index.php');
    }
    return $user;
}

function login_user(string $username, string $password): bool
{
    $stmt = get_db()->prepare('SELECT * FROM users WHERE (username = ? OR email = ?) AND is_active = 1 LIMIT 1');
    $stmt->execute([$username, $username]);
    $user = $stmt->fetch();
    if (!$user || !password_verify($password, $user['password_hash'])) {
        return false;
    }
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['user_role'] = $user['role'];

    get_db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);
    log_activity((int)$user['id'], 'login', 'user', (int)$user['id'], 'User logged in');
    return true;
}

function logout_user(): void
{
    if (!empty($_SESSION['user_id'])) {
        log_activity((int)$_SESSION['user_id'], 'logout', 'user', (int)$_SESSION['user_id'], 'User logged out');
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}
