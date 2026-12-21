<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/sms.php';

header('Content-Type: application/json; charset=utf-8');
$user = current_user();
if (!$user) {
    json_response(['success' => false, 'message' => 'Unauthorized'], 401);
}

$payload = json_decode(file_get_contents('php://input'), true) ?: $_POST;
if (!verify_csrf($payload['csrf_token'] ?? '')) {
    json_response(['success' => false, 'message' => 'Invalid CSRF token'], 403);
}

$saleId = (int)($payload['sale_id'] ?? 0);
$phone = trim($payload['phone'] ?? '');
if ($saleId <= 0 || $phone === '') {
    json_response(['success' => false, 'message' => 'Sale ID and phone number are required.'], 400);
}

$db = get_db();
$stmt = $db->prepare('SELECT invoice_number, total_amount FROM sales WHERE id = ? LIMIT 1');
$stmt->execute([$saleId]);
$sale = $stmt->fetch();
if (!$sale) {
    json_response(['success' => false, 'message' => 'Sale not found.'], 404);
}

$smsText = setting('business_name', 'MegaTech Nexus')
    . ": Receipt {$sale['invoice_number']} - Total " . money($sale['total_amount'])
    . ". Thank you for your business!";

$result = send_sms($phone, $smsText, (int)$user['id'], 'sale', $saleId);
json_response([
    'success'  => $result['success'],
    'message'  => $result['message'],
    'provider' => $result['provider'] ?? 'log',
    'preview'  => $smsText,
], $result['success'] ? 200 : 502);
