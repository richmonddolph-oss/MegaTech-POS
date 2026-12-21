<?php
if (ob_get_level() === 0) {
    ob_start();
}
require_once __DIR__ . '/auth.php';
$currentUser = require_auth();
$currentPage = basename($_SERVER['PHP_SELF']);
$flash = get_flash();

$navItems = [
    ['file' => 'index.php',     'label' => 'Dashboard',  'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
    ['file' => 'pos.php',       'label' => 'POS Terminal','icon' => 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z'],
    ['file' => 'products.php',  'label' => 'Inventory',  'icon' => 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4'],
    ['file' => 'sales.php',     'label' => 'Sales',      'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
    ['file' => 'purchases.php', 'label' => 'Purchases',  'icon' => 'M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4'],
    ['file' => 'repairs.php',   'label' => 'Repairs',    'icon' => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z M15 12a3 3 0 11-6 0 3 3 0 016 0z'],
    ['file' => 'preorders.php', 'label' => 'Pre-Orders', 'icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
    ['file' => 'customers.php', 'label' => 'Customers',  'icon' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z'],
    ['file' => 'suppliers.php', 'label' => 'Suppliers',  'icon' => 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4'],
    ['file' => 'reports.php',   'label' => 'Reports',    'icon' => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z'],
];
if (in_array($currentUser['role'], ['admin', 'manager'], true)) {
    $navItems[] = ['file' => 'sms_center.php', 'label' => 'SMS Center', 'icon' => 'M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z'];
    $navItems[] = ['file' => 'audit_logs.php', 'label' => 'Audit Logs', 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4'];
}
if ($currentUser['role'] === 'admin') {
    $navItems[] = ['file' => 'users.php',    'label' => 'Users',    'icon' => 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z'];
    $navItems[] = ['file' => 'settings.php', 'label' => 'Settings', 'icon' => 'M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle ?? 'Dashboard') ?> — <?= e(setting('business_name', 'MegaTech Nexus')) ?></title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Inter', system-ui, -apple-system, sans-serif; }
    @media print {
      .no-print { display: none !important; }
      body { background: #fff !important; }
    }
  </style>
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen flex">
  <!-- Sidebar -->
  <aside class="no-print w-64 bg-slate-950 text-slate-300 flex flex-col shrink-0 min-h-screen sticky top-0 h-screen border-r border-slate-800/80">
    <div class="h-24 px-4 flex items-center gap-3 border-b border-slate-800/80">
      <div class="w-16 h-14 rounded-xl bg-white p-1.5 flex items-center justify-center shrink-0 shadow-lg shadow-cyan-500/15 overflow-hidden">
        <img src="assets/images/logo.png" alt="<?= e(setting('business_name', 'MegaTech Nexus')) ?>" class="w-full h-full object-contain">
      </div>
      <div class="min-w-0">
        <div class="font-bold text-white text-sm leading-tight truncate"><?= e(setting('business_name', 'MegaTech Nexus')) ?></div>
        <div class="text-[11px] text-cyan-400 font-medium">Retail &amp; Repair Suite</div>
      </div>
    </div>

    <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-1">
      <?php foreach ($navItems as $item):
        $active = $currentPage === $item['file'];
      ?>
        <a href="<?= e($item['file']) ?>"
           class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition <?= $active ? 'bg-cyan-500/15 text-cyan-300 border border-cyan-500/20' : 'text-slate-400 hover:bg-slate-900 hover:text-white border border-transparent' ?>">
          <svg class="w-5 h-5 shrink-0 <?= $active ? 'text-cyan-400' : 'text-slate-500' ?>" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="<?= e($item['icon']) ?>" />
          </svg>
          <span><?= e($item['label']) ?></span>
        </a>
      <?php endforeach; ?>
    </nav>

    <div class="p-4 border-t border-slate-800/80">
      <div class="flex items-center gap-3 mb-3">
        <div class="w-9 h-9 rounded-full bg-slate-800 border border-slate-700 flex items-center justify-center text-xs font-bold text-cyan-400">
          <?= e(strtoupper(substr($currentUser['full_name'], 0, 2))) ?>
        </div>
        <div class="min-w-0 flex-1">
          <div class="text-sm font-semibold text-white truncate"><?= e($currentUser['full_name']) ?></div>
          <div class="text-[11px] uppercase tracking-wider text-slate-400"><?= e($currentUser['role']) ?></div>
        </div>
      </div>
      <a href="logout.php" class="flex items-center justify-center gap-2 w-full py-2 rounded-lg bg-slate-900 hover:bg-rose-500/20 text-slate-300 hover:text-rose-300 border border-slate-800 hover:border-rose-500/30 text-xs font-semibold transition">
        Sign Out
      </a>
    </div>
  </aside>

  <!-- Main Content -->
  <div class="flex-1 flex flex-col min-w-0">
    <header class="no-print h-16 bg-white border-b border-slate-200 px-6 flex items-center justify-between sticky top-0 z-20">
      <div>
        <h1 class="text-lg font-bold text-slate-900"><?= e($pageTitle ?? 'Dashboard') ?></h1>
      </div>
      <div class="flex items-center gap-3">
        <a href="pos.php" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white text-sm font-semibold shadow-sm transition">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
          New Sale
        </a>
      </div>
    </header>

    <main class="flex-1 p-6">
      <?php if ($flash): ?>
        <div class="no-print mb-5 px-4 py-3 rounded-xl border text-sm font-medium <?= $flash['type'] === 'success' ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-800' ?>">
          <?= e($flash['message']) ?>
        </div>
      <?php endif; ?>
