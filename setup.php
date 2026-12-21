<?php
/**
 * MegaTech Nexus — One-Click Database Installer
 * Run via browser: http://localhost/MegaTech/setup.php
 */

require_once __DIR__ . '/config/database.php';

$messages = [];
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $dsn = sprintf('mysql:host=%s;port=%s;charset=%s', DB_HOST, DB_PORT, DB_CHARSET);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);

        $schemaSql = file_get_contents(__DIR__ . '/database/schema.sql');
        if (!empty($_POST['fresh_install'])) {
            $pdo->exec('USE `' . DB_NAME . '`');
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            $tables = ['activity_logs','repair_notifications','repair_payments','repair_parts','repair_photos','preorders','repairs','purchase_items','purchases','sale_items','sales','suppliers','customers','products','brands','categories','settings','users'];
            foreach ($tables as $t) {
                $pdo->exec("DROP TABLE IF EXISTS `{$t}`");
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            $messages[] = 'Previous tables dropped for a clean installation.';
        }
        $pdo->exec($schemaSql);
        $messages[] = 'Database schema created successfully.';

        $seedSql = file_get_contents(__DIR__ . '/database/seed.sql');
        $pdo->exec($seedSql);
        $messages[] = 'Sample products, categories, customers, suppliers, repairs, and pre-orders seeded.';

        $pdo->exec('USE `' . DB_NAME . '`');
        $adminPass = password_hash('admin123', PASSWORD_DEFAULT);
        $stmt = $pdo->prepare('UPDATE users SET password_hash = ? WHERE username IN ("admin", "manager", "cashier", "tech")');
        $stmt->execute([$adminPass]);
        $messages[] = 'Default account passwords set to: <strong>admin123</strong>';
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Setup — MegaTech Nexus</title>
  <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-950 text-slate-100 min-h-screen flex items-center justify-center p-6">
  <div class="w-full max-w-lg bg-slate-900 border border-slate-800 rounded-2xl p-8 shadow-2xl">
    <div class="flex items-center gap-3 mb-6">
      <div class="w-14 h-11 rounded-xl bg-white p-1.5 flex items-center justify-center shrink-0 shadow-md overflow-hidden">
        <img src="assets/images/logo.png" alt="MegaTech Nexus" class="w-full h-full object-contain">
      </div>
      <div>
        <h1 class="text-xl font-bold tracking-tight">MegaTech Nexus</h1>
        <p class="text-xs text-slate-400">Database Installer &amp; Initializer</p>
      </div>
    </div>

    <?php if ($error): ?>
      <div class="mb-4 p-4 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-300 text-sm">
        <strong>Error:</strong> <?= htmlspecialchars($error) ?>
      </div>
    <?php endif; ?>

    <?php if ($messages): ?>
      <div class="mb-6 space-y-2">
        <?php foreach ($messages as $m): ?>
          <div class="p-3 rounded-lg bg-emerald-500/10 border border-emerald-500/30 text-emerald-300 text-sm"><?= $m ?></div>
        <?php endforeach; ?>
      </div>
      <div class="p-4 rounded-xl bg-slate-800/80 border border-slate-700 text-sm mb-6 space-y-1">
        <p class="font-semibold text-white">Default Login Credentials</p>
        <p class="text-slate-300">Username: <code class="text-cyan-400">admin</code> / Password: <code class="text-cyan-400">admin123</code></p>
        <p class="text-slate-400 text-xs">Also seeded: manager, cashier, tech (same password)</p>
      </div>
      <a href="login.php" class="block w-full text-center py-3 rounded-xl bg-cyan-500 hover:bg-cyan-400 text-slate-950 font-semibold transition">
        Go to Login
      </a>
    <?php else: ?>
      <p class="text-sm text-slate-300 mb-6 leading-relaxed">
        This will create the <code class="text-cyan-400"><?= htmlspecialchars(DB_NAME) ?></code> MySQL database on
        <code class="text-cyan-400"><?= htmlspecialchars(DB_HOST) ?>:<?= htmlspecialchars(DB_PORT) ?></code>,
        install all 14 normalized tables, and seed starter inventory, customers, repairs, and pre-orders.
      </p>
      <form method="post" class="space-y-4">
        <label class="flex items-start gap-2.5 p-3 rounded-xl bg-amber-500/10 border border-amber-500/20 text-xs text-amber-200 cursor-pointer">
          <input type="checkbox" name="fresh_install" value="1" class="mt-0.5 rounded">
          <span><strong>Fresh install (drop existing tables):</strong> Check this if an older <code>megatech_nexus</code> database already exists with a different schema (fixes missing column errors).</span>
        </label>
        <button type="submit" class="w-full py-3 rounded-xl bg-cyan-500 hover:bg-cyan-400 text-slate-950 font-semibold transition cursor-pointer">
          Initialize MegaTech Nexus Database
        </button>
      </form>
      <p class="text-xs text-slate-500 mt-4 text-center">Make sure WAMP MySQL service is running before clicking initialize.</p>
    <?php endif; ?>
  </div>
</body>
</html>
