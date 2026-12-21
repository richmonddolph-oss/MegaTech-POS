<?php
$pageTitle = 'Suppliers';
require_once __DIR__ . '/includes/header.php';

$db = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf_token'] ?? '')) {
    $company = trim($_POST['company_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    if ($company !== '' && $phone !== '') {
        $db->prepare('INSERT INTO suppliers (company_name, contact_name, phone, email, address) VALUES (?, ?, ?, ?, ?)')
           ->execute([$company, trim($_POST['contact_name']) ?: null, $phone, trim($_POST['email']) ?: null, trim($_POST['address']) ?: null]);
        flash('success', 'Supplier added successfully.');
    }
    redirect('suppliers.php');
}

$suppliers = $db->query('SELECT * FROM suppliers ORDER BY id DESC')->fetchAll();
?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
  <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
    <h2 class="font-bold text-slate-900 mb-4">Add Supplier</h2>
    <form method="post" class="space-y-3">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Company Name *</label>
        <input type="text" name="company_name" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Contact Person</label>
        <input type="text" name="contact_name" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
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
      <button type="submit" class="w-full py-2.5 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white text-sm font-semibold cursor-pointer">Save Supplier</button>
    </form>
  </div>

  <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
      <thead class="bg-slate-50 text-xs uppercase text-slate-500">
        <tr>
          <th class="text-left px-5 py-3 font-semibold">Company</th>
          <th class="text-left px-5 py-3 font-semibold">Contact</th>
          <th class="text-left px-5 py-3 font-semibold">Phone / Email</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php foreach ($suppliers as $s): ?>
          <tr class="hover:bg-slate-50">
            <td class="px-5 py-3">
              <div class="font-semibold text-slate-900"><?= e($s['company_name']) ?></div>
              <?php if ($s['address']): ?><div class="text-xs text-slate-400"><?= e($s['address']) ?></div><?php endif; ?>
            </td>
            <td class="px-5 py-3 text-slate-600"><?= e($s['contact_name'] ?: '—') ?></td>
            <td class="px-5 py-3 text-slate-600">
              <div><?= e($s['phone']) ?></div>
              <?php if ($s['email']): ?><div class="text-xs text-slate-400"><?= e($s['email']) ?></div><?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
