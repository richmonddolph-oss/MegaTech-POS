<?php
$pageTitle = 'Audit Logs & Activity Tracking';
require_once __DIR__ . '/includes/auth.php';
$currentUser = require_role(['admin', 'manager']);

$db = get_db();

// Filters
$q          = trim($_GET['q'] ?? '');
$userId     = isset($_GET['user_id']) && $_GET['user_id'] !== '' ? (int)$_GET['user_id'] : null;
$action     = trim($_GET['action'] ?? '');
$entityType = trim($_GET['entity_type'] ?? '');
$dateFrom   = trim($_GET['date_from'] ?? '');
$dateTo     = trim($_GET['date_to'] ?? '');
$page       = max(1, (int)($_GET['page'] ?? 1));
$perPage    = 50;

$where  = [];
$params = [];

if ($q !== '') {
    $where[] = '(l.action LIKE ? OR l.details LIKE ? OR l.entity_type LIKE ? OR l.ip_address LIKE ? OR u.full_name LIKE ? OR u.username LIKE ?)';
    $like = "%{$q}%";
    array_push($params, $like, $like, $like, $like, $like, $like);
}
if ($userId !== null) {
    $where[] = 'l.user_id = ?';
    $params[] = $userId;
}
if ($action !== '') {
    $where[] = 'l.action = ?';
    $params[] = $action;
}
if ($entityType !== '') {
    $where[] = 'l.entity_type = ?';
    $params[] = $entityType;
}
if ($dateFrom !== '') {
    $where[] = 'DATE(l.created_at) >= ?';
    $params[] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = 'DATE(l.created_at) <= ?';
    $params[] = $dateTo;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

// CSV Export
if (($_GET['export'] ?? '') === 'csv') {
    $sql = "SELECT l.id, l.created_at, u.full_name, u.username, u.role, l.action, l.entity_type, l.entity_id, l.details, l.ip_address
            FROM activity_logs l
            LEFT JOIN users u ON u.id = l.user_id
            {$whereSql}
            ORDER BY l.created_at DESC, l.id DESC
            LIMIT 5000";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="audit_logs_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID', 'Timestamp', 'User', 'Username', 'Role', 'Action', 'Entity Type', 'Entity ID', 'Details', 'IP Address']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['id'],
            $r['created_at'],
            $r['full_name'] ?? 'System',
            $r['username'] ?? '',
            $r['role'] ?? '',
            $r['action'],
            $r['entity_type'] ?? '',
            $r['entity_id'] ?? '',
            $r['details'] ?? '',
            $r['ip_address'] ?? '',
        ]);
    }
    fclose($out);
    exit;
}

require_once __DIR__ . '/includes/header.php';

// KPI stats
$totalLogs = (int)$db->query('SELECT COUNT(*) FROM activity_logs')->fetchColumn();
$todayLogs = (int)$db->query('SELECT COUNT(*) FROM activity_logs WHERE DATE(created_at) = CURDATE()')->fetchColumn();
$activeUsers24h = (int)$db->query('SELECT COUNT(DISTINCT user_id) FROM activity_logs WHERE user_id IS NOT NULL AND created_at >= NOW() - INTERVAL 24 HOUR')->fetchColumn();
$authEventsToday = (int)$db->query("SELECT COUNT(*) FROM activity_logs WHERE DATE(created_at) = CURDATE() AND action IN ('login','logout')")->fetchColumn();

// Filter dropdown options
$usersList = $db->query('SELECT id, full_name, username FROM users ORDER BY full_name ASC')->fetchAll();
$actionsList = $db->query('SELECT DISTINCT action FROM activity_logs ORDER BY action ASC')->fetchAll(PDO::FETCH_COLUMN);
$entitiesList = $db->query('SELECT DISTINCT entity_type FROM activity_logs WHERE entity_type IS NOT NULL AND entity_type != "" ORDER BY entity_type ASC')->fetchAll(PDO::FETCH_COLUMN);

// Pagination count
$countStmt = $db->prepare("SELECT COUNT(*) FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id {$whereSql}");
$countStmt->execute($params);
$filteredTotal = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($filteredTotal / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$sql = "SELECT l.id, l.user_id, l.action, l.entity_type, l.entity_id, l.details, l.ip_address, l.created_at,
               u.full_name, u.username, u.role
        FROM activity_logs l
        LEFT JOIN users u ON u.id = l.user_id
        {$whereSql}
        ORDER BY l.created_at DESC, l.id DESC
        LIMIT {$perPage} OFFSET {$offset}";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

function action_badge_class(string $action): string
{
    return match (true) {
        str_contains($action, 'login') => 'bg-cyan-50 text-cyan-700 border-cyan-200',
        str_contains($action, 'logout') => 'bg-slate-100 text-slate-600 border-slate-200',
        str_contains($action, 'refund'), str_contains($action, 'failed'), str_contains($action, 'delete') => 'bg-rose-50 text-rose-700 border-rose-200',
        str_contains($action, 'created'), str_contains($action, 'received') => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        str_contains($action, 'updated'), str_contains($action, 'adjusted') => 'bg-amber-50 text-amber-700 border-amber-200',
        str_contains($action, 'sms') => 'bg-indigo-50 text-indigo-700 border-indigo-200',
        default => 'bg-slate-100 text-slate-700 border-slate-200',
    };
}

$baseQuery = $_GET;
unset($baseQuery['page'], $baseQuery['export']);
$exportUrl = 'audit_logs.php?' . http_build_query(array_merge($baseQuery, ['export' => 'csv']));
?>

<!-- KPI Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
  <div class="rounded-2xl bg-gradient-to-br from-indigo-500 to-blue-600 p-5 text-white shadow-md shadow-indigo-500/20 hover:-translate-y-0.5 transition">
    <div class="text-xs font-semibold uppercase tracking-wider text-indigo-100">Total Events</div>
    <div class="text-2xl font-extrabold mt-2"><?= number_format($totalLogs) ?></div>
    <div class="text-xs text-indigo-100 mt-1">All recorded activity</div>
  </div>
  <div class="rounded-2xl bg-gradient-to-br from-cyan-500 to-teal-500 p-5 text-white shadow-md shadow-cyan-500/20 hover:-translate-y-0.5 transition">
    <div class="text-xs font-semibold uppercase tracking-wider text-cyan-100">Today's Activity</div>
    <div class="text-2xl font-extrabold mt-2"><?= number_format($todayLogs) ?></div>
    <div class="text-xs text-cyan-100 mt-1"><?= e(date('M j, Y')) ?></div>
  </div>
  <div class="rounded-2xl bg-gradient-to-br from-emerald-500 to-green-600 p-5 text-white shadow-md shadow-emerald-500/20 hover:-translate-y-0.5 transition">
    <div class="text-xs font-semibold uppercase tracking-wider text-emerald-100">Active Users (24h)</div>
    <div class="text-2xl font-extrabold mt-2"><?= number_format($activeUsers24h) ?></div>
    <div class="text-xs text-emerald-100 mt-1">Distinct staff accounts</div>
  </div>
  <div class="rounded-2xl bg-gradient-to-br from-violet-500 to-purple-600 p-5 text-white shadow-md shadow-purple-500/20 hover:-translate-y-0.5 transition">
    <div class="text-xs font-semibold uppercase tracking-wider text-violet-100">Auth Events Today</div>
    <div class="text-2xl font-extrabold mt-2"><?= number_format($authEventsToday) ?></div>
    <div class="text-xs text-violet-100 mt-1">Logins &amp; logouts</div>
  </div>
</div>

<!-- Filter Bar -->
<div class="rounded-2xl bg-gradient-to-r from-indigo-600 via-cyan-600 to-teal-500 shadow-md shadow-cyan-500/15 p-5 mb-6">
  <form method="get" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
    <div class="lg:col-span-2">
      <label class="block text-xs font-semibold text-cyan-100 mb-1">Search</label>
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Action, details, user, IP..."
             class="w-full px-3 py-2 rounded-xl border-0 bg-white text-sm text-slate-900 shadow-sm focus:outline-none focus:ring-2 focus:ring-white/60">
    </div>
    <div>
      <label class="block text-xs font-semibold text-cyan-100 mb-1">User</label>
      <select name="user_id" class="w-full px-3 py-2 rounded-xl border-0 bg-white text-sm text-slate-800 shadow-sm">
        <option value="">All Users</option>
        <?php foreach ($usersList as $u): ?>
          <option value="<?= (int)$u['id'] ?>" <?= $userId === (int)$u['id'] ? 'selected' : '' ?>>
            <?= e($u['full_name']) ?> (<?= e($u['username']) ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="block text-xs font-semibold text-cyan-100 mb-1">Action</label>
      <select name="action" class="w-full px-3 py-2 rounded-xl border-0 bg-white text-sm text-slate-800 shadow-sm">
        <option value="">All Actions</option>
        <?php foreach ($actionsList as $act): ?>
          <option value="<?= e($act) ?>" <?= $action === $act ? 'selected' : '' ?>><?= e($act) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="block text-xs font-semibold text-cyan-100 mb-1">Entity</label>
      <select name="entity_type" class="w-full px-3 py-2 rounded-xl border-0 bg-white text-sm text-slate-800 shadow-sm">
        <option value="">All Entities</option>
        <?php foreach ($entitiesList as $ent): ?>
          <option value="<?= e($ent) ?>" <?= $entityType === $ent ? 'selected' : '' ?>><?= e($ent) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="flex gap-2">
      <button type="submit" class="flex-1 px-4 py-2 rounded-xl bg-white hover:bg-cyan-50 text-indigo-700 text-sm font-bold shadow-sm transition cursor-pointer">
        Filter
      </button>
      <a href="audit_logs.php" class="px-3 py-2 rounded-xl bg-white/20 hover:bg-white/30 text-white text-sm font-semibold transition">
        Reset
      </a>
    </div>
    <div class="lg:col-span-2 flex gap-3">
      <div class="flex-1">
        <label class="block text-xs font-semibold text-cyan-100 mb-1">From Date</label>
        <input type="date" name="date_from" value="<?= e($dateFrom) ?>" class="w-full px-3 py-2 rounded-xl border-0 bg-white text-sm text-slate-800 shadow-sm">
      </div>
      <div class="flex-1">
        <label class="block text-xs font-semibold text-cyan-100 mb-1">To Date</label>
        <input type="date" name="date_to" value="<?= e($dateTo) ?>" class="w-full px-3 py-2 rounded-xl border-0 bg-white text-sm text-slate-800 shadow-sm">
      </div>
    </div>
    <div class="lg:col-span-4 flex items-center justify-end gap-3">
      <span class="text-xs text-cyan-50 font-medium">Showing <?= count($logs) ?> of <?= number_format($filteredTotal) ?> matching logs</span>
      <a href="<?= e($exportUrl) ?>" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold shadow-sm transition">
        Export CSV
      </a>
    </div>
  </form>
</div>

<!-- Audit Logs Table -->
<div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
  <div class="overflow-x-auto">
    <table class="w-full text-sm text-left">
      <thead class="bg-gradient-to-r from-slate-50 to-cyan-50/50 text-xs uppercase text-slate-500 border-b border-slate-200">
        <tr>
          <th class="px-5 py-3">Timestamp</th>
          <th class="px-5 py-3">User</th>
          <th class="px-5 py-3">Action</th>
          <th class="px-5 py-3">Entity</th>
          <th class="px-5 py-3">Details</th>
          <th class="px-5 py-3">IP Address</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php if (empty($logs)): ?>
          <tr>
            <td colspan="6" class="px-5 py-10 text-center text-slate-400">
              No activity logs found matching your filters.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($logs as $log): ?>
            <tr class="hover:bg-slate-50/70 transition">
              <td class="px-5 py-3 whitespace-nowrap text-xs text-slate-600 font-mono">
                <?= e(date('Y-m-d H:i:s', strtotime($log['created_at']))) ?>
              </td>
              <td class="px-5 py-3 whitespace-nowrap">
                <?php if ($log['full_name']): ?>
                  <div class="font-semibold text-slate-900 text-xs"><?= e($log['full_name']) ?></div>
                  <div class="text-[11px] text-slate-400 uppercase tracking-wider"><?= e($log['role'] ?? '') ?></div>
                <?php else: ?>
                  <span class="text-xs text-slate-400 italic">System</span>
                <?php endif; ?>
              </td>
              <td class="px-5 py-3 whitespace-nowrap">
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold border <?= action_badge_class($log['action']) ?>">
                  <?= e($log['action']) ?>
                </span>
              </td>
              <td class="px-5 py-3 whitespace-nowrap text-xs text-slate-600">
                <?php if ($log['entity_type']): ?>
                  <span class="font-medium text-slate-800"><?= e($log['entity_type']) ?></span>
                  <?php if ($log['entity_id'] !== null): ?>
                    <span class="text-slate-400">#<?= (int)$log['entity_id'] ?></span>
                  <?php endif; ?>
                <?php else: ?>
                  <span class="text-slate-300">—</span>
                <?php endif; ?>
              </td>
              <td class="px-5 py-3 text-xs text-slate-700 max-w-md break-words">
                <?= e($log['details'] ?? '—') ?>
              </td>
              <td class="px-5 py-3 whitespace-nowrap text-xs font-mono text-slate-500">
                <?= e($log['ip_address'] ?? '—') ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($totalPages > 1): ?>
    <div class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex items-center justify-between text-xs">
      <div class="text-slate-500">Page <?= $page ?> of <?= $totalPages ?></div>
      <div class="flex gap-2">
        <?php if ($page > 1): ?>
          <a href="audit_logs.php?<?= e(http_build_query(array_merge($baseQuery, ['page' => $page - 1]))) ?>"
             class="px-3 py-1.5 rounded-lg bg-white border border-slate-300 hover:bg-slate-100 font-semibold text-slate-700">Previous</a>
        <?php endif; ?>
        <?php if ($page < $totalPages): ?>
          <a href="audit_logs.php?<?= e(http_build_query(array_merge($baseQuery, ['page' => $page + 1]))) ?>"
             class="px-3 py-1.5 rounded-lg bg-white border border-slate-300 hover:bg-slate-100 font-semibold text-slate-700">Next</a>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
