<?php
$pageTitle = 'Repair Management';
require_once __DIR__ . '/includes/header.php';

$db = get_db();

$statuses = ['pending','diagnosing','waiting_parts','in_repair','ready','delivered','cancelled'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';
    if ($action === 'create') {
        $ticket = generate_code('RPR', 'repairs', 'ticket_number');
        $deposit = max(0, (float)($_POST['deposit_paid'] ?? 0));
        $estimated = max(0, (float)($_POST['estimated_cost'] ?? 0));
        $warrantyDays = max(0, (int)($_POST['warranty_days'] ?? 30));

        $stmt = $db->prepare('
            INSERT INTO repairs (
                ticket_number, customer_id, technician_id, device_type, device_brand_model,
                device_color, serial_imei, device_passcode, accessories_received, condition_notes,
                issue_description, estimated_cost, deposit_paid, amount_paid, warranty_days, promised_date
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');
        $stmt->execute([
            $ticket,
            (int)$_POST['customer_id'],
            !empty($_POST['technician_id']) ? (int)$_POST['technician_id'] : null,
            $_POST['device_type'] ?? 'smartphone',
            trim($_POST['device_brand_model']),
            trim($_POST['device_color'] ?? '') ?: null,
            trim($_POST['serial_imei'] ?? '') ?: null,
            trim($_POST['device_passcode'] ?? '') ?: null,
            trim($_POST['accessories_received'] ?? '') ?: null,
            trim($_POST['condition_notes'] ?? '') ?: null,
            trim($_POST['issue_description']),
            $estimated,
            $deposit,
            $deposit,
            $warrantyDays,
            ($_POST['promised_date'] ?? '') ?: null,
        ]);
        $repairId = (int)$db->lastInsertId();

        // Record initial deposit as payment
        if ($deposit > 0) {
            $db->prepare('INSERT INTO repair_payments (repair_id, amount, payment_method, notes, user_id) VALUES (?, ?, ?, ?, ?)')
               ->execute([$repairId, $deposit, $_POST['deposit_method'] ?? 'cash', 'Initial deposit', (int)$currentUser['id']]);
        }

        // Handle optional device photo upload
        if (!empty($_FILES['device_photo']['name']) && $_FILES['device_photo']['error'] === UPLOAD_ERR_OK) {
            $allowed = ['jpg','jpeg','png','webp','gif'];
            $ext = strtolower(pathinfo($_FILES['device_photo']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, $allowed, true) && $_FILES['device_photo']['size'] <= 5 * 1024 * 1024) {
                $uploadDir = __DIR__ . '/uploads/repairs';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                $filename = 'rpr_' . $repairId . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
                if (move_uploaded_file($_FILES['device_photo']['tmp_name'], $uploadDir . '/' . $filename)) {
                    $db->prepare('INSERT INTO repair_photos (repair_id, file_path, caption, uploaded_by) VALUES (?, ?, ?, ?)')
                       ->execute([$repairId, 'uploads/repairs/' . $filename, 'Intake photo', (int)$currentUser['id']]);
                }
            }
        }

        log_activity((int)$currentUser['id'], 'repair_created', 'repair', $repairId, "Ticket {$ticket} — " . trim($_POST['device_brand_model']));
        flash('success', "Repair ticket {$ticket} registered.");
        redirect('repair_view.php?id=' . $repairId);
    } elseif ($action === 'update_status') {
        $id = (int)$_POST['repair_id'];
        $status = $_POST['status'] ?? 'pending';
        if (in_array($status, $statuses, true)) {
            $deliveredSql = $status === 'delivered'
                ? ', delivered_at = NOW(), warranty_expires_at = DATE_ADD(CURDATE(), INTERVAL warranty_days DAY)'
                : '';
            $db->prepare("UPDATE repairs SET status = ? {$deliveredSql} WHERE id = ?")->execute([$status, $id]);
            log_activity((int)$currentUser['id'], 'repair_status_updated', 'repair', $id, "Status changed to {$status}");
            flash('success', 'Repair status updated.');
        }
        redirect('repairs.php');
    }
}

$q = trim($_GET['q'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(r.ticket_number LIKE ? OR r.device_brand_model LIKE ? OR r.serial_imei LIKE ? OR c.full_name LIKE ? OR c.phone LIKE ?)';
    $like = "%{$q}%";
    array_push($params, $like, $like, $like, $like, $like);
}
if ($statusFilter !== '' && in_array($statusFilter, $statuses, true)) {
    $where[] = 'r.status = ?';
    $params[] = $statusFilter;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$kpiTotal     = (int)$db->query('SELECT COUNT(*) FROM repairs')->fetchColumn();
$kpiActive    = (int)$db->query("SELECT COUNT(*) FROM repairs WHERE status IN ('pending','diagnosing','waiting_parts','in_repair')")->fetchColumn();
$kpiReady     = (int)$db->query("SELECT COUNT(*) FROM repairs WHERE status = 'ready'")->fetchColumn();
$kpiDelivered = (int)$db->query("SELECT COUNT(*) FROM repairs WHERE status = 'delivered'")->fetchColumn();

$customers = $db->query('SELECT id, full_name, phone FROM customers ORDER BY full_name')->fetchAll();
$techs = $db->query("SELECT id, full_name FROM users WHERE role IN ('technician','admin','manager') AND is_active = 1 ORDER BY full_name")->fetchAll();

$stmt = $db->prepare("
    SELECT r.*, c.full_name AS customer_name, c.phone AS customer_phone, u.full_name AS tech_name
    FROM repairs r
    JOIN customers c ON c.id = r.customer_id
    LEFT JOIN users u ON u.id = r.technician_id
    {$whereSql}
    ORDER BY r.id DESC
");
$stmt->execute($params);
$repairs = $stmt->fetchAll();
?>

<!-- KPI Summary -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
  <div class="rounded-2xl bg-gradient-to-br from-indigo-500 to-blue-600 p-5 text-white shadow-md shadow-indigo-500/20 hover:-translate-y-0.5 transition">
    <div class="text-xs font-semibold uppercase tracking-wider text-indigo-100">Total Jobs</div>
    <div class="text-2xl font-extrabold mt-2"><?= number_format($kpiTotal) ?></div>
    <div class="text-xs text-indigo-100 mt-1">All repair tickets</div>
  </div>
  <div class="rounded-2xl bg-gradient-to-br from-amber-500 to-orange-500 p-5 text-white shadow-md shadow-orange-500/20 hover:-translate-y-0.5 transition">
    <div class="text-xs font-semibold uppercase tracking-wider text-amber-100">In Progress</div>
    <div class="text-2xl font-extrabold mt-2"><?= number_format($kpiActive) ?></div>
    <div class="text-xs text-amber-100 mt-1">Active workbench</div>
  </div>
  <div class="rounded-2xl bg-gradient-to-br from-cyan-500 to-teal-500 p-5 text-white shadow-md shadow-cyan-500/20 hover:-translate-y-0.5 transition">
    <div class="text-xs font-semibold uppercase tracking-wider text-cyan-100">Ready for Pickup</div>
    <div class="text-2xl font-extrabold mt-2"><?= number_format($kpiReady) ?></div>
    <div class="text-xs text-cyan-100 mt-1">Awaiting customer</div>
  </div>
  <div class="rounded-2xl bg-gradient-to-br from-emerald-500 to-green-600 p-5 text-white shadow-md shadow-emerald-500/20 hover:-translate-y-0.5 transition">
    <div class="text-xs font-semibold uppercase tracking-wider text-emerald-100">Delivered</div>
    <div class="text-2xl font-extrabold mt-2"><?= number_format($kpiDelivered) ?></div>
    <div class="text-xs text-emerald-100 mt-1">Completed jobs</div>
  </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
  <!-- Registration Form -->
  <div class="bg-white rounded-3xl border border-slate-200/80 shadow-sm overflow-hidden">
    <div class="bg-gradient-to-r from-indigo-600 via-cyan-600 to-teal-500 px-5 py-4 text-white">
      <h2 class="font-bold text-sm tracking-wide">Register Repair Job</h2>
      <p class="text-[11px] text-cyan-100 mt-0.5">Log device intake, issue, and technician</p>
    </div>
    <div class="p-5">
    <form method="post" enctype="multipart/form-data" class="space-y-3">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="create">
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Customer *</label>
        <select name="customer_id" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
          <?php foreach ($customers as $c): ?>
            <option value="<?= (int)$c['id'] ?>"><?= e($c['full_name']) ?> (<?= e($c['phone']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Device Type</label>
          <select name="device_type" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
            <option value="smartphone">Smartphone</option>
            <option value="laptop">Laptop</option>
            <option value="tablet">Tablet</option>
            <option value="smartwatch">Smartwatch</option>
            <option value="accessory">Accessory</option>
            <option value="other">Other</option>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Technician</label>
          <select name="technician_id" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
            <option value="">Unassigned</option>
            <?php foreach ($techs as $t): ?>
              <option value="<?= (int)$t['id'] ?>"><?= e($t['full_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="grid grid-cols-3 gap-3">
        <div class="col-span-2">
          <label class="block text-xs font-semibold text-slate-600 mb-1">Brand &amp; Model *</label>
          <input type="text" name="device_brand_model" required placeholder="e.g. iPhone 15 Pro" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Color</label>
          <input type="text" name="device_color" placeholder="Black" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">IMEI / Serial</label>
          <input type="text" name="serial_imei" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Passcode / PIN</label>
          <input type="text" name="device_passcode" placeholder="Optional" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Accessories Received</label>
        <input type="text" name="accessories_received" placeholder="e.g. Charger, SIM tray, case" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Physical Condition</label>
        <input type="text" name="condition_notes" placeholder="Scratches, cracked back, dents..." class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Problem Description *</label>
        <textarea name="issue_description" rows="2" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm"></textarea>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Device Photo (optional, max 5MB)</label>
        <input type="file" name="device_photo" accept="image/*" class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-slate-100 file:text-slate-700 hover:file:bg-slate-200">
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Est. Cost</label>
          <input type="number" step="0.01" min="0" name="estimated_cost" value="0" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Deposit Paid</label>
          <input type="number" step="0.01" min="0" name="deposit_paid" value="0" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Deposit Method</label>
          <select name="deposit_method" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
            <option value="cash">Cash</option>
            <option value="mobile_money">Mobile Money</option>
            <option value="card">Card</option>
            <option value="bank_transfer">Bank Transfer</option>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Warranty (days)</label>
          <input type="number" min="0" name="warranty_days" value="30" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Promised Date</label>
        <input type="date" name="promised_date" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <button type="submit" class="w-full py-2.5 rounded-xl bg-gradient-to-r from-indigo-600 via-cyan-600 to-teal-500 hover:from-indigo-700 hover:to-teal-600 text-white text-sm font-bold shadow-md shadow-cyan-500/20 cursor-pointer transition">
        Register Repair Job
      </button>
    </form>
    </div>
  </div>

  <!-- Tickets List -->
  <div class="lg:col-span-2 space-y-4">
    <form method="get" class="rounded-2xl bg-gradient-to-r from-indigo-600 via-cyan-600 to-teal-500 shadow-md shadow-cyan-500/15 p-4 flex flex-wrap gap-3 items-center">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search ticket, device, IMEI, customer..."
             class="flex-1 min-w-[200px] px-3.5 py-2 rounded-xl border-0 bg-white text-sm shadow-sm focus:outline-none focus:ring-2 focus:ring-white/60">
      <select name="status" class="px-3 py-2 rounded-xl border-0 bg-white text-sm font-medium text-slate-700 shadow-sm">
        <option value="">All Statuses</option>
        <?php foreach ($statuses as $st): ?>
          <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $st))) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-sm font-semibold shadow-sm transition">Filter</button>
      <?php if ($q !== '' || $statusFilter !== ''): ?>
        <a href="repairs.php" class="px-3 py-2 rounded-xl bg-white/20 hover:bg-white/30 text-white text-sm font-semibold transition">Reset</a>
      <?php endif; ?>
    </form>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-x-auto">
      <table class="w-full text-sm">
        <thead class="bg-slate-50 text-xs uppercase text-slate-500 border-b border-slate-200">
          <tr>
            <th class="text-left px-5 py-3 font-semibold">Ticket / Device</th>
            <th class="text-left px-5 py-3 font-semibold">Customer / Tech</th>
            <th class="text-right px-5 py-3 font-semibold">Quote / Paid</th>
            <th class="text-right px-5 py-3 font-semibold">Status</th>
            <th class="text-right px-5 py-3 font-semibold">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php if (empty($repairs)): ?>
            <tr><td colspan="5" class="px-5 py-10 text-center text-slate-400">No repair tickets found.</td></tr>
          <?php endif; ?>
          <?php foreach ($repairs as $r):
            $quotedVal = (float)($r['quoted_amount'] ?? 0);
            $finalVal  = (float)($r['final_cost'] ?? 0);
            $estVal    = (float)($r['estimated_cost'] ?? 0);
            $totalDue  = $quotedVal > 0 ? $quotedVal : ($finalVal > 0 ? $finalVal : $estVal);
            $paidVal   = (float)($r['amount_paid'] ?? 0);
            $depVal    = (float)($r['deposit_paid'] ?? 0);
            $paid      = $paidVal > 0 ? $paidVal : $depVal;
          ?>
            <tr class="hover:bg-slate-50">
              <td class="px-5 py-3">
                <a href="repair_view.php?id=<?= (int)$r['id'] ?>" class="font-bold text-slate-900 hover:text-cyan-600">
                  <?= e($r['ticket_number']) ?> — <?= e($r['device_brand_model']) ?>
                </a>
                <div class="text-xs text-slate-500 line-clamp-1"><?= e($r['issue_description']) ?></div>
                <?php if (($r['approval_status'] ?? 'pending') !== 'pending'): ?>
                  <span class="inline-block mt-1 px-2 py-0.5 rounded-full text-[10px] font-semibold border <?= $r['approval_status'] === 'approved' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200' ?>">
                    Quote <?= e($r['approval_status']) ?>
                  </span>
                <?php endif; ?>
              </td>
              <td class="px-5 py-3 text-slate-600">
                <div class="font-medium text-slate-800"><?= e($r['customer_name']) ?></div>
                <div class="text-xs text-slate-400"><?= e($r['tech_name'] ?: 'Unassigned') ?></div>
              </td>
              <td class="px-5 py-3 text-right whitespace-nowrap">
                <div class="font-bold text-slate-900"><?= e(money($totalDue)) ?></div>
                <div class="text-xs text-emerald-600">Paid: <?= e(money($paid)) ?></div>
              </td>
              <td class="px-5 py-3 text-right">
                <form method="post" class="inline">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="update_status">
                  <input type="hidden" name="repair_id" value="<?= (int)$r['id'] ?>">
                  <select name="status" onchange="this.form.submit()" class="px-2.5 py-1 rounded-lg border text-xs font-semibold capitalize <?= status_badge_class($r['status']) ?>">
                    <?php foreach ($statuses as $st): ?>
                      <option value="<?= e($st) ?>" <?= $r['status'] === $st ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $st)) ?></option>
                    <?php endforeach; ?>
                  </select>
                </form>
              </td>
              <td class="px-5 py-3 text-right whitespace-nowrap space-x-1.5">
                <a href="repair_view.php?id=<?= (int)$r['id'] ?>" class="inline-block px-2.5 py-1 rounded-lg bg-cyan-50 hover:bg-cyan-100 text-cyan-700 text-xs font-semibold">Manage</a>
                <a href="repair_job_card.php?id=<?= (int)$r['id'] ?>" target="_blank" class="inline-block px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold">Job Card</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
