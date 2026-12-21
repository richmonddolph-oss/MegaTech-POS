<?php
$pageTitle = 'Inventory & Products';
require_once __DIR__ . '/includes/header.php';

$db = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';
    if ($action === 'create') {
        $stmt = $db->prepare('
            INSERT INTO products (category_id, brand_id, sku, barcode, name, cost_price, selling_price, stock_qty, min_stock_level, warranty_months, track_serial)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');
        try {
            $stmt->execute([
                (int)$_POST['category_id'],
                !empty($_POST['brand_id']) ? (int)$_POST['brand_id'] : null,
                trim($_POST['sku']),
                trim($_POST['barcode']) ?: null,
                trim($_POST['name']),
                (float)$_POST['cost_price'],
                (float)$_POST['selling_price'],
                (int)$_POST['stock_qty'],
                (int)$_POST['min_stock_level'],
                (int)$_POST['warranty_months'],
                isset($_POST['track_serial']) ? 1 : 0,
            ]);
            log_activity((int)$currentUser['id'], 'product_created', 'product', (int)$db->lastInsertId(), trim($_POST['name']));
            flash('success', 'Product added to inventory.');
        } catch (Throwable $e) {
            flash('error', 'Failed to add product: ' . $e->getMessage());
        }
        redirect('products.php');
    } elseif ($action === 'adjust_stock') {
        $pid = (int)$_POST['product_id'];
        $qty = (int)$_POST['new_stock'];
        $db->prepare('UPDATE products SET stock_qty = ? WHERE id = ?')->execute([max(0, $qty), $pid]);
        log_activity((int)$currentUser['id'], 'stock_adjusted', 'product', $pid, "New stock: {$qty}");
        flash('success', 'Stock updated.');
        redirect('products.php');
    }
}

$categories = $db->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
$brands = $db->query('SELECT id, name FROM brands ORDER BY name')->fetchAll();
$search = trim($_GET['q'] ?? '');
$params = [];
$where = 'WHERE p.is_active = 1';
if ($search !== '') {
    $where .= ' AND (p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ?)';
    $params = ["%{$search}%", "%{$search}%", "%{$search}%"];
}
$stmt = $db->prepare("
    SELECT p.*, c.name AS category_name, b.name AS brand_name
    FROM products p
    JOIN categories c ON c.id = p.category_id
    LEFT JOIN brands b ON b.id = p.brand_id
    {$where}
    ORDER BY p.id DESC
");
$stmt->execute($params);
$products = $stmt->fetchAll();
$kpiProducts  = (int)$db->query('SELECT COUNT(*) FROM products WHERE is_active = 1')->fetchColumn();
$kpiUnits     = (int)$db->query('SELECT COALESCE(SUM(stock_qty),0) FROM products WHERE is_active = 1')->fetchColumn();
$kpiLowStock  = (int)$db->query('SELECT COUNT(*) FROM products WHERE is_active = 1 AND stock_qty <= min_stock_level')->fetchColumn();
$kpiValue     = (float)$db->query('SELECT COALESCE(SUM(stock_qty * cost_price),0) FROM products WHERE is_active = 1')->fetchColumn();

$catBadges = [
    'bg-cyan-50 text-cyan-700 border-cyan-200',
    'bg-indigo-50 text-indigo-700 border-indigo-200',
    'bg-emerald-50 text-emerald-700 border-emerald-200',
    'bg-amber-50 text-amber-700 border-amber-200',
    'bg-rose-50 text-rose-700 border-rose-200',
    'bg-purple-50 text-purple-700 border-purple-200',
];
?>

<div class="space-y-5">
  <!-- Gradient KPI Cards -->
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
    <div class="rounded-2xl bg-gradient-to-br from-indigo-500 to-blue-600 p-5 text-white shadow-md shadow-indigo-500/20 hover:-translate-y-0.5 transition">
      <div class="text-xs font-semibold uppercase tracking-wider text-indigo-100">Active Products</div>
      <div class="mt-2 text-2xl font-extrabold"><?= number_format($kpiProducts) ?></div>
      <div class="mt-1 text-xs text-indigo-100">Catalog SKUs</div>
    </div>
    <div class="rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 p-5 text-white shadow-md shadow-emerald-500/20 hover:-translate-y-0.5 transition">
      <div class="text-xs font-semibold uppercase tracking-wider text-emerald-100">Units in Stock</div>
      <div class="mt-2 text-2xl font-extrabold"><?= number_format($kpiUnits) ?></div>
      <div class="mt-1 text-xs text-emerald-100">Total available quantity</div>
    </div>
    <div class="rounded-2xl bg-gradient-to-br from-cyan-500 to-sky-600 p-5 text-white shadow-md shadow-cyan-500/20 hover:-translate-y-0.5 transition">
      <div class="text-xs font-semibold uppercase tracking-wider text-cyan-100">Stock Value (Cost)</div>
      <div class="mt-2 text-2xl font-extrabold"><?= e(money($kpiValue)) ?></div>
      <div class="mt-1 text-xs text-cyan-100">At cost price</div>
    </div>
    <div class="rounded-2xl bg-gradient-to-br from-rose-500 to-orange-500 p-5 text-white shadow-md shadow-rose-500/20 hover:-translate-y-0.5 transition">
      <div class="text-xs font-semibold uppercase tracking-wider text-rose-100">Low Stock Alerts</div>
      <div class="mt-2 text-2xl font-extrabold"><?= number_format($kpiLowStock) ?></div>
      <div class="mt-1 text-xs text-rose-100">Needs restocking</div>
    </div>
  </div>

  <!-- Gradient Search & Action Bar -->
  <div class="rounded-2xl bg-gradient-to-r from-indigo-600 via-cyan-600 to-teal-500 shadow-md shadow-cyan-500/15 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
    <form method="get" class="flex gap-2 w-full sm:w-auto">
      <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search SKU, name, barcode..."
             class="flex-1 sm:w-72 px-3.5 py-2 rounded-xl border-0 bg-white text-sm text-slate-900 shadow-sm focus:outline-none focus:ring-2 focus:ring-white/60">
      <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-sm font-semibold shadow-sm transition cursor-pointer">Search</button>
    </form>
    <button type="button" onclick="document.getElementById('add-product-modal').classList.remove('hidden')"
            class="px-4 py-2 rounded-xl bg-white hover:bg-cyan-50 text-indigo-700 text-sm font-bold shadow-sm transition cursor-pointer">+ Add Product</button>
  </div>

  <!-- Inventory Table -->
  <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
      <thead class="bg-gradient-to-r from-slate-50 to-cyan-50/50 text-xs uppercase text-slate-500 border-b border-slate-200">
        <tr>
          <th class="text-left px-5 py-3.5 font-semibold">Product</th>
          <th class="text-left px-5 py-3.5 font-semibold">Category</th>
          <th class="text-right px-5 py-3.5 font-semibold">Cost</th>
          <th class="text-right px-5 py-3.5 font-semibold">Price</th>
          <th class="text-center px-5 py-3.5 font-semibold">Stock</th>
          <th class="text-right px-5 py-3.5 font-semibold">Update Stock</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php foreach ($products as $p):
          $low = (int)$p['stock_qty'] <= (int)$p['min_stock_level'];
          $badgeClass = $catBadges[((int)$p['category_id']) % count($catBadges)];
        ?>
          <tr class="hover:bg-cyan-50/30 transition">
            <td class="px-5 py-3.5">
              <div class="font-bold text-slate-900"><?= e($p['name']) ?></div>
              <div class="text-xs text-slate-400 font-mono"><?= e($p['sku']) ?><?= $p['brand_name'] ? ' • ' . e($p['brand_name']) : '' ?></div>
            </td>
            <td class="px-5 py-3.5">
              <span class="inline-flex px-2.5 py-0.5 rounded-full text-[11px] font-bold border <?= $badgeClass ?>">
                <?= e($p['category_name']) ?>
              </span>
            </td>
            <td class="px-5 py-3.5 text-right text-slate-500"><?= e(money($p['cost_price'])) ?></td>
            <td class="px-5 py-3.5 text-right font-extrabold text-indigo-700"><?= e(money($p['selling_price'])) ?></td>
            <td class="px-5 py-3.5 text-center">
              <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-bold border <?= $low ? 'bg-rose-50 text-rose-700 border-rose-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200' ?>">
                <?= (int)$p['stock_qty'] ?>
              </span>
            </td>
            <td class="px-5 py-3.5 text-right">
              <form method="post" class="inline-flex items-center gap-1.5">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="adjust_stock">
                <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                <input type="number" name="new_stock" value="<?= (int)$p['stock_qty'] ?>" min="0" class="w-16 px-2 py-1 text-center rounded-lg border border-slate-300 text-xs font-semibold">
                <button type="submit" class="px-2.5 py-1 rounded-lg bg-gradient-to-r from-cyan-600 to-indigo-600 hover:from-cyan-700 hover:to-indigo-700 text-white text-xs font-semibold cursor-pointer transition">Save</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add Product Modal -->
<div id="add-product-modal" class="hidden fixed inset-0 bg-slate-950/60 backdrop-blur-xs z-50 flex items-center justify-center p-4">
  <div class="bg-white rounded-3xl max-w-lg w-full overflow-hidden shadow-2xl">
    <div class="bg-gradient-to-r from-indigo-600 via-cyan-600 to-teal-500 px-6 py-4 flex items-center justify-between text-white">
      <h3 class="font-bold text-lg">Add New Product</h3>
      <button type="button" onclick="document.getElementById('add-product-modal').classList.add('hidden')" class="text-white/80 hover:text-white text-2xl leading-none cursor-pointer">&times;</button>
    </div>
    <div class="p-6">
    <form method="post" class="space-y-3">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="create">
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Product Name *</label>
        <input type="text" name="name" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Category *</label>
          <select name="category_id" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
            <?php foreach ($categories as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Brand</label>
          <select name="brand_id" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
            <option value="">None</option>
            <?php foreach ($brands as $b): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">SKU *</label>
          <input type="text" name="sku" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Barcode</label>
          <input type="text" name="barcode" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Cost Price *</label>
          <input type="number" step="0.01" min="0" name="cost_price" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Selling Price *</label>
          <input type="number" step="0.01" min="0" name="selling_price" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
      </div>
      <div class="grid grid-cols-3 gap-3">
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Opening Stock</label>
          <input type="number" min="0" name="stock_qty" value="0" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Min Stock</label>
          <input type="number" min="0" name="min_stock_level" value="3" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Warranty (Mo)</label>
          <input type="number" min="0" name="warranty_months" value="12" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
      </div>
      <label class="flex items-center gap-2 text-xs text-slate-600 pt-1">
        <input type="checkbox" name="track_serial" value="1" class="rounded"> Track IMEI / Serial Number at POS
      </label>
      <div class="flex justify-end gap-2 pt-3">
        <button type="button" onclick="document.getElementById('add-product-modal').classList.add('hidden')" class="px-4 py-2 rounded-xl border border-slate-300 text-sm font-semibold cursor-pointer">Cancel</button>
        <button type="submit" class="px-5 py-2 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white text-sm font-semibold cursor-pointer">Save Product</button>
      </div>
    </form>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
