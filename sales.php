<?php
$pageTitle = 'Sales & Invoices';
require_once __DIR__ . '/includes/header.php';

$db = get_db();
$search = trim($_GET['q'] ?? '');
$params = [];
$where = '';
if ($search !== '') {
    $where = 'WHERE s.invoice_number LIKE ? OR c.full_name LIKE ?';
    $params = ["%{$search}%", "%{$search}%"];
}

$stmt = $db->prepare("
    SELECT s.*, COALESCE(c.full_name, 'Walk-in Customer') AS customer_name, u.full_name AS cashier_name
    FROM sales s
    LEFT JOIN customers c ON c.id = s.customer_id
    JOIN users u ON u.id = s.user_id
    {$where}
    ORDER BY s.id DESC
    LIMIT 100
");
$stmt->execute($params);
$sales = $stmt->fetchAll();
$kpiInvoices = (int)$db->query('SELECT COUNT(*) FROM sales')->fetchColumn();
$kpiPaid     = (int)$db->query("SELECT COUNT(*) FROM sales WHERE payment_status = 'paid'")->fetchColumn();
$kpiRefunded = (int)$db->query("SELECT COUNT(*) FROM sales WHERE payment_status = 'refunded'")->fetchColumn();
$kpiRevenue  = (float)$db->query("SELECT COALESCE(SUM(total_amount),0) FROM sales WHERE payment_status != 'refunded'")->fetchColumn();

$methodBadges = [
    'cash'          => 'bg-emerald-50 text-emerald-700 border-emerald-200',
    'card'          => 'bg-indigo-50 text-indigo-700 border-indigo-200',
    'mobile_money'  => 'bg-amber-50 text-amber-700 border-amber-200',
    'bank_transfer' => 'bg-cyan-50 text-cyan-700 border-cyan-200',
    'split'         => 'bg-purple-50 text-purple-700 border-purple-200',
];
?>

<div class="space-y-5">
  <!-- Gradient KPI Cards -->
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
    <div class="rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 p-5 text-white shadow-md shadow-emerald-500/20 hover:-translate-y-0.5 transition">
      <div class="text-xs font-semibold uppercase tracking-wider text-emerald-100">Total Revenue</div>
      <div class="mt-2 text-2xl font-extrabold"><?= e(money($kpiRevenue)) ?></div>
      <div class="mt-1 text-xs text-emerald-100">Excluding refunds</div>
    </div>
    <div class="rounded-2xl bg-gradient-to-br from-indigo-500 to-blue-600 p-5 text-white shadow-md shadow-indigo-500/20 hover:-translate-y-0.5 transition">
      <div class="text-xs font-semibold uppercase tracking-wider text-indigo-100">Total Invoices</div>
      <div class="mt-2 text-2xl font-extrabold"><?= number_format($kpiInvoices) ?></div>
      <div class="mt-1 text-xs text-indigo-100">All recorded sales</div>
    </div>
    <div class="rounded-2xl bg-gradient-to-br from-cyan-500 to-sky-600 p-5 text-white shadow-md shadow-cyan-500/20 hover:-translate-y-0.5 transition">
      <div class="text-xs font-semibold uppercase tracking-wider text-cyan-100">Paid Orders</div>
      <div class="mt-2 text-2xl font-extrabold"><?= number_format($kpiPaid) ?></div>
      <div class="mt-1 text-xs text-cyan-100">Completed payments</div>
    </div>
    <div class="rounded-2xl bg-gradient-to-br from-rose-500 to-orange-500 p-5 text-white shadow-md shadow-rose-500/20 hover:-translate-y-0.5 transition">
      <div class="text-xs font-semibold uppercase tracking-wider text-rose-100">Refunded</div>
      <div class="mt-2 text-2xl font-extrabold"><?= number_format($kpiRefunded) ?></div>
      <div class="mt-1 text-xs text-rose-100">Returned invoices</div>
    </div>
  </div>

  <!-- Gradient Search & Action Bar -->
  <div class="rounded-2xl bg-gradient-to-r from-indigo-600 via-cyan-600 to-teal-500 shadow-md shadow-cyan-500/15 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
    <form method="get" class="flex gap-2 w-full sm:w-auto">
      <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search invoice # or customer..."
             class="flex-1 sm:w-72 px-3.5 py-2 rounded-xl border-0 bg-white text-sm text-slate-900 shadow-sm focus:outline-none focus:ring-2 focus:ring-white/60">
      <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-sm font-semibold shadow-sm transition cursor-pointer">Search</button>
    </form>
    <a href="pos.php" class="px-4 py-2 rounded-xl bg-white hover:bg-cyan-50 text-indigo-700 text-sm font-bold shadow-sm transition text-center">+ New Sale</a>
  </div>

  <!-- Sales Table -->
  <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
      <thead class="bg-gradient-to-r from-slate-50 to-cyan-50/50 text-xs uppercase text-slate-500 border-b border-slate-200">
        <tr>
          <th class="text-left px-5 py-3.5 font-semibold">Invoice</th>
          <th class="text-left px-5 py-3.5 font-semibold">Date</th>
          <th class="text-left px-5 py-3.5 font-semibold">Customer</th>
          <th class="text-left px-5 py-3.5 font-semibold">Cashier</th>
          <th class="text-left px-5 py-3.5 font-semibold">Method</th>
          <th class="text-right px-5 py-3.5 font-semibold">Total</th>
          <th class="text-right px-5 py-3.5 font-semibold">Status</th>
          <th class="text-right px-5 py-3.5 font-semibold">Action</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php if (!$sales): ?>
          <tr><td colspan="8" class="px-5 py-10 text-center text-slate-400">No sales found.</td></tr>
        <?php else: foreach ($sales as $s):
          $mBadge = $methodBadges[$s['payment_method']] ?? 'bg-slate-100 text-slate-700 border-slate-200';
        ?>
          <tr class="hover:bg-cyan-50/30 transition">
            <td class="px-5 py-3.5 font-bold font-mono">
              <a href="receipt.php?id=<?= (int)$s['id'] ?>" class="text-indigo-700 hover:text-cyan-600 hover:underline transition" title="Open Invoice <?= e($s['invoice_number']) ?>">
                <?= e($s['invoice_number']) ?>
              </a>
            </td>
            <td class="px-5 py-3.5 text-slate-500 text-xs"><?= e(date('M d, Y H:i', strtotime($s['created_at']))) ?></td>
            <td class="px-5 py-3.5 font-medium text-slate-800"><?= e($s['customer_name']) ?></td>
            <td class="px-5 py-3.5 text-slate-500"><?= e($s['cashier_name']) ?></td>
            <td class="px-5 py-3.5">
              <span class="inline-flex px-2.5 py-0.5 rounded-full text-[11px] font-bold border capitalize <?= $mBadge ?>">
                <?= e(str_replace('_', ' ', $s['payment_method'])) ?>
              </span>
            </td>
            <td class="px-5 py-3.5 text-right font-extrabold text-slate-900"><?= e(money($s['total_amount'])) ?></td>
            <td class="px-5 py-3.5 text-right">
              <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold border capitalize <?= status_badge_class($s['payment_status']) ?>">
                <?= e($s['payment_status']) ?>
              </span>
            </td>
            <td class="px-5 py-3.5 text-right space-x-1.5 whitespace-nowrap">
              <a href="receipt.php?id=<?= (int)$s['id'] ?>" class="inline-flex px-2.5 py-1 rounded-lg bg-cyan-50 hover:bg-cyan-100 text-cyan-700 text-xs font-semibold transition">Receipt</a>
              <?php if ($s['payment_status'] !== 'refunded' && in_array($currentUser['role'], ['admin','manager'], true)): ?>
                <button type="button" onclick="refundSale(<?= (int)$s['id'] ?>, <?= json_encode($s['invoice_number']) ?>)"
                        class="inline-flex px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-semibold transition cursor-pointer">Refund</button>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
async function refundSale(saleId, invoiceNo) {
  if (!confirm(`Refund ${invoiceNo} and restore item quantities back to inventory?`)) return;
  try {
    const res = await fetch('api/refund_sale.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ csrf_token: <?= json_encode(csrf_token()) ?>, sale_id: saleId })
    });
    const data = await res.json();
    if (!data.success) throw new Error(data.message || 'Refund failed.');
    alert(data.message);
    window.location.reload();
  } catch (err) {
    alert(err.message);
  }
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
