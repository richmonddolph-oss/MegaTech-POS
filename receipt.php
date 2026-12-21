<?php
require_once __DIR__ . '/includes/auth.php';
require_auth();

$id = (int)($_GET['id'] ?? 0);
$db = get_db();

$stmt = $db->prepare("
    SELECT s.*, COALESCE(c.full_name, 'Walk-in Customer') AS customer_name, c.phone AS customer_phone,
           u.full_name AS cashier_name
    FROM sales s
    LEFT JOIN customers c ON c.id = s.customer_id
    JOIN users u ON u.id = s.user_id
    WHERE s.id = ? LIMIT 1
");
$stmt->execute([$id]);
$sale = $stmt->fetch();
if (!$sale) {
    die('Invoice not found.');
}

$itemsStmt = $db->prepare('SELECT * FROM sale_items WHERE sale_id = ?');
$itemsStmt->execute([$id]);
$items = $itemsStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Receipt <?= e($sale['invoice_number']) ?> — <?= e(setting('business_name', 'MegaTech Nexus')) ?></title>
  <script src="https://cdn.tailwindcss.com"></script>
  <style>
    @keyframes receiptFeed {
      0% { opacity: 0; transform: translateY(-32px) scaleY(0.92); transform-origin: top center; }
      100% { opacity: 1; transform: translateY(0) scaleY(1); transform-origin: top center; }
    }
    @keyframes slotGlow {
      0%, 100% { opacity: 0.45; }
      50% { opacity: 1; }
    }
    .receipt-sheet {
      animation: receiptFeed 0.65s cubic-bezier(0.16, 1, 0.3, 1) forwards;
    }
    .printer-slot {
      animation: slotGlow 1.1s ease-in-out 2;
    }
    @media print {
      .no-print { display: none !important; }
      .receipt-sheet { animation: none !important; transform: none !important; box-shadow: none !important; border: none !important; }
    }
  </style>
</head>
<body class="min-h-screen bg-gradient-to-br from-indigo-100 via-cyan-50 to-emerald-100 py-8 px-4">
  <div class="no-print max-w-md mx-auto mb-0 px-3">
    <div class="h-3.5 rounded-t-xl bg-gradient-to-r from-indigo-900 via-purple-900 to-slate-900 shadow-inner flex items-center justify-center">
      <div class="printer-slot w-28 h-1 rounded-full bg-gradient-to-r from-cyan-400 via-fuchsia-400 to-amber-300"></div>
    </div>
  </div>
  <div id="receipt-card" class="receipt-sheet max-w-md mx-auto bg-white rounded-b-3xl shadow-2xl shadow-indigo-500/20 border border-white overflow-hidden">
    <div class="bg-gradient-to-r from-cyan-500 via-blue-600 to-indigo-600 text-white text-center px-6 py-5">
      <div class="inline-flex items-center justify-center w-16 h-12 rounded-2xl bg-white p-1.5 mb-2 shadow-md overflow-hidden">
        <img src="assets/images/logo.png" alt="<?= e(setting('business_name', 'MegaTech Nexus')) ?>" class="w-full h-full object-contain">
      </div>
      <h1 class="text-xl font-extrabold tracking-tight"><?= e(setting('business_name', 'MegaTech Nexus')) ?></h1>
      <p class="text-xs text-cyan-100 mt-0.5"><?= e(setting('business_tagline')) ?></p>
      <p class="text-[11px] text-white/80 mt-1"><?= e(setting('business_address')) ?> • <?= e(setting('business_phone')) ?></p>
    </div>

    <div class="p-6">

    <div class="text-xs space-y-1 text-slate-600 mb-4 border-b border-dashed border-slate-300 pb-4">
      <div class="flex justify-between"><span>Invoice:</span><strong class="text-slate-900"><?= e($sale['invoice_number']) ?></strong></div>
      <div class="flex justify-between"><span>Date:</span><span><?= e(date('M d, Y H:i', strtotime($sale['created_at']))) ?></span></div>
      <div class="flex justify-between"><span>Customer:</span><span><?= e($sale['customer_name']) ?></span></div>
      <div class="flex justify-between"><span>Cashier:</span><span><?= e($sale['cashier_name']) ?></span></div>
      <div class="flex justify-between"><span>Payment:</span><span class="capitalize"><?= e(str_replace('_', ' ', $sale['payment_method'])) ?></span></div>
    </div>

    <table class="w-full text-xs mb-4">
      <thead>
        <tr class="border-b border-slate-200 text-slate-500">
          <th class="text-left py-1.5">Item</th>
          <th class="text-center py-1.5">Qty</th>
          <th class="text-right py-1.5">Total</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php foreach ($items as $item): ?>
          <tr>
            <td class="py-2 pr-2">
              <div class="font-semibold text-slate-900"><?= e($item['product_name']) ?></div>
              <?php if (!empty($item['serial_imei'])): ?>
                <div class="text-[10px] text-slate-400">SN/IMEI: <?= e($item['serial_imei']) ?></div>
              <?php endif; ?>
            </td>
            <td class="text-center py-2"><?= (int)$item['quantity'] ?></td>
            <td class="text-right py-2 font-semibold"><?= e(money($item['line_total'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <div class="border-t border-dashed border-indigo-200 pt-3 text-xs space-y-1.5">
      <div class="flex justify-between text-slate-600"><span>Subtotal</span><span class="font-semibold"><?= e(money($sale['subtotal'])) ?></span></div>
      <?php if ((float)$sale['discount_amount'] > 0): ?>
        <div class="flex justify-between text-emerald-700 font-semibold"><span>Discount</span><span>-<?= e(money($sale['discount_amount'])) ?></span></div>
      <?php endif; ?>
      <div class="flex justify-between text-slate-600"><span>Tax</span><span class="font-semibold"><?= e(money($sale['tax_amount'])) ?></span></div>
      <div class="flex justify-between items-center text-base font-extrabold text-white bg-gradient-to-r from-cyan-500 via-blue-600 to-indigo-600 rounded-2xl px-4 py-3 mt-2 shadow-md shadow-blue-500/20">
        <span>Total</span><span><?= e(money($sale['total_amount'])) ?></span>
      </div>
      <div class="flex justify-between text-slate-600 pt-2"><span>Amount Paid</span><span class="font-bold text-emerald-600"><?= e(money($sale['amount_paid'])) ?></span></div>
      <div class="flex justify-between text-slate-600"><span>Change</span><span class="font-bold text-purple-600"><?= e(money($sale['change_due'])) ?></span></div>
    </div>

    <p class="text-center text-[11px] text-indigo-600 font-medium mt-6 border-t border-dashed border-indigo-200 pt-4">
      <?= e(setting('receipt_footer')) ?>
    </p>

    <div class="no-print mt-6 space-y-2">
      <div class="flex gap-2">
        <button id="print-btn" onclick="triggerPrint()" class="flex-1 py-2.5 rounded-xl bg-gradient-to-r from-violet-600 to-indigo-600 hover:from-violet-500 hover:to-indigo-500 text-white text-sm font-semibold cursor-pointer shadow-md shadow-indigo-500/25 transition">Print Receipt</button>
        <a href="pos.php" class="flex-1 py-2.5 rounded-xl bg-gradient-to-r from-cyan-500 to-emerald-500 hover:from-cyan-400 hover:to-emerald-400 text-white text-sm font-semibold text-center shadow-md shadow-emerald-500/25 transition">New Sale</a>
      </div>
      <div class="flex gap-2">
        <input type="text" id="sms-phone" value="<?= e($sale['customer_phone'] ?? '') ?>" placeholder="Customer phone for SMS"
               class="flex-1 px-3 py-2 rounded-xl border border-slate-300 text-xs">
        <button type="button" onclick="sendSmsReceipt()" id="sms-btn" class="px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 text-xs font-bold cursor-pointer transition">SMS Receipt</button>
      </div>
      <div id="sms-status" class="hidden text-center text-[11px] font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg py-1.5"></div>
    </div>
    </div>
  </div>
  <script>
    const SMS_CSRF = <?= json_encode(csrf_token()) ?>;
    const SALE_ID = <?= (int)$sale['id'] ?>;

    function triggerPrint() {
      const btn = document.getElementById('print-btn');
      const card = document.getElementById('receipt-card');
      btn.disabled = true;
      btn.textContent = 'Preparing Print...';
      card.style.animation = 'none';
      card.offsetHeight; // reflow
      card.style.animation = 'receiptFeed 0.45s cubic-bezier(0.16, 1, 0.3, 1) forwards';
      setTimeout(() => {
        window.print();
        btn.disabled = false;
        btn.textContent = 'Print Receipt';
      }, 350);
    }

    async function sendSmsReceipt() {
      const phone = document.getElementById('sms-phone').value.trim();
      const status = document.getElementById('sms-status');
      const btn = document.getElementById('sms-btn');
      if (!phone) return alert('Enter a customer phone number first.');
      btn.disabled = true;
      btn.textContent = 'Sending...';
      try {
        const res = await fetch('api/send_sms_receipt.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ csrf_token: SMS_CSRF, sale_id: SALE_ID, phone })
        });
        const data = await res.json();
        if (!data.success) throw new Error(data.message || 'SMS failed');
        status.textContent = data.message;
        status.classList.remove('hidden');
      } catch (err) {
        alert(err.message);
      } finally {
        btn.disabled = false;
        btn.textContent = 'SMS Receipt';
      }
    }
  </script>
</body>
</html>
