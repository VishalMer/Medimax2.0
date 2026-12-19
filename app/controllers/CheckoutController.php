<?php
/**
 * MediMax - Checkout Controller
 *
 * Manages authenticated checkout, saved delivery addresses (user_addresses),
 * prescription uploads, live stock validation & deduction, Razorpay online payments,
 * COD order recording, and payment transaction logging (payments).
 */
require_once APP_PATH . '/core/RazorpayService.php';

class CheckoutController extends Controller {

    /**
     * Build Razorpay gateway service (overridable in tests).
     */
    protected function makeRazorpayService(): RazorpayService {
        return new RazorpayService();
    }

    /**
     * Send JSON response and exit for AJAX endpoints.
     */
    private function jsonResponse(array $payload, int $statusCode = 200): void {
        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode($payload);
        exit;
    }

    /**
     * Ensure customer is signed in before accessing checkout
     */
    private function requireAuthenticatedUser(bool $asJson = false): int {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['user']['id'])) {
            if ($asJson) {
                $this->jsonResponse(['success' => false, 'message' => 'Please sign in to proceed with checkout.'], 401);
            }
            $_SESSION['flash_error'] = 'Please sign in to proceed to checkout and place your order.';
            header('Location: ' . url('login'));
            exit;
        }
        return (int)$_SESSION['user']['id'];
    }

    /**
     * Ensure orders.payment_method and payments.payment_method ENUMs accept 'RAZORPAY' on existing DBs.
     * Must be called outside an active transaction because ALTER TABLE commits implicitly.
     */
    private function ensurePaymentMethodSupportsRazorpay(PDO $pdo): void {
        foreach (['orders', 'payments'] as $table) {
            try {
                $stmt = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE 'payment_method'");
                $col = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : null;
                $type = (string)($col['Type'] ?? '');
                if ($type !== '' && stripos($type, "'RAZORPAY'") === false) {
                    $defaultClause = ($table === 'orders') ? " DEFAULT 'COD'" : '';
                    $pdo->exec("ALTER TABLE `{$table}` MODIFY COLUMN `payment_method` ENUM('RAZORPAY','UPI','CARD','NETBANK','COD') NOT NULL{$defaultClause}");
                }
            } catch (Throwable $e) {
                error_log("CheckoutController ensurePaymentMethodSupportsRazorpay ({$table}) error: " . $e->getMessage());
            }
        }
    }

    /**
     * Deterministic cart + coupon fingerprint to detect tampering during online payment.
     */
    private function computeCartHash(array $cartItems, ?int $couponId): string {
        $pairs = [];
        foreach ($cartItems as $it) {
            $pairs[(int)$it['product_id']] = (int)($it['quantity'] ?? 1);
        }
        ksort($pairs);
        return hash('sha256', json_encode(['items' => $pairs, 'coupon_id' => $couponId]));
    }

    /**
     * Collect, normalize, and validate checkout shipping input.
     *
     * @return array{shipping: array, old: array, errors: array}
     */
    private function collectAndValidateShipping(array $post): array {
        $shippingName   = trim((string)($post['shipping_name'] ?? ''));
        $rawMobile      = trim((string)($post['shipping_mobile'] ?? ''));
        $shippingMobile = preg_replace('/\D+/', '', $rawMobile);
        if (strlen($shippingMobile) > 10 && str_starts_with($shippingMobile, '91')) {
            $shippingMobile = substr($shippingMobile, -10);
        }
        $shippingEmail  = trim((string)($post['shipping_email'] ?? ''));
        $addressLine1   = trim((string)($post['shipping_address_line1'] ?? ''));
        $addressLine2   = trim((string)($post['shipping_address_line2'] ?? ''));
        $city           = trim((string)($post['shipping_city'] ?? ''));
        $state          = trim((string)($post['shipping_state'] ?? ''));
        $pincode        = preg_replace('/\D+/', '', trim((string)($post['shipping_pincode'] ?? '')));
        $orderNotes     = trim((string)($post['order_notes'] ?? ''));
        $addressType    = trim((string)($post['address_type'] ?? 'Home'));
        if (!in_array($addressType, ['Home', 'Work', 'Other'], true)) {
            $addressType = 'Home';
        }
        $saveAddress    = !empty($post['save_address']);

        $paymentMethod = strtoupper(trim((string)($post['payment_method'] ?? 'RAZORPAY')));
        if (!in_array($paymentMethod, ['RAZORPAY', 'COD'], true)) {
            $paymentMethod = 'RAZORPAY';
        }

        $old = [
            'shipping_name'          => $shippingName,
            'shipping_mobile'        => $rawMobile,
            'shipping_email'         => $shippingEmail,
            'shipping_address_line1' => $addressLine1,
            'shipping_address_line2' => $addressLine2,
            'shipping_city'          => $city,
            'shipping_state'         => $state,
            'shipping_pincode'       => $pincode,
            'order_notes'            => $orderNotes,
            'address_type'           => $addressType,
            'save_address'           => $saveAddress ? '1' : '',
            'payment_method'         => $paymentMethod,
        ];

        $errors = [];
        if (mb_strlen($shippingName) < 2 || mb_strlen($shippingName) > 150) {
            $errors[] = 'Please enter a valid recipient full name.';
        }
        if (!preg_match('/^[0-9]{10}$/', $shippingMobile)) {
            $errors[] = 'Please enter a valid 10-digit mobile number.';
        }
        if (!filter_var($shippingEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address for order updates.';
        }
        if ($addressLine1 === '' || $city === '' || $state === '') {
            $errors[] = 'Please complete your street address, city, and state.';
        }
        if (!preg_match('/^[0-9]{6}$/', $pincode)) {
            $errors[] = 'Please enter a valid 6-digit postal pincode.';
        }

        return [
            'shipping' => [
                'shipping_name'          => $shippingName,
                'shipping_mobile'        => $shippingMobile,
                'shipping_email'         => $shippingEmail,
                'shipping_address_line1' => $addressLine1,
                'shipping_address_line2' => $addressLine2,
                'shipping_city'          => $city,
                'shipping_state'         => $state,
                'shipping_pincode'       => $pincode,
                'order_notes'            => $orderNotes,
                'address_type'           => $addressType,
                'save_address'           => $saveAddress,
                'payment_method'         => $paymentMethod,
            ],
            'old'    => $old,
            'errors' => $errors,
        ];
    }

    /**
     * Fetch active saved addresses for a user
     */
    private function getSavedAddresses(?PDO $pdo, int $userId): array {
        if (!$pdo || $userId <= 0) {
            return [];
        }
        try {
            $stmt = $pdo->prepare("
                SELECT id, user_id, address_type, full_name, mobile, email,
                       address_line1, address_line2, city, state, pincode, is_default
                FROM user_addresses
                WHERE user_id = :uid AND is_active = 1
                ORDER BY is_default DESC, id DESC
            ");
            $stmt->execute([':uid' => $userId]);
            return $stmt->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("CheckoutController getSavedAddresses error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Validate and store an uploaded prescription file (JPG, PNG, WebP, or PDF up to 5MB).
     *
     * @return array{ok: bool, path: ?string, error: string}
     */
    private function handlePrescriptionUpload(array $file, int $userId): array {
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'path' => null, 'error' => 'Failed to upload prescription file. Please try again.'];
        }

        $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
        if (!in_array($ext, $allowedExts, true)) {
            return ['ok' => false, 'path' => null, 'error' => 'Prescription must be a JPG, JPEG, PNG, WebP image or PDF document.'];
        }

        if ((int)$file['size'] > 5 * 1024 * 1024) {
            return ['ok' => false, 'path' => null, 'error' => 'Prescription file size must not exceed 5MB.'];
        }

        $tmpPath = (string)$file['tmp_name'];
        if ($ext === 'pdf') {
            $fh = @fopen($tmpPath, 'rb');
            $magic = $fh ? fread($fh, 5) : '';
            if ($fh) fclose($fh);
            if ($magic !== '%PDF-') {
                return ['ok' => false, 'path' => null, 'error' => 'The uploaded PDF prescription is not valid.'];
            }
        } else {
            $imgInfo = @getimagesize($tmpPath);
            $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
            if ($imgInfo === false || !in_array($imgInfo['mime'], $allowedMimes, true)) {
                return ['ok' => false, 'path' => null, 'error' => 'The uploaded prescription image is not valid.'];
            }
        }

        $relativeDir = 'uploads/prescriptions/';
        $targetDir = PUBLIC_PATH . '/' . $relativeDir;
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }

        try {
            $suffix = bin2hex(random_bytes(4));
        } catch (Exception $e) {
            $suffix = (string)mt_rand(1000, 9999);
        }

        $filename = 'rx_' . $userId . '_' . time() . '_' . $suffix . '.' . $ext;
        $destPath = $targetDir . $filename;

        $saved = is_uploaded_file($tmpPath)
            ? move_uploaded_file($tmpPath, $destPath)
            : @copy($tmpPath, $destPath);

        if (!$saved) {
            return ['ok' => false, 'path' => null, 'error' => 'Could not save uploaded prescription file.'];
        }

        return ['ok' => true, 'path' => $relativeDir . $filename, 'error' => ''];
    }

    public function index() {
        $userId = $this->requireAuthenticatedUser();
        $pdo = Database::getConnection();

        $cartItems = CartController::getCartItems();
        $summary = CartController::getCartSummary($cartItems);
        $availableCoupons = CartController::getAvailableCoupons($cartItems, (float)$summary['subtotal']);
        $savedAddresses = $this->getSavedAddresses($pdo, $userId);

        if (!empty($summary['couponRemovedReason']) && empty($_SESSION['flash_error'])) {
            $_SESSION['flash_error'] = $summary['couponRemovedReason'];
        }

        $rxItems = [];
        $stockIssues = [];
        foreach ($cartItems as $it) {
            if (!empty($it['requires_prescription'])) {
                $rxItems[] = $it['name'];
            }
            $avail = (int)($it['stock_quantity'] ?? 0);
            $qty   = (int)($it['quantity'] ?? 1);
            if ($avail <= 0) {
                $stockIssues[] = "{$it['name']} is currently out of stock.";
            } elseif ($qty > $avail) {
                $stockIssues[] = "Only {$avail} unit(s) of {$it['name']} left in stock (requested {$qty}).";
            }
        }

        $oldInput = $_SESSION['checkout_old'] ?? [];
        unset($_SESSION['checkout_old']);

        $rzp = $this->makeRazorpayService();

        $this->view('pages/checkout', array_merge($summary, [
            'cartItems'            => $cartItems,
            'availableCoupons'     => $availableCoupons,
            'savedAddresses'       => $savedAddresses,
            'requiresPrescription' => !empty($rxItems),
            'rxItems'              => $rxItems,
            'stockIssues'          => $stockIssues,
            'oldInput'             => $oldInput,
            'razorpayConfigured'   => $rzp->isConfigured(),
            'razorpayKeyId'        => $rzp->getKeyId(),
            'razorpayCurrency'     => $rzp->getCurrency(),
            'pageTitle'            => 'Checkout - MediMax.com'
        ]));
    }

    /**
     * Persist an order, items, stock deduction, payment record, coupon redemption, and optional saved address atomically.
     *
     * @return array{order_id: int, order_number: string, total_amount: float}
     */
    private function persistOrderTransaction(
        PDO $pdo,
        int $userId,
        array $cartItems,
        array $summary,
        array $shipping,
        ?string $prescriptionPath,
        string $orderNumber,
        string $paymentMethod,
        string $paymentStatus,
        ?string $transactionRef,
        string $paymentDetails
    ): array {
        $couponId       = !empty($_SESSION['applied_coupon']['id']) ? (int)$_SESSION['applied_coupon']['id'] : null;
        $discountAmount = (float)($summary['discountAmount'] ?? 0.0);
        $totalAmount    = (float)$summary['grandTotal'];

        $pdo->beginTransaction();

        // 1. Lock and verify stock for all cart items before creating the order
        $lockStmt = $pdo->prepare("
            SELECT id, sku, name, price, stock_quantity, is_active
            FROM products
            WHERE id = :pid
            FOR UPDATE
        ");
        $lockedProducts = [];
        foreach ($cartItems as $it) {
            $pid = (int)$it['product_id'];
            $qty = max(1, (int)$it['quantity']);
            $lockStmt->execute([':pid' => $pid]);
            $prod = $lockStmt->fetch();

            if (!$prod || (int)$prod['is_active'] !== 1) {
                throw new RuntimeException("Product '{$it['name']}' is no longer available.");
            }
            $avail = (int)$prod['stock_quantity'];
            if ($avail < $qty) {
                if ($avail <= 0) {
                    throw new RuntimeException("'{$prod['name']}' is currently out of stock.");
                }
                throw new RuntimeException("Only {$avail} unit(s) of '{$prod['name']}' available in stock (you requested {$qty}).");
            }
            $lockedProducts[$pid] = $prod;
        }

        // 1b. Lock and re-verify applied coupon inside the transaction to prevent expired/over-limit redemptions
        if ($couponId && $couponId > 0) {
            $couponLockStmt = $pdo->prepare("
                SELECT c.*, cat.name AS category_name
                FROM coupons c
                LEFT JOIN categories cat ON c.applicable_category_id = cat.id
                WHERE c.id = :cid
                FOR UPDATE
            ");
            $couponLockStmt->execute([':cid' => $couponId]);
            $couponRow = $couponLockStmt->fetch();

            if (!$couponRow) {
                unset($_SESSION['applied_coupon']);
                throw new RuntimeException('The selected coupon is no longer available. Please review your order total and try again.');
            }

            $eval = CartController::evaluateCouponForCart($couponRow, $cartItems, (float)$summary['subtotal']);
            if (!$eval['valid']) {
                unset($_SESSION['applied_coupon']);
                throw new RuntimeException($eval['message'] . ' Please review your order total and try again.');
            }

            $discountAmount = (float)$eval['discount'];
            $totalAmount = max(0.00, round((float)$summary['subtotal'] - $discountAmount + (float)$summary['deliveryFee'], 2));
        } else {
            $couponId = null;
            $discountAmount = 0.00;
        }

        // 2. Insert order record
        $orderStmt = $pdo->prepare("
            INSERT INTO orders (
                order_number, user_id, shipping_name, shipping_mobile, shipping_email,
                shipping_address_line1, shipping_address_line2, shipping_city, shipping_state, shipping_pincode,
                prescription_file, coupon_id, subtotal, discount_amount, delivery_fee, total_amount,
                payment_method, payment_status, delivery_status, order_notes, placed_at
            ) VALUES (
                :order_num, :uid, :sname, :smobile, :semail,
                :addr1, :addr2, :city, :state, :pincode,
                :rx_file, :coupon_id, :subtotal, :discount, :delivery, :total,
                :pay_method, :pay_status, 'Processing', :notes, NOW()
            )
        ");
        $orderStmt->execute([
            ':order_num'  => $orderNumber,
            ':uid'        => $userId,
            ':sname'      => $shipping['shipping_name'],
            ':smobile'    => $shipping['shipping_mobile'],
            ':semail'     => $shipping['shipping_email'],
            ':addr1'      => $shipping['shipping_address_line1'],
            ':addr2'      => $shipping['shipping_address_line2'] !== '' ? $shipping['shipping_address_line2'] : null,
            ':city'       => $shipping['shipping_city'],
            ':state'      => $shipping['shipping_state'],
            ':pincode'    => $shipping['shipping_pincode'],
            ':rx_file'    => $prescriptionPath,
            ':coupon_id'  => $couponId,
            ':subtotal'   => $summary['subtotal'],
            ':discount'   => $discountAmount,
            ':delivery'   => $summary['deliveryFee'],
            ':total'      => $totalAmount,
            ':pay_method' => $paymentMethod,
            ':pay_status' => $paymentStatus,
            ':notes'      => $shipping['order_notes'] !== '' ? $shipping['order_notes'] : null,
        ]);
        $orderDbId = (int)$pdo->lastInsertId();

        // 3. Insert order line items and decrement product stock_quantity
        $itemStmt = $pdo->prepare("
            INSERT INTO order_items (
                order_id, product_id, product_name, product_sku, product_image,
                unit_price, quantity, subtotal, created_at
            ) VALUES (
                :oid, :pid, :pname, :psku, :pimg,
                :price, :qty, :sub, NOW()
            )
        ");
        $stockDecStmt = $pdo->prepare("
            UPDATE products
            SET stock_quantity = stock_quantity - :qty, updated_at = NOW()
            WHERE id = :pid AND stock_quantity >= :qty_check
        ");

        foreach ($cartItems as $it) {
            $pid = (int)$it['product_id'];
            $qty = max(1, (int)$it['quantity']);
            $prod = $lockedProducts[$pid];
            $unitPrice = (float)$it['price'];
            $sku = !empty($prod['sku']) ? $prod['sku'] : ('MM' . str_pad((string)$pid, 3, '0', STR_PAD_LEFT));

            $itemStmt->execute([
                ':oid'   => $orderDbId,
                ':pid'   => $pid,
                ':pname' => $it['name'],
                ':psku'  => $sku,
                ':pimg'  => $it['image'],
                ':price' => $unitPrice,
                ':qty'   => $qty,
                ':sub'   => $unitPrice * $qty,
            ]);

            $stockDecStmt->execute([
                ':qty'       => $qty,
                ':pid'       => $pid,
                ':qty_check' => $qty,
            ]);
            if ($stockDecStmt->rowCount() !== 1) {
                throw new RuntimeException("Unable to reserve stock for '{$it['name']}'. Please try again.");
            }
        }

        // 4. Record payment attempt/receipt in payments table
        $payStmt = $pdo->prepare("
            INSERT INTO payments (
                order_id, transaction_ref, payment_method, amount, payment_details, status, created_at
            ) VALUES (
                :oid, :tx_ref, :method, :amount, :details, :status, NOW()
            )
        ");
        $payStmt->execute([
            ':oid'     => $orderDbId,
            ':tx_ref'  => $transactionRef,
            ':method'  => $paymentMethod,
            ':amount'  => $totalAmount,
            ':details' => $paymentDetails,
            ':status'  => $paymentStatus,
        ]);

        // 5. Log coupon redemption and increment used_count if a coupon was applied
        if ($couponId && $couponId > 0) {
            $redStmt = $pdo->prepare("
                INSERT INTO coupon_redemptions (coupon_id, user_id, order_id, discount_amount, redeemed_at)
                VALUES (:cid, :uid, :oid, :disc, NOW())
            ");
            $redStmt->execute([
                ':cid'  => $couponId,
                ':uid'  => $userId,
                ':oid'  => $orderDbId,
                ':disc' => $discountAmount,
            ]);

            $updCoupon = $pdo->prepare("
                UPDATE coupons
                SET used_count = used_count + 1, updated_at = NOW()
                WHERE id = :cid AND (usage_limit IS NULL OR usage_limit = 0 OR used_count < usage_limit)
            ");
            $updCoupon->execute([':cid' => $couponId]);
            if ($updCoupon->rowCount() !== 1) {
                unset($_SESSION['applied_coupon']);
                throw new RuntimeException('This coupon has reached its maximum usage limit.');
            }
        }

        // 6. Save delivery address to user_addresses if requested (avoiding exact duplicates)
        if (!empty($shipping['save_address'])) {
            $dupStmt = $pdo->prepare("
                SELECT id FROM user_addresses
                WHERE user_id = :uid AND is_active = 1
                  AND address_line1 = :addr1 AND city = :city AND pincode = :pincode AND mobile = :mobile
                LIMIT 1
            ");
            $dupStmt->execute([
                ':uid'     => $userId,
                ':addr1'   => $shipping['shipping_address_line1'],
                ':city'    => $shipping['shipping_city'],
                ':pincode' => $shipping['shipping_pincode'],
                ':mobile'  => $shipping['shipping_mobile'],
            ]);
            if (!$dupStmt->fetch()) {
                $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM user_addresses WHERE user_id = :uid AND is_active = 1");
                $cntStmt->execute([':uid' => $userId]);
                $isFirstAddress = ((int)$cntStmt->fetchColumn() === 0) ? 1 : 0;

                $addrStmt = $pdo->prepare("
                    INSERT INTO user_addresses (
                        user_id, address_type, full_name, mobile, email,
                        address_line1, address_line2, city, state, pincode,
                        is_default, is_active, created_at, updated_at
                    ) VALUES (
                        :uid, :type, :name, :mobile, :email,
                        :addr1, :addr2, :city, :state, :pincode,
                        :is_def, 1, NOW(), NOW()
                    )
                ");
                $addrStmt->execute([
                    ':uid'     => $userId,
                    ':type'    => $shipping['address_type'],
                    ':name'    => $shipping['shipping_name'],
                    ':mobile'  => $shipping['shipping_mobile'],
                    ':email'   => $shipping['shipping_email'],
                    ':addr1'   => $shipping['shipping_address_line1'],
                    ':addr2'   => $shipping['shipping_address_line2'] !== '' ? $shipping['shipping_address_line2'] : null,
                    ':city'    => $shipping['shipping_city'],
                    ':state'   => $shipping['shipping_state'],
                    ':pincode' => $shipping['shipping_pincode'],
                    ':is_def'  => $isFirstAddress,
                ]);
            }
        }

        $pdo->commit();

        return [
            'order_id'     => $orderDbId,
            'order_number' => $orderNumber,
            'total_amount' => $totalAmount,
        ];
    }

    /**
     * AJAX endpoint: Validate checkout details, stage prescription, and create a Razorpay Order.
     */
    public function createRazorpayOrder() {
        $userId = $this->requireAuthenticatedUser(true);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->jsonResponse(['success' => false, 'message' => 'Invalid request method.'], 405);
        }

        $rzp = $this->makeRazorpayService();
        if (!$rzp->isConfigured()) {
            $this->jsonResponse([
                'success' => false,
                'message' => 'Razorpay payment gateway is not configured yet. Please configure RAZORPAY_KEY_ID and RAZORPAY_KEY_SECRET in .env or select Cash on Delivery.'
            ], 503);
        }

        $cartItems = CartController::getCartItems();
        if (empty($cartItems)) {
            $this->jsonResponse(['success' => false, 'message' => 'Your cart is empty. Add products before checking out.'], 400);
        }

        $pdo = Database::getConnection();
        if (!$pdo) {
            $this->jsonResponse(['success' => false, 'message' => 'Database connection unavailable. Please try again.'], 500);
        }

        $summary = CartController::getCartSummary($cartItems);
        $parsed  = $this->collectAndValidateShipping($_POST);
        $errors  = $parsed['errors'];

        if (!empty($summary['couponRemovedReason'])) {
            $errors[] = $summary['couponRemovedReason'] . ' Please review your order total and try again.';
        }

        // Pre-verify stock availability before creating gateway order
        foreach ($cartItems as $it) {
            $avail = (int)($it['stock_quantity'] ?? 0);
            $qty   = max(1, (int)($it['quantity'] ?? 1));
            if ($avail < $qty) {
                $errors[] = ($avail <= 0)
                    ? "'{$it['name']}' is currently out of stock."
                    : "Only {$avail} unit(s) of '{$it['name']}' available in stock.";
            }
        }

        // Check prescription requirement & reuse/upload prescription file
        $requiresPrescription = false;
        foreach ($cartItems as $it) {
            if (!empty($it['requires_prescription'])) {
                $requiresPrescription = true;
                break;
            }
        }

        $pendingPrev = $_SESSION['pending_razorpay_checkout'] ?? null;
        $prevRxPath  = ($pendingPrev && !empty($pendingPrev['prescription_file']) && file_exists(PUBLIC_PATH . '/' . $pendingPrev['prescription_file']))
            ? $pendingPrev['prescription_file']
            : null;

        $hasUploadedRx = isset($_FILES['prescription_file']) && $_FILES['prescription_file']['error'] !== UPLOAD_ERR_NO_FILE;
        if ($requiresPrescription && !$hasUploadedRx && !$prevRxPath) {
            $errors[] = 'A valid doctor prescription is required for one or more items in your cart.';
        }

        $prescriptionPath = $prevRxPath;
        if (empty($errors) && $hasUploadedRx) {
            $rxUpload = $this->handlePrescriptionUpload($_FILES['prescription_file'], $userId);
            if (!$rxUpload['ok']) {
                $errors[] = $rxUpload['error'];
            } else {
                if ($prevRxPath && $prevRxPath !== $rxUpload['path'] && file_exists(PUBLIC_PATH . '/' . $prevRxPath)) {
                    @unlink(PUBLIC_PATH . '/' . $prevRxPath);
                }
                $prescriptionPath = $rxUpload['path'];
            }
        }

        if (!empty($errors)) {
            $this->jsonResponse(['success' => false, 'message' => implode(' ', $errors)], 422);
        }

        $orderNumber = 'MED-' . date('Y') . '-' . random_int(10000, 99999);
        $totalAmount = (float)$summary['grandTotal'];
        $couponId    = !empty($_SESSION['applied_coupon']['id']) ? (int)$_SESSION['applied_coupon']['id'] : null;

        $rzpResult = $rzp->createOrder($totalAmount, $orderNumber, [
            'medimax_order' => $orderNumber,
            'user_id'       => (string)$userId,
        ]);

        if (!$rzpResult['ok']) {
            $this->jsonResponse(['success' => false, 'message' => $rzpResult['error']], 502);
        }

        $rzpOrder = $rzpResult['order'];

        $_SESSION['pending_razorpay_checkout'] = [
            'razorpay_order_id' => $rzpOrder['id'],
            'order_number'      => $orderNumber,
            'user_id'           => $userId,
            'amount_paise'      => (int)round($totalAmount * 100),
            'total_amount'      => $totalAmount,
            'coupon_id'         => $couponId,
            'shipping'          => $parsed['shipping'],
            'prescription_file' => $prescriptionPath,
            'cart_hash'         => $this->computeCartHash($cartItems, $couponId),
            'created_at'        => time(),
        ];

        $this->jsonResponse([
            'success'           => true,
            'key'               => $rzp->getKeyId(),
            'razorpay_order_id' => $rzpOrder['id'],
            'amount'            => (int)($rzpOrder['amount'] ?? round($totalAmount * 100)),
            'currency'          => $rzpOrder['currency'] ?? $rzp->getCurrency(),
            'order_number'      => $orderNumber,
            'name'              => defined('APP_NAME') ? APP_NAME : 'MediMax',
            'description'       => 'MediMax Pharmacy Order #' . $orderNumber,
            'prefill'           => [
                'name'    => $parsed['shipping']['shipping_name'],
                'email'   => $parsed['shipping']['shipping_email'],
                'contact' => $parsed['shipping']['shipping_mobile'],
            ],
        ]);
    }

    /**
     * Verify Razorpay HMAC-SHA256 payment signature and finalize the paid order atomically.
     */
    public function verifyRazorpayPayment() {
        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || isset($_POST['ajax'])
            || (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'));

        $userId = $this->requireAuthenticatedUser($isAjax);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            if ($isAjax) {
                $this->jsonResponse(['success' => false, 'message' => 'Invalid request method.'], 405);
            }
            header('Location: ' . url('checkout'));
            exit;
        }

        $razorpayOrderId   = trim((string)($_POST['razorpay_order_id'] ?? ''));
        $razorpayPaymentId = trim((string)($_POST['razorpay_payment_id'] ?? ''));
        $razorpaySignature = trim((string)($_POST['razorpay_signature'] ?? ''));

        $pending = $_SESSION['pending_razorpay_checkout'] ?? null;
        if (!$pending || (int)($pending['user_id'] ?? 0) !== $userId || $razorpayOrderId === '' || $razorpayOrderId !== ($pending['razorpay_order_id'] ?? '')) {
            $msg = 'Payment session expired or does not match this checkout. Please contact support if an amount was debited.';
            if ($isAjax) {
                $this->jsonResponse(['success' => false, 'message' => $msg], 400);
            }
            $_SESSION['flash_error'] = $msg;
            header('Location: ' . url('checkout'));
            exit;
        }

        $rzp = $this->makeRazorpayService();
        if (!$rzp->verifySignature($razorpayOrderId, $razorpayPaymentId, $razorpaySignature)) {
            $msg = 'Razorpay payment signature verification failed. Order was not confirmed.';
            if ($isAjax) {
                $this->jsonResponse(['success' => false, 'message' => $msg], 400);
            }
            $_SESSION['flash_error'] = $msg;
            header('Location: ' . url('checkout'));
            exit;
        }

        $cartItems = CartController::getCartItems();
        $couponId  = !empty($_SESSION['applied_coupon']['id']) ? (int)$_SESSION['applied_coupon']['id'] : null;
        if (empty($cartItems) || $this->computeCartHash($cartItems, $couponId) !== ($pending['cart_hash'] ?? '')) {
            $msg = 'Your cart changed during payment. Please contact support with Payment ID ' . $razorpayPaymentId . '.';
            if ($isAjax) {
                $this->jsonResponse(['success' => false, 'message' => $msg], 409);
            }
            $_SESSION['flash_error'] = $msg;
            header('Location: ' . url('checkout'));
            exit;
        }

        $pdo = Database::getConnection();
        if (!$pdo) {
            $msg = 'Database connection unavailable while confirming payment ' . $razorpayPaymentId . '.';
            if ($isAjax) {
                $this->jsonResponse(['success' => false, 'message' => $msg], 500);
            }
            $_SESSION['flash_error'] = $msg;
            header('Location: ' . url('checkout'));
            exit;
        }

        // Optionally enrich payment details from Razorpay API (non-blocking if transient lookup fails after HMAC passed)
        $paymentData = null;
        $lookup = $rzp->fetchPayment($razorpayPaymentId);
        if ($lookup['ok'] && is_array($lookup['payment'])) {
            $paymentData = $lookup['payment'];
            $rzpStatus = strtolower((string)($paymentData['status'] ?? ''));
            if (in_array($rzpStatus, ['failed', 'refunded'], true)) {
                $msg = 'Razorpay reported this payment as ' . $rzpStatus . '. Please try again.';
                if ($isAjax) {
                    $this->jsonResponse(['success' => false, 'message' => $msg], 400);
                }
                $_SESSION['flash_error'] = $msg;
                header('Location: ' . url('checkout'));
                exit;
            }
            if (isset($paymentData['amount']) && (int)$paymentData['amount'] !== (int)$pending['amount_paise']) {
                $msg = 'Paid amount mismatch detected for payment ' . $razorpayPaymentId . '.';
                if ($isAjax) {
                    $this->jsonResponse(['success' => false, 'message' => $msg], 400);
                }
                $_SESSION['flash_error'] = $msg;
                header('Location: ' . url('checkout'));
                exit;
            }
        }

        $summary          = CartController::getCartSummary($cartItems);
        $orderNumber      = (string)$pending['order_number'];
        $prescriptionPath = $pending['prescription_file'] ?? null;
        $paymentDetails   = RazorpayService::formatPaymentSummary($razorpayOrderId, $razorpayPaymentId, $paymentData);

        $this->ensurePaymentMethodSupportsRazorpay($pdo);

        try {
            $savedOrder = $this->persistOrderTransaction(
                $pdo,
                $userId,
                $cartItems,
                $summary,
                $pending['shipping'],
                $prescriptionPath,
                $orderNumber,
                'RAZORPAY',
                'Completed',
                $razorpayPaymentId,
                $paymentDetails
            );
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("CheckoutController verifyRazorpayPayment error: " . $e->getMessage());
            $msg = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Unable to finalize your paid order right now. Please contact support with Payment ID ' . $razorpayPaymentId . '.';
            if ($isAjax) {
                $this->jsonResponse(['success' => false, 'message' => $msg], 500);
            }
            $_SESSION['flash_error'] = $msg;
            header('Location: ' . url('checkout'));
            exit;
        }

        unset($_SESSION['pending_razorpay_checkout']);
        CartController::emptyCart();

        $totalAmount = (float)$savedOrder['total_amount'];
        $_SESSION['last_order'] = [
            'order_number'    => $orderNumber,
            'amount'          => $totalAmount,
            'payment_method'  => 'RAZORPAY',
            'payment_status'  => 'Completed',
            'transaction_ref' => $razorpayPaymentId,
            'has_rx'          => !empty($prescriptionPath),
        ];

        $redirectUrl = url('order-success')
            . '&order_id=' . urlencode($orderNumber)
            . '&amount=' . urlencode((string)$totalAmount)
            . '&method=RAZORPAY';

        if ($isAjax) {
            $this->jsonResponse([
                'success'      => true,
                'order_number' => $orderNumber,
                'redirect_url' => $redirectUrl,
            ]);
        }

        header('Location: ' . $redirectUrl);
        exit;
    }

    /**
     * Process Cash on Delivery (COD) order placement from checkout
     */
    public function placeOrder() {
        $userId = $this->requireAuthenticatedUser();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . url('checkout'));
            exit;
        }

        $cartItems = CartController::getCartItems();
        if (empty($cartItems)) {
            $_SESSION['flash_error'] = 'Your cart is empty. Add products before checking out.';
            header('Location: ' . url('cart'));
            exit;
        }

        $pdo = Database::getConnection();
        if (!$pdo) {
            $_SESSION['flash_error'] = 'Database connection unavailable. Please try again.';
            header('Location: ' . url('checkout'));
            exit;
        }

        $summary = CartController::getCartSummary($cartItems);
        $parsed  = $this->collectAndValidateShipping($_POST);
        $shipping = $parsed['shipping'];
        $oldState = $parsed['old'];
        $errors   = $parsed['errors'];

        if (!empty($summary['couponRemovedReason'])) {
            $errors[] = $summary['couponRemovedReason'] . ' Please review your order total and try again.';
        }

        if ($shipping['payment_method'] !== 'COD') {
            // Razorpay orders must go through createRazorpayOrder + verifyRazorpayPayment
            $errors[] = 'Please complete your online payment through Razorpay or select Cash on Delivery.';
        }

        // Check prescription requirement & validate upload if provided
        $requiresPrescription = false;
        foreach ($cartItems as $it) {
            if (!empty($it['requires_prescription'])) {
                $requiresPrescription = true;
                break;
            }
        }

        $hasUploadedRx = isset($_FILES['prescription_file']) && $_FILES['prescription_file']['error'] !== UPLOAD_ERR_NO_FILE;
        if ($requiresPrescription && !$hasUploadedRx) {
            $errors[] = 'A valid doctor prescription is required for one or more items in your cart.';
        }

        $prescriptionPath = null;
        if (empty($errors) && $hasUploadedRx) {
            $rxUpload = $this->handlePrescriptionUpload($_FILES['prescription_file'], $userId);
            if (!$rxUpload['ok']) {
                $errors[] = $rxUpload['error'];
            } else {
                $prescriptionPath = $rxUpload['path'];
            }
        }

        if (!empty($errors)) {
            $_SESSION['checkout_old'] = $oldState;
            $_SESSION['flash_error'] = implode(' ', $errors);
            header('Location: ' . url('checkout'));
            exit;
        }

        // Clean up any abandoned pending Razorpay Rx file if user switched to COD
        if (!empty($_SESSION['pending_razorpay_checkout']['prescription_file'])) {
            $abandonedRx = $_SESSION['pending_razorpay_checkout']['prescription_file'];
            if ($abandonedRx !== $prescriptionPath && file_exists(PUBLIC_PATH . '/' . $abandonedRx)) {
                @unlink(PUBLIC_PATH . '/' . $abandonedRx);
            }
            unset($_SESSION['pending_razorpay_checkout']);
        }

        $orderNumber    = 'MED-' . date('Y') . '-' . random_int(10000, 99999);
        $paymentDetails = 'Cash on Delivery (Pay upon arrival)';

        try {
            $savedOrder = $this->persistOrderTransaction(
                $pdo,
                $userId,
                $cartItems,
                $summary,
                $shipping,
                $prescriptionPath,
                $orderNumber,
                'COD',
                'Pending',
                null,
                $paymentDetails
            );
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($prescriptionPath && file_exists(PUBLIC_PATH . '/' . $prescriptionPath)) {
                @unlink(PUBLIC_PATH . '/' . $prescriptionPath);
            }
            error_log("CheckoutController placeOrder error: " . $e->getMessage());
            $_SESSION['checkout_old'] = $oldState;
            $_SESSION['flash_error'] = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Unable to place your order right now. Please try again.';
            header('Location: ' . url('checkout'));
            exit;
        }

        CartController::emptyCart();
        $totalAmount = (float)$savedOrder['total_amount'];

        $_SESSION['last_order'] = [
            'order_number'    => $orderNumber,
            'amount'          => $totalAmount,
            'payment_method'  => 'COD',
            'payment_status'  => 'Pending',
            'transaction_ref' => null,
            'has_rx'          => !empty($prescriptionPath),
        ];

        header('Location: ' . url('order-success') . '&order_id=' . urlencode($orderNumber) . '&amount=' . urlencode((string)$totalAmount) . '&method=COD');
        exit;
    }

    public function success() {
        $this->requireAuthenticatedUser();

        $lastOrder = $_SESSION['last_order'] ?? null;
        $orderId = $_GET['order_id'] ?? ($lastOrder['order_number'] ?? 'MED-' . date('Y') . '-' . rand(10000, 99999));
        $amount  = isset($_GET['amount']) ? (float)$_GET['amount'] : (float)($lastOrder['amount'] ?? 0.00);
        $method  = $_GET['method'] ?? ($lastOrder['payment_method'] ?? 'COD');

        $this->view('pages/order_success', [
            'orderId'        => $orderId,
            'amount'         => $amount,
            'method'         => $method,
            'transactionRef' => ($lastOrder && ($lastOrder['order_number'] ?? '') === $orderId) ? ($lastOrder['transaction_ref'] ?? null) : null,
            'pageTitle'      => 'Order Successful - MediMax.com'
        ]);
    }
}
