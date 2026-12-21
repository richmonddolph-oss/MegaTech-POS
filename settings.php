<?php
$pageTitle = 'Business Settings';
require_once __DIR__ . '/includes/header.php';
require_role(['admin']);

$db = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf_token'] ?? '')) {
    $keys = ['business_name','business_tagline','business_phone','business_email','business_address','currency_symbol','tax_rate','receipt_footer','sms_provider','sms_sender_id','sms_api_key','sms_api_secret'];
    $stmt = $db->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    foreach ($keys as $k) {
        if (isset($_POST[$k])) {
            $stmt->execute([$k, trim($_POST[$k])]);
        }
    }
    log_activity((int)$currentUser['id'], 'settings_updated', 'settings', null, 'Updated business settings');
    flash('success', 'Settings saved successfully.');
    redirect('settings.php');
}
?>

<div class="max-w-2xl bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
  <h2 class="font-bold text-slate-900 mb-5">Store &amp; Receipt Configuration</h2>
  <form method="post" class="space-y-4">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Business Name</label>
        <input type="text" name="business_name" value="<?= e(setting('business_name', 'MegaTech Nexus')) ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Tagline</label>
        <input type="text" name="business_tagline" value="<?= e(setting('business_tagline')) ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Phone</label>
        <input type="text" name="business_phone" value="<?= e(setting('business_phone')) ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Email</label>
        <input type="email" name="business_email" value="<?= e(setting('business_email')) ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
    </div>
    <div>
      <label class="block text-xs font-semibold text-slate-600 mb-1">Address</label>
      <input type="text" name="business_address" value="<?= e(setting('business_address')) ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Currency Symbol</label>
        <input type="text" name="currency_symbol" value="<?= e(setting('currency_symbol', 'GH₵')) ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-600 mb-1">Tax Rate (%)</label>
        <input type="number" step="0.01" min="0" name="tax_rate" value="<?= e(setting('tax_rate', '7.5')) ?>" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
      </div>
    </div>
    <div>
      <label class="block text-xs font-semibold text-slate-600 mb-1">Receipt Footer Message</label>
      <textarea name="receipt_footer" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm"><?= e(setting('receipt_footer')) ?></textarea>
    </div>

    <div class="pt-4 border-t border-slate-200">
      <h3 class="font-bold text-slate-900 text-sm mb-3">SMS Gateway Integration</h3>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Provider</label>
          <?php $smsProvider = setting('sms_provider', 'log'); ?>
          <select name="sms_provider" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm bg-white">
            <option value="log" <?= $smsProvider === 'log' ? 'selected' : '' ?>>Log Only (Test Mode)</option>
            <option value="mnotify" <?= $smsProvider === 'mnotify' ? 'selected' : '' ?>>mNotify (Ghana)</option>
            <option value="hubtel" <?= $smsProvider === 'hubtel' ? 'selected' : '' ?>>Hubtel (Ghana)</option>
            <option value="twilio" <?= $smsProvider === 'twilio' ? 'selected' : '' ?>>Twilio</option>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">Sender ID / From Number</label>
          <input type="text" name="sms_sender_id" value="<?= e(setting('sms_sender_id', 'MegaTech')) ?>" placeholder="MegaTech" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-3">
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">API Key / Client ID / Account SID</label>
          <input type="text" name="sms_api_key" value="<?= e(setting('sms_api_key')) ?>" autocomplete="off" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-600 mb-1">API Secret / Auth Token</label>
          <input type="password" name="sms_api_secret" value="<?= e(setting('sms_api_secret')) ?>" autocomplete="new-password" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-sm">
        </div>
      </div>
    </div>

    <button type="submit" class="px-6 py-2.5 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white text-sm font-semibold cursor-pointer">Save Settings</button>
  </form>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
