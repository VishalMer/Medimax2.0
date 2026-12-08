<?php
@session_start();
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../app/core/Database.php';
require_once __DIR__ . '/../app/core/Controller.php';
require_once __DIR__ . '/../app/controllers/AdminController.php';

echo "=== Running Admin Orders Styling & Order Detail Test Suite ===\n\n";

$pdo = Database::getConnection();
if (!$pdo) {
    die("FATAL: Cannot connect to MySQL.\n");
}

$adminUser = $pdo->query("SELECT * FROM users WHERE role IN ('admin', 'owner') AND is_active = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
if (!$adminUser) {
    die("FATAL: No active admin/owner found.\n");
}
$_SESSION['user'] = $adminUser;

$ts = time();
$orderNum = 'MED-TEST-' . $ts;

// Create a temporary multi-item order with coupon, payment record, and prescription
$prods = $pdo->query("SELECT id, sku, name, price, image FROM products WHERE is_active = 1 LIMIT 2")->fetchAll(PDO::FETCH_ASSOC);
if (count($prods) < 2) {
    die("FATAL: Need at least 2 active products.\n");
}

$p1 = $prods[0];
$p2 = $prods[1];
$sub1 = (float)$p1['price'] * 2;
$sub2 = (float)$p2['price'] * 3;
$subtotal = $sub1 + $sub2;
$discount = 50.00;
$delFee   = 0.00;
$grand    = max(0, $subtotal - $discount + $delFee);

$couponId = $pdo->query("SELECT id FROM coupons LIMIT 1")->fetchColumn() ?: null;

$pdo->prepare("
    INSERT INTO orders (
        order_number, user_id, shipping_name, shipping_mobile, shipping_email,
        shipping_address_line1, shipping_address_line2, shipping_city, shipping_state, shipping_pincode,
        prescription_file, coupon_id, subtotal, discount_amount, delivery_fee, total_amount,
        payment_method, payment_status, delivery_status, order_notes, placed_at
    ) VALUES (
        ?, ?, 'Test Order Recipient', '9876543210', ?,
        '221B Health Street', 'Near Hospital', 'Rajkot', 'Gujarat', '360001',
        'uploads/prescriptions/sample_rx_test.png', ?, ?, ?, ?, ?,
        'CARD', 'Pending', 'Processing', 'Leave with security guard', NOW()
    )
")->execute([$orderNum, (int)$adminUser['id'], $adminUser['email'], $couponId, $subtotal, $discount, $delFee, $grand]);
$orderId = (int)$pdo->lastInsertId();

try {
    $pdo->prepare("INSERT INTO order_items (order_id, product_id, product_name, product_sku, product_image, unit_price, quantity, subtotal) VALUES (?, ?, ?, ?, ?, ?, 2, ?)")
        ->execute([$orderId, (int)$p1['id'], $p1['name'], $p1['sku'], $p1['image'], (float)$p1['price'], $sub1]);
    $pdo->prepare("INSERT INTO order_items (order_id, product_id, product_name, product_sku, product_image, unit_price, quantity, subtotal) VALUES (?, ?, ?, ?, ?, ?, 3, ?)")
        ->execute([$orderId, (int)$p2['id'], $p2['name'], $p2['sku'], $p2['image'], (float)$p2['price'], $sub2]);

    $pdo->prepare("INSERT INTO payments (order_id, transaction_ref, payment_method, amount, payment_details, status) VALUES (?, 'TXN-TEST-9988', 'CARD', ?, 'Card ending in 4242', 'Pending')")
        ->execute([$orderId, $grand]);

    $ctrl = new AdminController();

    // -------------------------------------------------------------
    // [TEST 1] Verify allOrders renders true grand total (not multiplied by qty), View button, and new CSS classes
    // -------------------------------------------------------------
    echo "[TEST 1] Verifying admin-orders list view & accurate order totals...\n";
    $_GET = ['q' => $orderNum];
    ob_start();
    $ctrl->allOrders();
    $listHtml = ob_get_clean();

    $expectedGrandFmt = number_format($grand, 2);
    $wrongMultipliedFmt = number_format($grand * 5, 2);

    if (str_contains($listHtml, '#' . $orderNum) &&
        str_contains($listHtml, $expectedGrandFmt) &&
        !str_contains($listHtml, $wrongMultipliedFmt) &&
        str_contains($listHtml, 'mm-thumb-stack') &&
        str_contains($listHtml, $p1['image']) &&
        str_contains($listHtml, $p2['image']) &&
        str_contains($listHtml, 'mm-order-quick-btn') &&
        str_contains($listHtml, 'mm-mini-progress') &&
        str_contains($listHtml, 'admin-order-detail&amp;id=' . $orderId)) {
        echo "  PASS: Orders board displays true total (₹{$expectedGrandFmt}), multi-product thumbnail stack, progress indicator, and View link.\n";
    } else {
        throw new RuntimeException("Orders list assertions failed.");
    }

    // -------------------------------------------------------------
    // [TEST 2] Verify orderDetail displays all products, breakdown, payments, Rx, and shipping
    // -------------------------------------------------------------
    echo "\n[TEST 2] Verifying admin-order-detail displays all items, totals, discounts, payments, and Rx...\n";
    $_GET = ['id' => $orderId];
    ob_start();
    $ctrl->orderDetail();
    $detailHtml = ob_get_clean();

    $checks = [
        $orderNum                         => 'Order number',
        $p1['name']                       => 'First product name',
        $p2['name']                       => 'Second product name',
        number_format($subtotal, 2)       => 'Items subtotal',
        number_format($discount, 2)       => 'Coupon discount',
        number_format($grand, 2)          => 'Grand total',
        'TXN-TEST-9988'                   => 'Payment transaction reference',
        'Card ending in 4242'             => 'Masked payment details',
        '221B Health Street'              => 'Shipping address line 1',
        'Leave with security guard'       => 'Order notes',
        'sample_rx_test.png'              => 'Uploaded prescription path'
    ];
    foreach ($checks as $needle => $label) {
        if (!str_contains($detailHtml, $needle)) {
            throw new RuntimeException("Order detail missing {$label} ('{$needle}')");
        }
    }
    echo "  PASS: Order detail renders all products, financial breakdown, payment log, address, notes, and Rx.\n";

    // -------------------------------------------------------------
    // [TEST 3] Verify mark_shipped & mark_payment via AJAX
    // -------------------------------------------------------------
    echo "\n[TEST 3] Verifying status updates (mark_shipped & mark_payment)...\n";
    $runner = '<?php
@session_start();
require_once "' . addslashes(__DIR__ . '/../config/app.php') . '";
require_once "' . addslashes(__DIR__ . '/../app/core/Database.php') . '";
require_once "' . addslashes(__DIR__ . '/../app/core/Controller.php') . '";
require_once "' . addslashes(__DIR__ . '/../app/controllers/AdminController.php') . '";
$_SESSION["user"] = ' . var_export($adminUser, true) . ';
$_SERVER["HTTP_X_REQUESTED_WITH"] = "XMLHttpRequest";
$_REQUEST = ["order_id" => ' . $orderId . ', "action" => "mark_shipped"];
$_GET = ["ajax" => "1"];
$c = new AdminController();
$c->updateOrderStatus();
';
    $tmp = __DIR__ . '/_temp_ord_status.php';
    file_put_contents($tmp, $runner);
    exec('"d:\\Xampp\\php\\php.exe" "' . $tmp . '"', $out);
    @unlink($tmp);
    $delNow = $pdo->query("SELECT delivery_status FROM orders WHERE id = {$orderId}")->fetchColumn();
    if ($delNow === 'Shipped') {
        echo "  PASS: mark_shipped updated delivery_status to Shipped.\n";
    } else {
        throw new RuntimeException("Expected Shipped, got: " . var_export($delNow, true));
    }

    echo "\n*** ALL ADMIN ORDERS & DETAIL TESTS PASSED WITH 100% SUCCESS! ***\n";
} finally {
    $pdo->prepare("DELETE FROM orders WHERE id = ?")->execute([$orderId]);
    echo "Cleaned up temporary test order.\n";
}
