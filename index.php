<?php
$pageTitle = 'Dashboard';
require_once __DIR__ . '/includes/header.php';

$db = get_db();

$todayRevenue = (float)$db->query("SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE DATE(created_at) = CURDATE() AND payment_status != 'refunded'")->fetchColumn();
$todayOrders  = (int)$db->query("SELECT COUNT(*) FROM sales WHERE DATE(created_at) = CURDATE() AND payment_status != 'refunded'")->fetchColumn();
$monthRevenue = (float)$db->query("SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE()) AND payment_status != 'refunded'")->fetchColumn();
$activeRepairs = (int)$db->query("SELECT COUNT(*) FROM repairs WHERE status IN ('pending','diagnosing','waiting_parts','in_repair','ready')")->fetchColumn();
$openPreorders = (int)$db->query("SELECT COUNT(*) FROM preorders WHERE status IN ('pending','ordered','arrived')")->fetchColumn();
$lowStockCount = (int)$db->query("SELECT COUNT(*) FROM products WHERE is_active = 1 AND stock_qty <= min_stock_level")->fetchColumn();

$recentSales = $db->query("
    SELECT s.id, s.invoice_number, s.total_amount, s.payment_method, s.payment_status, s.created_at,
           COALESCE(c.full_name, 'Walk-in Customer') AS customer_name
    FROM sales s
    LEFT JOIN customers c ON c.id = s.customer_id
    ORDER BY s.id DESC LIMIT 6
")->fetchAll();

$lowStockItems = $db->query("
    SELECT id, sku, name, stock_qty, min_stock_level
    FROM products
    WHERE is_active = 1 AND stock_qty <= min_stock_level
    ORDER BY stock_qty ASC LIMIT 6
")->fetchAll();

$recentRepairs = $db->query("
    SELECT r.id, r.ticket_number, r.device_brand_model, r.status, r.estimated_cost, c.full_name AS customer_name
    FROM repairs r
    JOIN customers c ON c.id = r.customer_id
    WHERE r.status NOT IN ('delivered','cancelled')
    ORDER BY r.id DESC LIMIT 5
")->fetchAll();
?>

<!-- Hero Welcome Banner -->
<div class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-indigo-600 via-cyan-600 to-teal-500 p-6 mb-6 text-white shadow-lg shadow-cyan-500/20">
  <div class="absolute -right-10 -top-10 w-48 h-48 rounded-full bg-white/10 blur-2xl pointer-events-none"></div>
  <div class="absolute right-24 -bottom-12 w-40 h-40 rounded-full bg-indigo-950/20 blur-xl pointer-events-none"></div>
  <div class="relative flex flex-col md:flex-row md:items-center md:justify-between gap-4">
    <div>
      <div class="text-xs font-semibold uppercase tracking-widest text-cyan-100"><?= date('l, F j, Y') ?></div>
      <h2 class="text-2xl font-extrabold tracking-tight mt-1">Welcome back, <?= e($currentUser['full_name']) ?></h2>
      <p class="text-sm text-cyan-50/90 mt-1">Here's what's happening at <?= e(setting('business_name', 'MegaTech Nexus')) ?> today.</p>
    </div>
    <div class="flex flex-wrap gap-2.5">
      <a href="pos.php" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white text-indigo-700 hover:bg-indigo-50 text-xs font-bold shadow-sm transition">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17"/></svg>
        POS Terminal
      </a>
      <a href="repairs.php" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white/15 hover:bg-white/25 backdrop-blur border border-white/25 text-white text-xs font-bold transition">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066"/></svg>
        Repairs
      </a>
      <a href="products.php" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white/15 hover:bg-white/25 backdrop-blur border border-white/25 text-white text-xs font-bold transition">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4"/></svg>
        Inventory
      </a>
      <a href="reports.php" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white/15 hover:bg-white/25 backdrop-blur border border-white/25 text-white text-xs font-bold transition">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5v6h2zm4 0V9h2v10h-2zm4 0V5h2v14h-2z"/></svg>
        Reports
      </a>
    </div>
  </div>
</div>

<!-- Colorful Gradient KPI Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-6">
  <a href="revenue_breakdown.php?period=today" class="group rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 p-5 text-white shadow-md shadow-emerald-500/20 hover:-translate-y-0.5 hover:shadow-lg transition block cursor-pointer">
    <div class="flex items-start justify-between">
      <div>
        <div class="text-xs font-semibold uppercase tracking-wider text-emerald-100">Today's Revenue</div>
        <div class="mt-2 text-2xl font-extrabold"><?= e(money($todayRevenue)) ?></div>
      </div>
      <div class="w-10 h-10 rounded-xl bg-white/20 flex items-center justify-center shrink-0">
        <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8V6m0 12v-2"/></svg>
      </div>
    </div>
    <div class="mt-3 text-xs text-emerald-50 font-medium flex items-center justify-between">
      <span><?= $todayOrders ?> completed order<?= $todayOrders === 1 ? '' : 's' ?> today</span>
      <span class="opacity-80 group-hover:opacity-100">Breakdown →</span>
    </div>
  </a>

  <a href="revenue_breakdown.php?period=month" class="group rounded-2xl bg-gradient-to-br from-cyan-500 to-blue-600 p-5 text-white shadow-md shadow-blue-500/20 hover:-translate-y-0.5 hover:shadow-lg transition block cursor-pointer">
    <div class="flex items-start justify-between">
      <div>
        <div class="text-xs font-semibold uppercase tracking-wider text-cyan-100">Monthly Revenue</div>
        <div class="mt-2 text-2xl font-extrabold"><?= e(money($monthRevenue)) ?></div>
      </div>
      <div class="w-10 h-10 rounded-xl bg-white/20 flex items-center justify-center shrink-0">
        <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
      </div>
    </div>
    <div class="mt-3 text-xs text-cyan-50 font-medium flex items-center justify-between">
      <span><?= date('F Y') ?> performance</span>
      <span class="opacity-80 group-hover:opacity-100">Breakdown →</span>
    </div>
  </a>

  <a href="repairs.php" class="group rounded-2xl bg-gradient-to-br from-amber-500 to-orange-500 p-5 text-white shadow-md shadow-orange-500/20 hover:-translate-y-0.5 transition block">
    <div class="flex items-start justify-between">
      <div>
        <div class="text-xs font-semibold uppercase tracking-wider text-amber-100">Active Repairs</div>
        <div class="mt-2 text-2xl font-extrabold"><?= $activeRepairs ?></div>
      </div>
      <div class="w-10 h-10 rounded-xl bg-white/20 flex items-center justify-center shrink-0">
        <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 4a2 2 0 114 0v1a1 1 0 001 1h3a1 1 0 011 1v3a1 1 0 01-1 1h-1a2 2 0 100 4h1a1 1 0 011 1v3a1 1 0 01-1 1h-3a1 1 0 01-1-1v-1a2 2 0 10-4 0v1a1 1 0 01-1 1H7a1 1 0 01-1-1v-3a1 1 0 00-1-1H4a2 2 0 110-4h1a1 1 0 001-1V7a1 1 0 011-1h3a1 1 0 001-1V4z"/></svg>
      </div>
    </div>
    <div class="mt-3 text-xs text-amber-50 font-medium">Manage repair queue →</div>
  </a>

  <a href="preorders.php" class="group rounded-2xl bg-gradient-to-br from-violet-500 to-purple-600 p-5 text-white shadow-md shadow-purple-500/20 hover:-translate-y-0.5 transition block">
    <div class="flex items-start justify-between">
      <div>
        <div class="text-xs font-semibold uppercase tracking-wider text-violet-100">Open Pre-Orders</div>
        <div class="mt-2 text-2xl font-extrabold"><?= $openPreorders ?></div>
      </div>
      <div class="w-10 h-10 rounded-xl bg-white/20 flex items-center justify-center shrink-0">
        <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
      </div>
    </div>
    <div class="mt-3 text-xs text-violet-50 font-medium"><?= $lowStockCount ?> low-stock alert<?= $lowStockCount === 1 ? '' : 's' ?></div>
  </a>
</div>

<!-- Main Grid -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
  <!-- Recent Sales -->
  <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-gradient-to-r from-cyan-50/70 to-transparent">
      <div class="flex items-center gap-2.5">
        <span class="w-2.5 h-2.5 rounded-full bg-cyan-500"></span>
        <h2 class="font-bold text-slate-900 text-sm">Recent Sales</h2>
      </div>
      <a href="sales.php" class="text-xs font-semibold text-cyan-600 hover:text-cyan-700 hover:underline">View all →</a>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead class="bg-slate-50/80 text-xs uppercase text-slate-500">
          <tr>
            <th class="text-left px-5 py-3 font-semibold">Invoice</th>
            <th class="text-left px-5 py-3 font-semibold">Customer</th>
            <th class="text-left px-5 py-3 font-semibold">Payment</th>
            <th class="text-right px-5 py-3 font-semibold">Total</th>
            <th class="text-right px-5 py-3 font-semibold">Status</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php if (!$recentSales): ?>
            <tr><td colspan="5" class="px-5 py-8 text-center text-slate-400">No sales yet. Open the <a href="pos.php" class="text-cyan-600 underline">POS Terminal</a> to make your first sale.</td></tr>
          <?php else: foreach ($recentSales as $sale): ?>
            <tr class="hover:bg-cyan-50/30 transition">
              <td class="px-5 py-3 font-semibold text-slate-900">
                <a href="receipt.php?id=<?= (int)$sale['id'] ?>" class="text-cyan-700 hover:underline"><?= e($sale['invoice_number']) ?></a>
              </td>
              <td class="px-5 py-3 text-slate-700"><?= e($sale['customer_name']) ?></td>
              <td class="px-5 py-3 text-slate-500 capitalize"><?= e(str_replace('_', ' ', $sale['payment_method'])) ?></td>
              <td class="px-5 py-3 text-right font-bold text-slate-900"><?= e(money($sale['total_amount'])) ?></td>
              <td class="px-5 py-3 text-right">
                <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold border capitalize <?= status_badge_class($sale['payment_status']) ?>">
                  <?= e($sale['payment_status']) ?>
                </span>
              </td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Right Stack: Low Stock & Active Repairs -->
  <div class="space-y-6">
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
      <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-gradient-to-r from-rose-50/80 to-transparent">
        <div class="flex items-center gap-2.5">
          <span class="w-2.5 h-2.5 rounded-full bg-rose-500"></span>
          <h2 class="font-bold text-slate-900 text-sm">Low Stock Alerts</h2>
        </div>
        <a href="products.php" class="text-xs font-semibold text-rose-600 hover:underline">Inventory →</a>
      </div>
      <div class="divide-y divide-slate-100">
        <?php if (!$lowStockItems): ?>
          <div class="px-5 py-6 text-center text-sm text-emerald-600 font-medium">All products are sufficiently stocked.</div>
        <?php else: foreach ($lowStockItems as $item): ?>
          <div class="px-5 py-3 flex items-center justify-between hover:bg-rose-50/30 transition">
            <div class="min-w-0 pr-3">
              <div class="text-sm font-semibold text-slate-900 truncate"><?= e($item['name']) ?></div>
              <div class="text-xs text-slate-400"><?= e($item['sku']) ?></div>
            </div>
            <span class="shrink-0 px-2.5 py-1 rounded-lg bg-rose-100 text-rose-700 text-xs font-bold">
              <?= (int)$item['stock_qty'] ?> left
            </span>
          </div>
        <?php endforeach; endif; ?>
      </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
      <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-gradient-to-r from-amber-50/80 to-transparent">
        <div class="flex items-center gap-2.5">
          <span class="w-2.5 h-2.5 rounded-full bg-amber-500"></span>
          <h2 class="font-bold text-slate-900 text-sm">Active Repairs</h2>
        </div>
        <a href="repairs.php" class="text-xs font-semibold text-amber-600 hover:underline">View all →</a>
      </div>
      <div class="divide-y divide-slate-100">
        <?php if (!$recentRepairs): ?>
          <div class="px-5 py-6 text-center text-sm text-slate-400">No active repair tickets.</div>
        <?php else: foreach ($recentRepairs as $r): ?>
          <a href="repair_view.php?id=<?= (int)$r['id'] ?>" class="px-5 py-3 flex items-center justify-between gap-2 hover:bg-amber-50/30 transition">
            <div class="min-w-0">
              <div class="text-sm font-semibold text-slate-900 truncate"><?= e($r['device_brand_model']) ?></div>
              <div class="text-xs text-slate-500"><?= e($r['ticket_number']) ?> • <?= e($r['customer_name']) ?></div>
            </div>
            <span class="shrink-0 px-2.5 py-0.5 rounded-full text-[11px] font-semibold border capitalize <?= status_badge_class($r['status']) ?>">
              <?= e(str_replace('_', ' ', $r['status'])) ?>
            </span>
          </a>
        <?php endforeach; endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
