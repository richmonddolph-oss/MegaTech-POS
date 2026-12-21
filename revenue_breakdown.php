<?php
require_once __DIR__ . '/includes/auth.php';
$currentUser = require_auth();

$db = get_db();

$period = ($_GET['period'] ?? 'today') === 'month' ? 'month' : 'today';
$defaultFrom = $period === 'today' ? date('Y-m-d') : date('Y-m-01');
$defaultTo   = date('Y-m-d');

$from   = trim($_GET['from'] ?? $defaultFrom);
$to     = trim($_GET['to'] ?? $defaultTo);
$search = trim($_GET['q'] ?? '');
$sort   = $_GET['sort'] ?? 'date_desc';
$page   = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;

// Strict whitelist for ORDER BY
$orderBy = match ($sort) {
    'date_asc'     => 's.created_at ASC, si.id ASC',
    'total_desc'   => 'si.line_total DESC, s.created_at DESC',
    'total_asc'    => 'si.line_total ASC, s.created_at DESC',
    'qty_desc'     => 'si.quantity DESC, s.created_at DESC',
    'name_asc'     => 'si.product_name ASC, s.created_at DESC',
    default        => 's.created_at DESC, si.id DESC',
};

$where = [
    "s.payment_status IN ('paid','partial')",
    'DATE(s.created_at) BETWEEN ? AND ?',
];
$params = [$from, $to];

if ($search !== '') {
    $where[] = '(si.product_name LIKE ? OR c.name LIKE ? OR s.invoice_number LIKE ? OR s.payment_method LIKE ?)';
    $like = "%{$search}%";
    array_push($params, $like, $like, $like, $like);
}

$whereSql = 'WHERE ' . implode(' AND ', $where);

// Excel/CSV export
if (($_GET['export'] ?? '') === 'csv') {
    $expSql = "
        SELECT s.created_at, s.invoice_number, si.product_name, COALESCE(c.name, 'Uncategorized') AS category_name,
               si.quantity, si.unit_price, si.line_total, s.payment_method, s.payment_status
        FROM sale_items si
        JOIN sales s ON s.id = si.sale_id
        LEFT JOIN products p ON p.id = si.product_id
        LEFT JOIN categories c ON c.id = p.category_id
        {$whereSql}
        ORDER BY {$orderBy}
    ";
    $expStmt = $db->prepare($expSql);
    $expStmt->execute($params);
    $expRows = $expStmt->fetchAll();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="revenue_' . $period . '_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date & Time', 'Invoice / Receipt #', 'Product', 'Category', 'Qty Sold', 'Unit Price', 'Total Amount', 'Payment Method', 'Status']);
    foreach ($expRows as $r) {
        fputcsv($out, [
            $r['created_at'],
            $r['invoice_number'],
            $r['product_name'],
            $r['category_name'],
            $r['quantity'],
            number_format((float)$r['unit_price'], 2, '.', ''),
            number_format((float)$r['line_total'], 2, '.', ''),
            str_replace('_', ' ', $r['payment_method']),
            $r['payment_status'],
        ]);
    }
    fclose($out);
    exit;
}

// Summary KPIs from live transactions (exact match with sales records)
$sumStmt = $db->prepare("
    SELECT
        COUNT(DISTINCT s.id) AS tx_count,
        COALESCE(SUM(si.quantity), 0) AS items_sold,
        COALESCE(SUM(si.line_total), 0) AS items_revenue
    FROM sale_items si
    JOIN sales s ON s.id = si.sale_id
    LEFT JOIN products p ON p.id = si.product_id
    LEFT JOIN categories c ON c.id = p.category_id
    {$whereSql}
");
$sumStmt->execute($params);
$summary = $sumStmt->fetch();

$txRevenueStmt = $db->prepare("
    SELECT COALESCE(SUM(s.total_amount), 0)
    FROM sales s
    WHERE s.payment_status IN ('paid','partial')
      AND DATE(s.created_at) BETWEEN ? AND ?
");
$txRevenueStmt->execute([$from, $to]);
$verifiedTotalRevenue = (float)$txRevenueStmt->fetchColumn();

// Pagination
$countStmt = $db->prepare("
    SELECT COUNT(*)
    FROM sale_items si
    JOIN sales s ON s.id = si.sale_id
    LEFT JOIN products p ON p.id = si.product_id
    LEFT JOIN categories c ON c.id = p.category_id
    {$whereSql}
");
$countStmt->execute($params);
$totalRows  = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$rowsStmt = $db->prepare("
    SELECT si.id, si.sale_id, si.product_name, si.quantity, si.unit_price, si.line_total,
           COALESCE(c.name, 'Uncategorized') AS category_name,
           s.invoice_number, s.payment_method, s.payment_status, s.created_at
    FROM sale_items si
    JOIN sales s ON s.id = si.sale_id
    LEFT JOIN products p ON p.id = si.product_id
    LEFT JOIN categories c ON c.id = p.category_id
    {$whereSql}
    ORDER BY {$orderBy}
    LIMIT {$perPage} OFFSET {$offset}
");
$rowsStmt->execute($params);
$items = $rowsStmt->fetchAll();

$pageTitle = $period === 'today' ? "Today's Revenue Breakdown" : 'Monthly Revenue Breakdown';
require_once __DIR__ . '/includes/header.php';

$baseQuery = $_GET;
unset($baseQuery['page'], $baseQuery['export']);
$exportCsvUrl = 'revenue_breakdown.php?' . http_build_query(array_merge($baseQuery, ['export' => 'csv']));
$methodBadges = [
    'cash'          => 'bg-emerald-50 text-emerald-700 border-emerald-200',
    'card'          => 'bg-indigo-50 text-indigo-700 border-indigo-200',
    'mobile_money'  => 'bg-amber-50 text-amber-700 border-amber-200',
    'bank_transfer' => 'bg-cyan-50 text-cyan-700 border-cyan-200',
    'split'         => 'bg-purple-50 text-purple-700 border-purple-200',
];
?>

<div class="flex flex-wrap items-center justify-between gap-3 mb-5 no-print">
  <div class="flex items-center gap-2">
    <a href="index.php" class="text-xs font-semibold text-cyan-600 hover:underline">&larr; Back to Dashboard</a>
    <span class="text-slate-300">|</span>
    <a href="revenue_breakdown.php?period=today"
       class="px-3 py-1 rounded-full text-xs font-bold border transition <?= $period === 'today' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-slate-600 border-slate-300 hover:bg-slate-50' ?>">
      Today
    </a>
    <a href="revenue_breakdown.php?period=month"
       class="px-3 py-1 rounded-full text-xs font-bold border transition <?= $period === 'month' ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-slate-600 border-slate-300 hover:bg-slate-50' ?>">
      This Month
    </a>
  </div>
  <div class="flex items-center gap-2">
    <a href="<?= e($exportCsvUrl) ?>" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow-sm transition">
      Export Excel (CSV)
    </a>
    <button type="button" onclick="window.print()" class="px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold shadow-sm transition cursor-pointer">
      Export PDF / Print
    </button>
  </div>
</div>

<!-- Revenue Summary KPI Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
  <div class="rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 p-5 text-white shadow-md shadow-emerald-500/20">
    <div class="text-xs font-semibold uppercase tracking-wider text-emerald-100">Total Revenue (POS Verified)</div>
    <div class="mt-2 text-2xl font-extrabold"><?= e(money($verifiedTotalRevenue)) ?></div>
    <div class="text-xs text-emerald-100 mt-1"><?= e($from) ?> to <?= e($to) ?></div>
  </div>
  <div class="rounded-2xl bg-gradient-to-br from-cyan-500 to-blue-600 p-5 text-white shadow-md shadow-blue-500/20">
    <div class="text-xs font-semibold uppercase tracking-wider text-cyan-100">Item Sales Subtotal</div>
    <div class="mt-2 text-2xl font-extrabold"><?= e(money($summary['items_revenue'])) ?></div>
    <div class="text-xs text-cyan-100 mt-1">Matching filter results</div>
  </div>
  <div class="rounded-2xl bg-gradient-to-br from-indigo-500 to-violet-600 p-5 text-white shadow-md shadow-indigo-500/20">
    <div class="text-xs font-semibold uppercase tracking-wider text-indigo-100">Total Items Sold</div>
    <div class="mt-2 text-2xl font-extrabold"><?= number_format((int)$summary['items_sold']) ?></div>
    <div class="text-xs text-indigo-100 mt-1">Units sold</div>
  </div>
  <div class="rounded-2xl bg-gradient-to-br from-amber-500 to-orange-500 p-5 text-white shadow-md shadow-orange-500/20">
    <div class="text-xs font-semibold uppercase tracking-wider text-amber-100">Transactions</div>
    <div class="mt-2 text-2xl font-extrabold"><?= number_format((int)$summary['tx_count']) ?></div>
    <div class="text-xs text-amber-100 mt-1">Excludes refunded/cancelled</div>
  </div>
</div>

<!-- Search, Date & Sort Filter Bar -->
<form method="get" class="no-print rounded-2xl bg-gradient-to-r from-indigo-600 via-cyan-600 to-teal-500 p-4 mb-6 shadow-md shadow-cyan-500/15 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
  <input type="hidden" name="period" value="<?= e($period) ?>">
  <div class="lg:col-span-2">
    <label class="block text-xs font-semibold text-cyan-100 mb-1">Search</label>
    <input type="text" name="q" value="<?= e($search) ?>" placeholder="Product, category, receipt #, payment..."
           class="w-full px-3 py-2 rounded-xl border-0 bg-white text-sm text-slate-900 shadow-sm">
  </div>
  <div>
    <label class="block text-xs font-semibold text-cyan-100 mb-1">From Date</label>
    <input type="date" name="from" value="<?= e($from) ?>" class="w-full px-3 py-2 rounded-xl border-0 bg-white text-sm text-slate-900 shadow-sm">
  </div>
  <div>
    <label class="block text-xs font-semibold text-cyan-100 mb-1">To Date</label>
    <input type="date" name="to" value="<?= e($to) ?>" class="w-full px-3 py-2 rounded-xl border-0 bg-white text-sm text-slate-900 shadow-sm">
  </div>
  <div>
    <label class="block text-xs font-semibold text-cyan-100 mb-1">Sort By</label>
    <select name="sort" class="w-full px-3 py-2 rounded-xl border-0 bg-white text-sm text-slate-800 shadow-sm">
      <option value="date_desc" <?= $sort === 'date_desc' ? 'selected' : '' ?>>Newest First</option>
      <option value="date_asc" <?= $sort === 'date_asc' ? 'selected' : '' ?>>Oldest First</option>
      <option value="total_desc" <?= $sort === 'total_desc' ? 'selected' : '' ?>>Highest Amount</option>
      <option value="total_asc" <?= $sort === 'total_asc' ? 'selected' : '' ?>>Lowest Amount</option>
      <option value="qty_desc" <?= $sort === 'qty_desc' ? 'selected' : '' ?>>Highest Qty</option>
      <option value="name_asc" <?= $sort === 'name_asc' ? 'selected' : '' ?>>Product A–Z</option>
    </select>
  </div>
  <div class="flex gap-2">
    <button type="submit" class="flex-1 px-4 py-2 rounded-xl bg-white hover:bg-cyan-50 text-indigo-700 text-sm font-bold shadow-sm transition cursor-pointer">Apply</button>
    <a href="revenue_breakdown.php?period=<?= e($period) ?>" class="px-3 py-2 rounded-xl bg-white/20 hover:bg-white/30 text-white text-sm font-semibold transition">Reset</a>
  </div>
</form>

<!-- Detailed Items Sold Table -->
<div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
  <div class="px-5 py-3.5 border-b border-slate-100 bg-gradient-to-r from-slate-50 to-cyan-50/50 flex items-center justify-between text-xs text-slate-500">
    <span class="font-bold text-slate-900 text-sm">Items Sold Breakdown</span>
    <span>Showing <?= count($items) ?> of <?= number_format($totalRows) ?> line items</span>
  </div>
  <div class="overflow-x-auto">
    <table class="w-full text-sm">
      <thead class="bg-slate-50 text-xs uppercase text-slate-500 border-b border-slate-200">
        <tr>
          <th class="text-left px-4 py-3 font-semibold">Date &amp; Time</th>
          <th class="text-left px-4 py-3 font-semibold">Receipt #</th>
          <th class="text-left px-4 py-3 font-semibold">Product / Category</th>
          <th class="text-center px-4 py-3 font-semibold">Qty</th>
          <th class="text-right px-4 py-3 font-semibold">Unit Price</th>
          <th class="text-right px-4 py-3 font-semibold">Total</th>
          <th class="text-left px-4 py-3 font-semibold">Payment</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php if (empty($items)): ?>
          <tr><td colspan="7" class="px-5 py-10 text-center text-slate-400">No completed sales items found for the selected period.</td></tr>
        <?php else: foreach ($items as $it):
          $mBadge = $methodBadges[$it['payment_method']] ?? 'bg-slate-100 text-slate-700 border-slate-200';
        ?>
          <tr class="hover:bg-cyan-50/30 transition">
            <td class="px-4 py-3 whitespace-nowrap text-xs font-mono text-slate-600">
              <?= e(date('Y-m-d H:i', strtotime($it['created_at']))) ?>
            </td>
            <td class="px-4 py-3 whitespace-nowrap font-mono font-bold">
              <a href="receipt.php?id=<?= (int)$it['sale_id'] ?>" class="text-indigo-700 hover:text-cyan-600 hover:underline">
                <?= e($it['invoice_number']) ?>
              </a>
            </td>
            <td class="px-4 py-3">
              <div class="font-semibold text-slate-900"><?= e($it['product_name']) ?></div>
              <div class="text-[11px] text-slate-400"><?= e($it['category_name']) ?></div>
            </td>
            <td class="px-4 py-3 text-center">
              <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-bold bg-indigo-50 text-indigo-700"><?= (int)$it['quantity'] ?></span>
            </td>
            <td class="px-4 py-3 text-right text-slate-600 whitespace-nowrap"><?= e(money($it['unit_price'])) ?></td>
            <td class="px-4 py-3 text-right font-extrabold text-slate-900 whitespace-nowrap"><?= e(money($it['line_total'])) ?></td>
            <td class="px-4 py-3 whitespace-nowrap">
              <span class="inline-flex px-2.5 py-0.5 rounded-full text-[11px] font-bold border capitalize <?= $mBadge ?>">
                <?= e(str_replace('_', ' ', $it['payment_method'])) ?>
              </span>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($totalPages > 1): ?>
    <div class="no-print px-5 py-3 bg-slate-50 border-t border-slate-200 flex items-center justify-between text-xs">
      <div class="text-slate-500">Page <?= $page ?> of <?= $totalPages ?></div>
      <div class="flex gap-2">
        <?php if ($page > 1): ?>
          <a href="revenue_breakdown.php?<?= e(http_build_query(array_merge($baseQuery, ['page' => $page - 1]))) ?>"
             class="px-3 py-1.5 rounded-lg bg-white border border-slate-300 hover:bg-slate-100 font-semibold text-slate-700">Previous</a>
        <?php endif; ?>
        <?php if ($page < $totalPages): ?>
          <a href="revenue_breakdown.php?<?= e(http_build_query(array_merge($baseQuery, ['page' => $page + 1]))) ?>"
             class="px-3 py-1.5 rounded-lg bg-white border border-slate-300 hover:bg-slate-100 font-semibold text-slate-700">Next</a>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
