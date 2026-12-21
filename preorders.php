<?php
$pageTitle = 'Pre-Orders';
require_once __DIR__ . '/includes/header.php';

$db = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';
    if ($action === 'create') {
        $qty = max(1, (int)$_POST['quantity']);
        $unitPrice = max(0, (float)$_POST['unit_price']);
        $total = round($qty * $unitPrice, 2);
        $deposit = max(0, (float)$_POST['deposit_paid']);
        $balance = max(0, round($total - $deposit, 2));
        $code = generate_code('PRE', 'preorders', 'preorder_number');

        $db->prepare('
            INSERT INTO preorders (preorder_number, customer_id, product_id, item_description, quantity, unit_price, total_amount, deposit_paid, balance_due, expected_date, notes, user_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ')->execute([
            $code,
            (int)$_POST['customer_id'],
            !empty($_POST['product_id']) ? (int)$_POST['product_id'] : null,
            trim($_POST['item_description']),
            $qty,
            $unitPrice,
            $total,
            $deposit,
            $balance,
            $_POST['expected_date'] ?: null,
            trim($_POST['notes']) ?: null,
            (int)$currentUser['id'],
        ]);
        flash('success', "Pre-order {$code} created.");
        redirect('preorders.php');
    } elseif ($action === 'update_status') {
        $id = (int)$_POST['preorder_id'];
        $status = $_POST['status'] ?? 'pending';
        $db->prepare('UPDATE preorders SET status = ? WHERE id = ?')->execute([$status, $id]);
        flash('success', 'Pre-order status updated.');
        redirect('preorders.php');
    }
}

$customers = $db->query('SELECT id, full_name, phone FROM customers ORDER BY full_name')->fetchAll();
$products = $db->query('SELECT id, name, selling_price FROM products WHERE is_active = 1 ORDER BY name')->fetchAll();
$preorders = $db->query("
    SELECT p.*, c.full_name AS customer_name, c.phone AS customer_phone
    FROM preorders p
    JOIN customers c ON c.id = p.customer_id
    ORDER BY p.id DESC
")->fetchAll();
$statuses = ['pending','ordered','arrived','fulfilled','cancelled'];
?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
  <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
    <h2 class="font-bold text-slate-900 mb-4">New Pre-Order</h2>
    <form method="post" class="space-y-3">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="create">
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Customer *</label>
        <select name="customer_id" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
          <?php foreach ($customers as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['full_name']) ?> (<?= e($c['phone']) ?>)</option><?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Linked Catalog Product (Optional)</label>
        <select name="product_id" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
          <option value="">Custom / Pre-release item</option>
          <?php foreach ($products as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Item Description *</label>
        <input type="text" name="item_description" required placeholder="e.g. Samsung S25 Ultra 1TB" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Quantity *</label>
          <input type="number" name="quantity" min="1" value="1" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Unit Price *</label>
          <input type="number" step="0.01" min="0" name="unit_price" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Deposit Paid</label>
          <input type="number" step="0.01" min="0" name="deposit_paid" value="0" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Expected Date</label>
          <input type="date" name="expected_date" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Notes</label>
        <textarea name="notes" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm"></textarea>
      </div>
      <button type="submit" class="w-full py-2.5 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white text-sm font-semibold cursor-pointer">Save Pre-Order</button>
    </form>
  </div>

  <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
      <thead class="bg-slate-50 text-xs uppercase text-slate-500">
        <tr>
          <th class="text-left px-5 py-3 font-semibold">Pre-Order</th>
          <th class="text-left px-5 py-3 font-semibold">Customer</th>
          <th class="text-right px-5 py-3 font-semibold">Total / Balance</th>
          <th class="text-right px-5 py-3 font-semibold">Status</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php foreach ($preorders as $po): ?>
          <tr class="hover:bg-slate-50">
            <td class="px-5 py-3">
              <div class="font-bold text-slate-900"><?= e($po['preorder_number']) ?> — <?= e($po['item_description']) ?></div>
              <div class="text-xs text-slate-400">Qty: <?= (int)$po['quantity'] ?><?= $po['expected_date'] ? ' • ETA: ' . e($po['expected_date']) : '' ?></div>
            </td>
            <td class="px-5 py-3 text-slate-600"><?= e($po['customer_name']) ?></td>
            <td class="px-5 py-3 text-right">
              <div class="font-bold text-slate-900"><?= e(money($po['total_amount'])) ?></div>
              <div class="text-xs text-amber-600">Bal: <?= e(money($po['balance_due'])) ?></div>
            </td>
            <td class="px-5 py-3 text-right">
              <form method="post" class="inline">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="update_status">
                <input type="hidden" name="preorder_id" value="<?= (int)$po['id'] ?>">
                <select name="status" onchange="this.form.submit()" class="px-2.5 py-1 rounded-lg border text-xs font-semibold capitalize <?= status_badge_class($po['status']) ?>">
                  <?php foreach ($statuses as $st): ?>
                    <option value="<?= e($st) ?>" <?= $po['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                  <?php endforeach; ?>
                </select>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
