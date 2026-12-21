<?php
/**
 * MegaTech Nexus — Reusable SMS Gateway Service
 * Supports Ghanaian providers: mNotify, Hubtel, Arkesel + Twilio + Log Mode.
 */

require_once __DIR__ . '/helpers.php';

function ensure_sms_tables(): void
{
    try {
        get_db()->query('SELECT 1 FROM sms_logs LIMIT 1');
    } catch (Throwable $e) {
        ob_start();
        require_once __DIR__ . '/../database/migrate_sms.php';
        ob_end_clean();
    }
}

function sms_segments(string $message): int
{
    $len = function_exists('mb_strlen') ? mb_strlen($message) : strlen($message);
    return max(1, (int)ceil($len / 160));
}

function render_sms_template(string $slug, array $vars = [], ?string $fallback = null): string
{
    ensure_sms_tables();
    $vars = array_merge([
        'business_name'  => setting('business_name', 'MegaTech Nexus'),
        'business_phone' => setting('business_phone', ''),
    ], $vars);

    $body = $fallback ?? '';
    try {
        $stmt = get_db()->prepare('SELECT body, is_active FROM sms_templates WHERE slug = ? LIMIT 1');
        $stmt->execute([$slug]);
        $row = $stmt->fetch();
        if ($row && (int)$row['is_active'] === 1 && trim($row['body']) !== '') {
            $body = $row['body'];
        }
    } catch (Throwable $e) {
        // Fallback to provided string
    }

    foreach ($vars as $k => $v) {
        $body = str_replace('{' . $k . '}', (string)$v, $body);
    }
    return $body;
}

function record_sms_log(array $data): ?int
{
    try {
        ensure_sms_tables();
        $stmt = get_db()->prepare('
            INSERT INTO sms_logs (recipient, sender_id, provider, template_slug, message, entity_type, entity_id, status, provider_ref, delivery_report, attempts, credits_used, error_message, sent_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');
        $stmt->execute([
            $data['recipient'],
            $data['sender_id'] ?? null,
            $data['provider'] ?? 'log',
            $data['template_slug'] ?? null,
            $data['message'],
            $data['entity_type'] ?? null,
            $data['entity_id'] ?? null,
            $data['status'] ?? 'queued',
            $data['provider_ref'] ?? null,
            $data['delivery_report'] ?? null,
            (int)($data['attempts'] ?? 1),
            (int)($data['credits_used'] ?? sms_segments($data['message'])),
            $data['error_message'] ?? null,
            $data['sent_by'] ?? null,
        ]);
        return (int)get_db()->lastInsertId();
    } catch (Throwable $e) {
        return null;
    }
}

function send_sms(string $to, string $message, ?int $userId = null, ?string $entityType = null, ?int $entityId = null, ?string $templateSlug = null): array
{
    try {
        return _dispatch_sms($to, $message, $userId, $entityType, $entityId, $templateSlug);
    } catch (Throwable $e) {
        log_activity($userId, 'sms_failed', $entityType, $entityId, 'Exception suppressed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'SMS delivery failed safely without interrupting the transaction.'];
    }
}

function _dispatch_sms(string $to, string $message, ?int $userId = null, ?string $entityType = null, ?int $entityId = null, ?string $templateSlug = null): array
{
    $phone = preg_replace('/[^\d+]/', '', trim($to));
    if ($phone === '') {
        return ['success' => false, 'message' => 'Invalid phone number.'];
    }

    $provider  = setting('sms_provider', 'log');
    $senderId  = setting('sms_sender_id', 'MegaTech');
    $apiKey    = setting('sms_api_key', '');
    $apiSecret = setting('sms_api_secret', '');
    $credits   = sms_segments($message);

    if ($provider === 'log' || $apiKey === '') {
        $logId = record_sms_log([
            'recipient'       => $phone,
            'sender_id'       => $senderId,
            'provider'        => 'log',
            'template_slug'   => $templateSlug,
            'message'         => $message,
            'entity_type'     => $entityType,
            'entity_id'       => $entityId,
            'status'          => 'queued',
            'delivery_report' => 'Test/Log mode — configure a live Ghanaian gateway in SMS Center.',
            'credits_used'    => $credits,
            'sent_by'         => $userId,
        ]);
        log_activity($userId, 'sms_queued', $entityType, $entityId, "[LOG] To: {$phone} | From: {$senderId} | {$message}");
        return [
            'success'  => true,
            'provider' => 'log',
            'log_id'   => $logId,
            'message'  => "SMS logged for {$phone} (configure a live gateway in SMS Center to dispatch).",
        ];
    }

    if (!function_exists('curl_init')) {
        $err = 'PHP cURL extension is required for live SMS.';
        record_sms_log([
            'recipient' => $phone, 'sender_id' => $senderId, 'provider' => $provider,
            'template_slug' => $templateSlug, 'message' => $message,
            'entity_type' => $entityType, 'entity_id' => $entityId,
            'status' => 'failed', 'error_message' => $err, 'credits_used' => $credits, 'sent_by' => $userId,
        ]);
        log_activity($userId, 'sms_failed', $entityType, $entityId, "{$err} To: {$phone}");
        return ['success' => false, 'message' => $err];
    }

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);

    if ($provider === 'mnotify') {
        $url = 'https://api.mnotify.com/api/sms/quick?key=' . urlencode($apiKey);
        $payload = json_encode([
            'recipient'   => [$phone],
            'sender'      => $senderId,
            'message'     => $message,
            'is_schedule' => false,
        ]);
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    } elseif ($provider === 'hubtel') {
        $url = 'https://smsc.hubtel.com/v1/messages/send';
        $payload = json_encode([
            'From'    => $senderId,
            'To'      => ltrim($phone, '+'),
            'Content' => $message,
        ]);
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_USERPWD, $apiKey . ':' . $apiSecret);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    } elseif ($provider === 'arkesel') {
        $url = 'https://sms.arkesel.com/api/v2/sms/send';
        $payload = json_encode([
            'sender'     => $senderId,
            'message'    => $message,
            'recipients' => [$phone],
        ]);
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'api-key: ' . $apiKey]);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    } elseif ($provider === 'twilio') {
        $url = "https://api.twilio.com/2010-04-01/Accounts/{$apiKey}/Messages.json";
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_USERPWD, $apiKey . ':' . $apiSecret);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
            'From' => $senderId,
            'To'   => $phone,
            'Body' => $message,
        ]));
    } else {
        return ['success' => false, 'message' => "Unsupported SMS provider: {$provider}"];
    }

    $response = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($curlErr) {
        record_sms_log([
            'recipient' => $phone, 'sender_id' => $senderId, 'provider' => $provider,
            'template_slug' => $templateSlug, 'message' => $message,
            'entity_type' => $entityType, 'entity_id' => $entityId,
            'status' => 'failed', 'error_message' => $curlErr, 'credits_used' => $credits, 'sent_by' => $userId,
        ]);
        log_activity($userId, 'sms_failed', $entityType, $entityId, "[{$provider}] {$curlErr}");
        return ['success' => false, 'message' => "SMS request failed: {$curlErr}"];
    }

    $ok = $httpCode >= 200 && $httpCode < 300;
    $report = substr((string)$response, 0, 240);
    $providerRef = null;
    $decoded = json_decode((string)$response, true);
    if (is_array($decoded)) {
        $providerRef = $decoded['summary']['_id'] ?? $decoded['messageId'] ?? $decoded['sid'] ?? $decoded['data'][0]['id'] ?? null;
    }

    $logId = record_sms_log([
        'recipient'       => $phone,
        'sender_id'       => $senderId,
        'provider'        => $provider,
        'template_slug'   => $templateSlug,
        'message'         => $message,
        'entity_type'     => $entityType,
        'entity_id'       => $entityId,
        'status'          => $ok ? 'sent' : 'failed',
        'provider_ref'    => $providerRef ? substr((string)$providerRef, 0, 100) : null,
        'delivery_report' => "HTTP {$httpCode}: {$report}",
        'error_message'   => $ok ? null : "HTTP {$httpCode}: {$report}",
        'credits_used'    => $credits,
        'sent_by'         => $userId,
    ]);

    log_activity(
        $userId,
        $ok ? 'sms_sent' : 'sms_failed',
        $entityType,
        $entityId,
        "[{$provider} HTTP {$httpCode}] To: {$phone} | {$message}"
    );

    if ($ok) {
        return ['success' => true, 'provider' => $provider, 'log_id' => $logId, 'message' => "SMS sent to {$phone} via {$provider}."];
    }
    return ['success' => false, 'provider' => $provider, 'log_id' => $logId, 'message' => "Gateway error (HTTP {$httpCode}): " . substr((string)$response, 0, 180)];
}

function send_sms_template(string $to, string $templateSlug, array $vars = [], ?int $userId = null, ?string $entityType = null, ?int $entityId = null, ?string $fallback = null): array
{
    try {
        // Prevent duplicate automated SMS for the same transaction/template within 5 minutes
        if ($entityType !== null && $entityId !== null) {
            ensure_sms_tables();
            $dup = get_db()->prepare("SELECT id FROM sms_logs WHERE entity_type = ? AND entity_id = ? AND template_slug = ? AND status IN ('sent','delivered','queued') AND created_at >= NOW() - INTERVAL 5 MINUTE LIMIT 1");
            $dup->execute([$entityType, $entityId, $templateSlug]);
            if ($dup->fetchColumn()) {
                return ['success' => true, 'skipped' => true, 'message' => 'Duplicate SMS skipped (already queued/sent recently for this transaction).'];
            }
        }
        $message = render_sms_template($templateSlug, $vars, $fallback);
        if (trim($message) === '') {
            return ['success' => false, 'message' => "Template '{$templateSlug}' is empty or inactive."];
        }
        return send_sms($to, $message, $userId, $entityType, $entityId, $templateSlug);
    } catch (Throwable $e) {
        log_activity($userId, 'sms_failed', $entityType, $entityId, 'Template SMS exception suppressed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'SMS skipped safely without interrupting the transaction.'];
    }
}

function retry_sms_log(int $logId, ?int $userId = null): array
{
    ensure_sms_tables();
    $db = get_db();
    $stmt = $db->prepare('SELECT * FROM sms_logs WHERE id = ? LIMIT 1');
    $stmt->execute([$logId]);
    $row = $stmt->fetch();
    if (!$row) {
        return ['success' => false, 'message' => 'SMS log entry not found.'];
    }
    $res = send_sms($row['recipient'], $row['message'], $userId, $row['entity_type'], $row['entity_id'] ? (int)$row['entity_id'] : null, $row['template_slug']);
    $db->prepare('UPDATE sms_logs SET attempts = attempts + 1, status = ?, delivery_report = ? WHERE id = ?')
       ->execute([$res['success'] ? 'sent' : 'failed', 'Retried: ' . ($res['message'] ?? ''), $logId]);
    return $res;
}
