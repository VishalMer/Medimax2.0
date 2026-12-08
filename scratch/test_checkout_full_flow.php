<?php
@session_start();
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../app/core/Database.php';
require_once __DIR__ . '/../app/core/Controller.php';
require_once __DIR__ . '/../app/controllers/CartController.php';
require_once __DIR__ . '/../app/controllers/CheckoutController.php';

echo "=== Running Full Checkout Gaps Automated Test Suite ===\n\n";

$pdo = Database::getConnection();
if (!$pdo) {
    die("FATAL: Cannot connect to MySQL.\n");
}

// Create temporary customer user and test products (one standard, one Rx)
$ts = time();
$testUser = 'chk_user_' . $ts;
$testEmail = $testUser . '@example.com';
$hash = password_hash('Secret123!', PASSWORD_BCRYPT);
$pdo->prepare("INSERT INTO users (username, name, email, password, role, is_active, created_at) VALUES (?, 'Checkout Tester', ?, ?, 'customer', 1, NOW())")
    ->execute([$testUser, $testEmail, $hash]);
$userId = (int)$pdo->lastInsertId();

$pdo->prepare("INSERT INTO products (category_id, sku, name, slug, description, price, original_price, stock_quantity, image, requires_prescription, is_featured, is_active) VALUES (1, ?, ?, ?, 'Test standard product', 150.00, 200.00, 5, 'placeholder.png', 0, 0, 1)")
    ->execute(['TST-STD-' . $ts, 'Test Standard Med ' . $ts, 'test-std-' . $ts]);
$stdProductId = (int)$pdo->lastInsertId();

$pdo->prepare("INSERT INTO products (category_id, sku, name, slug, description, price, original_price, stock_quantity, image, requires_prescription, is_featured, is_active) VALUES (1, ?, ?, ?, 'Test Rx product', 300.00, 350.00, 4, 'placeholder.png', 1, 0, 1)")
    ->execute(['TST-RX-' . $ts, 'Test Rx Med ' . $ts, 'test-rx-' . $ts]);
$rxProductId = (int)$pdo->lastInsertId();

$createdOrderIds = [];
$createdRxPaths = [];

function cleanupAll(PDO $pdo, int $userId, int $stdProductId, int $rxProductId, array $createdRxPaths): void {
    foreach ($createdRxPaths as $relPath) {
        $full = PUBLIC_PATH . '/' . $relPath;
        if (file_exists($full)) {
            @unlink($full);
        }
    }
    $pdo->prepare("DELETE FROM orders WHERE user_id = ?")->execute([$userId]);
    $pdo->prepare("DELETE FROM user_addresses WHERE user_id = ?")->execute([$userId]);
    $pdo->prepare("DELETE FROM cart_items WHERE user_id = ?")->execute([$userId]);
    $pdo->prepare("DELETE FROM products WHERE id IN (?, ?)")->execute([$stdProductId, $rxProductId]);
    $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$userId]);
}

try {
    // -------------------------------------------------------------
    // [TEST 1] Unauthenticated guest checkout is blocked & redirected
    // -------------------------------------------------------------
    echo "[TEST 1] Verifying unauthenticated guest checkout is redirected to login...\n";
    $guestRunner = '<?php
@session_start();
require_once "' . addslashes(__DIR__ . '/../config/app.php') . '";
require_once "' . addslashes(__DIR__ . '/../app/core/Database.php') . '";
require_once "' . addslashes(__DIR__ . '/../app/core/Controller.php') . '";
require_once "' . addslashes(__DIR__ . '/../app/controllers/CartController.php') . '";
require_once "' . addslashes(__DIR__ . '/../app/controllers/CheckoutController.php') . '";
register_shutdown_function(function() {
    echo "FLASH_ERR:" . ($_SESSION["flash_error"] ?? "");
});
$_SESSION = [];
$c = new CheckoutController();
$c->index();
';
    $tmpGuest = __DIR__ . '/_temp_guest_chk.php';
    file_put_contents($tmpGuest, $guestRunner);
    exec('"d:\\Xampp\\php\\php.exe" "' . $tmpGuest . '"', $gOut);
    @unlink($tmpGuest);
    $gText = implode("\n", $gOut);
    if (str_contains($gText, 'Please sign in to proceed to checkout')) {
        echo "  PASS: Unauthenticated user redirected to login with sign-in message.\n";
    } else {
        throw new RuntimeException("Guest checkout was not blocked properly: {$gText}");
    }

    // -------------------------------------------------------------
    // [TEST 2] Saved Addresses loaded dynamically from user_addresses
    // -------------------------------------------------------------
    echo "\n[TEST 2] Verifying saved addresses load from user_addresses (no hardcoded demo names)...\n";
    $pdo->prepare("INSERT INTO user_addresses (user_id, address_type, full_name, mobile, email, address_line1, address_line2, city, state, pincode, is_default, is_active) VALUES (?, 'Work', 'Dr. Saved Recipient', '9988776655', ?, '42 Clinic Lane', 'Medical Square', 'Surat', 'Gujarat', '395007', 1, 1)")
        ->execute([$userId, $testEmail]);

    $_SESSION['user'] = [
        'id'       => $userId,
        'username' => $testUser,
        'name'     => 'Checkout Tester',
        'email'    => $testEmail,
        'role'     => 'customer'
    ];
    $_SESSION['cart'] = [$stdProductId => 2];

    $ctrl = new CheckoutController();
    ob_start();
    $ctrl->index();
    $chkHtml = ob_get_clean();

    if (str_contains($chkHtml, 'Dr. Saved Recipient') &&
        str_contains($chkHtml, 'Surat, Gujarat - 395007') &&
        !str_contains($chkHtml, 'Vishal Patel') &&
        !str_contains($chkHtml, 'Demo User')) {
        echo "  PASS: Dynamic saved addresses rendered from DB and hardcoded demo buttons removed.\n";
    } else {
        throw new RuntimeException("Saved address rendering check failed.");
    }

    // -------------------------------------------------------------
    // [TEST 3] Stock over-request rejection (must not create order or reduce stock)
    // -------------------------------------------------------------
    echo "\n[TEST 3] Verifying insufficient stock blocks order placement...\n";
    $runnerOverStock = '<?php
@session_start();
require_once "' . addslashes(__DIR__ . '/../config/app.php') . '";
require_once "' . addslashes(__DIR__ . '/../app/core/Database.php') . '";
require_once "' . addslashes(__DIR__ . '/../app/core/Controller.php') . '";
require_once "' . addslashes(__DIR__ . '/../app/controllers/CartController.php') . '";
require_once "' . addslashes(__DIR__ . '/../app/controllers/CheckoutController.php') . '";
register_shutdown_function(function() {
    echo "FLASH_ERR:" . ($_SESSION["flash_error"] ?? "");
});
$_SESSION["user"] = ["id" => ' . $userId . ', "username" => "' . $testUser . '", "name" => "Checkout Tester", "email" => "' . $testEmail . '", "role" => "customer"];
$_SESSION["cart"] = [' . $stdProductId . ' => 10];
$_SERVER["REQUEST_METHOD"] = "POST";
$_POST = [
    "shipping_name" => "Checkout Tester",
    "shipping_mobile" => "9876543210",
    "shipping_email" => "' . $testEmail . '",
    "shipping_address_line1" => "101 Main St",
    "shipping_city" => "Rajkot",
    "shipping_state" => "Gujarat",
    "shipping_pincode" => "360001",
    "payment_method" => "COD"
];
$c = new CheckoutController();
$c->placeOrder();
';
    $tmpOver = __DIR__ . '/_temp_overstock.php';
    file_put_contents($tmpOver, $runnerOverStock);
    exec('"d:\\Xampp\\php\\php.exe" "' . $tmpOver . '"', $oOut);
    @unlink($tmpOver);
    $oText = implode("\n", $oOut);

    $stockNow = (int)$pdo->query("SELECT stock_quantity FROM products WHERE id = {$stdProductId}")->fetchColumn();
    $ordersCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE user_id = {$userId}")->fetchColumn();
    if (str_contains($oText, 'available in stock') && $stockNow === 5 && $ordersCount === 0) {
        echo "  PASS: Over-stock order rejected; stock remained 5 and 0 orders created.\n";
    } else {
        throw new RuntimeException("Stock validation failed: out={$oText}, stock={$stockNow}, orders={$ordersCount}");
    }

    // -------------------------------------------------------------
    // [TEST 4] Prescription required when Rx product is in cart
    // -------------------------------------------------------------
    echo "\n[TEST 4] Verifying Rx product enforces mandatory prescription upload...\n";
    $runnerNoRx = '<?php
@session_start();
require_once "' . addslashes(__DIR__ . '/../config/app.php') . '";
require_once "' . addslashes(__DIR__ . '/../app/core/Database.php') . '";
require_once "' . addslashes(__DIR__ . '/../app/core/Controller.php') . '";
require_once "' . addslashes(__DIR__ . '/../app/controllers/CartController.php') . '";
require_once "' . addslashes(__DIR__ . '/../app/controllers/CheckoutController.php') . '";
register_shutdown_function(function() {
    echo "FLASH_ERR:" . ($_SESSION["flash_error"] ?? "");
});
$_SESSION["user"] = ["id" => ' . $userId . ', "username" => "' . $testUser . '", "name" => "Checkout Tester", "email" => "' . $testEmail . '", "role" => "customer"];
$_SESSION["cart"] = [' . $rxProductId . ' => 1];
$_SERVER["REQUEST_METHOD"] = "POST";
$_POST = [
    "shipping_name" => "Checkout Tester",
    "shipping_mobile" => "9876543210",
    "shipping_email" => "' . $testEmail . '",
    "shipping_address_line1" => "101 Main St",
    "shipping_city" => "Rajkot",
    "shipping_state" => "Gujarat",
    "shipping_pincode" => "360001",
    "payment_method" => "UPI",
    "upi_id" => "tester@upi"
];
$c = new CheckoutController();
$c->placeOrder();
';
    $tmpNoRx = __DIR__ . '/_temp_norx.php';
    file_put_contents($tmpNoRx, $runnerNoRx);
    exec('"d:\\Xampp\\php\\php.exe" "' . $tmpNoRx . '"', $rOut);
    @unlink($tmpNoRx);
    $rText = implode("\n", $rOut);

    if (str_contains($rText, 'doctor prescription is required')) {
        echo "  PASS: Checkout rejected Rx order without prescription upload.\n";
    } else {
        throw new RuntimeException("Rx validation did not reject missing file: {$rText}");
    }

    // -------------------------------------------------------------
    // [TEST 5] Full successful order with Rx upload, stock deduction, payments row, and save_address
    // -------------------------------------------------------------
    echo "\n[TEST 5] Verifying full checkout (Rx upload + stock deduction + payments table + save_address)...\n";
    $dummyRx = tempnam(sys_get_temp_dir(), 'rx_') . '.png';
    copy(PUBLIC_PATH . '/images/assets/MediMax_Logo.png', $dummyRx);

    $runnerSuccess = '<?php
@session_start();
require_once "' . addslashes(__DIR__ . '/../config/app.php') . '";
require_once "' . addslashes(__DIR__ . '/../app/core/Database.php') . '";
require_once "' . addslashes(__DIR__ . '/../app/core/Controller.php') . '";
require_once "' . addslashes(__DIR__ . '/../app/controllers/CartController.php') . '";
require_once "' . addslashes(__DIR__ . '/../app/controllers/CheckoutController.php') . '";
$_SESSION["user"] = ["id" => ' . $userId . ', "username" => "' . $testUser . '", "name" => "Checkout Tester", "email" => "' . $testEmail . '", "role" => "customer"];
$_SESSION["cart"] = [' . $stdProductId . ' => 2, ' . $rxProductId . ' => 1];
$_SERVER["REQUEST_METHOD"] = "POST";
$_POST = [
    "shipping_name" => "New Saved Recipient",
    "shipping_mobile" => "9123456789",
    "shipping_email" => "' . $testEmail . '",
    "shipping_address_line1" => "77 Pharmacy Ave",
    "shipping_address_line2" => "Ring Road",
    "shipping_city" => "Rajkot",
    "shipping_state" => "Gujarat",
    "shipping_pincode" => "360005",
    "address_type" => "Home",
    "save_address" => "1",
    "order_notes" => "Ring doorbell",
    "payment_method" => "CARD",
    "card_number" => "4111 2222 3333 4444",
    "card_expiry" => "12/29",
    "card_cvv" => "123",
    "card_name" => "Checkout Tester"
];
$_FILES["prescription_file"] = [
    "name" => "doctor_rx.png",
    "type" => "image/png",
    "tmp_name" => "' . addslashes($dummyRx) . '",
    "error" => UPLOAD_ERR_OK,
    "size" => ' . filesize($dummyRx) . '
];
$c = new CheckoutController();
$c->placeOrder();
';
    $tmpSucc = __DIR__ . '/_temp_succ_chk.php';
    file_put_contents($tmpSucc, $runnerSuccess);
    exec('"d:\\Xampp\\php\\php.exe" "' . $tmpSucc . '"', $sOut);
    @unlink($tmpSucc);
    @unlink($dummyRx);

    $ordStmt = $pdo->prepare("SELECT * FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 1");
    $ordStmt->execute([$userId]);
    $order = $ordStmt->fetch();
    if (!$order) {
        throw new RuntimeException("Order row was not created.");
    }
    if (!empty($order['prescription_file'])) {
        $createdRxPaths[] = $order['prescription_file'];
    }

    // Check prescription stored on disk
    if (!empty($order['prescription_file']) && file_exists(PUBLIC_PATH . '/' . $order['prescription_file'])) {
        echo "  PASS: Prescription saved to {$order['prescription_file']} and linked on orders.\n";
    } else {
        throw new RuntimeException("Prescription file missing: " . var_export($order['prescription_file'], true));
    }

    // Check stock decremented
    $stdAfter = (int)$pdo->query("SELECT stock_quantity FROM products WHERE id = {$stdProductId}")->fetchColumn();
    $rxAfter  = (int)$pdo->query("SELECT stock_quantity FROM products WHERE id = {$rxProductId}")->fetchColumn();
    if ($stdAfter === 3 && $rxAfter === 3) {
        echo "  PASS: Stock decremented accurately (standard 5->3, Rx 4->3).\n";
    } else {
        throw new RuntimeException("Stock mismatch: std={$stdAfter}, rx={$rxAfter}");
    }

    // Check payments table record
    $payStmt = $pdo->prepare("SELECT * FROM payments WHERE order_id = ?");
    $payStmt->execute([$order['id']]);
    $payRow = $payStmt->fetch();
    if ($payRow &&
        $payRow['payment_method'] === 'CARD' &&
        $payRow['status'] === 'Completed' &&
        str_starts_with((string)$payRow['transaction_ref'], 'TXN-') &&
        str_contains((string)$payRow['payment_details'], 'ending in 4444') &&
        !str_contains((string)$payRow['payment_details'], '4111')) {
        echo "  PASS: Payment row recorded in payments table with masked card details & TXN ref.\n";
    } else {
        throw new RuntimeException("Payments row invalid: " . json_encode($payRow));
    }

    // Check new address saved to user_addresses
    $addrStmt = $pdo->prepare("SELECT * FROM user_addresses WHERE user_id = ? AND pincode = '360005'");
    $addrStmt->execute([$userId]);
    $savedAddr = $addrStmt->fetch();
    if ($savedAddr && $savedAddr['full_name'] === 'New Saved Recipient') {
        echo "  PASS: New delivery address persisted into user_addresses.\n";
    } else {
        throw new RuntimeException("New address was not saved to user_addresses.");
    }

    echo "\n*** ALL CHECKOUT FULL-FLOW TESTS PASSED WITH 100% SUCCESS! ***\n";
} finally {
    cleanupAll($pdo, $userId, $stdProductId, $rxProductId, $createdRxPaths);
    echo "Cleaned up temporary test records.\n";
}
