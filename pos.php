<?php
$pageTitle = 'POS Terminal';
require_once __DIR__ . '/includes/header.php';

$db = get_db();
$categories = $db->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
$customers = $db->query('SELECT id, full_name, phone FROM customers ORDER BY id ASC')->fetchAll();
$products = $db->query("
    SELECT p.id, p.category_id, p.sku, p.barcode, p.name, p.selling_price, p.stock_qty, p.track_serial,
           c.name AS category_name, b.name AS brand_name
    FROM products p
    JOIN categories c ON c.id = p.category_id
    LEFT JOIN brands b ON b.id = p.brand_id
    WHERE p.is_active = 1
    ORDER BY p.name ASC
")->fetchAll();
$taxRate = (float)setting('tax_rate', '7.5');
$currency = setting('currency_symbol', 'GH₵');
?>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
  <!-- Left: Product Catalog -->
  <div class="lg:col-span-8 space-y-4">
    <div class="rounded-2xl bg-gradient-to-r from-indigo-600 via-cyan-600 to-teal-500 p-4 shadow-md shadow-cyan-500/15 flex flex-col sm:flex-row gap-3">
      <div class="relative flex-1">
        <svg class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"/></svg>
        <input type="text" id="pos-search" placeholder="Search product name, SKU, or scan barcode..."
               class="w-full pl-10 pr-4 py-2.5 rounded-xl border-0 bg-white text-sm text-slate-900 shadow-sm focus:outline-none focus:ring-2 focus:ring-white/60">
      </div>
      <select id="pos-category" class="px-4 py-2.5 rounded-xl border-0 bg-white text-sm font-medium text-slate-700 shadow-sm focus:outline-none focus:ring-2 focus:ring-white/60">
        <option value="">All Categories</option>
        <?php foreach ($categories as $cat): ?>
          <option value="<?= (int)$cat['id'] ?>"><?= e($cat['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <?php
    $catPalettes = [
        ['bar' => 'from-cyan-500 to-blue-500',     'badge' => 'bg-cyan-50 text-cyan-700 border-cyan-200',     'btn' => 'bg-cyan-50 text-cyan-700 group-hover:bg-cyan-600 group-hover:text-white'],
        ['bar' => 'from-indigo-500 to-violet-500', 'badge' => 'bg-indigo-50 text-indigo-700 border-indigo-200', 'btn' => 'bg-indigo-50 text-indigo-700 group-hover:bg-indigo-600 group-hover:text-white'],
        ['bar' => 'from-emerald-500 to-teal-500',  'badge' => 'bg-emerald-50 text-emerald-700 border-emerald-200', 'btn' => 'bg-emerald-50 text-emerald-700 group-hover:bg-emerald-600 group-hover:text-white'],
        ['bar' => 'from-amber-400 to-orange-500',  'badge' => 'bg-amber-50 text-amber-700 border-amber-200',  'btn' => 'bg-amber-50 text-amber-700 group-hover:bg-amber-500 group-hover:text-white'],
        ['bar' => 'from-rose-500 to-pink-500',     'badge' => 'bg-rose-50 text-rose-700 border-rose-200',     'btn' => 'bg-rose-50 text-rose-700 group-hover:bg-rose-600 group-hover:text-white'],
        ['bar' => 'from-fuchsia-500 to-purple-500','badge' => 'bg-purple-50 text-purple-700 border-purple-200','btn' => 'bg-purple-50 text-purple-700 group-hover:bg-purple-600 group-hover:text-white'],
    ];
    ?>
    <div id="pos-grid" class="flex flex-col gap-2.5">
      <?php foreach ($products as $p):
        $pal = $catPalettes[((int)$p['category_id']) % count($catPalettes)];
      ?>
        <button type="button"
                onclick='addToCart(<?= json_encode([
                    "id" => (int)$p["id"],
                    "name" => $p["name"],
                    "sku" => $p["sku"],
                    "price" => (float)$p["selling_price"],
                    "stock" => (int)$p["stock_qty"],
                    "track_serial" => (int)$p["track_serial"]
                ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                data-name="<?= e(strtolower($p['name'] . ' ' . $p['sku'] . ' ' . ($p['barcode'] ?? ''))) ?>"
                data-cat="<?= (int)$p['category_id'] ?>"
                class="pos-card group w-full text-left bg-white rounded-xl border border-slate-200/80 hover:border-cyan-400 hover:shadow-md overflow-hidden transition flex items-stretch <?= (int)$p['stock_qty'] <= 0 ? 'opacity-50 pointer-events-none' : 'cursor-pointer' ?>">
          <div class="w-1.5 shrink-0 bg-gradient-to-b <?= $pal['bar'] ?>"></div>
          <div class="px-4 py-3 flex-1 flex flex-wrap sm:flex-nowrap items-center justify-between gap-3">
            <div class="min-w-0 flex-1">
              <div class="flex items-center gap-2 flex-wrap">
                <span class="font-bold text-slate-900 text-sm truncate"><?= e($p['name']) ?></span>
                <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-full border shrink-0 <?= $pal['badge'] ?>">
                  <?= e($p['category_name']) ?>
                </span>
              </div>
              <div class="text-xs text-slate-400 mt-0.5 font-mono"><?= e($p['sku']) ?></div>
            </div>
            <div class="flex items-center gap-4 shrink-0">
              <span class="text-[11px] font-bold <?= (int)$p['stock_qty'] <= 3 ? 'text-rose-600' : 'text-emerald-600' ?>">
                <?= (int)$p['stock_qty'] ?> left
              </span>
              <span class="text-sm font-extrabold text-slate-900 w-24 text-right"><?= e(money($p['selling_price'])) ?></span>
              <span class="text-xs font-bold px-3 py-1.5 rounded-lg transition <?= $pal['btn'] ?>">+ Add</span>
            </div>
          </div>
        </button>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- Right: Cart & Checkout -->
  <div class="lg:col-span-4 bg-white rounded-3xl border border-slate-200/80 shadow-lg shadow-slate-200/60 overflow-hidden sticky top-20">
    <div class="bg-gradient-to-r from-slate-900 via-indigo-950 to-cyan-950 px-5 py-4 flex items-center justify-between text-white">
      <div class="flex items-center gap-2.5">
        <div class="w-8 h-8 rounded-xl bg-white/15 flex items-center justify-center">
          <svg class="w-4 h-4 text-cyan-300" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17"/></svg>
        </div>
        <h2 class="font-bold text-sm tracking-wide">Current Order</h2>
      </div>
      <button type="button" onclick="clearCart()" class="text-xs font-semibold text-rose-300 hover:text-rose-200 hover:underline cursor-pointer">Clear</button>
    </div>

    <div class="p-5 space-y-4">
      <div>
        <label class="block text-xs font-semibold text-slate-500 mb-1">Customer</label>
        <select id="pos-customer" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-slate-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-cyan-500/20">
          <?php foreach ($customers as $c): ?>
            <option value="<?= (int)$c['id'] ?>"><?= e($c['full_name']) ?> (<?= e($c['phone']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>

      <div id="cart-items" class="divide-y divide-slate-100 max-h-72 overflow-y-auto min-h-[120px]">
        <div class="py-10 text-center text-sm text-slate-400">Select products to add to cart.</div>
      </div>

      <div class="border-t border-slate-200 pt-3 space-y-2 text-sm">
        <div class="flex justify-between text-slate-600">
          <span>Subtotal</span>
          <span id="summary-subtotal" class="font-semibold"><?= e($currency) ?>0.00</span>
        </div>
        <div class="flex items-center justify-between text-slate-600">
          <span>Discount (<?= e($currency) ?>)<?= !in_array($currentUser['role'], ['admin','manager'], true) ? ' <span class="text-[10px] text-amber-600">(Manager)</span>' : '' ?></span>
          <input type="number" id="pos-discount" min="0" step="0.01" value="0"
                 <?= !in_array($currentUser['role'], ['admin','manager'], true) ? 'disabled title="Only Admin or Manager can apply discounts"' : '' ?>
                 class="w-24 px-2 py-1 text-right rounded-lg border border-slate-300 text-sm disabled:bg-slate-100 disabled:text-slate-400">
        </div>
        <div class="flex justify-between text-slate-600">
          <span>Tax (<?= e($taxRate) ?>%)</span>
          <span id="summary-tax" class="font-semibold"><?= e($currency) ?>0.00</span>
        </div>
        <div class="flex justify-between items-center text-lg font-extrabold text-slate-900 px-3 py-2.5 rounded-xl bg-gradient-to-r from-cyan-50 to-indigo-50 border border-cyan-100">
          <span>Total</span>
          <span id="summary-total" class="text-indigo-700"><?= e($currency) ?>0.00</span>
        </div>
        <div class="flex justify-between text-xs text-emerald-700 font-bold px-1">
          <span>Change Due</span>
          <span id="summary-change"><?= e($currency) ?>0.00</span>
        </div>
      </div>

      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-semibold text-slate-500 mb-1">Payment</label>
          <select id="pos-payment" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
            <option value="cash">Cash</option>
            <option value="card">Card</option>
            <option value="bank_transfer">Bank Transfer</option>
            <option value="mobile_money">Mobile Money</option>
            <option value="split">Split</option>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-500 mb-1">Amount Paid</label>
          <input type="number" id="pos-paid" min="0" step="0.01" placeholder="Auto"
                 class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
      </div>

      <button type="button" id="btn-checkout" onclick="submitCheckout()"
              class="w-full py-3.5 rounded-xl bg-gradient-to-r from-emerald-500 via-teal-500 to-cyan-600 hover:from-emerald-600 hover:to-cyan-700 text-white font-bold text-sm shadow-md shadow-teal-500/25 transition cursor-pointer">
        Complete Sale &amp; Print Receipt
      </button>
      <div id="pos-error" class="hidden p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-medium"></div>
    </div>
  </div>
</div>

<style>
  @keyframes scaleIn {
    0% { opacity: 0; transform: scale(0.85); }
    100% { opacity: 1; transform: scale(1); }
  }
  @keyframes drawCircle {
    to { stroke-dashoffset: 0; }
  }
  @keyframes drawCheck {
    to { stroke-dashoffset: 0; }
  }
  @keyframes pulseRing {
    0% { transform: scale(0.85); opacity: 0.7; }
    100% { transform: scale(1.35); opacity: 0; }
  }
  .pay-modal-card { animation: scaleIn 0.35s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
  .pay-circle { stroke-dasharray: 226; stroke-dashoffset: 226; animation: drawCircle 0.55s ease-out 0.1s forwards; }
  .pay-check { stroke-dasharray: 56; stroke-dashoffset: 56; animation: drawCheck 0.4s ease-out 0.55s forwards; }
  .pay-ring { animation: pulseRing 1.2s ease-out 0.35s infinite; }
</style>

<!-- Payment Success Animation Overlay -->
<div id="payment-success-overlay" class="hidden fixed inset-0 z-50 bg-slate-950/75 backdrop-blur-sm flex items-center justify-center p-4">
  <div class="pay-modal-card bg-white rounded-3xl shadow-2xl max-w-sm w-full p-8 text-center">
    <div class="relative w-24 h-24 mx-auto mb-5 flex items-center justify-center">
      <div class="pay-ring absolute inset-0 rounded-full bg-emerald-400/30"></div>
      <svg class="w-24 h-24 relative" viewBox="0 0 80 80" fill="none">
        <circle cx="40" cy="40" r="36" fill="#ecfdf5" />
        <circle class="pay-circle" cx="40" cy="40" r="36" stroke="#10b981" stroke-width="4" stroke-linecap="round" transform="rotate(-90 40 40)" />
        <path class="pay-check" d="M24 41.5L35 52.5L56.5 29" stroke="#059669" stroke-width="5" stroke-linecap="round" stroke-linejoin="round" />
      </svg>
    </div>
    <h3 class="text-xl font-extrabold text-slate-900">Payment Successful!</h3>
    <p id="pay-success-invoice" class="text-xs font-semibold text-cyan-700 mt-1"></p>
    <div class="mt-4 bg-slate-50 rounded-2xl border border-slate-200 p-4 space-y-1.5 text-sm">
      <div class="flex justify-between text-slate-600">
        <span>Total Paid</span>
        <span id="pay-success-total" class="font-extrabold text-slate-900"></span>
      </div>
      <div class="flex justify-between text-slate-600">
        <span>Change Due</span>
        <span id="pay-success-change" class="font-bold text-emerald-600"></span>
      </div>
    </div>
    <p class="text-[11px] text-slate-400 mt-4">Opening receipt...</p>
    <a id="pay-success-link" href="#" class="mt-3 inline-flex w-full justify-center py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold transition">
      View Receipt Now
    </a>
  </div>
</div>

<script>
const CURRENCY = <?= json_encode($currency) ?>;
const TAX_RATE = <?= json_encode($taxRate) ?>;
const CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
let cart = [];

function fmt(n) {
  return CURRENCY + Number(n || 0).toFixed(2);
}

function addToCart(product) {
  const existing = cart.find(i => i.id === product.id);
  if (existing) {
    if (existing.qty >= product.stock) return alert('Maximum available stock reached.');
    existing.qty++;
  } else {
    cart.push({ id: product.id, name: product.name, price: product.price, stock: product.stock, qty: 1, serial: '', track_serial: product.track_serial });
  }
  renderCart();
}

function updateQty(id, delta) {
  const item = cart.find(i => i.id === id);
  if (!item) return;
  item.qty += delta;
  if (item.qty <= 0) {
    cart = cart.filter(i => i.id !== id);
  } else if (item.qty > item.stock) {
    item.qty = item.stock;
  }
  renderCart();
}

function updateSerial(id, val) {
  const item = cart.find(i => i.id === id);
  if (item) item.serial = val;
}

function clearCart() {
  cart = [];
  renderCart();
}

function removeItem(id) {
  cart = cart.filter(i => i.id !== id);
  renderCart();
}

function renderCart() {
  const box = document.getElementById('cart-items');
  if (cart.length === 0) {
    box.innerHTML = '<div class="py-10 text-center text-sm text-slate-400">Select products to add to cart.</div>';
  } else {
    box.innerHTML = cart.map(item => `
      <div class="py-3 space-y-1.5">
        <div class="flex items-start justify-between gap-2">
          <div class="text-xs font-semibold text-slate-900 leading-tight">${item.name}</div>
          <div class="flex items-center gap-1.5 shrink-0">
            <span class="text-xs font-bold text-slate-900">${fmt(item.price * item.qty)}</span>
            <button type="button" onclick="removeItem(${item.id})" title="Remove item" class="text-rose-500 hover:text-rose-700 font-bold text-sm leading-none cursor-pointer">&times;</button>
          </div>
        </div>
        <div class="flex items-center justify-between gap-2">
          <span class="text-[11px] text-slate-400">${fmt(item.price)} each</span>
          <div class="flex items-center gap-1.5">
            <button type="button" onclick="updateQty(${item.id}, -1)" class="w-6 h-6 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs cursor-pointer">-</button>
            <span class="w-6 text-center text-xs font-bold">${item.qty}</span>
            <button type="button" onclick="updateQty(${item.id}, 1)" class="w-6 h-6 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs cursor-pointer">+</button>
          </div>
        </div>
        ${item.track_serial ? `<input type="text" value="${item.serial}" oninput="updateSerial(${item.id}, this.value)" placeholder="IMEI / Serial (optional)" class="w-full px-2 py-1 text-[11px] rounded border border-slate-200">` : ''}
      </div>
    `).join('');
  }
  recalcTotals();
}

function recalcTotals() {
  const subtotal = cart.reduce((s, i) => s + i.price * i.qty, 0);
  let discount = parseFloat(document.getElementById('pos-discount').value) || 0;
  if (discount > subtotal) discount = subtotal;
  const taxable = Math.max(0, subtotal - discount);
  const tax = taxable * (TAX_RATE / 100);
  const total = taxable + tax;
  const paid = parseFloat(document.getElementById('pos-paid').value) || 0;
  const change = paid > total ? paid - total : 0;
  document.getElementById('summary-subtotal').textContent = fmt(subtotal);
  document.getElementById('summary-tax').textContent = fmt(tax);
  document.getElementById('summary-total').textContent = fmt(total);
  document.getElementById('summary-change').textContent = fmt(change);
}

document.getElementById('pos-discount').addEventListener('input', recalcTotals);
document.getElementById('pos-paid').addEventListener('input', recalcTotals);

// Barcode scanner Enter shortcut: immediately add exact or single visible match
document.getElementById('pos-search').addEventListener('keydown', function(e) {
  if (e.key !== 'Enter') return;
  const q = this.value.trim().toLowerCase();
  if (!q) return;
  const visible = Array.from(document.querySelectorAll('.pos-card')).filter(c => c.style.display !== 'none');
  const exact = visible.find(c => c.dataset.name.split(/\s+/).includes(q));
  const target = exact || (visible.length === 1 ? visible[0] : null);
  if (target) {
    e.preventDefault();
    target.click();
    this.value = '';
    filterProducts();
  }
});

function filterProducts() {
  const q = document.getElementById('pos-search').value.trim().toLowerCase();
  const cat = document.getElementById('pos-category').value;
  document.querySelectorAll('.pos-card').forEach(card => {
    const matchName = !q || card.dataset.name.includes(q);
    const matchCat = !cat || card.dataset.cat === cat;
    card.style.display = (matchName && matchCat) ? '' : 'none';
  });
}
document.getElementById('pos-search').addEventListener('input', filterProducts);
document.getElementById('pos-category').addEventListener('change', filterProducts);

async function submitCheckout() {
  const errBox = document.getElementById('pos-error');
  errBox.classList.add('hidden');
  if (cart.length === 0) {
    errBox.textContent = 'Add at least one product to the cart.';
    errBox.classList.remove('hidden');
    return;
  }
  const btn = document.getElementById('btn-checkout');
  btn.disabled = true;
  btn.textContent = 'Processing...';

  try {
    const res = await fetch('api/pos_checkout.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        csrf_token: CSRF_TOKEN,
        customer_id: document.getElementById('pos-customer').value,
        discount_amount: parseFloat(document.getElementById('pos-discount').value) || 0,
        payment_method: document.getElementById('pos-payment').value,
        amount_paid: parseFloat(document.getElementById('pos-paid').value) || 0,
        items: cart
      })
    });
    const data = await res.json();
    if (!data.success) throw new Error(data.message || 'Checkout failed.');

    // Show payment success animation before redirecting to receipt
    document.getElementById('pay-success-invoice').textContent = 'Invoice: ' + data.invoice_number;
    document.getElementById('pay-success-total').textContent = fmt(data.total_amount);
    document.getElementById('pay-success-change').textContent = fmt(data.change_due);
    document.getElementById('pay-success-link').href = data.receipt_url;
    document.getElementById('payment-success-overlay').classList.remove('hidden');

    setTimeout(() => {
      window.location.href = data.receipt_url;
    }, 2200);
  } catch (err) {
    errBox.textContent = err.message;
    errBox.classList.remove('hidden');
    btn.disabled = false;
    btn.textContent = 'Complete Sale & Print Receipt';
  }
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
