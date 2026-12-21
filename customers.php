<?php
$pageTitle = 'Customers';
require_once __DIR__ . '/includes/header.php';

$db = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf_token'] ?? '')) {
    $name = trim($_POST['full_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    if ($name !== '' && $phone !== '') {
        $db->prepare('INSERT INTO customers (full_name, phone, email, address) VALUES (?, ?, ?, ?)')
           ->execute([$name, $phone, trim($_POST['email']) ?: null, trim($_POST['address']) ?: null]);
        flash('success', 'Customer added successfully.');
    } else {
        flash('error', 'Name and phone are required.');
    }
    redirect('customers.php');
}

$customers = $db->query('SELECT * FROM customers ORDER BY id DESC')->fetchAll();
?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
  <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
    <h2 class="font-bold text-slate-900 mb-4">Add Customer</h2>
    <form method="post" class="space-y-3">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Full Name *</label>
        <input type="text" name="full_name" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Phone *</label>
        <input type="text" name="phone" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Email</label>
        <input type="email" name="email" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Address</label>
        <textarea name="address" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm"></textarea>
      </div>
      <button type="submit" class="w-full py-2.5 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white text-sm font-semibold cursor-pointer">Save Customer</button>
    </form>
  </div>

  <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
      <thead class="bg-slate-50 text-xs uppercase text-slate-500">
        <tr>
          <th class="text-left px-5 py-3 font-semibold">Customer</th>
          <th class="text-left px-5 py-3 font-semibold">Contact</th>
          <th class="text-right px-5 py-3 font-semibold">Points</th>
          <th class="text-right px-5 py-3 font-semibold">Total Spent</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php foreach ($customers as $c): ?>
          <tr class="hover:bg-slate-50">
            <td class="px-5 py-3">
              <div class="font-semibold text-slate-900"><?= e($c['full_name']) ?></div>
              <?php if ($c['address']): ?><div class="text-xs text-slate-400"><?= e($c['address']) ?></div><?php endif; ?>
            </td>
            <td class="px-5 py-3 text-slate-600">
              <div><?= e($c['phone']) ?></div>
              <?php if ($c['email']): ?><div class="text-xs text-slate-400"><?= e($c['email']) ?></div><?php endif; ?>
            </td>
            <td class="px-5 py-3 text-right font-semibold text-cyan-700"><?= (int)$c['loyalty_points'] ?> pts</td>
            <td class="px-5 py-3 text-right font-bold text-slate-900"><?= e(money($c['total_spent'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
