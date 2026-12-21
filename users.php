<?php
$pageTitle = 'Users & Roles';
require_once __DIR__ . '/includes/header.php';
require_role(['admin']);

$db = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf_token'] ?? '')) {
    $action   = $_POST['action'] ?? 'create';
    $fullName = trim($_POST['full_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $role     = $_POST['role'] ?? 'cashier';
    $phone    = trim($_POST['phone'] ?? '') ?: null;
    $isActive = isset($_POST['is_active']) ? 1 : 0;

    $allowedRoles = ['admin', 'manager', 'cashier', 'technician'];
    if (!in_array($role, $allowedRoles, true)) {
        $role = 'cashier';
    }

    if ($action === 'delete') {
        $deleteId = (int)($_POST['user_id'] ?? 0);
        if ($deleteId <= 0) {
            flash('error', 'Invalid user ID.');
        } elseif ($deleteId === (int)$currentUser['id']) {
            flash('error', 'You cannot delete your own account.');
        } else {
            try {
                $uStmt = $db->prepare('SELECT username FROM users WHERE id = ? LIMIT 1');
                $uStmt->execute([$deleteId]);
                $targetUser = $uStmt->fetch();
                if ($targetUser) {
                    $db->prepare('DELETE FROM users WHERE id = ?')->execute([$deleteId]);
                    log_activity((int)$currentUser['id'], 'user_deleted', 'user', $deleteId, "Deleted user {$targetUser['username']}");
                    flash('success', "User {$targetUser['username']} deleted.");
                } else {
                    flash('error', 'User not found.');
                }
            } catch (Throwable $e) {
                flash('error', 'Cannot delete this user because they have linked records (sales, purchases, or repairs). Deactivate the account instead.');
            }
        }
        redirect('users.php');
    } elseif ($action === 'update') {
        $editId = (int)($_POST['user_id'] ?? 0);
        if ($editId > 0 && $fullName && $username && $email) {
            if ($editId === (int)$currentUser['id']) {
                $isActive = 1; // Prevent self-lockout
            }
            try {
                if ($password !== '') {
                    if (strlen($password) < 6) {
                        flash('error', 'New password must be at least 6 characters.');
                        redirect("users.php?edit={$editId}");
                    }
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $db->prepare('UPDATE users SET full_name = ?, username = ?, email = ?, password_hash = ?, role = ?, phone = ?, is_active = ? WHERE id = ?')
                       ->execute([$fullName, $username, $email, $hash, $role, $phone, $isActive, $editId]);
                } else {
                    $db->prepare('UPDATE users SET full_name = ?, username = ?, email = ?, role = ?, phone = ?, is_active = ? WHERE id = ?')
                       ->execute([$fullName, $username, $email, $role, $phone, $isActive, $editId]);
                }
                log_activity((int)$currentUser['id'], 'user_updated', 'user', $editId, "Updated user {$username} (role: {$role})");
                flash('success', 'User account updated.');
            } catch (Throwable $e) {
                flash('error', 'Failed to update user: ' . $e->getMessage());
            }
        }
        redirect('users.php');
    } else {
        if ($fullName && $username && $email && $password) {
            try {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $db->prepare('INSERT INTO users (full_name, username, email, password_hash, role, phone, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)')
                   ->execute([$fullName, $username, $email, $hash, $role, $phone]);
                $newId = (int)$db->lastInsertId();
                log_activity((int)$currentUser['id'], 'user_created', 'user', $newId, "Created user {$username} (role: {$role})");
                flash('success', 'User account created.');
            } catch (Throwable $e) {
                flash('error', 'Failed to create user: ' . $e->getMessage());
            }
        }
        redirect('users.php');
    }
}

$editUser = null;
if (!empty($_GET['edit'])) {
    $editStmt = $db->prepare('SELECT id, full_name, username, email, role, phone, is_active FROM users WHERE id = ? LIMIT 1');
    $editStmt->execute([(int)$_GET['edit']]);
    $editUser = $editStmt->fetch() ?: null;
}

$users = $db->query('SELECT id, full_name, username, email, role, phone, is_active, last_login_at FROM users ORDER BY id ASC')->fetchAll();
?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
  <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
    <div class="flex items-center justify-between mb-4">
      <h2 class="font-bold text-slate-900"><?= $editUser ? 'Edit Staff User' : 'Add Staff User' ?></h2>
      <?php if ($editUser): ?>
        <a href="users.php" class="text-xs font-semibold text-slate-500 hover:text-slate-800">Cancel</a>
      <?php endif; ?>
    </div>
    <p class="text-[11px] text-slate-400 mb-3">Super Admin only — add or edit staff accounts and roles.</p>
    <form method="post" class="space-y-3">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="<?= $editUser ? 'update' : 'create' ?>">
      <?php if ($editUser): ?>
        <input type="hidden" name="user_id" value="<?= (int)$editUser['id'] ?>">
      <?php endif; ?>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Full Name *</label>
        <input type="text" name="full_name" required value="<?= e($editUser['full_name'] ?? '') ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Username *</label>
        <input type="text" name="username" required value="<?= e($editUser['username'] ?? '') ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Email *</label>
        <input type="email" name="email" required value="<?= e($editUser['email'] ?? '') ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">
          <?= $editUser ? 'New Password (leave blank to keep current)' : 'Password *' ?>
        </label>
        <input type="password" name="password" <?= $editUser ? '' : 'required' ?> minlength="6" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Role</label>
        <select name="role" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
          <?php $selRole = $editUser['role'] ?? 'cashier'; ?>
          <option value="cashier" <?= $selRole === 'cashier' ? 'selected' : '' ?>>Cashier</option>
          <option value="technician" <?= $selRole === 'technician' ? 'selected' : '' ?>>Technician</option>
          <option value="manager" <?= $selRole === 'manager' ? 'selected' : '' ?>>Manager</option>
          <option value="admin" <?= $selRole === 'admin' ? 'selected' : '' ?>>Super Admin</option>
        </select>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Phone</label>
        <input type="text" name="phone" value="<?= e($editUser['phone'] ?? '') ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <?php if ($editUser): ?>
        <label class="flex items-center gap-2 text-xs font-semibold text-slate-700 pt-1">
          <input type="checkbox" name="is_active" value="1" <?= !empty($editUser['is_active']) ? 'checked' : '' ?>
                 <?= (int)$editUser['id'] === (int)$currentUser['id'] ? 'disabled checked' : '' ?> class="rounded">
          <span>Active Account</span>
        </label>
      <?php endif; ?>
      <button type="submit" class="w-full py-2.5 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white text-sm font-semibold cursor-pointer">
        <?= $editUser ? 'Save User Changes' : 'Create User' ?>
      </button>
    </form>
  </div>

  <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
      <thead class="bg-slate-50 text-xs uppercase text-slate-500">
        <tr>
          <th class="text-left px-5 py-3 font-semibold">User</th>
          <th class="text-left px-5 py-3 font-semibold">Role</th>
          <th class="text-left px-5 py-3 font-semibold">Last Login</th>
          <th class="text-right px-5 py-3 font-semibold">Status</th>
          <th class="text-right px-5 py-3 font-semibold">Action</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php foreach ($users as $u): ?>
          <tr>
            <td class="px-5 py-3">
              <div class="font-semibold text-slate-900"><?= e($u['full_name']) ?></div>
              <div class="text-xs text-slate-400"><?= e($u['username']) ?> • <?= e($u['email']) ?></div>
            </td>
            <td class="px-5 py-3 capitalize font-medium text-slate-700">
              <?= $u['role'] === 'admin' ? 'Super Admin' : e($u['role']) ?>
            </td>
            <td class="px-5 py-3 text-xs text-slate-500"><?= $u['last_login_at'] ? e(date('M d, Y H:i', strtotime($u['last_login_at']))) : 'Never' ?></td>
            <td class="px-5 py-3 text-right">
              <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold border <?= $u['is_active'] ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200' ?>">
                <?= $u['is_active'] ? 'Active' : 'Inactive' ?>
              </span>
            </td>
            <td class="px-5 py-3 text-right whitespace-nowrap space-x-1.5">
              <a href="users.php?edit=<?= (int)$u['id'] ?>" class="inline-flex px-3 py-1 rounded-lg bg-slate-100 hover:bg-cyan-50 text-slate-700 hover:text-cyan-700 text-xs font-semibold transition">
                Edit
              </a>
              <?php if ((int)$u['id'] !== (int)$currentUser['id']): ?>
                <form method="post" class="inline" onsubmit="return confirm('Delete user <?= e(addslashes($u['username'])) ?>? This cannot be undone.');">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                  <button type="submit" class="inline-flex px-3 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-semibold transition cursor-pointer">
                    Delete
                  </button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
