<?php
require_once __DIR__ . '/includes/auth.php';

if (current_user()) {
    redirect('index.php');
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($username === '' || $password === '') {
        $error = 'Please enter both username and password.';
    } elseif (login_user($username, $password)) {
        redirect('index.php');
    } else {
        $error = 'Invalid credentials or inactive account.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Sign In — MegaTech Nexus</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>body { font-family: 'Inter', system-ui, sans-serif; }</style>
</head>
<body class="bg-slate-950 min-h-screen flex items-center justify-center p-6 relative overflow-hidden">
  <div class="absolute inset-0 bg-[radial-gradient(circle_at_top_right,rgba(6,182,212,0.18),transparent_45%),radial-gradient(circle_at_bottom_left,rgba(37,99,235,0.18),transparent_45%)]"></div>

  <div class="relative w-full max-w-md bg-slate-900/90 backdrop-blur border border-slate-800 rounded-2xl p-8 shadow-2xl">
    <div class="flex items-center gap-3 mb-8">
      <div class="w-14 h-11 rounded-xl bg-white p-1.5 flex items-center justify-center shrink-0 shadow-lg shadow-cyan-500/10 overflow-hidden">
        <img src="assets/images/logo.png" alt="MegaTech Nexus" class="w-full h-full object-contain">
      </div>
      <div>
        <h1 class="text-xl font-bold text-white tracking-tight">MegaTech Nexus</h1>
        <p class="text-xs text-slate-400">POS &amp; Business Management System</p>
      </div>
    </div>

    <?php if ($error): ?>
      <div class="mb-5 p-3.5 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-300 text-sm">
        <?= e($error) ?>
      </div>
    <?php endif; ?>

    <form method="post" class="space-y-4">
      <div>
        <label class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-1.5">Username or Email</label>
        <input type="text" name="username" required autofocus placeholder="admin"
               class="w-full px-4 py-3 rounded-xl bg-slate-950 border border-slate-800 text-white placeholder-slate-500 focus:outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/20 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-1.5">Password</label>
        <input type="password" name="password" required placeholder="••••••••"
               class="w-full px-4 py-3 rounded-xl bg-slate-950 border border-slate-800 text-white placeholder-slate-500 focus:outline-none focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/20 text-sm">
      </div>
      <button type="submit" class="w-full py-3 rounded-xl bg-cyan-500 hover:bg-cyan-400 text-slate-950 font-bold text-sm transition cursor-pointer shadow-lg shadow-cyan-500/20">
        Sign In to MegaTech Nexus
      </button>
    </form>

    <div class="mt-6 pt-5 border-t border-slate-800 flex items-center justify-between text-xs text-slate-500">
      <span>First time? <a href="setup.php" class="text-cyan-400 hover:underline">Run DB Setup</a></span>
      <span>v<?= e(APP_VERSION) ?></span>
    </div>
  </div>
</body>
</html>
