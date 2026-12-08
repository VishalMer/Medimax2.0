<?php
/**
 * MediMax - Checkout Controller
 *
 * Manages authenticated checkout, saved delivery addresses (user_addresses),
 * prescription uploads, live stock validation & deduction, order recording,
 * and payment transaction logging (payments).
 */
class CheckoutController extends Controller {

    /**
     * Ensure customer is signed in before accessing checkout
     */
    private function requireAuthenticatedUser(): int {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['user']['id'])) {
            $_SESSION['flash_error'] = 'Please sign in to proceed to checkout and place your order.';
            header('Location: ' . url('login'));
            exit;
        }
        return (int)$_SESSION['user']['id'];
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
        $savedAddresses = $this->getSavedAddresses($pdo, $userId);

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

        $this->view('pages/checkout', array_merge($summary, [
            'cartItems'            => $cartItems,
            'savedAddresses'       => $savedAddresses,
            'requiresPrescription' => !empty($rxItems),
            'rxItems'              => $rxItems,
            'stockIssues'          => $stockIssues,
            'oldInput'             => $oldInput,
            'pageTitle'            => 'Checkout - MediMax.com'
        ]));
    }

    /**
     * Process order placement from checkout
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
        $totalAmount = (float)$summary['grandTotal'];

        // Collect & normalize shipping details
        $shippingName   = trim((string)($_POST['shipping_name'] ?? ''));
        $rawMobile      = trim((string)($_POST['shipping_mobile'] ?? ''));
        $shippingMobile = preg_replace('/\D+/', '', $rawMobile);
        if (strlen($shippingMobile) > 10 && str_starts_with($shippingMobile, '91')) {
            $shippingMobile = substr($shippingMobile, -10);
        }
        $shippingEmail  = trim((string)($_POST['shipping_email'] ?? ''));
        $addressLine1   = trim((string)($_POST['shipping_address_line1'] ?? ''));
        $addressLine2   = trim((string)($_POST['shipping_address_line2'] ?? ''));
        $city           = trim((string)($_POST['shipping_city'] ?? ''));
        $state          = trim((string)($_POST['shipping_state'] ?? ''));
        $pincode        = preg_replace('/\D+/', '', trim((string)($_POST['shipping_pincode'] ?? '')));
        $orderNotes     = trim((string)($_POST['order_notes'] ?? ''));
        $addressType    = trim((string)($_POST['address_type'] ?? 'Home'));
        if (!in_array($addressType, ['Home', 'Work', 'Other'], true)) {
            $addressType = 'Home';
        }
        $saveAddress    = !empty($_POST['save_address']);

        $paymentMethod = strtoupper(trim((string)($_POST['payment_method'] ?? 'UPI')));
        if (!in_array($paymentMethod, ['UPI', 'CARD', 'NETBANK', 'COD'], true)) {
            $paymentMethod = 'UPI';
        }

        // Preserve entered fields in case validation fails
        $oldState = [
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

        // Validate shipping fields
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

        // Validate payment method & build masked payment details
        $paymentDetails = '';
        if ($paymentMethod === 'UPI') {
            $upiId = trim((string)($_POST['upi_id'] ?? ''));
            if ($upiId === '' || !str_contains($upiId, '@')) {
                $errors[] = 'Please enter a valid UPI ID (e.g. name@upi).';
            } else {
                $paymentDetails = 'UPI ID: ' . $upiId;
            }
        } elseif ($paymentMethod === 'CARD') {
            $cardDigits = preg_replace('/\D+/', '', (string)($_POST['card_number'] ?? ''));
            $cardExpiry = trim((string)($_POST['card_expiry'] ?? ''));
            $cardCvv    = preg_replace('/\D+/', '', (string)($_POST['card_cvv'] ?? ''));
            $cardName   = trim((string)($_POST['card_name'] ?? ''));
            if (strlen($cardDigits) < 12 || strlen($cardDigits) > 19) {
                $errors[] = 'Please enter a valid card number.';
            }
            if (!preg_match('/^(0[1-9]|1[0-2])\/\d{2}$/', $cardExpiry)) {
                $errors[] = 'Please enter a valid card expiry in MM/YY format.';
            }
            if (strlen($cardCvv) < 3 || strlen($cardCvv) > 4) {
                $errors[] = 'Please enter a valid 3 or 4 digit CVV.';
            }
            if ($cardName === '') {
                $errors[] = 'Please enter the cardholder name.';
            }
            if (empty($errors)) {
                $paymentDetails = 'Card ending in ' . substr($cardDigits, -4) . ' (' . $cardName . ', exp ' . $cardExpiry . ')';
            }
        } elseif ($paymentMethod === 'NETBANK') {
            $bankName = trim((string)($_POST['bank_name'] ?? ''));
            if ($bankName === '') {
                $errors[] = 'Please select your bank for Net Banking.';
            } else {
                $paymentDetails = 'Net Banking: ' . $bankName;
            }
        } else {
            $paymentDetails = 'Cash on Delivery (Pay upon arrival)';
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

        $orderNumber = 'MED-' . date('Y') . '-' . random_int(10000, 99999);
        $couponId = !empty($_SESSION['applied_coupon']['id']) ? (int)$_SESSION['applied_coupon']['id'] : null;
        $paymentStatus = ($paymentMethod === 'COD') ? 'Pending' : 'Completed';
        $transactionRef = ($paymentMethod === 'COD')
            ? null
            : ('TXN-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4))));

        try {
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
                ':sname'      => $shippingName,
                ':smobile'    => $shippingMobile,
                ':semail'     => $shippingEmail,
                ':addr1'      => $addressLine1,
                ':addr2'      => $addressLine2 !== '' ? $addressLine2 : null,
                ':city'       => $city,
                ':state'      => $state,
                ':pincode'    => $pincode,
                ':rx_file'    => $prescriptionPath,
                ':coupon_id'  => $couponId,
                ':subtotal'   => $summary['subtotal'],
                ':discount'   => $summary['discountAmount'],
                ':delivery'   => $summary['deliveryFee'],
                ':total'      => $totalAmount,
                ':pay_method' => $paymentMethod,
                ':pay_status' => $paymentStatus,
                ':notes'      => $orderNotes !== '' ? $orderNotes : null,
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
                    ':disc' => (float)$summary['discountAmount'],
                ]);

                $updCoupon = $pdo->prepare("UPDATE coupons SET used_count = used_count + 1 WHERE id = :cid");
                $updCoupon->execute([':cid' => $couponId]);
            }

            // 6. Save delivery address to user_addresses if requested (avoiding exact duplicates)
            if ($saveAddress) {
                $dupStmt = $pdo->prepare("
                    SELECT id FROM user_addresses
                    WHERE user_id = :uid AND is_active = 1
                      AND address_line1 = :addr1 AND city = :city AND pincode = :pincode AND mobile = :mobile
                    LIMIT 1
                ");
                $dupStmt->execute([
                    ':uid'     => $userId,
                    ':addr1'   => $addressLine1,
                    ':city'    => $city,
                    ':pincode' => $pincode,
                    ':mobile'  => $shippingMobile,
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
                        ':type'    => $addressType,
                        ':name'    => $shippingName,
                        ':mobile'  => $shippingMobile,
                        ':email'   => $shippingEmail,
                        ':addr1'   => $addressLine1,
                        ':addr2'   => $addressLine2 !== '' ? $addressLine2 : null,
                        ':city'    => $city,
                        ':state'   => $state,
                        ':pincode' => $pincode,
                        ':is_def'  => $isFirstAddress,
                    ]);
                }
            }

            $pdo->commit();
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

        // Empty cart and coupon
        CartController::emptyCart();

        $_SESSION['last_order'] = [
            'order_number'   => $orderNumber,
            'amount'         => $totalAmount,
            'payment_method' => $paymentMethod,
            'payment_status' => $paymentStatus,
            'transaction_ref'=> $transactionRef,
            'has_rx'         => !empty($prescriptionPath),
        ];

        header('Location: ' . url('order-success') . '&order_id=' . urlencode($orderNumber) . '&amount=' . urlencode((string)$totalAmount) . '&method=' . urlencode($paymentMethod));
        exit;
    }

    public function success() {
        $this->requireAuthenticatedUser();

        $lastOrder = $_SESSION['last_order'] ?? null;
        $orderId = $_GET['order_id'] ?? ($lastOrder['order_number'] ?? 'MED-' . date('Y') . '-' . rand(10000, 99999));
        $amount  = isset($_GET['amount']) ? (float)$_GET['amount'] : (float)($lastOrder['amount'] ?? 0.00);
        $method  = $_GET['method'] ?? ($lastOrder['payment_method'] ?? 'UPI');

        $this->view('pages/order_success', [
            'orderId'        => $orderId,
            'amount'         => $amount,
            'method'         => $method,
            'transactionRef' => ($lastOrder && ($lastOrder['order_number'] ?? '') === $orderId) ? ($lastOrder['transaction_ref'] ?? null) : null,
            'pageTitle'      => 'Order Successful - MediMax.com'
        ]);
    }
}
