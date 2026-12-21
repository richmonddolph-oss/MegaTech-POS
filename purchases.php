<?php
$pageTitle = 'Purchases & Stock-In';
require_once __DIR__ . '/includes/header.php';

$db = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf_token'] ?? '')) {
    $supplierId = (int)$_POST['supplier_id'];
    $productId = (int)$_POST['product_id'];
    $qty = max(1, (int)$_POST['quantity']);
    $unitCost = max(0, (float)$_POST['unit_cost']);
    $total = round($qty * $unitCost, 2);
    $purchasedAt = $_POST['purchased_at'] ?: date('Y-m-d');
    $notes = trim($_POST['notes'] ?? '');

    try {
        $db->beginTransaction();
        $ref = generate_code('PO', 'purchases', 'reference_number');
        $db->prepare('INSERT INTO purchases (reference_number, supplier_id, user_id, total_amount, status, notes, purchased_at) VALUES (?, ?, ?, ?, "received", ?, ?)')
           ->execute([$ref, $supplierId, (int)$currentUser['id'], $total, $notes ?: null, $purchasedAt]);
        $poId = (int)$db->lastInsertId();

        $db->prepare('INSERT INTO purchase_items (purchase_id, product_id, quantity, unit_cost, line_total) VALUES (?, ?, ?, ?, ?)')
           ->execute([$poId, $productId, $qty, $unitCost, $total]);

        $db->prepare('UPDATE products SET stock_qty = stock_qty + ?, cost_price = ? WHERE id = ?')
           ->execute([$qty, $unitCost, $productId]);

        $db->commit();
        log_activity((int)$currentUser['id'], 'purchase_received', 'purchase', $poId, "PO {$ref} total {$total}");
        flash('success', "Purchase {$ref} recorded and stock incremented by {$qty}.");
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        flash('error', 'Failed to record purchase: ' . $e->getMessage());
    }
    redirect('purchases.php');
}

$suppliers = $db->query('SELECT id, company_name FROM suppliers ORDER BY company_name')->fetchAll();
$products = $db->query('SELECT id, name, sku, cost_price FROM products WHERE is_active = 1 ORDER BY name')->fetchAll();
$purchases = $db->query("
    SELECT po.*, s.company_name, u.full_name AS buyer_name
    FROM purchases po
    JOIN suppliers s ON s.id = po.supplier_id
    JOIN users u ON u.id = po.user_id
    ORDER BY po.id DESC LIMIT 50
")->fetchAll();
?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
  <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
    <h2 class="font-bold text-slate-900 mb-4">Record Stock-In Purchase</h2>
    <form method="post" class="space-y-3">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Supplier *</label>
        <select name="supplier_id" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
          <?php foreach ($suppliers as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['company_name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Product *</label>
        <select name="product_id" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
          <?php foreach ($products as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?> (<?= e($p['sku']) ?>)</option><?php endforeach; ?>
        </select>
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Quantity *</label>
          <input type="number" name="quantity" min="1" value="1" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Unit Cost *</label>
          <input type="number" step="0.01" min="0" name="unit_cost" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Purchase Date</label>
        <input type="date" name="purchased_at" value="<?= date('Y-m-d') ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Notes</label>
        <textarea name="notes" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm"></textarea>
      </div>
      <button type="submit" class="w-full py-2.5 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white text-sm font-semibold cursor-pointer">Receive Stock</button>
    </form>
  </div>

  <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 font-bold text-slate-900 text-sm">Purchase History</div>
    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead class="bg-slate-50 text-xs uppercase text-slate-500">
          <tr>
            <th class="text-left px-5 py-3 font-semibold">Reference</th>
            <th class="text-left px-5 py-3 font-semibold">Supplier</th>
            <th class="text-left px-5 py-3 font-semibold">Date</th>
            <th class="text-right px-5 py-3 font-semibold">Total</th>
            <th class="text-right px-5 py-3 font-semibold">Status</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php if (!$purchases): ?>
            <tr><td colspan="5" class="px-5 py-10 text-center text-slate-400">No purchase orders recorded yet.</td></tr>
          <?php else: foreach ($purchases as $po): ?>
            <tr class="hover:bg-slate-50">
              <td class="px-5 py-3 font-bold text-slate-900"><?= e($po['reference_number']) ?></td>
              <td class="px-5 py-3 text-slate-700"><?= e($po['company_name']) ?></td>
              <td class="px-5 py-3 text-slate-500"><?= e($po['purchased_at']) ?></td>
              <td class="px-5 py-3 text-right font-bold"><?= e(money($po['total_amount'])) ?></td>
              <td class="px-5 py-3 text-right">
                <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold border capitalize <?= status_badge_class($po['status']) ?>"><?= e($po['status']) ?></span>
              </td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
