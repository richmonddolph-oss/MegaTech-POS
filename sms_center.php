<?php
$pageTitle = 'SMS Center';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/sms.php';
$currentUser = require_role(['admin', 'manager']);

ensure_sms_tables();
$db = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_config' && $currentUser['role'] === 'admin') {
        $keys = ['sms_provider', 'sms_sender_id', 'sms_api_key', 'sms_api_secret', 'sms_auto_receipt'];
        $stmt = $db->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        foreach ($keys as $k) {
            $val = $k === 'sms_auto_receipt' ? (isset($_POST[$k]) ? '1' : '0') : trim($_POST[$k] ?? '');
            $stmt->execute([$k, $val]);
        }
        log_activity((int)$currentUser['id'], 'sms_config_updated', 'settings', null, 'Updated SMS gateway config');
        flash('success', 'SMS API & Sender ID configuration saved.');
        redirect('sms_center.php');
    }

    if ($action === 'save_template') {
        $tplId = (int)($_POST['template_id'] ?? 0);
        $body = trim($_POST['body'] ?? '');
        $active = isset($_POST['is_active']) ? 1 : 0;
        if ($tplId > 0 && $body !== '') {
            $db->prepare('UPDATE sms_templates SET body = ?, is_active = ? WHERE id = ?')->execute([$body, $active, $tplId]);
            log_activity((int)$currentUser['id'], 'sms_template_updated', 'sms_template', $tplId, 'Updated SMS template');
            flash('success', 'SMS template updated.');
        }
        redirect('sms_center.php');
    }

    if ($action === 'send_test') {
        $to = trim($_POST['recipient'] ?? '');
        $msg = trim($_POST['message'] ?? '');
        if ($to !== '' && $msg !== '') {
            $res = send_sms($to, $msg, (int)$currentUser['id'], 'manual', null, 'manual');
            flash($res['success'] ? 'success' : 'error', $res['message']);
        }
        redirect('sms_center.php');
    }

    if ($action === 'retry') {
        $logId = (int)($_POST['log_id'] ?? 0);
        if ($logId > 0) {
            $res = retry_sms_log($logId, (int)$currentUser['id']);
            flash($res['success'] ? 'success' : 'error', $res['message']);
        }
        redirect('sms_center.php');
    }
}

require_once __DIR__ . '/includes/header.php';

$kpiSent    = (int)$db->query("SELECT COUNT(*) FROM sms_logs WHERE status IN ('sent','delivered')")->fetchColumn();
$kpiCredits = (int)$db->query("SELECT COALESCE(SUM(credits_used), 0) FROM sms_logs")->fetchColumn();
$kpiQueued  = (int)$db->query("SELECT COUNT(*) FROM sms_logs WHERE status = 'queued'")->fetchColumn();
$kpiFailed  = (int)$db->query("SELECT COUNT(*) FROM sms_logs WHERE status = 'failed'")->fetchColumn();

$templates = $db->query('SELECT * FROM sms_templates ORDER BY id ASC')->fetchAll();
$logs = $db->query('SELECT * FROM sms_logs ORDER BY id DESC LIMIT 60')->fetchAll();
$smsProvider = setting('sms_provider', 'log');
?>

<!-- KPI Usage Tracking -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
  <div class="rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 p-5 text-white shadow-md shadow-emerald-500/20 hover:-translate-y-0.5 transition">
    <div class="text-xs font-semibold uppercase tracking-wider text-emerald-100">Sent / Delivered</div>
    <div class="text-2xl font-extrabold mt-2"><?= number_format($kpiSent) ?></div>
    <div class="text-xs text-emerald-100 mt-1">Successfully dispatched</div>
  </div>
  <div class="rounded-2xl bg-gradient-to-br from-indigo-500 to-blue-600 p-5 text-white shadow-md shadow-indigo-500/20 hover:-translate-y-0.5 transition">
    <div class="text-xs font-semibold uppercase tracking-wider text-indigo-100">Credits Used</div>
    <div class="text-2xl font-extrabold mt-2"><?= number_format($kpiCredits) ?></div>
    <div class="text-xs text-indigo-100 mt-1">160-char SMS segments</div>
  </div>
  <div class="rounded-2xl bg-gradient-to-br from-cyan-500 to-sky-600 p-5 text-white shadow-md shadow-cyan-500/20 hover:-translate-y-0.5 transition">
    <div class="text-xs font-semibold uppercase tracking-wider text-cyan-100">Queued / Test Mode</div>
    <div class="text-2xl font-extrabold mt-2"><?= number_format($kpiQueued) ?></div>
    <div class="text-xs text-cyan-100 mt-1">Provider: <?= e(strtoupper($smsProvider)) ?></div>
  </div>
  <div class="rounded-2xl bg-gradient-to-br from-rose-500 to-orange-500 p-5 text-white shadow-md shadow-rose-500/20 hover:-translate-y-0.5 transition">
    <div class="text-xs font-semibold uppercase tracking-wider text-rose-100">Failed (Retry Queue)</div>
    <div class="text-2xl font-extrabold mt-2"><?= number_format($kpiFailed) ?></div>
    <div class="text-xs text-rose-100 mt-1">Ready to retry</div>
  </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
  <!-- API & Sender ID Config -->
  <div class="bg-white rounded-3xl border border-slate-200/80 shadow-sm overflow-hidden">
    <div class="bg-gradient-to-r from-indigo-600 via-cyan-600 to-teal-500 px-5 py-4 text-white">
      <h2 class="font-bold text-sm">API &amp; Sender ID Configuration</h2>
      <p class="text-[11px] text-cyan-100 mt-0.5">Ghanaian SMS Providers (mNotify, Hubtel, Arkesel)</p>
    </div>
    <form method="post" class="p-5 space-y-3">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="save_config">
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Provider</label>
        <select name="sms_provider" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
          <option value="log" <?= $smsProvider === 'log' ? 'selected' : '' ?>>Log Only (Test Mode)</option>
          <option value="mnotify" <?= $smsProvider === 'mnotify' ? 'selected' : '' ?>>mNotify (Ghana)</option>
          <option value="hubtel" <?= $smsProvider === 'hubtel' ? 'selected' : '' ?>>Hubtel (Ghana)</option>
          <option value="arkesel" <?= $smsProvider === 'arkesel' ? 'selected' : '' ?>>Arkesel (Ghana)</option>
          <option value="twilio" <?= $smsProvider === 'twilio' ? 'selected' : '' ?>>Twilio</option>
        </select>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Sender ID (max 11 chars)</label>
        <input type="text" name="sms_sender_id" value="<?= e(setting('sms_sender_id', 'MegaTech')) ?>" maxlength="15" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">API Key / Client ID</label>
        <input type="text" name="sms_api_key" value="<?= e(setting('sms_api_key')) ?>" autocomplete="off" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">API Secret (Hubtel / Twilio)</label>
        <input type="password" name="sms_api_secret" value="<?= e(setting('sms_api_secret')) ?>" autocomplete="new-password" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <label class="flex items-center gap-2 text-xs font-semibold text-slate-700 pt-1">
        <input type="checkbox" name="sms_auto_receipt" value="1" <?= setting('sms_auto_receipt', '0') === '1' ? 'checked' : '' ?> class="rounded">
        <span>Auto-send SMS receipt after POS checkout</span>
      </label>
      <?php if ($currentUser['role'] === 'admin'): ?>
        <button type="submit" class="w-full py-2.5 rounded-xl bg-gradient-to-r from-indigo-600 via-cyan-600 to-teal-500 text-white text-sm font-bold shadow-sm cursor-pointer">Save Gateway Config</button>
      <?php else: ?>
        <div class="text-xs text-amber-600 font-medium">Only Super Admin can modify API credentials.</div>
      <?php endif; ?>
    </form>
  </div>

  <!-- Quick Send / Test SMS -->
  <div class="lg:col-span-2 bg-white rounded-3xl border border-slate-200/80 shadow-sm overflow-hidden">
    <div class="bg-gradient-to-r from-slate-900 via-indigo-950 to-cyan-950 px-5 py-4 text-white">
      <h2 class="font-bold text-sm">Quick Send / Test SMS</h2>
      <p class="text-[11px] text-cyan-200 mt-0.5">Send a payment reminder, confirmation, or test message</p>
    </div>
    <form method="post" class="p-5 space-y-3">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="send_test">
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Recipient Phone (e.g. 0241234567 or +233...)</label>
          <input type="text" name="recipient" required placeholder="0241234567" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Load Template</label>
          <select onchange="if(this.value) document.getElementById('quick-sms-msg').value = this.value" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
            <option value="">— Choose a template —</option>
            <?php foreach ($templates as $tpl): ?>
              <option value="<?= e($tpl['body']) ?>"><?= e($tpl['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Message</label>
        <textarea id="quick-sms-msg" name="message" rows="3" required placeholder="Type your SMS message..." class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm"></textarea>
      </div>
      <button type="submit" class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 hover:from-emerald-600 hover:to-teal-700 text-white text-sm font-bold shadow-sm cursor-pointer">Send SMS Now</button>
    </form>
  </div>
</div>

<!-- SMS Templates -->
<div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden mb-6">
  <div class="px-5 py-4 border-b border-slate-100 bg-gradient-to-r from-indigo-50/70 to-transparent font-bold text-slate-900 text-sm">
    SMS Templates
  </div>
  <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
    <?php foreach ($templates as $tpl): ?>
      <form method="post" class="rounded-2xl border border-slate-200 p-4 space-y-2.5 bg-slate-50/50">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="save_template">
        <input type="hidden" name="template_id" value="<?= (int)$tpl['id'] ?>">
        <div class="flex items-center justify-between">
          <div class="font-bold text-slate-900 text-sm"><?= e($tpl['name']) ?></div>
          <label class="flex items-center gap-1.5 text-xs font-semibold text-slate-600">
            <input type="checkbox" name="is_active" value="1" <?= !empty($tpl['is_active']) ? 'checked' : '' ?> class="rounded"> Active
          </label>
        </div>
        <div class="text-[11px] font-mono text-indigo-600">slug: <?= e($tpl['slug']) ?></div>
        <textarea name="body" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs bg-white"><?= e($tpl['body']) ?></textarea>
        <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold cursor-pointer">Save Template</button>
      </form>
    <?php endforeach; ?>
  </div>
</div>

<!-- SMS Logs & Delivery Reports -->
<div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
  <div class="px-5 py-4 border-b border-slate-100 bg-gradient-to-r from-cyan-50/70 to-transparent font-bold text-slate-900 text-sm">
    SMS Logs, Delivery Reports &amp; Retry Queue
  </div>
  <div class="overflow-x-auto">
    <table class="w-full text-xs">
      <thead class="bg-slate-50 uppercase text-slate-500 border-b border-slate-200">
        <tr>
          <th class="text-left px-4 py-3 font-semibold">Date</th>
          <th class="text-left px-4 py-3 font-semibold">Recipient</th>
          <th class="text-left px-4 py-3 font-semibold">Provider</th>
          <th class="text-left px-4 py-3 font-semibold">Message</th>
          <th class="text-center px-4 py-3 font-semibold">Credits</th>
          <th class="text-center px-4 py-3 font-semibold">Status</th>
          <th class="text-left px-4 py-3 font-semibold">Delivery Report</th>
          <th class="text-right px-4 py-3 font-semibold">Action</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <?php if (empty($logs)): ?>
          <tr><td colspan="8" class="px-5 py-8 text-center text-slate-400">No SMS messages logged yet.</td></tr>
        <?php else: foreach ($logs as $l):
          $sClass = match ($l['status']) {
            'sent', 'delivered' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'queued' => 'bg-cyan-50 text-cyan-700 border-cyan-200',
            'failed' => 'bg-rose-50 text-rose-700 border-rose-200',
            default => 'bg-slate-100 text-slate-600 border-slate-200',
          };
        ?>
          <tr class="hover:bg-cyan-50/20 transition">
            <td class="px-4 py-3 whitespace-nowrap font-mono text-slate-500"><?= e(date('Y-m-d H:i', strtotime($l['created_at']))) ?></td>
            <td class="px-4 py-3 whitespace-nowrap font-semibold text-slate-800"><?= e($l['recipient']) ?></td>
            <td class="px-4 py-3 uppercase text-slate-500"><?= e($l['provider']) ?></td>
            <td class="px-4 py-3 max-w-xs truncate text-slate-700" title="<?= e($l['message']) ?>"><?= e($l['message']) ?></td>
            <td class="px-4 py-3 text-center font-bold"><?= (int)$l['credits_used'] ?></td>
            <td class="px-4 py-3 text-center">
              <span class="inline-flex px-2 py-0.5 rounded-full font-semibold border capitalize <?= $sClass ?>"><?= e($l['status']) ?></span>
            </td>
            <td class="px-4 py-3 max-w-xs truncate text-slate-500" title="<?= e($l['delivery_report'] ?? $l['error_message'] ?? '') ?>">
              <?= e($l['delivery_report'] ?? $l['error_message'] ?? '—') ?>
            </td>
            <td class="px-4 py-3 text-right whitespace-nowrap">
              <?php if ($l['status'] === 'failed'): ?>
                <form method="post" class="inline">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="retry">
                  <input type="hidden" name="log_id" value="<?= (int)$l['id'] ?>">
                  <button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 font-semibold cursor-pointer">Retry</button>
                </form>
              <?php else: ?>
                <span class="text-slate-300">—</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
