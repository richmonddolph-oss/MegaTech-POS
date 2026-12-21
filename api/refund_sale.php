<?php
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
$user = current_user();
if (!$user) {
    json_response(['success' => false, 'message' => 'Unauthorized'], 401);
}
if (!in_array($user['role'], ['admin', 'manager'], true)) {
    json_response(['success' => false, 'message' => 'Only Admin or Manager can process refunds.'], 403);
}

$payload = json_decode(file_get_contents('php://input'), true) ?: $_POST;
if (!verify_csrf($payload['csrf_token'] ?? '')) {
    json_response(['success' => false, 'message' => 'Invalid CSRF token'], 403);
}

$saleId = (int)($payload['sale_id'] ?? 0);
if ($saleId <= 0) {
    json_response(['success' => false, 'message' => 'Invalid sale ID'], 400);
}

$db = get_db();
try {
    $db->beginTransaction();

    $stmt = $db->prepare('SELECT * FROM sales WHERE id = ? FOR UPDATE');
    $stmt->execute([$saleId]);
    $sale = $stmt->fetch();
    if (!$sale) {
        throw new RuntimeException('Sale not found.');
    }
    if ($sale['payment_status'] === 'refunded') {
        throw new RuntimeException('This sale has already been refunded.');
    }

    $itemsStmt = $db->prepare('SELECT product_id, quantity FROM sale_items WHERE sale_id = ?');
    $itemsStmt->execute([$saleId]);
    $items = $itemsStmt->fetchAll();

    $restockStmt = $db->prepare('UPDATE products SET stock_qty = stock_qty + ? WHERE id = ?');
    foreach ($items as $item) {
        $restockStmt->execute([(int)$item['quantity'], (int)$item['product_id']]);
    }

    $db->prepare("UPDATE sales SET payment_status = 'refunded' WHERE id = ?")->execute([$saleId]);

    if (!empty($sale['customer_id'])) {
        $db->prepare('UPDATE customers SET total_spent = GREATEST(0, total_spent - ?) WHERE id = ?')
           ->execute([(float)$sale['total_amount'], (int)$sale['customer_id']]);
    }

    $db->commit();
    log_activity((int)$user['id'], 'sale_refunded', 'sale', $saleId, "Refunded {$sale['invoice_number']} ({$sale['total_amount']})");

    json_response(['success' => true, 'message' => "Invoice {$sale['invoice_number']} refunded and stock restored."]);
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    json_response(['success' => false, 'message' => $e->getMessage()], 400);
}
