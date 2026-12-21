<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/sms.php';
$currentUser = require_auth();

$db = get_db();

// Auto-create extended repair columns/tables if migration hasn't been run yet
try {
    $db->query('SELECT 1 FROM repair_parts LIMIT 1');
} catch (Throwable $e) {
    ob_start();
    require_once __DIR__ . '/database/migrate_repairs.php';
    ob_end_clean();
}

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    flash('error', 'Invalid repair ticket ID.');
    redirect('repairs.php');
}

function recalc_repair_totals(PDO $db, int $repairId): void
{
    $partsTotal = (float)$db->query("SELECT COALESCE(SUM(line_total), 0) FROM repair_parts WHERE repair_id = {$repairId}")->fetchColumn();
    $paidTotal  = (float)$db->query("SELECT COALESCE(SUM(amount), 0) FROM repair_payments WHERE repair_id = {$repairId}")->fetchColumn();
    $labour     = (float)$db->query("SELECT labour_charge FROM repairs WHERE id = {$repairId}")->fetchColumn();
    $quoted     = $partsTotal + $labour;

    $db->prepare('UPDATE repairs SET parts_total = ?, quoted_amount = ?, final_cost = ?, amount_paid = ? WHERE id = ?')
       ->execute([$partsTotal, $quoted, $quoted, $paidTotal, $repairId]);
}

$statuses = ['pending','diagnosing','waiting_parts','in_repair','ready','delivered','cancelled'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_details') {
        $status = $_POST['status'] ?? 'pending';
        if (!in_array($status, $statuses, true)) {
            $status = 'pending';
        }
        $warrantyDays = max(0, (int)($_POST['warranty_days'] ?? 30));
        $deliveredSql = $status === 'delivered'
            ? ', delivered_at = COALESCE(delivered_at, NOW()), warranty_expires_at = DATE_ADD(CURDATE(), INTERVAL ? DAY)'
            : ', warranty_expires_at = warranty_expires_at';

        $sql = "UPDATE repairs SET technician_id = ?, status = ?, diagnosis_notes = ?, labour_charge = ?, warranty_days = ?, promised_date = ?, condition_notes = ?, accessories_received = ? {$deliveredSql} WHERE id = ?";
        $args = [
            !empty($_POST['technician_id']) ? (int)$_POST['technician_id'] : null,
            $status,
            trim($_POST['diagnosis_notes'] ?? '') ?: null,
            max(0, (float)($_POST['labour_charge'] ?? 0)),
            $warrantyDays,
            ($_POST['promised_date'] ?? '') ?: null,
            trim($_POST['condition_notes'] ?? '') ?: null,
            trim($_POST['accessories_received'] ?? '') ?: null,
        ];
        if ($status === 'delivered') {
            $args[] = $warrantyDays;
        }
        $args[] = $id;
        $db->prepare($sql)->execute($args);
        recalc_repair_totals($db, $id);
        log_activity((int)$currentUser['id'], 'repair_updated', 'repair', $id, "Updated details/status: {$status}");
        flash('success', 'Repair details updated.');
        redirect("repair_view.php?id={$id}");
    }

    if ($action === 'update_approval') {
        $approval = $_POST['approval_status'] ?? 'pending';
        if (!in_array($approval, ['pending','approved','rejected'], true)) {
            $approval = 'pending';
        }
        $approvedAt = $approval === 'approved' ? date('Y-m-d H:i:s') : null;
        $db->prepare('UPDATE repairs SET approval_status = ?, approved_at = ?, approval_notes = ? WHERE id = ?')
           ->execute([$approval, $approvedAt, trim($_POST['approval_notes'] ?? '') ?: null, $id]);
        log_activity((int)$currentUser['id'], 'repair_approval_' . $approval, 'repair', $id, trim($_POST['approval_notes'] ?? ''));
        flash('success', "Customer approval marked as {$approval}.");
        redirect("repair_view.php?id={$id}");
    }

    if ($action === 'add_part') {
        $productId = !empty($_POST['product_id']) ? (int)$_POST['product_id'] : null;
        $qty = max(1, (int)($_POST['quantity'] ?? 1));
        $partName = trim($_POST['part_name'] ?? '');
        $unitPrice = max(0, (float)($_POST['unit_price'] ?? 0));
        $unitCost = 0.0;

        if ($productId) {
            $pStmt = $db->prepare('SELECT name, cost_price, selling_price, stock_qty FROM products WHERE id = ? LIMIT 1');
            $pStmt->execute([$productId]);
            $prod = $pStmt->fetch();
            if ($prod) {
                $partName = $partName ?: $prod['name'];
                $unitCost = (float)$prod['cost_price'];
                if ($unitPrice <= 0) {
                    $unitPrice = (float)$prod['selling_price'];
                }
                $db->prepare('UPDATE products SET stock_qty = GREATEST(0, stock_qty - ?) WHERE id = ?')->execute([$qty, $productId]);
            }
        }

        if ($partName !== '') {
            $lineTotal = $qty * $unitPrice;
            $db->prepare('INSERT INTO repair_parts (repair_id, product_id, part_name, quantity, unit_cost, unit_price, line_total) VALUES (?, ?, ?, ?, ?, ?, ?)')
               ->execute([$id, $productId, $partName, $qty, $unitCost, $unitPrice, $lineTotal]);
            recalc_repair_totals($db, $id);
            log_activity((int)$currentUser['id'], 'repair_part_added', 'repair', $id, "Part: {$partName} x{$qty}");
            flash('success', "Added part: {$partName}.");
        }
        redirect("repair_view.php?id={$id}");
    }

    if ($action === 'delete_part') {
        $partId = (int)($_POST['part_id'] ?? 0);
        $pStmt = $db->prepare('SELECT product_id, quantity, part_name FROM repair_parts WHERE id = ? AND repair_id = ?');
        $pStmt->execute([$partId, $id]);
        $part = $pStmt->fetch();
        if ($part) {
            if ($part['product_id']) {
                $db->prepare('UPDATE products SET stock_qty = stock_qty + ? WHERE id = ?')->execute([(int)$part['quantity'], (int)$part['product_id']]);
            }
            $db->prepare('DELETE FROM repair_parts WHERE id = ?')->execute([$partId]);
            recalc_repair_totals($db, $id);
            log_activity((int)$currentUser['id'], 'repair_part_removed', 'repair', $id, "Removed part: {$part['part_name']}");
            flash('success', 'Part removed and stock restored.');
        }
        redirect("repair_view.php?id={$id}");
    }

    if ($action === 'add_payment') {
        $amount = max(0, (float)($_POST['amount'] ?? 0));
        if ($amount > 0) {
            $method = $_POST['payment_method'] ?? 'cash';
            $db->prepare('INSERT INTO repair_payments (repair_id, amount, payment_method, reference, notes, user_id) VALUES (?, ?, ?, ?, ?, ?)')
               ->execute([$id, $amount, $method, trim($_POST['reference'] ?? '') ?: null, trim($_POST['notes'] ?? '') ?: null, (int)$currentUser['id']]);
            recalc_repair_totals($db, $id);
            log_activity((int)$currentUser['id'], 'repair_payment_added', 'repair', $id, "Payment {$amount} ({$method})");
            flash('success', 'Payment recorded.');
        }
        redirect("repair_view.php?id={$id}");
    }

    if ($action === 'upload_photo') {
        if (!empty($_FILES['photo']['name']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $allowed = ['jpg','jpeg','png','webp','gif'];
            $ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, $allowed, true) && $_FILES['photo']['size'] <= 5 * 1024 * 1024) {
                $uploadDir = __DIR__ . '/uploads/repairs';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                $filename = 'rpr_' . $id . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
                if (move_uploaded_file($_FILES['photo']['tmp_name'], $uploadDir . '/' . $filename)) {
                    $db->prepare('INSERT INTO repair_photos (repair_id, file_path, caption, uploaded_by) VALUES (?, ?, ?, ?)')
                       ->execute([$id, 'uploads/repairs/' . $filename, trim($_POST['caption'] ?? '') ?: null, (int)$currentUser['id']]);
                    log_activity((int)$currentUser['id'], 'repair_photo_uploaded', 'repair', $id, $filename);
                    flash('success', 'Device photo uploaded.');
                }
            } else {
                flash('error', 'Invalid image file (allowed: jpg, png, webp, gif, max 5MB).');
            }
        }
        redirect("repair_view.php?id={$id}");
    }

    if ($action === 'send_notification') {
        $message = trim($_POST['message'] ?? '');
        $rStmt = $db->prepare('SELECT r.ticket_number, c.phone FROM repairs r JOIN customers c ON c.id = r.customer_id WHERE r.id = ?');
        $rStmt->execute([$id]);
        $info = $rStmt->fetch();
        if ($info && $message !== '') {
            $res = send_sms($info['phone'], $message, (int)$currentUser['id'], 'repair', $id);
            $db->prepare('INSERT INTO repair_notifications (repair_id, channel, message, status, sent_by) VALUES (?, ?, ?, ?, ?)')
               ->execute([$id, 'sms', $message, $res['success'] ? ($res['provider'] ?? 'sent') : 'failed', (int)$currentUser['id']]);
            flash($res['success'] ? 'success' : 'error', $res['message']);
        }
        redirect("repair_view.php?id={$id}");
    }
}

$stmt = $db->prepare("
    SELECT r.*, c.full_name AS customer_name, c.phone AS customer_phone, c.email AS customer_email, u.full_name AS tech_name
    FROM repairs r
    JOIN customers c ON c.id = r.customer_id
    LEFT JOIN users u ON u.id = r.technician_id
    WHERE r.id = ?
    LIMIT 1
");
$stmt->execute([$id]);
$repair = $stmt->fetch();
if (!$repair) {
    flash('error', 'Repair ticket not found.');
    redirect('repairs.php');
}

$pageTitle = 'Repair ' . $repair['ticket_number'];
require_once __DIR__ . '/includes/header.php';

$techs = $db->query("SELECT id, full_name FROM users WHERE role IN ('technician','admin','manager') AND is_active = 1 ORDER BY full_name")->fetchAll();
$products = $db->query('SELECT id, name, sku, stock_qty, selling_price FROM products WHERE is_active = 1 ORDER BY name ASC')->fetchAll();
$parts = $db->prepare('SELECT * FROM repair_parts WHERE repair_id = ? ORDER BY id ASC');
$parts->execute([$id]);
$parts = $parts->fetchAll();

$payments = $db->prepare('SELECT p.*, u.full_name AS user_name FROM repair_payments p LEFT JOIN users u ON u.id = p.user_id WHERE p.repair_id = ? ORDER BY p.id DESC');
$payments->execute([$id]);
$payments = $payments->fetchAll();

$photos = $db->prepare('SELECT * FROM repair_photos WHERE repair_id = ? ORDER BY id DESC');
$photos->execute([$id]);
$photos = $photos->fetchAll();

$notifications = $db->prepare('SELECT n.*, u.full_name AS user_name FROM repair_notifications n LEFT JOIN users u ON u.id = n.sent_by WHERE n.repair_id = ? ORDER BY n.id DESC');
$notifications->execute([$id]);
$notifications = $notifications->fetchAll();

$totalQuoted = (float)($repair['quoted_amount'] ?? 0) > 0 ? (float)$repair['quoted_amount'] : (float)($repair['estimated_cost'] ?? 0);
$paidAmount  = (float)($repair['amount_paid'] ?? 0) > 0 ? (float)$repair['amount_paid'] : (float)($repair['deposit_paid'] ?? 0);
$balanceDue  = max(0, $totalQuoted - $paidAmount);
?>

<div class="flex flex-wrap items-center justify-between gap-3 mb-6">
  <div>
    <a href="repairs.php" class="text-xs font-semibold text-cyan-600 hover:underline">&larr; Back to Repairs</a>
    <h2 class="text-xl font-extrabold text-slate-900 mt-1"><?= e($repair['ticket_number']) ?> — <?= e($repair['device_brand_model']) ?></h2>
    <p class="text-sm text-slate-500">Customer: <strong class="text-slate-800"><?= e($repair['customer_name']) ?></strong> · <?= e($repair['customer_phone']) ?></p>
  </div>
  <div class="flex items-center gap-2">
    <span class="px-3 py-1.5 rounded-full text-xs font-semibold border capitalize <?= status_badge_class($repair['status']) ?>">
      <?= e(str_replace('_', ' ', $repair['status'])) ?>
    </span>
    <a href="repair_job_card.php?id=<?= (int)$repair['id'] ?>" target="_blank"
       class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold transition">
      Print Job Card
    </a>
  </div>
</div>

<!-- Summary Cards -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
  <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4">
    <div class="text-xs font-semibold uppercase text-slate-500">Parts + Labour</div>
    <div class="text-xl font-extrabold text-slate-900 mt-1"><?= e(money($totalQuoted)) ?></div>
    <div class="text-xs text-slate-400">Parts: <?= e(money($repair['parts_total'])) ?> · Labour: <?= e(money($repair['labour_charge'])) ?></div>
  </div>
  <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4">
    <div class="text-xs font-semibold uppercase text-slate-500">Amount Paid</div>
    <div class="text-xl font-extrabold text-emerald-600 mt-1"><?= e(money($repair['amount_paid'])) ?></div>
  </div>
  <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4">
    <div class="text-xs font-semibold uppercase text-slate-500">Balance Due</div>
    <div class="text-xl font-extrabold <?= $balanceDue > 0 ? 'text-rose-600' : 'text-emerald-600' ?> mt-1"><?= e(money($balanceDue)) ?></div>
  </div>
  <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4">
    <div class="text-xs font-semibold uppercase text-slate-500">Warranty</div>
    <div class="text-xl font-extrabold text-slate-900 mt-1"><?= (int)$repair['warranty_days'] ?> days</div>
    <div class="text-xs text-slate-400"><?= $repair['warranty_expires_at'] ? 'Expires ' . e($repair['warranty_expires_at']) : 'Starts on delivery' ?></div>
  </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
  <!-- Left Column: Details, Approval, Photos -->
  <div class="lg:col-span-2 space-y-6">
    <!-- Details & Diagnosis -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
      <h3 class="font-bold text-slate-900 mb-3">Job Details, Assignment &amp; Diagnosis</h3>
      <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs bg-slate-50 rounded-xl p-3 mb-4">
        <div><span class="text-slate-400 block">Type</span><strong class="capitalize"><?= e($repair['device_type']) ?></strong></div>
        <div><span class="text-slate-400 block">Color</span><strong><?= e($repair['device_color'] ?: '—') ?></strong></div>
        <div><span class="text-slate-400 block">IMEI / Serial</span><strong class="font-mono"><?= e($repair['serial_imei'] ?: '—') ?></strong></div>
        <div><span class="text-slate-400 block">Passcode</span><strong class="font-mono"><?= e($repair['device_passcode'] ?: '—') ?></strong></div>
      </div>
      <div class="mb-4 text-sm">
        <div class="text-xs font-semibold text-slate-500 uppercase mb-1">Reported Problem</div>
        <p class="text-slate-800 bg-slate-50 rounded-xl p-3"><?= nl2br(e($repair['issue_description'])) ?></p>
      </div>
      <form method="post" class="space-y-3">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="update_details">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
          <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">Status</label>
            <select name="status" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white capitalize">
              <?php foreach ($statuses as $st): ?>
                <option value="<?= e($st) ?>" <?= $repair['status'] === $st ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $st)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">Technician</label>
            <select name="technician_id" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
              <option value="">Unassigned</option>
              <?php foreach ($techs as $t): ?>
                <option value="<?= (int)$t['id'] ?>" <?= (int)$repair['technician_id'] === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['full_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">Promised Date</label>
            <input type="date" name="promised_date" value="<?= e($repair['promised_date'] ?? '') ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
          </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">Labour Charge</label>
            <input type="number" step="0.01" min="0" name="labour_charge" value="<?= e((string)$repair['labour_charge']) ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">Warranty (Days)</label>
            <input type="number" min="0" name="warranty_days" value="<?= (int)$repair['warranty_days'] ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
          </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">Accessories Received</label>
            <input type="text" name="accessories_received" value="<?= e($repair['accessories_received'] ?? '') ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-600 mb-1">Physical Condition</label>
            <input type="text" name="condition_notes" value="<?= e($repair['condition_notes'] ?? '') ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
          </div>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Technician Diagnosis Notes</label>
          <textarea name="diagnosis_notes" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm"><?= e($repair['diagnosis_notes'] ?? '') ?></textarea>
        </div>
        <button type="submit" class="px-5 py-2 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white text-sm font-semibold">Save Changes</button>
      </form>
    </div>

    <!-- Repair Parts Inventory -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
      <h3 class="font-bold text-slate-900 mb-3">Repair Parts Used</h3>
      <form method="post" class="grid grid-cols-1 sm:grid-cols-12 gap-2 mb-4 items-end">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="add_part">
        <div class="sm:col-span-4">
          <label class="block text-[11px] font-semibold text-slate-500 mb-1">From Inventory (optional)</label>
          <select name="product_id" class="w-full px-2.5 py-2 rounded-xl border border-slate-300 text-xs bg-white">
            <option value="">— Custom Part —</option>
            <?php foreach ($products as $p): ?>
              <option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?> (<?= (int)$p['stock_qty'] ?> in stock · <?= e(money($p['selling_price'])) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="sm:col-span-3">
          <label class="block text-[11px] font-semibold text-slate-500 mb-1">Part Name</label>
          <input type="text" name="part_name" placeholder="Auto or custom" class="w-full px-2.5 py-2 rounded-xl border border-slate-300 text-xs">
        </div>
        <div class="sm:col-span-1">
          <label class="block text-[11px] font-semibold text-slate-500 mb-1">Qty</label>
          <input type="number" min="1" name="quantity" value="1" class="w-full px-2 py-2 rounded-xl border border-slate-300 text-xs">
        </div>
        <div class="sm:col-span-2">
          <label class="block text-[11px] font-semibold text-slate-500 mb-1">Unit Price</label>
          <input type="number" step="0.01" min="0" name="unit_price" placeholder="Auto" class="w-full px-2.5 py-2 rounded-xl border border-slate-300 text-xs">
        </div>
        <div class="sm:col-span-2">
          <button type="submit" class="w-full py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold">Add Part</button>
        </div>
      </form>
      <table class="w-full text-xs">
        <thead class="bg-slate-50 text-slate-500 uppercase">
          <tr>
            <th class="text-left px-3 py-2">Part</th>
            <th class="text-right px-3 py-2">Qty</th>
            <th class="text-right px-3 py-2">Unit Price</th>
            <th class="text-right px-3 py-2">Total</th>
            <th class="px-3 py-2"></th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php if (empty($parts)): ?>
            <tr><td colspan="5" class="px-3 py-4 text-center text-slate-400">No parts added yet.</td></tr>
          <?php endif; ?>
          <?php foreach ($parts as $pt): ?>
            <tr>
              <td class="px-3 py-2 font-medium text-slate-800"><?= e($pt['part_name']) ?></td>
              <td class="px-3 py-2 text-right"><?= (int)$pt['quantity'] ?></td>
              <td class="px-3 py-2 text-right"><?= e(money($pt['unit_price'])) ?></td>
              <td class="px-3 py-2 text-right font-bold"><?= e(money($pt['line_total'])) ?></td>
              <td class="px-3 py-2 text-right">
                <form method="post" class="inline">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="delete_part">
                  <input type="hidden" name="part_id" value="<?= (int)$pt['id'] ?>">
                  <button type="submit" class="text-rose-600 hover:underline font-semibold">Remove</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- Device Photos -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
      <h3 class="font-bold text-slate-900 mb-3">Device Photographs</h3>
      <form method="post" enctype="multipart/form-data" class="flex flex-wrap gap-2 mb-4 items-center">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="upload_photo">
        <input type="file" name="photo" accept="image/*" required class="text-xs text-slate-600">
        <input type="text" name="caption" placeholder="Caption (e.g. Cracked screen)" class="px-3 py-1.5 rounded-xl border border-slate-300 text-xs flex-1 min-w-[160px]">
        <button type="submit" class="px-4 py-1.5 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white text-xs font-semibold">Upload</button>
      </form>
      <?php if (empty($photos)): ?>
        <div class="text-xs text-slate-400">No photos uploaded yet.</div>
      <?php else: ?>
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
          <?php foreach ($photos as $ph): ?>
            <a href="<?= e($ph['file_path']) ?>" target="_blank" class="block rounded-xl overflow-hidden border border-slate-200 bg-slate-50">
              <img src="<?= e($ph['file_path']) ?>" alt="<?= e($ph['caption'] ?? 'Device photo') ?>" class="w-full h-32 object-cover">
              <?php if ($ph['caption']): ?>
                <div class="px-2 py-1 text-[11px] text-slate-600 truncate"><?= e($ph['caption']) ?></div>
              <?php endif; ?>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Right Column: Quotation Approval, Payments, Notifications -->
  <div class="space-y-6">
    <!-- Customer Approval -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
      <h3 class="font-bold text-slate-900 mb-2">Quotation Approval</h3>
      <div class="text-xs text-slate-500 mb-3">
        Status: <strong class="capitalize text-slate-800"><?= e($repair['approval_status'] ?? 'pending') ?></strong>
        <?php if ($repair['approved_at']): ?> · <?= e($repair['approved_at']) ?><?php endif; ?>
      </div>
      <form method="post" class="space-y-3">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="update_approval">
        <select name="approval_status" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
          <option value="pending" <?= ($repair['approval_status'] ?? '') === 'pending' ? 'selected' : '' ?>>Pending Customer Decision</option>
          <option value="approved" <?= ($repair['approval_status'] ?? '') === 'approved' ? 'selected' : '' ?>>Approved by Customer</option>
          <option value="rejected" <?= ($repair['approval_status'] ?? '') === 'rejected' ? 'selected' : '' ?>>Rejected by Customer</option>
        </select>
        <input type="text" name="approval_notes" value="<?= e($repair['approval_notes'] ?? '') ?>" placeholder="Approval notes..." class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        <button type="submit" class="w-full py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold">Update Approval</button>
      </form>
    </div>

    <!-- Repair Payments -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
      <h3 class="font-bold text-slate-900 mb-3">Repair Payments</h3>
      <form method="post" class="space-y-2.5 mb-4">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="add_payment">
        <input type="number" step="0.01" min="0.01" name="amount" placeholder="Amount" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        <select name="payment_method" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
          <option value="cash">Cash</option>
          <option value="mobile_money">Mobile Money</option>
          <option value="card">Card</option>
          <option value="bank_transfer">Bank Transfer</option>
        </select>
        <input type="text" name="reference" placeholder="Reference / MoMo ID (optional)" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        <button type="submit" class="w-full py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold">Record Payment</button>
      </form>
      <div class="space-y-2">
        <?php if (empty($payments)): ?>
          <div class="text-xs text-slate-400">No payments recorded yet.</div>
        <?php endif; ?>
        <?php foreach ($payments as $pay): ?>
          <div class="flex items-center justify-between text-xs border-b border-slate-100 pb-2">
            <div>
              <div class="font-bold text-slate-800"><?= e(money($pay['amount'])) ?> <span class="font-normal text-slate-400 uppercase">(<?= e(str_replace('_', ' ', $pay['payment_method'])) ?>)</span></div>
              <div class="text-[11px] text-slate-400"><?= e($pay['reference'] ?: $pay['notes'] ?: '') ?> · <?= e(date('M j, H:i', strtotime($pay['created_at']))) ?></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Customer Notifications -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
      <h3 class="font-bold text-slate-900 mb-3">Customer Notifications (SMS)</h3>
      <form method="post" class="space-y-2.5 mb-4">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="send_notification">
        <textarea name="message" rows="3" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">Hello <?= e($repair['customer_name']) ?>, your <?= e($repair['device_brand_model']) ?> (<?= e($repair['ticket_number']) ?>) status is now: <?= e(str_replace('_', ' ', $repair['status'])) ?>.</textarea>
        <button type="submit" class="w-full py-2 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white text-xs font-semibold">Send SMS Update</button>
      </form>
      <div class="space-y-2 max-h-48 overflow-y-auto">
        <?php foreach ($notifications as $n): ?>
          <div class="text-[11px] bg-slate-50 rounded-lg p-2 border border-slate-100">
            <div class="text-slate-700"><?= e($n['message']) ?></div>
            <div class="text-slate-400 mt-1"><?= e(date('M j, H:i', strtotime($n['created_at']))) ?> · Status: <?= e($n['status']) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
