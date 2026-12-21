<?php
$pageTitle = 'Reports & Analytics';
require_once __DIR__ . '/includes/header.php';

$db = get_db();
$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-d');

$summaryStmt = $db->prepare("
    SELECT COUNT(*) AS orders_count,
           COALESCE(SUM(total_amount), 0) AS revenue,
           COALESCE(SUM(discount_amount), 0) AS discounts,
           COALESCE(SUM(tax_amount), 0) AS taxes
    FROM sales
    WHERE DATE(created_at) BETWEEN ? AND ? AND payment_status != 'refunded'
");
$summaryStmt->execute([$from, $to]);
$summary = $summaryStmt->fetch();

$profitStmt = $db->prepare("
    SELECT COALESCE(SUM((si.unit_price - si.unit_cost) * si.quantity), 0) AS gross_profit
    FROM sale_items si
    JOIN sales s ON s.id = si.sale_id
    WHERE DATE(s.created_at) BETWEEN ? AND ? AND s.payment_status != 'refunded'
");
$profitStmt->execute([$from, $to]);
$grossProfit = (float)$profitStmt->fetchColumn();

$topStmt = $db->prepare("
    SELECT si.product_name, SUM(si.quantity) AS qty_sold, SUM(si.line_total) AS sales_total
    FROM sale_items si
    JOIN sales s ON s.id = si.sale_id
    WHERE DATE(s.created_at) BETWEEN ? AND ? AND s.payment_status != 'refunded'
    GROUP BY si.product_id, si.product_name
    ORDER BY sales_total DESC LIMIT 10
");
$topStmt->execute([$from, $to]);
$topProducts = $topStmt->fetchAll();

$invValue = (float)$db->query("SELECT COALESCE(SUM(cost_price * stock_qty), 0) FROM products WHERE is_active = 1")->fetchColumn();
$invRetail = (float)$db->query("SELECT COALESCE(SUM(selling_price * stock_qty), 0) FROM products WHERE is_active = 1")->fetchColumn();
?>

<?php
$maxTopSales = 0.0;
foreach ($topProducts as $tp) {
    if ((float)$tp['sales_total'] > $maxTopSales) {
        $maxTopSales = (float)$tp['sales_total'];
    }
}
$rankColors = [
    'bg-amber-100 text-amber-700 border-amber-200',
    'bg-cyan-100 text-cyan-700 border-cyan-200',
    'bg-indigo-100 text-indigo-700 border-indigo-200',
];
?>
<div class="space-y-6">
  <!-- Gradient Filter Bar -->
  <form method="get" class="rounded-2xl bg-gradient-to-r from-indigo-600 via-cyan-600 to-teal-500 p-4 shadow-md shadow-cyan-500/15 flex flex-wrap items-end gap-3">
    <div>
      <label class="block text-xs font-semibold text-cyan-100 mb-1">From Date</label>
      <input type="date" name="from" value="<?= e($from) ?>" class="px-3 py-2 rounded-xl border-0 bg-white text-sm text-slate-900 shadow-sm">
    </div>
    <div>
      <label class="block text-xs font-semibold text-cyan-100 mb-1">To Date</label>
      <input type="date" name="to" value="<?= e($to) ?>" class="px-3 py-2 rounded-xl border-0 bg-white text-sm text-slate-900 shadow-sm">
    </div>
    <button type="submit" class="px-5 py-2 rounded-xl bg-white hover:bg-cyan-50 text-indigo-700 text-sm font-bold shadow-sm transition cursor-pointer">Apply Filter</button>
    <button type="button" onclick="window.print()" class="no-print px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-sm font-semibold shadow-sm transition cursor-pointer">Print Report</button>
  </form>

  <!-- Gradient KPI Cards -->
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
    <div class="rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 p-5 text-white shadow-md shadow-emerald-500/20 hover:-translate-y-0.5 transition">
      <div class="text-xs font-semibold uppercase tracking-wider text-emerald-100">Sales Revenue</div>
      <div class="mt-2 text-2xl font-extrabold"><?= e(money($summary['revenue'])) ?></div>
      <div class="text-xs text-emerald-100 mt-1"><?= (int)$summary['orders_count'] ?> completed orders</div>
    </div>
    <div class="rounded-2xl bg-gradient-to-br from-indigo-500 to-blue-600 p-5 text-white shadow-md shadow-indigo-500/20 hover:-translate-y-0.5 transition">
      <div class="text-xs font-semibold uppercase tracking-wider text-indigo-100">Gross Profit</div>
      <div class="mt-2 text-2xl font-extrabold"><?= e(money($grossProfit)) ?></div>
      <div class="text-xs text-indigo-100 mt-1">Discounts: <?= e(money($summary['discounts'])) ?></div>
    </div>
    <div class="rounded-2xl bg-gradient-to-br from-amber-500 to-orange-500 p-5 text-white shadow-md shadow-orange-500/20 hover:-translate-y-0.5 transition">
      <div class="text-xs font-semibold uppercase tracking-wider text-amber-100">Inventory Cost Value</div>
      <div class="mt-2 text-2xl font-extrabold"><?= e(money($invValue)) ?></div>
      <div class="text-xs text-amber-100 mt-1">At cost price</div>
    </div>
    <div class="rounded-2xl bg-gradient-to-br from-violet-500 to-purple-600 p-5 text-white shadow-md shadow-purple-500/20 hover:-translate-y-0.5 transition">
      <div class="text-xs font-semibold uppercase tracking-wider text-violet-100">Inventory Retail Value</div>
      <div class="mt-2 text-2xl font-extrabold"><?= e(money($invRetail)) ?></div>
      <div class="text-xs text-violet-100 mt-1">Potential revenue</div>
    </div>
  </div>

  <!-- Top Selling Products -->
  <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-100 bg-gradient-to-r from-cyan-50/70 to-transparent flex items-center justify-between">
      <div class="flex items-center gap-2.5">
        <span class="w-2.5 h-2.5 rounded-full bg-cyan-500"></span>
        <span class="font-bold text-slate-900 text-sm">Top Selling Products (<?= e($from) ?> to <?= e($to) ?>)</span>
      </div>
      <span class="text-xs font-semibold text-slate-500"><?= count($topProducts) ?> items</span>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead class="bg-slate-50/80 text-xs uppercase text-slate-500">
          <tr>
            <th class="text-left px-5 py-3 font-semibold w-12">#</th>
            <th class="text-left px-5 py-3 font-semibold">Product</th>
            <th class="text-center px-5 py-3 font-semibold">Qty Sold</th>
            <th class="text-left px-5 py-3 font-semibold w-48">Share</th>
            <th class="text-right px-5 py-3 font-semibold">Total Sales</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php if (!$topProducts): ?>
            <tr><td colspan="5" class="px-5 py-8 text-center text-slate-400">No sales data in the selected date range.</td></tr>
          <?php else: foreach ($topProducts as $idx => $tp):
            $pct = $maxTopSales > 0 ? round(((float)$tp['sales_total'] / $maxTopSales) * 100) : 0;
            $rBadge = $rankColors[$idx] ?? 'bg-slate-100 text-slate-600 border-slate-200';
          ?>
            <tr class="hover:bg-cyan-50/30 transition">
              <td class="px-5 py-3.5">
                <span class="inline-flex items-center justify-center w-6 h-6 rounded-full text-xs font-bold border <?= $rBadge ?>"><?= $idx + 1 ?></span>
              </td>
              <td class="px-5 py-3.5 font-semibold text-slate-900"><?= e($tp['product_name']) ?></td>
              <td class="px-5 py-3.5 text-center">
                <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-bold bg-indigo-50 text-indigo-700"><?= (int)$tp['qty_sold'] ?></span>
              </td>
              <td class="px-5 py-3.5">
                <div class="w-full h-2 rounded-full bg-slate-100 overflow-hidden">
                  <div class="h-full rounded-full bg-gradient-to-r from-cyan-500 to-indigo-500" style="width: <?= $pct ?>%"></div>
                </div>
              </td>
              <td class="px-5 py-3.5 text-right font-extrabold text-slate-900"><?= e(money($tp['sales_total'])) ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
