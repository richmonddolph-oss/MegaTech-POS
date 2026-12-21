<?php
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
$user = current_user();
if (!$user) {
    json_response(['success' => false, 'message' => 'Unauthorized'], 401);
}

$raw = file_get_contents('php://input');
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    json_response(['success' => false, 'message' => 'Invalid JSON payload'], 400);
}

if (!verify_csrf($payload['csrf_token'] ?? '')) {
    json_response(['success' => false, 'message' => 'Invalid CSRF token'], 403);
}

$items = $payload['items'] ?? [];
if (!is_array($items) || count($items) === 0) {
    json_response(['success' => false, 'message' => 'Cart is empty'], 400);
}

$customerId = !empty($payload['customer_id']) ? (int)$payload['customer_id'] : null;
$discount = max(0, (float)($payload['discount_amount'] ?? 0));
if ($discount > 0 && !in_array($user['role'], ['admin', 'manager'], true)) {
    json_response(['success' => false, 'message' => 'Only Admin or Manager can apply discounts.'], 403);
}
$paymentMethod = $payload['payment_method'] ?? 'cash';
$allowedMethods = ['cash', 'card', 'bank_transfer', 'mobile_money', 'split'];
if (!in_array($paymentMethod, $allowedMethods, true)) {
    $paymentMethod = 'cash';
}
$amountPaid = max(0, (float)($payload['amount_paid'] ?? 0));
$notes = trim($payload['notes'] ?? '');
$taxRate = (float)setting('tax_rate', '7.5');

$db = get_db();

try {
    $db->beginTransaction();

    $subtotal = 0.0;
    $validatedItems = [];

    $prodStmt = $db->prepare('SELECT id, name, selling_price, cost_price, stock_qty FROM products WHERE id = ? AND is_active = 1 FOR UPDATE');

    foreach ($items as $item) {
        $productId = (int)($item['id'] ?? 0);
        $qty = (int)($item['qty'] ?? 0);
        $serial = trim($item['serial'] ?? '');
        if ($productId <= 0 || $qty <= 0) {
            continue;
        }

        $prodStmt->execute([$productId]);
        $product = $prodStmt->fetch();
        if (!$product) {
            throw new RuntimeException('One of the products no longer exists.');
        }
        if ((int)$product['stock_qty'] < $qty) {
            throw new RuntimeException("Insufficient stock for {$product['name']} (Available: {$product['stock_qty']}).");
        }

        $unitPrice = (float)$product['selling_price'];
        $unitCost = (float)$product['cost_price'];
        $lineTotal = $unitPrice * $qty;
        $subtotal += $lineTotal;

        $validatedItems[] = [
            'product_id'   => (int)$product['id'],
            'product_name' => $product['name'],
            'serial_imei'  => $serial !== '' ? $serial : null,
            'quantity'     => $qty,
            'unit_price'   => $unitPrice,
            'unit_cost'    => $unitCost,
            'line_total'   => $lineTotal,
        ];
    }

    if (empty($validatedItems)) {
        throw new RuntimeException('No valid cart items.');
    }

    if ($discount > $subtotal) {
        $discount = $subtotal;
    }

    $subtotal = round($subtotal, 2);
    $discount = round($discount, 2);
    $taxable  = round($subtotal - $discount, 2);

    // Prevent accidental duplicate checkout submissions (double-click / retry within 10s)
    $dupStmt = $db->prepare("
        SELECT id, invoice_number FROM sales
        WHERE user_id = ?
          AND COALESCE(customer_id, 0) = COALESCE(?, 0)
          AND subtotal = ?
          AND discount_amount = ?
          AND payment_method = ?
          AND payment_status != 'refunded'
          AND created_at >= NOW() - INTERVAL 10 SECOND
        ORDER BY id DESC LIMIT 1
    ");
    $dupStmt->execute([(int)$user['id'], $customerId, $subtotal, $discount, $paymentMethod]);
    $existingSale = $dupStmt->fetch();
    if ($existingSale) {
        $db->rollBack();
        json_response([
            'success'        => true,
            'duplicate'      => true,
            'sale_id'        => (int)$existingSale['id'],
            'invoice_number' => $existingSale['invoice_number'],
            'message'        => 'Duplicate submission prevented; returning existing sale.',
        ]);
    }
    $taxAmount = round($taxable * ($taxRate / 100), 2);
    $totalAmount = round($taxable + $taxAmount, 2);

    if ($amountPaid <= 0) {
        $amountPaid = $totalAmount;
    }
    $changeDue = max(0, round($amountPaid - $totalAmount, 2));
    $paymentStatus = $amountPaid >= $totalAmount ? 'paid' : 'partial';

    $invoiceNumber = generate_code('INV', 'sales', 'invoice_number');

    $saleStmt = $db->prepare('
        INSERT INTO sales (invoice_number, customer_id, user_id, subtotal, discount_amount, tax_amount, total_amount, amount_paid, change_due, payment_method, payment_status, notes)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ');
    $saleStmt->execute([
        $invoiceNumber,
        $customerId,
        (int)$user['id'],
        $subtotal,
        $discount,
        $taxAmount,
        $totalAmount,
        $amountPaid,
        $changeDue,
        $paymentMethod,
        $paymentStatus,
        $notes !== '' ? $notes : null,
    ]);
    $saleId = (int)$db->lastInsertId();

    $itemStmt = $db->prepare('
        INSERT INTO sale_items (sale_id, product_id, product_name, serial_imei, quantity, unit_price, unit_cost, line_total)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ');
    $stockStmt = $db->prepare('UPDATE products SET stock_qty = stock_qty - ? WHERE id = ?');

    foreach ($validatedItems as $vi) {
        $itemStmt->execute([
            $saleId,
            $vi['product_id'],
            $vi['product_name'],
            $vi['serial_imei'],
            $vi['quantity'],
            $vi['unit_price'],
            $vi['unit_cost'],
            $vi['line_total'],
        ]);
        $stockStmt->execute([$vi['quantity'], $vi['product_id']]);
    }

    if ($customerId) {
        $pointsEarned = (int)floor($totalAmount / 10);
        $db->prepare('UPDATE customers SET total_spent = total_spent + ?, loyalty_points = loyalty_points + ? WHERE id = ?')
           ->execute([$totalAmount, $pointsEarned, $customerId]);
    }

    $db->commit();
    log_activity((int)$user['id'], 'sale_created', 'sale', $saleId, "Invoice {$invoiceNumber} total {$totalAmount}");

    json_response([
        'success'        => true,
        'sale_id'        => $saleId,
        'invoice_number' => $invoiceNumber,
        'total_amount'   => $totalAmount,
        'change_due'     => $changeDue,
        'receipt_url'    => "receipt.php?id={$saleId}",
    ]);
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    json_response(['success' => false, 'message' => $e->getMessage()], 400);
}
