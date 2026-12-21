<?php
require_once __DIR__ . '/includes/auth.php';
$currentUser = require_auth();

$db = get_db();
$id = (int)($_GET['id'] ?? 0);
$stmt = $db->prepare("
    SELECT r.*, c.full_name AS customer_name, c.phone AS customer_phone, c.email AS customer_email, c.address AS customer_address,
           u.full_name AS tech_name
    FROM repairs r
    JOIN customers c ON c.id = r.customer_id
    LEFT JOIN users u ON u.id = r.technician_id
    WHERE r.id = ?
    LIMIT 1
");
$stmt->execute([$id]);
$repair = $stmt->fetch();
if (!$repair) {
    http_response_code(404);
    echo 'Repair ticket not found.';
    exit;
}

$partsStmt = $db->prepare('SELECT * FROM repair_parts WHERE repair_id = ? ORDER BY id ASC');
$partsStmt->execute([$id]);
$parts = $partsStmt->fetchAll();

$totalQuoted = (float)($repair['quoted_amount'] ?? 0) > 0 ? (float)$repair['quoted_amount'] : (float)($repair['estimated_cost'] ?? 0);
$paid = (float)($repair['amount_paid'] ?? 0) > 0 ? (float)$repair['amount_paid'] : (float)($repair['deposit_paid'] ?? 0);
$balance = max(0, $totalQuoted - $paid);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Job Card <?= e($repair['ticket_number']) ?> — <?= e(setting('business_name', 'MegaTech Nexus')) ?></title>
  <script src="https://cdn.tailwindcss.com"></script>
  <style>
    @media print { .no-print { display: none !important; } body { background: #fff; } }
  </style>
</head>
<body class="bg-slate-100 p-6 text-slate-900">
  <div class="max-w-3xl mx-auto bg-white rounded-2xl shadow-sm border border-slate-200 p-8">
    <div class="no-print flex justify-between items-center mb-6 pb-4 border-b border-slate-200">
      <a href="repair_view.php?id=<?= (int)$repair['id'] ?>" class="text-sm font-semibold text-cyan-600 hover:underline">&larr; Back to Ticket</a>
      <button onclick="window.print()" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-sm font-semibold">Print Job Card</button>
    </div>

    <div class="flex justify-between items-start border-b border-slate-200 pb-5 mb-5">
      <div>
        <h1 class="text-2xl font-extrabold text-slate-900"><?= e(setting('business_name', 'MegaTech Nexus')) ?></h1>
        <p class="text-xs text-slate-500 mt-1"><?= e(setting('business_address', '')) ?> <?= e(setting('business_phone', '')) ?></p>
      </div>
      <div class="text-right">
        <div class="text-xs uppercase font-bold tracking-wider text-cyan-600">Repair Job Card</div>
        <div class="text-xl font-mono font-extrabold text-slate-900"><?= e($repair['ticket_number']) ?></div>
        <div class="text-xs text-slate-500">Date: <?= e(date('Y-m-d H:i', strtotime($repair['created_at']))) ?></div>
      </div>
    </div>

    <div class="grid grid-cols-2 gap-6 text-sm mb-6">
      <div class="bg-slate-50 rounded-xl p-4">
        <div class="text-xs uppercase font-bold text-slate-500 mb-2">Customer Details</div>
        <div class="font-bold text-slate-900"><?= e($repair['customer_name']) ?></div>
        <div class="text-slate-600"><?= e($repair['customer_phone']) ?></div>
        <?php if ($repair['customer_email']): ?><div class="text-slate-600 text-xs"><?= e($repair['customer_email']) ?></div><?php endif; ?>
      </div>
      <div class="bg-slate-50 rounded-xl p-4">
        <div class="text-xs uppercase font-bold text-slate-500 mb-2">Device Details</div>
        <div class="font-bold text-slate-900"><?= e($repair['device_brand_model']) ?> <span class="font-normal text-slate-500">(<?= e($repair['device_type']) ?>)</span></div>
        <div class="text-xs text-slate-600">IMEI/Serial: <span class="font-mono"><?= e($repair['serial_imei'] ?: '—') ?></span></div>
        <div class="text-xs text-slate-600">Color: <?= e($repair['device_color'] ?: '—') ?> · Accessories: <?= e($repair['accessories_received'] ?: 'None') ?></div>
        <div class="text-xs text-slate-600">Technician: <?= e($repair['tech_name'] ?: 'Unassigned') ?></div>
      </div>
    </div>

    <div class="mb-6 space-y-3 text-sm">
      <div>
        <div class="text-xs uppercase font-bold text-slate-500 mb-1">Reported Problem</div>
        <div class="p-3 rounded-xl border border-slate-200"><?= nl2br(e($repair['issue_description'])) ?></div>
      </div>
      <?php if (!empty($repair['diagnosis_notes'])): ?>
      <div>
        <div class="text-xs uppercase font-bold text-slate-500 mb-1">Diagnosis Notes</div>
        <div class="p-3 rounded-xl border border-slate-200"><?= nl2br(e($repair['diagnosis_notes'])) ?></div>
      </div>
      <?php endif; ?>
    </div>

    <table class="w-full text-sm border-collapse mb-6">
      <thead>
        <tr class="bg-slate-100 text-xs uppercase text-slate-600">
          <th class="text-left px-3 py-2 border border-slate-200">Description</th>
          <th class="text-right px-3 py-2 border border-slate-200">Qty</th>
          <th class="text-right px-3 py-2 border border-slate-200">Unit Price</th>
          <th class="text-right px-3 py-2 border border-slate-200">Amount</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($parts as $pt): ?>
        <tr>
          <td class="px-3 py-2 border border-slate-200"><?= e($pt['part_name']) ?></td>
          <td class="px-3 py-2 border border-slate-200 text-right"><?= (int)$pt['quantity'] ?></td>
          <td class="px-3 py-2 border border-slate-200 text-right"><?= e(money($pt['unit_price'])) ?></td>
          <td class="px-3 py-2 border border-slate-200 text-right"><?= e(money($pt['line_total'])) ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if ((float)$repair['labour_charge'] > 0): ?>
        <tr>
          <td class="px-3 py-2 border border-slate-200">Labour &amp; Service Charge</td>
          <td class="px-3 py-2 border border-slate-200 text-right">1</td>
          <td class="px-3 py-2 border border-slate-200 text-right"><?= e(money($repair['labour_charge'])) ?></td>
          <td class="px-3 py-2 border border-slate-200 text-right"><?= e(money($repair['labour_charge'])) ?></td>
        </tr>
        <?php endif; ?>
      </tbody>
    </table>

    <div class="flex justify-end mb-8">
      <div class="w-64 space-y-1.5 text-sm">
        <div class="flex justify-between"><span>Total Quote:</span><strong><?= e(money($totalQuoted)) ?></strong></div>
        <div class="flex justify-between text-emerald-700"><span>Amount Paid:</span><strong><?= e(money($paid)) ?></strong></div>
        <div class="flex justify-between text-base border-t border-slate-300 pt-1.5"><span>Balance Due:</span><strong><?= e(money($balance)) ?></strong></div>
      </div>
    </div>

    <div class="text-xs text-slate-500 border-t border-slate-200 pt-4 mb-10">
      <strong>Warranty:</strong> <?= (int)$repair['warranty_days'] ?> days from delivery
      <?= $repair['warranty_expires_at'] ? '(valid until ' . e($repair['warranty_expires_at']) . ')' : '' ?>.
      Warranty covers only the specific repair performed and does not cover physical or liquid damage after pickup.
    </div>

    <div class="grid grid-cols-2 gap-12 pt-6 text-xs text-slate-600">
      <div class="border-t border-slate-400 pt-2 text-center">Customer Signature &amp; Date</div>
      <div class="border-t border-slate-400 pt-2 text-center">Authorized Technician / Staff</div>
    </div>
  </div>
</body>
</html>
