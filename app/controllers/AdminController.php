<?php
class AdminController extends Controller {
    
    private array $adminUser;
    
    public function __construct() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $user = $_SESSION['user'] ?? null;

        // 1. Enforce authentication: redirect guests to login with alert
        if (empty($user)) {
            $_SESSION['flash_error'] = 'Administrator authentication required. Please sign in to access the management portal.';
            header('Location: ' . url('login'));
            exit;
        }

        // 2. Enforce authorization: forbid customers, allow admin/owner only
        $role = strtolower(trim((string)($user['role'] ?? '')));
        if (!in_array($role, ['admin', 'owner'], true)) {
            $_SESSION['flash_error'] = 'Access restricted: You do not have permission to access the management portal.';
            header('Location: ' . url());
            exit;
        }

        // 3. Load latest record from database to verify active status
        $pdo = Database::getConnection();
        if ($pdo) {
            try {
                $stmt = $pdo->prepare("SELECT id, name, email, role, image, status, is_active FROM users WHERE id = :id LIMIT 1");
                $stmt->execute([':id' => (int)$user['id']]);
                $dbUser = $stmt->fetch();
                if ($dbUser && (int)$dbUser['is_active'] === 1 && in_array(strtolower($dbUser['role']), ['admin', 'owner'], true)) {
                    $this->adminUser = [
                        'id'    => (int)$dbUser['id'],
                        'name'  => $dbUser['name'],
                        'email' => $dbUser['email'],
                        'role'  => $dbUser['role'],
                        'image' => $dbUser['image']
                    ];
                    $_SESSION['user'] = array_merge($_SESSION['user'], $this->adminUser);
                } else {
                    $_SESSION['flash_error'] = 'Access denied: Your administrative privileges have been revoked or deactivated.';
                    unset($_SESSION['user']);
                    header('Location: ' . url('login'));
                    exit;
                }
            } catch (PDOException $e) {
                error_log("AdminController user verification error: " . $e->getMessage());
                $this->adminUser = $user;
            }
        } else {
            $this->adminUser = $user;
        }
    }
    
    public function dashboard() {
        $pdo = Database::getConnection();
        $totalOrders = 0;
        $totalCustomers = 0;
        $totalTurnover = 0.0;
        $pendingPayments = 0;
        $inTransitCount = 0;
        $dashboardOrders = [];
        $discountStats = [
            'active_coupons'    => 0,
            'total_redemptions' => 0,
            'discount_given'    => 0.0,
            'scheduled_offers'  => 0,
        ];

        if ($pdo) {
            try {
                $totalOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
                $totalCustomers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();
                $totalTurnover = (float)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE payment_status = 'Completed'")->fetchColumn();
                $pendingPayments = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE payment_status != 'Completed'")->fetchColumn();
                $inTransitCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE delivery_status NOT IN ('Delivered', 'Cancelled')")->fetchColumn();

                // Live discount / coupon metrics
                $activeCoupons = (int)$pdo->query("
                    SELECT COUNT(*) FROM coupons 
                    WHERE is_active = 1 AND (expiry_date >= CURDATE() OR expiry_date IS NULL)
                ")->fetchColumn();

                $redemptionsCount = (int)$pdo->query("SELECT COUNT(*) FROM coupon_redemptions")->fetchColumn();
                $ordersCouponCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE coupon_id IS NOT NULL OR discount_amount > 0")->fetchColumn();
                $usedSum = (int)$pdo->query("SELECT COALESCE(SUM(used_count), 0) FROM coupons")->fetchColumn();
                $totalRedemptions = max($redemptionsCount, $ordersCouponCount, $usedSum);

                $totalDiscountGiven = (float)$pdo->query("
                    SELECT COALESCE(SUM(discount_amount), 0) FROM orders WHERE discount_amount > 0
                ")->fetchColumn();
                if ($totalDiscountGiven <= 0 && $redemptionsCount > 0) {
                    $totalDiscountGiven = (float)$pdo->query("
                        SELECT COALESCE(SUM(discount_amount), 0) FROM coupon_redemptions
                    ")->fetchColumn();
                }

                $scheduledOffers = (int)$pdo->query("
                    SELECT COUNT(*) FROM coupons 
                    WHERE is_active = 0 OR (expiry_date IS NOT NULL AND expiry_date < CURDATE())
                ")->fetchColumn();

                $discountStats = [
                    'active_coupons'    => $activeCoupons,
                    'total_redemptions' => $totalRedemptions,
                    'discount_given'    => $totalDiscountGiven,
                    'scheduled_offers'  => $scheduledOffers,
                ];

                $stmt = $pdo->query("
                    SELECT o.*,
                           u.name AS customer_name,
                           u.email AS customer_email,
                           (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) AS item_count,
                           (SELECT product_name FROM order_items oi WHERE oi.order_id = o.id ORDER BY id ASC LIMIT 1) AS primary_product_name,
                           (SELECT product_image FROM order_items oi WHERE oi.order_id = o.id ORDER BY id ASC LIMIT 1) AS primary_product_image
                    FROM orders o
                    LEFT JOIN users u ON o.user_id = u.id
                    ORDER BY o.id DESC LIMIT 8
                ");
                $rawOrders = $stmt->fetchAll();

                foreach ($rawOrders as $ro) {
                    $dashboardOrders[] = [
                        'id'          => $ro['id'],
                        'order_number'=> $ro['order_number'],
                        'user_id'     => $ro['user_id'],
                        'name'        => $ro['primary_product_name'] ?: 'Order #' . $ro['order_number'],
                        'price'       => (float)$ro['total_amount'],
                        'quantity'    => max(1, (int)$ro['item_count']),
                        'image'       => $ro['primary_product_image'] ?: 'placeholder.png',
                        'payment'     => $ro['payment_status'],
                        'delivery'    => $ro['delivery_status'],
                        'placed_on'   => $ro['placed_at'],
                        'customer'    => $ro['customer_name'] ?: $ro['shipping_name']
                    ];
                }
            } catch (PDOException $e) {
                error_log("AdminController dashboard DB error: " . $e->getMessage());
            }
        }

        $this->view('pages/admin/dashboard', [
            'stats' => [
                'total_orders'    => $totalOrders,
                'total_customers' => $totalCustomers,
                'total_turnover'  => $totalTurnover,
            ],
            'discountStats' => $discountStats,
            'orders'        => $dashboardOrders,
            'adminUser'     => $this->adminUser,
            'pageTitle'     => 'Admin Dashboard'
        ]);
    }

    /**
     * Parse common pagination parameters from the current request.
     *
     * @return array{current_page: int, per_page: int}
     */
    private function parsePaginationParams(int $defaultPerPage = 10): array {
        $allowedPerPage = [5, 10, 15, 25, 50];
        $perPage = (int)($_GET['per_page'] ?? $defaultPerPage);
        if (!in_array($perPage, $allowedPerPage, true)) {
            $perPage = $defaultPerPage;
        }
        $currentPage = max(1, (int)($_GET['pg'] ?? 1));
        return [
            'current_page' => $currentPage,
            'per_page'     => $perPage,
        ];
    }

    /**
     * Compute clamped pagination metadata and SQL offset.
     */
    private function buildPaginationMeta(int $currentPage, int $perPage, int $totalItems): array {
        $totalPages = max(1, (int)ceil($totalItems / $perPage));
        $clampedPage = min(max(1, $currentPage), $totalPages);
        $offset = ($clampedPage - 1) * $perPage;
        $showingFrom = $totalItems > 0 ? $offset + 1 : 0;
        $showingTo   = $totalItems > 0 ? min($totalItems, $clampedPage * $perPage) : 0;

        return [
            'current_page' => $clampedPage,
            'per_page'     => $perPage,
            'total_items'  => $totalItems,
            'total_pages'  => $totalPages,
            'showing_from' => $showingFrom,
            'showing_to'   => $showingTo,
            'offset'       => $offset,
        ];
    }

    /**
     * Bind associative named parameters with explicit PDO types.
     */
    private function bindQueryParams(PDOStatement $stmt, array $params): void {
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    }

    public function productList() {
        $pdo = Database::getConnection();
        $products = [];
        $categories = [];

        $pgParams = $this->parsePaginationParams(10);
        $perPage  = $pgParams['per_page'];
        $reqPage  = $pgParams['current_page'];

        $search       = trim((string)($_GET['q'] ?? ''));
        $catFilter    = trim((string)($_GET['cat'] ?? 'all'));
        $statusFilter = strtolower(trim((string)($_GET['status'] ?? 'all')));
        if (!in_array($statusFilter, ['all', 'active', 'inactive'], true)) {
            $statusFilter = 'all';
        }

        $summary = [
            'total_all'       => 0,
            'active_all'      => 0,
            'inactive_all'    => 0,
            'catalogue_value' => 0.0,
        ];
        $pagination = $this->buildPaginationMeta($reqPage, $perPage, 0);

        if ($pdo) {
            try {
                // Global catalogue summary (across all products, independent of current page)
                $sumRow = $pdo->query("
                    SELECT 
                        COUNT(*) AS total_all,
                        COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END), 0) AS active_all,
                        COALESCE(SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END), 0) AS inactive_all,
                        COALESCE(SUM(price), 0) AS catalogue_value
                    FROM products
                ")->fetch();

                if ($sumRow) {
                    $summary = [
                        'total_all'       => (int)$sumRow['total_all'],
                        'active_all'      => (int)$sumRow['active_all'],
                        'inactive_all'    => (int)$sumRow['inactive_all'],
                        'catalogue_value' => (float)$sumRow['catalogue_value'],
                    ];
                }

                $categories = $pdo->query("SELECT id, name FROM categories ORDER BY name ASC")->fetchAll();

                $where = [];
                $params = [];

                if ($search !== '') {
                    $like = '%' . $search . '%';
                    $where[] = "(p.name LIKE :q1 OR p.sku LIKE :q2 OR c.name LIKE :q3)";
                    $params[':q1'] = $like;
                    $params[':q2'] = $like;
                    $params[':q3'] = $like;
                }

                if ($catFilter !== '' && $catFilter !== 'all' && ctype_digit($catFilter)) {
                    $where[] = "p.category_id = :cat_id";
                    $params[':cat_id'] = (int)$catFilter;
                }

                if ($statusFilter === 'active') {
                    $where[] = "p.is_active = 1";
                } elseif ($statusFilter === 'inactive') {
                    $where[] = "p.is_active = 0";
                }

                $whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

                $countStmt = $pdo->prepare("
                    SELECT COUNT(*) 
                    FROM products p 
                    LEFT JOIN categories c ON p.category_id = c.id 
                    {$whereSql}
                ");
                $this->bindQueryParams($countStmt, $params);
                $countStmt->execute();
                $filteredTotal = (int)$countStmt->fetchColumn();

                $pagination = $this->buildPaginationMeta($reqPage, $perPage, $filteredTotal);

                $stmt = $pdo->prepare("
                    SELECT p.id, p.category_id, p.sku, p.name, p.slug, p.price, p.original_price, 
                           p.stock_quantity, p.image, p.is_active, c.name AS category 
                    FROM products p 
                    LEFT JOIN categories c ON p.category_id = c.id 
                    {$whereSql}
                    ORDER BY p.id ASC
                    LIMIT :limit OFFSET :offset
                ");
                $this->bindQueryParams($stmt, $params);
                $stmt->bindValue(':limit', $pagination['per_page'], PDO::PARAM_INT);
                $stmt->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
                $stmt->execute();
                $products = $stmt->fetchAll();
            } catch (PDOException $e) {
                error_log("Product list query error: " . $e->getMessage());
            }
        }

        $this->view('pages/admin/product_list', [
            'products'   => $products,
            'categories' => $categories,
            'summary'    => $summary,
            'filters'    => [
                'q'        => $search,
                'cat'      => $catFilter,
                'status'   => $statusFilter,
                'per_page' => $perPage,
            ],
            'pagination' => $pagination,
            'adminUser'  => $this->adminUser,
            'pageTitle'  => 'Manage Products'
        ]);
    }

    public function addProduct() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $pdo = Database::getConnection();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $name          = trim($_POST['name'] ?? '');
            $price         = (float)($_POST['price'] ?? 0);
            $categoryId    = (int)($_POST['category_id'] ?? 1);
            $stockQuantity = isset($_POST['stock_quantity']) ? (int)$_POST['stock_quantity'] : 50;
            $description   = trim($_POST['description'] ?? '');

            if (empty($description)) {
                $description = $name;
            }

            if (empty($name) || strlen($name) < 2) {
                $_SESSION['flash_error'] = 'Please provide a valid product name (at least 2 characters).';
                header('Location: ' . url('admin-add-product'));
                exit;
            }

            if ($price <= 0) {
                $_SESSION['flash_error'] = 'Please enter a valid selling price greater than 0.';
                header('Location: ' . url('admin-add-product'));
                exit;
            }

            // Verify category exists or fallback
            if ($pdo) {
                $catCheck = $pdo->prepare("SELECT id FROM categories WHERE id = :cid LIMIT 1");
                $catCheck->execute([':cid' => $categoryId]);
                if (!$catCheck->fetch()) {
                    $firstCat = (int)$pdo->query("SELECT id FROM categories ORDER BY id ASC LIMIT 1")->fetchColumn();
                    $categoryId = $firstCat ?: 1;
                }
            }

            // Handle image upload
            $imageName = 'placeholder.png';
            if (!empty($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['image'];
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $allowed = ['jpg', 'jpeg', 'png', 'webp'];
                if (in_array($ext, $allowed, true)) {
                    $cleanBase = strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '-', pathinfo($file['name'], PATHINFO_FILENAME)));
                    $targetFile = $cleanBase . '-' . time() . '.' . $ext;
                    $targetDir = PUBLIC_PATH . '/images/products/';
                    if (!is_dir($targetDir)) {
                        mkdir($targetDir, 0755, true);
                    }
                    if (move_uploaded_file($file['tmp_name'], $targetDir . $targetFile)) {
                        $imageName = $targetFile;
                    }
                }
            }

            if ($pdo) {
                try {
                    // Generate unique SKU
                    $maxId = (int)$pdo->query("SELECT COALESCE(MAX(id), 0) FROM products")->fetchColumn();
                    $sku = 'MM' . str_pad((string)($maxId + 1), 3, '0', STR_PAD_LEFT);

                    // Generate unique slug
                    $baseSlug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name)));
                    if (empty($baseSlug)) {
                        $baseSlug = 'product-' . ($maxId + 1);
                    }
                    $slug = $baseSlug;
                    $slugCheck = $pdo->prepare("SELECT COUNT(*) FROM products WHERE slug = :slug");
                    $slugCheck->execute([':slug' => $slug]);
                    if ((int)$slugCheck->fetchColumn() > 0) {
                        $slug = $baseSlug . '-' . ($maxId + 1);
                    }

                    $stmt = $pdo->prepare("
                        INSERT INTO products (
                            category_id, sku, name, slug, description, price, original_price,
                            stock_quantity, image, requires_prescription, is_featured, is_active, created_at
                        ) VALUES (
                            :cat_id, :sku, :name, :slug, :desc, :price, :orig_price,
                            :stock, :img, 0, 0, 1, NOW()
                        )
                    ");
                    $stmt->execute([
                        ':cat_id'     => $categoryId,
                        ':sku'        => $sku,
                        ':name'       => $name,
                        ':slug'       => $slug,
                        ':desc'       => $description,
                        ':price'      => $price,
                        ':orig_price' => $price,
                        ':stock'      => max(0, $stockQuantity),
                        ':img'        => $imageName
                    ]);

                    $_SESSION['flash_success'] = "Product '{$name}' ({$sku}) has been added successfully to the catalog.";
                    header('Location: ' . url('admin-products'));
                    exit;
                } catch (PDOException $e) {
                    error_log("Add product DB error: " . $e->getMessage());
                    $_SESSION['flash_error'] = 'Database error creating product: ' . $e->getMessage();
                    header('Location: ' . url('admin-add-product'));
                    exit;
                }
            }
        }

        $categories = [];
        if ($pdo) {
            try {
                $categories = $pdo->query("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name ASC")->fetchAll();
            } catch (PDOException $e) {
                error_log("Categories query error: " . $e->getMessage());
            }
        }

        $this->view('pages/admin/add_product', [
            'categories' => $categories,
            'adminUser'  => $this->adminUser,
            'pageTitle'  => 'Add New Product'
        ]);
    }

    public function editProduct() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $pdo = Database::getConnection();
        $id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $id > 0) {
            $name          = trim($_POST['name'] ?? '');
            $price         = (float)($_POST['price'] ?? 0);
            $categoryId    = isset($_POST['category_id']) ? (int)$_POST['category_id'] : null;
            $stockQuantity = isset($_POST['stock_quantity']) ? (int)$_POST['stock_quantity'] : null;

            if (empty($name) || strlen($name) < 2) {
                $_SESSION['flash_error'] = 'Product name must be at least 2 characters long.';
                header('Location: ' . url('admin-edit-product') . '&id=' . $id);
                exit;
            }

            if ($price <= 0) {
                $_SESSION['flash_error'] = 'Please enter a valid price greater than 0.';
                header('Location: ' . url('admin-edit-product') . '&id=' . $id);
                exit;
            }

            if ($pdo) {
                try {
                    $stmtCurr = $pdo->prepare("SELECT * FROM products WHERE id = :id");
                    $stmtCurr->execute([':id' => $id]);
                    $curr = $stmtCurr->fetch();

                    if (!$curr) {
                        $_SESSION['flash_error'] = 'Product not found.';
                        header('Location: ' . url('admin-products'));
                        exit;
                    }

                    $imageName = $curr['image'];
                    if (!empty($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                        $file = $_FILES['image'];
                        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
                        if (in_array($ext, $allowed, true)) {
                            $cleanBase = strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '-', pathinfo($file['name'], PATHINFO_FILENAME)));
                            $targetFile = $cleanBase . '-' . time() . '.' . $ext;
                            $targetDir = PUBLIC_PATH . '/images/products/';
                            if (!is_dir($targetDir)) {
                                mkdir($targetDir, 0755, true);
                            }
                            if (move_uploaded_file($file['tmp_name'], $targetDir . $targetFile)) {
                                $imageName = $targetFile;
                            }
                        }
                    }

                    // Generate slug
                    $baseSlug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name)));
                    if (empty($baseSlug)) {
                        $baseSlug = 'product-' . $id;
                    }
                    $slug = $baseSlug;
                    $slugCheck = $pdo->prepare("SELECT COUNT(*) FROM products WHERE slug = :slug AND id != :id");
                    $slugCheck->execute([':slug' => $slug, ':id' => $id]);
                    if ((int)$slugCheck->fetchColumn() > 0) {
                        $slug = $baseSlug . '-' . $id;
                    }

                    $finalCatId = ($categoryId !== null && $categoryId > 0) ? $categoryId : (int)$curr['category_id'];
                    $finalStock = ($stockQuantity !== null) ? max(0, $stockQuantity) : (int)$curr['stock_quantity'];

                    $upd = $pdo->prepare("
                        UPDATE products SET
                            name = :name,
                            slug = :slug,
                            price = :price,
                            category_id = :cat_id,
                            stock_quantity = :stock,
                            image = :img,
                            updated_at = NOW()
                        WHERE id = :id
                    ");
                    $upd->execute([
                        ':name'   => $name,
                        ':slug'   => $slug,
                        ':price'  => $price,
                        ':cat_id' => $finalCatId,
                        ':stock'  => $finalStock,
                        ':img'    => $imageName,
                        ':id'     => $id
                    ]);

                    $_SESSION['flash_success'] = "Product '{$name}' has been updated successfully.";
                    header('Location: ' . url('admin-products'));
                    exit;
                } catch (PDOException $e) {
                    error_log("Edit product DB error: " . $e->getMessage());
                    $_SESSION['flash_error'] = 'Database error updating product: ' . $e->getMessage();
                    header('Location: ' . url('admin-edit-product') . '&id=' . $id);
                    exit;
                }
            }
        }

        $product = null;
        $categories = [];
        if ($pdo) {
            try {
                $categories = $pdo->query("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name ASC")->fetchAll();
                if ($id > 0) {
                    $stmt = $pdo->prepare("
                        SELECT p.*, c.name AS category 
                        FROM products p 
                        LEFT JOIN categories c ON p.category_id = c.id 
                        WHERE p.id = :id
                    ");
                    $stmt->execute([':id' => $id]);
                    $product = $stmt->fetch();
                }
            } catch (PDOException $e) {
                error_log("Product fetch error: " . $e->getMessage());
            }
        }

        if (!$product) {
            $_SESSION['flash_error'] = 'Product not found.';
            header('Location: ' . url('admin-products'));
            exit;
        }

        $this->view('pages/admin/edit_product', [
            'product'    => $product,
            'categories' => $categories,
            'adminUser'  => $this->adminUser,
            'pageTitle'  => 'Edit Product'
        ]);
    }

    public function users() {
        $pdo = Database::getConnection();
        $users = [];

        $pgParams = $this->parsePaginationParams(10);
        $perPage  = $pgParams['per_page'];
        $reqPage  = $pgParams['current_page'];

        $search       = trim((string)($_GET['q'] ?? ''));
        $roleFilter   = strtolower(trim((string)($_GET['role'] ?? 'all')));
        if (!in_array($roleFilter, ['all', 'customer', 'admin', 'owner'], true)) {
            $roleFilter = 'all';
        }
        $statusFilter = strtolower(trim((string)($_GET['status'] ?? 'all')));
        if (!in_array($statusFilter, ['all', 'active', 'inactive'], true)) {
            $statusFilter = 'all';
        }

        $summary = [
            'total_all'    => 0,
            'active_all'   => 0,
            'inactive_all' => 0,
            'by_role'      => [],
        ];
        $pagination = $this->buildPaginationMeta($reqPage, $perPage, 0);

        if ($pdo) {
            try {
                // Global user summary across all accounts
                $sumRow = $pdo->query("
                    SELECT
                        COUNT(*) AS total_all,
                        COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END), 0) AS active_all,
                        COALESCE(SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END), 0) AS inactive_all
                    FROM users
                ")->fetch();

                $roleRows = $pdo->query("SELECT role, COUNT(*) AS cnt FROM users GROUP BY role ORDER BY cnt DESC")->fetchAll();
                $byRole = [];
                foreach ($roleRows as $rr) {
                    $byRole[$rr['role']] = (int)$rr['cnt'];
                }

                if ($sumRow) {
                    $summary = [
                        'total_all'    => (int)$sumRow['total_all'],
                        'active_all'   => (int)$sumRow['active_all'],
                        'inactive_all' => (int)$sumRow['inactive_all'],
                        'by_role'      => $byRole,
                    ];
                }

                $where = [];
                $params = [];

                if ($search !== '') {
                    $like = '%' . $search . '%';
                    $where[] = "(name LIKE :q1 OR username LIKE :q2 OR email LIKE :q3)";
                    $params[':q1'] = $like;
                    $params[':q2'] = $like;
                    $params[':q3'] = $like;
                }

                if ($roleFilter !== 'all') {
                    $where[] = "role = :role";
                    $params[':role'] = $roleFilter;
                }

                if ($statusFilter === 'active') {
                    $where[] = "is_active = 1";
                } elseif ($statusFilter === 'inactive') {
                    $where[] = "is_active = 0";
                }

                $whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

                $countStmt = $pdo->prepare("SELECT COUNT(*) FROM users {$whereSql}");
                $this->bindQueryParams($countStmt, $params);
                $countStmt->execute();
                $filteredTotal = (int)$countStmt->fetchColumn();

                $pagination = $this->buildPaginationMeta($reqPage, $perPage, $filteredTotal);

                $stmt = $pdo->prepare("
                    SELECT id, username, name, email, role, image, status, is_active 
                    FROM users 
                    {$whereSql}
                    ORDER BY id ASC
                    LIMIT :limit OFFSET :offset
                ");
                $this->bindQueryParams($stmt, $params);
                $stmt->bindValue(':limit', $pagination['per_page'], PDO::PARAM_INT);
                $stmt->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
                $stmt->execute();
                $users = $stmt->fetchAll();
            } catch (PDOException $e) {
                error_log("Users query error: " . $e->getMessage());
            }
        }

        $this->view('pages/admin/users', [
            'users'      => $users,
            'summary'    => $summary,
            'filters'    => [
                'q'        => $search,
                'role'     => $roleFilter,
                'status'   => $statusFilter,
                'per_page' => $perPage,
            ],
            'pagination' => $pagination,
            'adminUser'  => $this->adminUser,
            'pageTitle'  => 'Manage Users'
        ]);
    }

    /**
     * Check whether the current admin/owner is permitted to change a target user's active status.
     *
     * Rules:
     * - Owner accounts can never be deactivated.
     * - Administrator accounts can only be deactivated/activated by an Owner.
     * - Administrators can only deactivate/activate Customer accounts.
     *
     * @return array{allowed: bool, reason: string}
     */
    private function canManageTargetAccountStatus(string $actorRole, string $targetRole, int $newStatus): array {
        $actor  = strtolower(trim($actorRole));
        $target = strtolower(trim($targetRole));

        if ($target === 'owner') {
            if ($newStatus === 0) {
                return ['allowed' => false, 'reason' => 'Owner account cannot be deactivated.'];
            }
            if ($actor !== 'owner') {
                return ['allowed' => false, 'reason' => 'Only the Owner can manage an Owner account.'];
            }
        }

        if ($target === 'admin' && $actor !== 'owner') {
            return ['allowed' => false, 'reason' => 'Administrator accounts can only be deactivated by the Owner.'];
        }

        if ($actor !== 'owner' && $target !== 'customer') {
            return ['allowed' => false, 'reason' => 'Administrators can only deactivate customer accounts.'];
        }

        return ['allowed' => true, 'reason' => ''];
    }

    public function addUser() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $pdo = Database::getConnection();
        $actorRole = strtolower(trim((string)($this->adminUser['role'] ?? 'admin')));

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $name     = trim($_POST['name'] ?? '');
            $email    = strtolower(trim($_POST['email'] ?? ''));
            $role     = strtolower(trim($_POST['role'] ?? 'customer'));
            $password = $_POST['password'] ?? '';

            if (!in_array($role, ['customer', 'admin', 'owner'], true)) {
                $role = 'customer';
            }

            if ($actorRole !== 'owner' && $role !== 'customer') {
                $_SESSION['flash_error'] = 'Only the Owner can create Administrator or Owner accounts.';
                header('Location: ' . url('admin-add-user'));
                exit;
            }

            if (empty($name) || strlen($name) < 2) {
                $_SESSION['flash_error'] = 'Please enter a valid full name (at least 2 characters).';
                header('Location: ' . url('admin-add-user'));
                exit;
            }

            if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $_SESSION['flash_error'] = 'Please enter a valid email address.';
                header('Location: ' . url('admin-add-user'));
                exit;
            }

            if (empty($password) || strlen($password) < 8) {
                $_SESSION['flash_error'] = 'Temporary password must be at least 8 characters long.';
                header('Location: ' . url('admin-add-user'));
                exit;
            }

            if ($pdo) {
                try {
                    $check = $pdo->prepare("SELECT id FROM users WHERE email = :email LIMIT 1");
                    $check->execute([':email' => $email]);
                    if ($check->fetch()) {
                        $_SESSION['flash_error'] = "A user with the email address '{$email}' already exists.";
                        header('Location: ' . url('admin-add-user'));
                        exit;
                    }

                    $baseUsername = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '', explode('@', $email)[0]));
                    if (empty($baseUsername)) {
                        $baseUsername = 'user';
                    }
                    $username = $baseUsername;
                    $counter = 1;
                    while (true) {
                        $uCheck = $pdo->prepare("SELECT id FROM users WHERE username = :uname LIMIT 1");
                        $uCheck->execute([':uname' => $username]);
                        if (!$uCheck->fetch()) {
                            break;
                        }
                        $username = $baseUsername . $counter;
                        $counter++;
                    }

                    $hashedPassword = password_hash($password, PASSWORD_BCRYPT);
                    $stmt = $pdo->prepare("
                        INSERT INTO users (
                            username, name, email, password, role, image, status, is_active, created_at
                        ) VALUES (
                            :uname, :name, :email, :pw, :role, 'default_pfp.jpg', 'active', 1, NOW()
                        )
                    ");
                    $stmt->execute([
                        ':uname' => $username,
                        ':name'  => $name,
                        ':email' => $email,
                        ':pw'    => $hashedPassword,
                        ':role'  => $role
                    ]);

                    $_SESSION['flash_success'] = "User '{$name}' ({$email}) has been created successfully with role '" . ucfirst($role) . "'.";
                    header('Location: ' . url('admin-users'));
                    exit;
                } catch (PDOException $e) {
                    error_log("Add user error: " . $e->getMessage());
                    $_SESSION['flash_error'] = 'Database error creating user: ' . $e->getMessage();
                    header('Location: ' . url('admin-add-user'));
                    exit;
                }
            }
        }

        $this->view('pages/admin/add_user', [
            'adminUser' => $this->adminUser,
            'pageTitle' => 'Add New User'
        ]);
    }

    public function editUser() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $pdo = Database::getConnection();
        $id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
        $actorRole = strtolower(trim((string)($this->adminUser['role'] ?? 'admin')));

        $user = null;
        if ($pdo && $id > 0) {
            try {
                $stmt = $pdo->prepare("SELECT id, username, name, email, role, image, status, is_active FROM users WHERE id = :id LIMIT 1");
                $stmt->execute([':id' => $id]);
                $user = $stmt->fetch();
            } catch (PDOException $e) {
                error_log("Fetch user error: " . $e->getMessage());
            }
        }

        if (!$user) {
            $_SESSION['flash_error'] = 'User not found.';
            header('Location: ' . url('admin-users'));
            exit;
        }

        $targetCurrentRole = strtolower(trim((string)($user['role'] ?? 'customer')));
        if ($targetCurrentRole === 'owner' && $actorRole !== 'owner') {
            $_SESSION['flash_error'] = 'Only the Owner can edit an Owner account.';
            header('Location: ' . url('admin-users'));
            exit;
        }
        if ($targetCurrentRole === 'admin' && $actorRole !== 'owner') {
            $_SESSION['flash_error'] = 'Only the Owner can edit Administrator accounts.';
            header('Location: ' . url('admin-users'));
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $id > 0) {
            $name  = trim($_POST['name'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $role  = strtolower(trim($_POST['role'] ?? 'customer'));

            if (!in_array($role, ['customer', 'admin', 'owner'], true)) {
                $role = 'customer';
            }

            if ($actorRole !== 'owner' && $role !== 'customer') {
                $_SESSION['flash_error'] = 'Only the Owner can assign Administrator or Owner roles.';
                header('Location: ' . url('admin-edit-user') . '&id=' . $id);
                exit;
            }

            if ($targetCurrentRole === 'owner' && $role !== 'owner') {
                $_SESSION['flash_error'] = 'Owner role cannot be removed from an Owner account.';
                header('Location: ' . url('admin-edit-user') . '&id=' . $id);
                exit;
            }

            if (empty($name) || strlen($name) < 2) {
                $_SESSION['flash_error'] = 'Please enter a valid full name.';
                header('Location: ' . url('admin-edit-user') . '&id=' . $id);
                exit;
            }

            if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $_SESSION['flash_error'] = 'Please enter a valid email address.';
                header('Location: ' . url('admin-edit-user') . '&id=' . $id);
                exit;
            }

            if ($pdo) {
                try {
                    $check = $pdo->prepare("SELECT id FROM users WHERE email = :email AND id != :id LIMIT 1");
                    $check->execute([':email' => $email, ':id' => $id]);
                    if ($check->fetch()) {
                        $_SESSION['flash_error'] = "The email address '{$email}' is already in use by another account.";
                        header('Location: ' . url('admin-edit-user') . '&id=' . $id);
                        exit;
                    }

                    $upd = $pdo->prepare("
                        UPDATE users SET
                            name = :name,
                            email = :email,
                            role = :role,
                            updated_at = NOW()
                        WHERE id = :id
                    ");
                    $upd->execute([
                        ':name'  => $name,
                        ':email' => $email,
                        ':role'  => $role,
                        ':id'    => $id
                    ]);

                    if ((int)$this->adminUser['id'] === $id) {
                        $_SESSION['user']['name'] = $name;
                        $_SESSION['user']['email'] = $email;
                        $_SESSION['user']['role'] = $role;
                        $this->adminUser['name'] = $name;
                        $this->adminUser['email'] = $email;
                        $this->adminUser['role'] = $role;
                    }

                    $_SESSION['flash_success'] = "User '{$name}' has been updated successfully.";
                    header('Location: ' . url('admin-users'));
                    exit;
                } catch (PDOException $e) {
                    error_log("Edit user error: " . $e->getMessage());
                    $_SESSION['flash_error'] = 'Database error updating user: ' . $e->getMessage();
                    header('Location: ' . url('admin-edit-user') . '&id=' . $id);
                    exit;
                }
            }
        }

        $this->view('pages/admin/edit_user', [
            'user'      => $user,
            'adminUser' => $this->adminUser,
            'pageTitle' => 'Edit User'
        ]);
    }

    public function allOrders() {
        $pdo = Database::getConnection();
        $orders = [];

        $pgParams = $this->parsePaginationParams(10);
        $perPage  = $pgParams['per_page'];
        $reqPage  = $pgParams['current_page'];

        $search         = trim((string)($_GET['q'] ?? ''));
        $paymentFilter  = trim((string)($_GET['payment'] ?? 'all'));
        if (!in_array($paymentFilter, ['all', 'Pending', 'Completed', 'Failed', 'Refunded'], true)) {
            $paymentFilter = 'all';
        }
        $deliveryFilter = trim((string)($_GET['delivery'] ?? 'all'));
        if (!in_array($deliveryFilter, ['all', 'Processing', 'Shipped', 'Delivered', 'Cancelled'], true)) {
            $deliveryFilter = 'all';
        }

        $summary = [
            'total_all'         => 0,
            'awaiting_payment'  => 0,
            'awaiting_delivery' => 0,
            'total_revenue'     => 0.0,
        ];
        $pagination = $this->buildPaginationMeta($reqPage, $perPage, 0);

        if ($pdo) {
            try {
                // Global order summary across all orders
                $sumRow = $pdo->query("
                    SELECT
                        COUNT(*) AS total_all,
                        COALESCE(SUM(CASE WHEN payment_status != 'Completed' AND delivery_status != 'Cancelled' THEN 1 ELSE 0 END), 0) AS awaiting_payment,
                        COALESCE(SUM(CASE WHEN delivery_status NOT IN ('Delivered', 'Cancelled') THEN 1 ELSE 0 END), 0) AS awaiting_delivery,
                        COALESCE(SUM(CASE WHEN delivery_status != 'Cancelled' THEN total_amount ELSE 0 END), 0) AS total_revenue
                    FROM orders
                ")->fetch();

                if ($sumRow) {
                    $summary = [
                        'total_all'         => (int)$sumRow['total_all'],
                        'awaiting_payment'  => (int)$sumRow['awaiting_payment'],
                        'awaiting_delivery' => (int)$sumRow['awaiting_delivery'],
                        'total_revenue'     => (float)$sumRow['total_revenue'],
                    ];
                }

                $where = [];
                $params = [];

                if ($search !== '') {
                    $like = '%' . $search . '%';
                    $where[] = "(o.order_number LIKE :q1 OR o.shipping_name LIKE :q2 OR u.name LIKE :q3 OR u.email LIKE :q4 OR EXISTS (SELECT 1 FROM order_items oi WHERE oi.order_id = o.id AND oi.product_name LIKE :q5))";
                    $params[':q1'] = $like;
                    $params[':q2'] = $like;
                    $params[':q3'] = $like;
                    $params[':q4'] = $like;
                    $params[':q5'] = $like;
                }

                if ($paymentFilter !== 'all') {
                    $where[] = "o.payment_status = :payment_status";
                    $params[':payment_status'] = $paymentFilter;
                }

                if ($deliveryFilter !== 'all') {
                    $where[] = "o.delivery_status = :delivery_status";
                    $params[':delivery_status'] = $deliveryFilter;
                }

                $whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

                $countStmt = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM orders o
                    LEFT JOIN users u ON o.user_id = u.id
                    {$whereSql}
                ");
                $this->bindQueryParams($countStmt, $params);
                $countStmt->execute();
                $filteredTotal = (int)$countStmt->fetchColumn();

                $pagination = $this->buildPaginationMeta($reqPage, $perPage, $filteredTotal);

                $stmt = $pdo->prepare("
                    SELECT o.*, 
                           u.name AS customer_name, 
                           u.username AS customer_username,
                           u.email AS customer_email,
                           u.image AS customer_image,
                           c.code AS coupon_code,
                           (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) AS item_count,
                           (SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi WHERE oi.order_id = o.id) AS units_count,
                           (SELECT product_name FROM order_items oi WHERE oi.order_id = o.id ORDER BY id ASC LIMIT 1) AS primary_product_name,
                           (SELECT product_image FROM order_items oi WHERE oi.order_id = o.id ORDER BY id ASC LIMIT 1) AS primary_product_image
                    FROM orders o
                    LEFT JOIN users u ON o.user_id = u.id
                    LEFT JOIN coupons c ON o.coupon_id = c.id
                    {$whereSql}
                    ORDER BY o.id DESC
                    LIMIT :limit OFFSET :offset
                ");
                $this->bindQueryParams($stmt, $params);
                $stmt->bindValue(':limit', $pagination['per_page'], PDO::PARAM_INT);
                $stmt->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
                $stmt->execute();
                $raw = $stmt->fetchAll();

                // Batch-load all item previews for the visible page of orders
                $itemsByOrder = [];
                if (!empty($raw)) {
                    $orderIds = array_map(static fn($r) => (int)$r['id'], $raw);
                    $ph = implode(',', array_fill(0, count($orderIds), '?'));
                    $oiStmt = $pdo->prepare("
                        SELECT order_id, product_name, product_image, quantity
                        FROM order_items
                        WHERE order_id IN ({$ph})
                        ORDER BY id ASC
                    ");
                    $oiStmt->execute($orderIds);
                    foreach ($oiStmt->fetchAll() as $oi) {
                        $itemsByOrder[(int)$oi['order_id']][] = [
                            'name'     => $oi['product_name'],
                            'image'    => $oi['product_image'] ?: 'placeholder.png',
                            'quantity' => (int)$oi['quantity'],
                        ];
                    }
                }

                foreach ($raw as $ro) {
                    $oid = (int)$ro['id'];
                    $custName = $ro['customer_name'] ?: (!empty($ro['customer_username']) ? '@' . $ro['customer_username'] : $ro['shipping_name']);
                    $orders[] = [
                        'id'                => $oid,
                        'order_number'      => $ro['order_number'],
                        'user_id'           => (int)$ro['user_id'],
                        'name'              => $ro['primary_product_name'] ?: 'Order #' . $ro['order_number'],
                        'price'             => (float)$ro['total_amount'],
                        'subtotal'          => (float)($ro['subtotal'] ?? $ro['total_amount']),
                        'discount_amount'   => (float)($ro['discount_amount'] ?? 0),
                        'delivery_fee'      => (float)($ro['delivery_fee'] ?? 0),
                        'total_amount'      => (float)$ro['total_amount'],
                        'coupon_code'       => $ro['coupon_code'] ?? '',
                        'prescription_file' => $ro['prescription_file'] ?? '',
                        'item_count'        => max(1, (int)$ro['item_count']),
                        'quantity'          => max(1, (int)$ro['units_count']),
                        'image'             => $ro['primary_product_image'] ?: 'placeholder.png',
                        'items'             => $itemsByOrder[$oid] ?? [],
                        'payment'           => $ro['payment_status'],
                        'payment_status'    => $ro['payment_status'],
                        'payment_method'    => $ro['payment_method'],
                        'delivery'          => $ro['delivery_status'],
                        'delivery_status'   => $ro['delivery_status'],
                        'placed_on'         => $ro['placed_at'],
                        'placed_at'         => $ro['placed_at'],
                        'customer'          => $custName,
                        'customer_email'    => $ro['customer_email'] ?: $ro['shipping_email'],
                        'customer_image'    => $ro['customer_image'] ?? 'default_pfp.jpg',
                        'shipping_city'     => $ro['shipping_city'] ?? '',
                    ];
                }
            } catch (PDOException $e) {
                error_log("AdminController allOrders DB error: " . $e->getMessage());
            }
        }

        $this->view('pages/admin/all_orders', [
            'orders'     => $orders,
            'summary'    => $summary,
            'filters'    => [
                'q'        => $search,
                'payment'  => $paymentFilter,
                'delivery' => $deliveryFilter,
                'per_page' => $perPage,
            ],
            'pagination' => $pagination,
            'adminUser'  => $this->adminUser,
            'pageTitle'  => 'Manage Orders'
        ]);
    }

    public function orderDetail() {
        $orderId = (int)($_GET['id'] ?? 0);
        if ($orderId <= 0) {
            $_SESSION['flash_error'] = 'Invalid order ID requested.';
            header('Location: ' . url('admin-orders'));
            exit;
        }

        $pdo = Database::getConnection();
        $order = null;
        $items = [];
        $payments = [];

        if ($pdo) {
            try {
                $stmt = $pdo->prepare("
                    SELECT o.*,
                           u.username AS customer_username,
                           u.name     AS customer_name,
                           u.email    AS customer_email,
                           u.phone    AS customer_phone,
                           u.image    AS customer_image,
                           u.role     AS customer_role,
                           c.code     AS coupon_code,
                           c.title    AS coupon_title,
                           c.discount_type  AS coupon_discount_type,
                           c.discount_value AS coupon_discount_value
                    FROM orders o
                    LEFT JOIN users u ON o.user_id = u.id
                    LEFT JOIN coupons c ON o.coupon_id = c.id
                    WHERE o.id = :id
                    LIMIT 1
                ");
                $stmt->execute([':id' => $orderId]);
                $order = $stmt->fetch();

                if ($order) {
                    $itemStmt = $pdo->prepare("
                        SELECT oi.*,
                               p.slug,
                               p.requires_prescription,
                               p.stock_quantity AS current_stock,
                               cat.name AS category_name
                        FROM order_items oi
                        LEFT JOIN products p ON oi.product_id = p.id
                        LEFT JOIN categories cat ON p.category_id = cat.id
                        WHERE oi.order_id = :oid
                        ORDER BY oi.id ASC
                    ");
                    $itemStmt->execute([':oid' => $orderId]);
                    $items = $itemStmt->fetchAll() ?: [];

                    $payStmt = $pdo->prepare("
                        SELECT * FROM payments
                        WHERE order_id = :oid
                        ORDER BY id DESC
                    ");
                    $payStmt->execute([':oid' => $orderId]);
                    $payments = $payStmt->fetchAll() ?: [];
                }
            } catch (PDOException $e) {
                error_log("AdminController orderDetail DB error: " . $e->getMessage());
            }
        }

        if (!$order) {
            $_SESSION['flash_error'] = 'Order not found.';
            header('Location: ' . url('admin-orders'));
            exit;
        }

        $orderRef = !empty($order['order_number'])
            ? $order['order_number']
            : ('MX-' . str_pad((string)$order['id'], 4, '0', STR_PAD_LEFT));

        $this->view('pages/admin/order_detail', [
            'order'     => $order,
            'items'     => $items,
            'payments'  => $payments,
            'adminUser' => $this->adminUser,
            'pageTitle' => 'Order #' . $orderRef
        ]);
    }

    public function updateOrderStatus() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $orderId  = (int)($_REQUEST['order_id'] ?? $_REQUEST['id'] ?? 0);
        $action   = $_REQUEST['action'] ?? ''; // mark_payment, mark_shipped, mark_delivery, mark_refunded, remove_order
        $returnTo = trim((string)($_REQUEST['return_to'] ?? ''));
        $isAjax   = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || isset($_GET['ajax']);

        $redirectUrl = ($returnTo === 'detail' && $orderId > 0)
            ? (url('admin-order-detail') . '&id=' . $orderId)
            : url('admin-orders');

        $pdo = Database::getConnection();
        if ($pdo && $orderId > 0) {
            try {
                $numStmt = $pdo->prepare("SELECT order_number FROM orders WHERE id = :id LIMIT 1");
                $numStmt->execute([':id' => $orderId]);
                $orderNum = $numStmt->fetchColumn() ?: ('MX-' . str_pad((string)$orderId, 4, '0', STR_PAD_LEFT));

                $msg = "Order #{$orderNum} updated successfully.";
                if ($action === 'mark_payment' || $action === 'payment') {
                    $upd = $pdo->prepare("UPDATE orders SET payment_status = 'Completed' WHERE id = :id");
                    $upd->execute([':id' => $orderId]);
                    $payUpd = $pdo->prepare("UPDATE payments SET status = 'Completed' WHERE order_id = :id");
                    $payUpd->execute([':id' => $orderId]);
                    $msg = "Order #{$orderNum} marked as Paid.";
                } elseif ($action === 'mark_shipped' || $action === 'shipped') {
                    $upd = $pdo->prepare("UPDATE orders SET delivery_status = 'Shipped' WHERE id = :id");
                    $upd->execute([':id' => $orderId]);
                    $msg = "Order #{$orderNum} marked as Shipped.";
                } elseif ($action === 'mark_delivery' || $action === 'delivery') {
                    $upd = $pdo->prepare("UPDATE orders SET delivery_status = 'Delivered' WHERE id = :id");
                    $upd->execute([':id' => $orderId]);
                    $msg = "Order #{$orderNum} marked as Delivered.";
                } elseif ($action === 'mark_refunded' || $action === 'refund') {
                    $upd = $pdo->prepare("UPDATE orders SET payment_status = 'Refunded' WHERE id = :id");
                    $upd->execute([':id' => $orderId]);
                    $payUpd = $pdo->prepare("UPDATE payments SET status = 'Refunded' WHERE order_id = :id");
                    $payUpd->execute([':id' => $orderId]);
                    $msg = "Order #{$orderNum} marked as Refunded.";
                } elseif ($action === 'remove_order' || $action === 'remove' || $action === 'cancel') {
                    $upd = $pdo->prepare("UPDATE orders SET delivery_status = 'Cancelled' WHERE id = :id");
                    $upd->execute([':id' => $orderId]);
                    $msg = "Order #{$orderNum} has been cancelled.";
                }

                if ($isAjax) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => true, 'message' => $msg]);
                    exit;
                }
                $_SESSION['flash_success'] = $msg;
            } catch (PDOException $e) {
                error_log("Update order error: " . $e->getMessage());
                if ($isAjax) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
                    exit;
                }
                $_SESSION['flash_error'] = 'Database error: ' . $e->getMessage();
            }
        }
        header('Location: ' . $redirectUrl);
        exit;
    }

    public function updateProfile() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $pdo = Database::getConnection();
        $currentId = (int)$this->adminUser['id'];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $name  = trim($_POST['name'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));

            if (empty($name) || strlen($name) < 2) {
                $_SESSION['flash_error'] = 'Please enter a valid full name.';
                header('Location: ' . url('admin-update-profile'));
                exit;
            }

            if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $_SESSION['flash_error'] = 'Please enter a valid email address.';
                header('Location: ' . url('admin-update-profile'));
                exit;
            }

            if ($pdo) {
                try {
                    $check = $pdo->prepare("SELECT id FROM users WHERE email = :email AND id != :id LIMIT 1");
                    $check->execute([':email' => $email, ':id' => $currentId]);
                    if ($check->fetch()) {
                        $_SESSION['flash_error'] = "The email address '{$email}' is already in use by another account.";
                        header('Location: ' . url('admin-update-profile'));
                        exit;
                    }

                    $imageName = $this->adminUser['image'] ?? 'default_pfp.jpg';
                    if (!empty($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                        $file = $_FILES['image'];
                        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
                        if (in_array($ext, $allowed, true)) {
                            $targetFile = 'avatar_' . $currentId . '_' . time() . '.' . $ext;
                            $targetDir = PUBLIC_PATH . '/images/profiles/';
                            if (!is_dir($targetDir)) {
                                mkdir($targetDir, 0755, true);
                            }
                            if (move_uploaded_file($file['tmp_name'], $targetDir . $targetFile)) {
                                $imageName = $targetFile;
                            }
                        }
                    }

                    $upd = $pdo->prepare("
                        UPDATE users SET
                            name = :name,
                            email = :email,
                            image = :image,
                            updated_at = NOW()
                        WHERE id = :id
                    ");
                    $upd->execute([
                        ':name'  => $name,
                        ':email' => $email,
                        ':image' => $imageName,
                        ':id'    => $currentId
                    ]);

                    $_SESSION['user']['name'] = $name;
                    $_SESSION['user']['email'] = $email;
                    $_SESSION['user']['image'] = $imageName;
                    $this->adminUser['name'] = $name;
                    $this->adminUser['email'] = $email;
                    $this->adminUser['image'] = $imageName;

                    $_SESSION['flash_success'] = 'Your profile details have been saved successfully.';
                    $_SESSION['flash_toast'] = [
                        'message' => 'Profile updated successfully!',
                        'icon'    => 'fa-user-check',
                        'type'    => 'success'
                    ];
                    header('Location: ' . url('admin-update-profile'));
                    exit;
                } catch (PDOException $e) {
                    error_log("Update profile error: " . $e->getMessage());
                    $_SESSION['flash_error'] = 'Database error updating profile: ' . $e->getMessage();
                    header('Location: ' . url('admin-update-profile'));
                    exit;
                }
            }
        }

        $this->view('pages/admin/update_profile', [
            'adminUser' => $this->adminUser,
            'pageTitle' => 'Update Profile'
        ]);
    }

    public function updatePassword() {
        $errorMessage = '';
        $successMessage = $_SESSION['flash_success'] ?? '';
        unset($_SESSION['flash_success']);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $oldPassword     = $_POST['old_password'] ?? '';
            $newPassword     = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';

            $pdo = Database::getConnection();
            $user = null;
            if ($pdo) {
                try {
                    $stmt = $pdo->prepare("SELECT password FROM users WHERE id = :id LIMIT 1");
                    $stmt->execute([':id' => $this->adminUser['id']]);
                    $user = $stmt->fetch();
                } catch (PDOException $e) {
                    error_log("Admin password fetch error: " . $e->getMessage());
                }
            }

            $errors = [];
            if (empty($oldPassword)) {
                $errors[] = 'Current password is required.';
            } elseif (!$user || !password_verify($oldPassword, $user['password'])) {
                $errors[] = 'Current password is incorrect. Please verify and try again.';
            }

            if (empty($newPassword)) {
                $errors[] = 'New password is required.';
            } elseif (strlen($newPassword) < 8 || strlen($newPassword) > 25) {
                $errors[] = 'New password must be between 8 and 25 characters long.';
            } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]/', $newPassword)) {
                $errors[] = 'New password must include uppercase, lowercase, number, and special character (@$!%*?&).';
            } elseif (empty($errors) && $user && password_verify($newPassword, $user['password'])) {
                $errors[] = 'New password cannot be the same as your current password.';
            }

            if (empty($confirmPassword)) {
                $errors[] = 'Please confirm your new password.';
            } elseif ($newPassword !== $confirmPassword) {
                $errors[] = 'New password and confirmation password do not match.';
            }

            if (!empty($errors)) {
                $errorMessage = implode('<br>', $errors);
            } else {
                if ($pdo) {
                    try {
                        $hashed = password_hash($newPassword, PASSWORD_BCRYPT);
                        $upd = $pdo->prepare("UPDATE users SET password = :password, updated_at = NOW() WHERE id = :id");
                        $upd->execute([
                            ':password' => $hashed,
                            ':id'       => $this->adminUser['id']
                        ]);
                        $_SESSION['flash_toast'] = [
                            'message' => 'Password updated successfully!',
                            'icon'    => 'fa-key',
                            'type'    => 'success'
                        ];
                        $_SESSION['flash_success'] = 'Administrator password has been successfully updated.';
                        header('Location: ' . url('admin-update-password'));
                        exit;
                    } catch (PDOException $e) {
                        $errorMessage = 'Database error updating password: ' . htmlspecialchars($e->getMessage());
                    }
                } else {
                    $errorMessage = 'Database connection error. Please try again.';
                }
            }
        }

        $this->view('pages/admin/update_password', [
            'adminUser'      => $this->adminUser,
            'errorMessage'   => $errorMessage,
            'successMessage' => $successMessage,
            'pageTitle'      => 'Update Password'
        ]);
    }

    public function discounts() {
        $pdo = Database::getConnection();
        $coupons = [];

        $pgParams = $this->parsePaginationParams(10);
        $perPage  = $pgParams['per_page'];
        $reqPage  = $pgParams['current_page'];

        $search = trim((string)($_GET['q'] ?? ''));
        $filter = strtolower(trim((string)($_GET['filter'] ?? 'all')));
        if (!in_array($filter, ['all', 'active', 'scheduled', 'inactive'], true)) {
            $filter = 'all';
        }

        $summary = [
            'total_all'     => 0,
            'active_all'    => 0,
            'scheduled_all' => 0,
        ];
        $pagination = $this->buildPaginationMeta($reqPage, $perPage, 0);

        if ($pdo) {
            try {
                // Global coupon summary across all campaigns
                $sumRow = $pdo->query("
                    SELECT
                        COUNT(*) AS total_all,
                        COALESCE(SUM(CASE WHEN is_active = 1 AND (expiry_date IS NULL OR expiry_date >= CURDATE()) THEN 1 ELSE 0 END), 0) AS active_all,
                        COALESCE(SUM(CASE WHEN is_active = 0 OR (expiry_date IS NOT NULL AND expiry_date < CURDATE()) THEN 1 ELSE 0 END), 0) AS scheduled_all
                    FROM coupons
                ")->fetch();

                if ($sumRow) {
                    $summary = [
                        'total_all'     => (int)$sumRow['total_all'],
                        'active_all'    => (int)$sumRow['active_all'],
                        'scheduled_all' => (int)$sumRow['scheduled_all'],
                    ];
                }

                $where = [];
                $params = [];

                if ($search !== '') {
                    $like = '%' . $search . '%';
                    $where[] = "(c.code LIKE :q1 OR c.title LIKE :q2 OR c.description LIKE :q3 OR cat.name LIKE :q4)";
                    $params[':q1'] = $like;
                    $params[':q2'] = $like;
                    $params[':q3'] = $like;
                    $params[':q4'] = $like;
                }

                if ($filter === 'active') {
                    $where[] = "(c.is_active = 1 AND (c.expiry_date IS NULL OR c.expiry_date >= CURDATE()))";
                } elseif ($filter === 'scheduled' || $filter === 'inactive') {
                    $where[] = "(c.is_active = 0 OR (c.expiry_date IS NOT NULL AND c.expiry_date < CURDATE()))";
                }

                $whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

                $countStmt = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM coupons c
                    LEFT JOIN categories cat ON c.applicable_category_id = cat.id
                    {$whereSql}
                ");
                $this->bindQueryParams($countStmt, $params);
                $countStmt->execute();
                $filteredTotal = (int)$countStmt->fetchColumn();

                $pagination = $this->buildPaginationMeta($reqPage, $perPage, $filteredTotal);

                $stmt = $pdo->prepare("
                    SELECT c.id, c.code, c.title, c.description, c.discount_type as discountType, c.discount_value as discountValue, 
                           c.minimum_order_value as minimumOrderValue, c.maximum_discount as maximumDiscount, 
                           c.applicable_category_id as applicableCategoryId,
                           COALESCE(cat.name, 'All Products') as applicableCategoryName,
                           c.expiry_date as expiryDate, c.is_active as isActive, c.used_count as usedCount,
                           c.usage_limit as usageLimit,
                           (SELECT COALESCE(SUM(cr.discount_amount), 0) FROM coupon_redemptions cr WHERE cr.coupon_id = c.id) AS totalDiscountGiven
                    FROM coupons c
                    LEFT JOIN categories cat ON c.applicable_category_id = cat.id
                    {$whereSql}
                    ORDER BY c.id ASC
                    LIMIT :limit OFFSET :offset
                ");
                $this->bindQueryParams($stmt, $params);
                $stmt->bindValue(':limit', $pagination['per_page'], PDO::PARAM_INT);
                $stmt->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
                $stmt->execute();
                $coupons = $stmt->fetchAll();
            } catch (PDOException $e) {
                error_log("Discounts query error: " . $e->getMessage());
            }
        }

        if ($summary['total_all'] === 0 && empty($coupons) && $search === '' && $filter === 'all') {
            $fallback = [
                ['id' => 1, 'code' => 'MEDI10', 'title' => '10% OFF', 'description' => 'Get 10% off on your order', 'discountType' => 'percentage', 'discountValue' => 10, 'minimumOrderValue' => 499, 'maximumDiscount' => 100, 'applicableCategoryId' => null, 'applicableCategoryName' => 'All Products', 'expiryDate' => '2028-12-31', 'usageLimit' => 100, 'usedCount' => 0, 'totalDiscountGiven' => 0, 'isActive' => 1],
                ['id' => 2, 'code' => 'MEDI20', 'title' => '20% OFF', 'description' => 'Get 20% off on your order', 'discountType' => 'percentage', 'discountValue' => 20, 'minimumOrderValue' => 999, 'maximumDiscount' => 300, 'applicableCategoryId' => null, 'applicableCategoryName' => 'All Products', 'expiryDate' => '2028-12-31', 'usageLimit' => 50, 'usedCount' => 0, 'totalDiscountGiven' => 0, 'isActive' => 1],
                ['id' => 3, 'code' => 'SAVE50', 'title' => '₹50 OFF', 'description' => 'Flat ₹50 off', 'discountType' => 'fixed', 'discountValue' => 50, 'minimumOrderValue' => 499, 'maximumDiscount' => null, 'applicableCategoryId' => null, 'applicableCategoryName' => 'All Products', 'expiryDate' => '2028-12-31', 'usageLimit' => 200, 'usedCount' => 0, 'totalDiscountGiven' => 0, 'isActive' => 1],
                ['id' => 4, 'code' => 'HEALTH15', 'title' => '15% OFF', 'description' => '15% off on healthcare', 'discountType' => 'percentage', 'discountValue' => 15, 'minimumOrderValue' => 799, 'maximumDiscount' => 200, 'applicableCategoryId' => null, 'applicableCategoryName' => 'All Products', 'expiryDate' => '2028-12-31', 'usageLimit' => 100, 'usedCount' => 0, 'totalDiscountGiven' => 0, 'isActive' => 1],
                ['id' => 5, 'code' => 'WELCOME100', 'title' => '₹100 OFF', 'description' => 'Welcome discount', 'discountType' => 'fixed', 'discountValue' => 100, 'minimumOrderValue' => 999, 'maximumDiscount' => null, 'applicableCategoryId' => null, 'applicableCategoryName' => 'All Products', 'expiryDate' => '2028-12-31', 'usageLimit' => 10, 'usedCount' => 0, 'totalDiscountGiven' => 0, 'isActive' => 1],
            ];
            $summary = ['total_all' => count($fallback), 'active_all' => count($fallback), 'scheduled_all' => 0];
            $pagination = $this->buildPaginationMeta($reqPage, $perPage, count($fallback));
            $coupons = array_slice($fallback, $pagination['offset'], $pagination['per_page']);
        }

        $this->view('pages/admin/discounts', [
            'coupons'    => $coupons,
            'summary'    => $summary,
            'filters'    => [
                'q'        => $search,
                'filter'   => $filter,
                'per_page' => $perPage,
            ],
            'pagination' => $pagination,
            'adminUser'  => $this->adminUser,
            'pageTitle'  => 'Manage Discounts'
        ]);
    }

    /**
     * Fetch active product categories for discount scoping forms
     */
    private function getCategoriesForDiscount(?PDO $pdo): array {
        if (!$pdo) {
            return [];
        }
        try {
            return $pdo->query("SELECT id, name FROM categories ORDER BY name ASC")->fetchAll() ?: [];
        } catch (PDOException $e) {
            error_log("getCategoriesForDiscount error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Parse and validate discount form payload
     *
     * @return array{ok: bool, data: array, error: string}
     */
    private function parseDiscountInput(): array {
        $code        = strtoupper(trim((string)($_POST['code'] ?? '')));
        $title       = trim((string)($_POST['title'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $type        = in_array($_POST['discountType'] ?? '', ['percentage', 'fixed'], true) ? $_POST['discountType'] : 'percentage';
        $val         = (float)($_POST['discountValue'] ?? 0);
        $minOrder    = max(0.0, (float)($_POST['minimumOrderValue'] ?? 0));
        $maxDiscRaw  = trim((string)($_POST['maximumDiscount'] ?? ''));
        $maxDisc     = ($type === 'percentage' && $maxDiscRaw !== '' && (float)$maxDiscRaw > 0) ? round((float)$maxDiscRaw, 2) : null;
        $catRaw      = trim((string)($_POST['applicableCategoryId'] ?? ''));
        $catId       = ($catRaw !== '' && (int)$catRaw > 0) ? (int)$catRaw : null;
        $limitRaw    = trim((string)($_POST['usageLimit'] ?? ''));
        $usageLimit  = ($limitRaw !== '' && (int)$limitRaw > 0) ? (int)$limitRaw : null;
        $expiry      = trim((string)($_POST['expiryDate'] ?? ''));
        $isActive    = isset($_POST['isActive']) ? 1 : 0;

        if (!preg_match('/^[A-Z0-9_-]{3,50}$/', $code)) {
            return ['ok' => false, 'data' => [], 'error' => 'Coupon code must be 3–50 characters (letters, numbers, - or _).'];
        }
        if ($title === '' || mb_strlen($title) > 150) {
            return ['ok' => false, 'data' => [], 'error' => 'Please enter a valid discount title (up to 150 characters).'];
        }
        if ($val <= 0) {
            return ['ok' => false, 'data' => [], 'error' => 'Discount value must be greater than zero.'];
        }
        if ($type === 'percentage' && $val > 100) {
            return ['ok' => false, 'data' => [], 'error' => 'Percentage discount cannot exceed 100%.'];
        }
        if ($expiry === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiry)) {
            return ['ok' => false, 'data' => [], 'error' => 'Please enter a valid expiry date (YYYY-MM-DD).'];
        }
        if ($description === '') {
            $description = $title . ' - ' . ($type === 'percentage' ? $val . '% off' : '₹' . number_format($val, 2) . ' off');
        }

        return [
            'ok'    => true,
            'error' => '',
            'data'  => [
                'code'                   => $code,
                'title'                  => $title,
                'description'            => mb_substr($description, 0, 255),
                'discount_type'          => $type,
                'discount_value'         => round($val, 2),
                'minimum_order_value'    => round($minOrder, 2),
                'maximum_discount'       => $maxDisc,
                'applicable_category_id' => $catId,
                'usage_limit'            => $usageLimit,
                'expiry_date'            => $expiry,
                'is_active'              => $isActive,
            ]
        ];
    }

    public function addDiscount() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $pdo = Database::getConnection();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $parsed = $this->parseDiscountInput();
            if (!$parsed['ok']) {
                $_SESSION['discount_old'] = $_POST;
                $_SESSION['flash_error'] = $parsed['error'];
                header('Location: ' . url('admin-add-discount'));
                exit;
            }

            $d = $parsed['data'];
            if (!$pdo) {
                $_SESSION['flash_error'] = 'Database connection unavailable.';
                header('Location: ' . url('admin-add-discount'));
                exit;
            }

            try {
                $dup = $pdo->prepare("SELECT id FROM coupons WHERE UPPER(code) = :code LIMIT 1");
                $dup->execute([':code' => $d['code']]);
                if ($dup->fetch()) {
                    $_SESSION['discount_old'] = $_POST;
                    $_SESSION['flash_error'] = "Coupon code '{$d['code']}' already exists. Please use a different code.";
                    header('Location: ' . url('admin-add-discount'));
                    exit;
                }

                $stmt = $pdo->prepare("
                    INSERT INTO coupons (
                        code, title, description, discount_type, discount_value,
                        minimum_order_value, maximum_discount, applicable_category_id,
                        usage_limit, expiry_date, is_active
                    ) VALUES (
                        :code, :title, :desc, :dtype, :dval,
                        :minord, :maxdisc, :catid,
                        :ulimit, :expiry, :active
                    )
                ");
                $stmt->execute([
                    ':code'    => $d['code'],
                    ':title'   => $d['title'],
                    ':desc'    => $d['description'],
                    ':dtype'   => $d['discount_type'],
                    ':dval'    => $d['discount_value'],
                    ':minord'  => $d['minimum_order_value'],
                    ':maxdisc' => $d['maximum_discount'],
                    ':catid'   => $d['applicable_category_id'],
                    ':ulimit'  => $d['usage_limit'],
                    ':expiry'  => $d['expiry_date'],
                    ':active'  => $d['is_active'],
                ]);
                $_SESSION['flash_success'] = "Discount '{$d['code']}' created successfully!";
                header('Location: ' . url('admin-discounts'));
                exit;
            } catch (PDOException $e) {
                $_SESSION['discount_old'] = $_POST;
                $_SESSION['flash_error'] = "Could not create discount: " . $e->getMessage();
                header('Location: ' . url('admin-add-discount'));
                exit;
            }
        }

        $oldInput = $_SESSION['discount_old'] ?? [];
        unset($_SESSION['discount_old']);

        $this->view('pages/admin/add_discount', [
            'categories' => $this->getCategoriesForDiscount($pdo),
            'oldInput'   => $oldInput,
            'adminUser'  => $this->adminUser,
            'pageTitle'  => 'Add Discount'
        ]);
    }

    public function editDiscount() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $id = (int)($_GET['id'] ?? 0);
        $pdo = Database::getConnection();

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $id > 0) {
            $parsed = $this->parseDiscountInput();
            if (!$parsed['ok']) {
                $_SESSION['flash_error'] = $parsed['error'];
                header('Location: ' . url('admin-edit-discount') . '&id=' . $id);
                exit;
            }

            if (!$pdo) {
                $_SESSION['flash_error'] = 'Database connection unavailable.';
                header('Location: ' . url('admin-edit-discount') . '&id=' . $id);
                exit;
            }

            $d = $parsed['data'];
            try {
                $dup = $pdo->prepare("SELECT id FROM coupons WHERE UPPER(code) = :code AND id != :id LIMIT 1");
                $dup->execute([':code' => $d['code'], ':id' => $id]);
                if ($dup->fetch()) {
                    $_SESSION['flash_error'] = "Another coupon already uses code '{$d['code']}'.";
                    header('Location: ' . url('admin-edit-discount') . '&id=' . $id);
                    exit;
                }

                $stmt = $pdo->prepare("
                    UPDATE coupons SET
                        code = :code,
                        title = :title,
                        description = :desc,
                        discount_type = :dtype,
                        discount_value = :dval,
                        minimum_order_value = :minord,
                        maximum_discount = :maxdisc,
                        applicable_category_id = :catid,
                        usage_limit = :ulimit,
                        expiry_date = :expiry,
                        is_active = :active,
                        updated_at = NOW()
                    WHERE id = :id
                ");
                $stmt->execute([
                    ':code'    => $d['code'],
                    ':title'   => $d['title'],
                    ':desc'    => $d['description'],
                    ':dtype'   => $d['discount_type'],
                    ':dval'    => $d['discount_value'],
                    ':minord'  => $d['minimum_order_value'],
                    ':maxdisc' => $d['maximum_discount'],
                    ':catid'   => $d['applicable_category_id'],
                    ':ulimit'  => $d['usage_limit'],
                    ':expiry'  => $d['expiry_date'],
                    ':active'  => $d['is_active'],
                    ':id'      => $id,
                ]);
                $_SESSION['flash_success'] = "Discount '{$d['code']}' updated successfully!";
                header('Location: ' . url('admin-discounts'));
                exit;
            } catch (PDOException $e) {
                $_SESSION['flash_error'] = "Could not update discount: " . $e->getMessage();
                header('Location: ' . url('admin-edit-discount') . '&id=' . $id);
                exit;
            }
        }

        $coupon = null;
        if ($pdo && $id > 0) {
            $stmt = $pdo->prepare("
                SELECT id, code, title, description, discount_type as discountType, discount_value as discountValue, 
                       minimum_order_value as minimumOrderValue, maximum_discount as maximumDiscount, 
                       applicable_category_id as applicableCategoryId,
                       expiry_date as expiryDate, is_active as isActive, used_count as usedCount,
                       usage_limit as usageLimit
                FROM coupons WHERE id = :id
            ");
            $stmt->execute([':id' => $id]);
            $coupon = $stmt->fetch();
        }

        if (!$coupon) {
            $_SESSION['flash_error'] = 'Discount coupon not found.';
            header('Location: ' . url('admin-discounts'));
            exit;
        }
        $this->view('pages/admin/edit_discount', [
            'coupon'     => $coupon,
            'categories' => $this->getCategoriesForDiscount($pdo),
            'adminUser'  => $this->adminUser,
            'pageTitle'  => 'Edit Discount'
        ]);
    }

    /**
     * Universal status toggler & soft-delete handler for Users, Products, and Coupons
     */
    public function toggleStatus() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $type   = $_REQUEST['type'] ?? '';
        $id     = (int)($_REQUEST['id'] ?? 0);
        $action = $_REQUEST['action'] ?? 'toggle'; // toggle, deactivate, activate
        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || isset($_GET['ajax']);

        $pdo = Database::getConnection();
        if (!$pdo || $id <= 0) {
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'Invalid request or database connection error.']);
                exit;
            }
            header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? url('admin')));
            exit;
        }

        $newStatus = 1;
        $message = '';

        if ($type === 'user') {
            $stmt = $pdo->prepare("SELECT id, is_active, status, name, role FROM users WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $id]);
            $user = $stmt->fetch();
            if (!$user) {
                $errMsg = 'User not found.';
                if ($isAjax) {
                    http_response_code(404);
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => $errMsg]);
                    exit;
                }
                $_SESSION['flash_error'] = $errMsg;
                header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? url('admin-users')));
                exit;
            }

            if ($action === 'deactivate') {
                $newStatus = 0;
            } elseif ($action === 'activate') {
                $newStatus = 1;
            } else {
                $newStatus = ((int)$user['is_active'] === 1) ? 0 : 1;
            }

            $perm = $this->canManageTargetAccountStatus(
                (string)($this->adminUser['role'] ?? ''),
                (string)($user['role'] ?? 'customer'),
                $newStatus
            );
            if (!$perm['allowed']) {
                if ($isAjax) {
                    http_response_code(403);
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => $perm['reason']]);
                    exit;
                }
                $_SESSION['flash_error'] = $perm['reason'];
                header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? url('admin-users')));
                exit;
            }

            $statusEnum = $newStatus ? 'active' : 'inactive';
            $upd = $pdo->prepare("UPDATE users SET is_active = :active, status = :status, updated_at = NOW() WHERE id = :id");
            $upd->execute([':active' => $newStatus, ':status' => $statusEnum, ':id' => $id]);
            $message = "User '{$user['name']}' is now " . ($newStatus ? 'Active' : 'Inactive') . '.';
        } elseif ($type === 'product') {
            $stmt = $pdo->prepare("SELECT is_active, name FROM products WHERE id = :id");
            $stmt->execute([':id' => $id]);
            $prod = $stmt->fetch();
            if ($prod) {
                if ($action === 'deactivate') {
                    $newStatus = 0;
                } elseif ($action === 'activate') {
                    $newStatus = 1;
                } else {
                    $newStatus = ((int)$prod['is_active'] === 1) ? 0 : 1;
                }
                $upd = $pdo->prepare("UPDATE products SET is_active = :active, updated_at = NOW() WHERE id = :id");
                $upd->execute([':active' => $newStatus, ':id' => $id]);
                $message = "Product '{$prod['name']}' is now " . ($newStatus ? 'Active' : 'Inactive') . '.';
            }
        } elseif ($type === 'discount' || $type === 'coupon') {
            $stmt = $pdo->prepare("SELECT is_active, code FROM coupons WHERE id = :id");
            $stmt->execute([':id' => $id]);
            $coup = $stmt->fetch();
            if ($coup) {
                if ($action === 'deactivate') {
                    $newStatus = 0;
                } elseif ($action === 'activate') {
                    $newStatus = 1;
                } else {
                    $newStatus = ((int)$coup['is_active'] === 1) ? 0 : 1;
                }
                $upd = $pdo->prepare("UPDATE coupons SET is_active = :active, updated_at = NOW() WHERE id = :id");
                $upd->execute([':active' => $newStatus, ':id' => $id]);
                $message = "Discount '{$coup['code']}' is now " . ($newStatus ? 'Active' : 'Inactive') . '.';
            }
        }

        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode([
                'success'   => true, 
                'is_active' => $newStatus, 
                'status'    => $newStatus ? 'active' : 'inactive',
                'message'   => $message
            ]);
            exit;
        }

        $_SESSION['flash_success'] = $message;
        header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? url('admin')));
        exit;
    }

    /**
     * Support & Contact Messages Inbox
     */
    public function messages() {
        require_once APP_PATH . '/controllers/ContactController.php';
        $pdo = Database::getConnection();
        $messages = [];

        $pgParams = $this->parsePaginationParams(10);
        $perPage  = $pgParams['per_page'];
        $reqPage  = $pgParams['current_page'];

        $search       = trim((string)($_GET['q'] ?? ''));
        $statusFilter = strtolower(trim((string)($_GET['status'] ?? 'all')));
        if (!in_array($statusFilter, ['all', 'unread', 'read', 'replied', 'closed'], true)) {
            $statusFilter = 'all';
        }

        $summary = [
            'total_all'   => 0,
            'unread_all'  => 0,
            'read_all'    => 0,
            'replied_all' => 0,
            'closed_all'  => 0,
        ];
        $pagination = $this->buildPaginationMeta($reqPage, $perPage, 0);

        if ($pdo) {
            try {
                ContactController::ensureSchemaColumns($pdo);

                $sumRow = $pdo->query("
                    SELECT
                        COUNT(*) AS total_all,
                        COALESCE(SUM(CASE WHEN status = 'unread'  THEN 1 ELSE 0 END), 0) AS unread_all,
                        COALESCE(SUM(CASE WHEN status = 'read'    THEN 1 ELSE 0 END), 0) AS read_all,
                        COALESCE(SUM(CASE WHEN status = 'replied' THEN 1 ELSE 0 END), 0) AS replied_all,
                        COALESCE(SUM(CASE WHEN status = 'closed'  THEN 1 ELSE 0 END), 0) AS closed_all
                    FROM contact_messages
                ")->fetch();

                if ($sumRow) {
                    $summary = [
                        'total_all'   => (int)$sumRow['total_all'],
                        'unread_all'  => (int)$sumRow['unread_all'],
                        'read_all'    => (int)$sumRow['read_all'],
                        'replied_all' => (int)$sumRow['replied_all'],
                        'closed_all'  => (int)$sumRow['closed_all'],
                    ];
                }

                $where = [];
                $params = [];

                if ($search !== '') {
                    $like = '%' . $search . '%';
                    $where[] = "(m.name LIKE :q1 OR m.email LIKE :q2 OR COALESCE(m.phone, '') LIKE :q3 OR COALESCE(m.subject, '') LIKE :q4 OR m.message LIKE :q5)";
                    $params[':q1'] = $like;
                    $params[':q2'] = $like;
                    $params[':q3'] = $like;
                    $params[':q4'] = $like;
                    $params[':q5'] = $like;
                }

                if ($statusFilter !== 'all') {
                    $where[] = "m.status = :status";
                    $params[':status'] = $statusFilter;
                }

                $whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

                $countStmt = $pdo->prepare("SELECT COUNT(*) FROM contact_messages m {$whereSql}");
                $this->bindQueryParams($countStmt, $params);
                $countStmt->execute();
                $filteredTotal = (int)$countStmt->fetchColumn();

                $pagination = $this->buildPaginationMeta($reqPage, $perPage, $filteredTotal);

                $stmt = $pdo->prepare("
                    SELECT m.*, u.name AS replied_by_name
                    FROM contact_messages m
                    LEFT JOIN users u ON m.replied_by = u.id
                    {$whereSql}
                    ORDER BY (m.status = 'unread') DESC, m.id DESC
                    LIMIT :limit OFFSET :offset
                ");
                $this->bindQueryParams($stmt, $params);
                $stmt->bindValue(':limit', $pagination['per_page'], PDO::PARAM_INT);
                $stmt->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
                $stmt->execute();
                $messages = $stmt->fetchAll() ?: [];
            } catch (PDOException $e) {
                error_log("AdminController messages error: " . $e->getMessage());
            }
        }

        $this->view('pages/admin/messages', [
            'messages'   => $messages,
            'summary'    => $summary,
            'filters'    => [
                'q'        => $search,
                'status'   => $statusFilter,
                'per_page' => $perPage,
            ],
            'pagination' => $pagination,
            'adminUser'  => $this->adminUser,
            'pageTitle'  => 'Support Messages'
        ]);
    }

    /**
     * Single Contact Message Detail + Auto-Mark Read + Reply Form
     */
    public function messageDetail() {
        require_once APP_PATH . '/controllers/ContactController.php';
        $pdo = Database::getConnection();
        $id  = (int)($_GET['id'] ?? 0);

        $msg = null;
        $registeredUser = null;

        if ($pdo && $id > 0) {
            try {
                ContactController::ensureSchemaColumns($pdo);

                $stmt = $pdo->prepare("
                    SELECT m.*, u.name AS replied_by_name
                    FROM contact_messages m
                    LEFT JOIN users u ON m.replied_by = u.id
                    WHERE m.id = :id
                    LIMIT 1
                ");
                $stmt->execute([':id' => $id]);
                $msg = $stmt->fetch();

                if ($msg) {
                    if (($msg['status'] ?? '') === 'unread') {
                        $pdo->prepare("UPDATE contact_messages SET status = 'read', updated_at = NOW() WHERE id = :id")
                            ->execute([':id' => $id]);
                        $msg['status'] = 'read';
                    }

                    $uStmt = $pdo->prepare("SELECT id, name, username, email, role, image FROM users WHERE LOWER(email) = LOWER(:email) LIMIT 1");
                    $uStmt->execute([':email' => $msg['email']]);
                    $registeredUser = $uStmt->fetch() ?: null;
                }
            } catch (PDOException $e) {
                error_log("AdminController messageDetail error: " . $e->getMessage());
            }
        }

        if (!$msg) {
            $_SESSION['flash_error'] = 'Support message not found.';
            header('Location: ' . url('admin-messages'));
            exit;
        }

        $ticketRef = 'MSG-' . str_pad((string)$msg['id'], 4, '0', STR_PAD_LEFT);

        $this->view('pages/admin/message_detail', [
            'messageItem'    => $msg,
            'registeredUser' => $registeredUser,
            'ticketRef'      => $ticketRef,
            'adminUser'      => $this->adminUser,
            'pageTitle'      => 'Inquiry #' . $ticketRef
        ]);
    }

    /**
     * Update contact message status or send + store an admin reply.
     */
    public function updateMessageStatus() {
        require_once APP_PATH . '/controllers/ContactController.php';
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $id       = (int)($_REQUEST['message_id'] ?? $_REQUEST['id'] ?? 0);
        $action   = strtolower(trim((string)($_REQUEST['action'] ?? '')));
        $returnTo = strtolower(trim((string)($_REQUEST['return_to'] ?? '')));
        $isAjax   = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || isset($_GET['ajax']);

        $redirectUrl = ($returnTo === 'detail' && $id > 0)
            ? (url('admin-message-detail') . '&id=' . $id)
            : url('admin-messages');

        $pdo = Database::getConnection();
        if (!$pdo || $id <= 0) {
            if ($isAjax) {
                http_response_code(400);
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'Invalid support message request.']);
                exit;
            }
            $_SESSION['flash_error'] = 'Invalid support message request.';
            header('Location: ' . url('admin-messages'));
            exit;
        }

        try {
            ContactController::ensureSchemaColumns($pdo);

            $stmt = $pdo->prepare("SELECT * FROM contact_messages WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $id]);
            $msgRow = $stmt->fetch();

            if (!$msgRow) {
                if ($isAjax) {
                    http_response_code(404);
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => 'Message not found.']);
                    exit;
                }
                $_SESSION['flash_error'] = 'Support message not found.';
                header('Location: ' . url('admin-messages'));
                exit;
            }

            $ticketRef = 'MSG-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT);
            $newStatus = $msgRow['status'];
            $flashMsg  = '';

            if ($action === 'reply') {
                $replyText = trim((string)($_POST['reply_message'] ?? ''));
                if (mb_strlen($replyText) < 3 || mb_strlen($replyText) > 3000) {
                    $_SESSION['flash_error'] = 'Reply message must be between 3 and 3000 characters.';
                    header('Location: ' . url('admin-message-detail') . '&id=' . $id);
                    exit;
                }

                $adminId = (int)($this->adminUser['id'] ?? 0);
                $upd = $pdo->prepare("
                    UPDATE contact_messages
                    SET status = 'replied',
                        admin_reply = :reply,
                        replied_by = :aid,
                        replied_at = NOW(),
                        updated_at = NOW()
                    WHERE id = :id
                ");
                $upd->execute([
                    ':reply' => $replyText,
                    ':aid'   => $adminId > 0 ? $adminId : null,
                    ':id'    => $id,
                ]);
                $newStatus = 'replied';

                $mailSent = false;
                if (function_exists('sendEmail') && defined('SMTP_USERNAME') && SMTP_USERNAME !== '' && defined('SMTP_PASSWORD') && SMTP_PASSWORD !== '') {
                    $safeCustomer = htmlspecialchars((string)$msgRow['name']);
                    $safeSubject  = htmlspecialchars((string)($msgRow['subject'] ?: 'Your MediMax Inquiry'));
                    $safeReply    = nl2br(htmlspecialchars($replyText));
                    $safeOrig     = nl2br(htmlspecialchars((string)$msgRow['message']));
                    $staffName    = htmlspecialchars((string)($this->adminUser['name'] ?? 'MediMax Pharmacist'));
                    $mailSubject  = "Re: " . ($msgRow['subject'] ?: 'Your MediMax Inquiry') . " [{$ticketRef}]";
                    $mailBody = "
                        <div style='font-family:Arial,sans-serif;max-width:580px;margin:0 auto;color:#10293C;'>
                          <h2 style='color:#26547C;margin-bottom:8px;'>Reply from MediMax Pharmacy ({$ticketRef})</h2>
                          <p>Hi {$safeCustomer},</p>
                          <div style='background:#E4F3EC;border:1px solid #B7DEC9;border-radius:8px;padding:14px 16px;margin:14px 0;'>
                            {$safeReply}
                          </div>
                          <p style='font-size:13px;color:#475569;margin-bottom:14px;'>Answered by <strong>{$staffName}</strong> &middot; MediMax Licensed Chemist</p>
                          <div style='background:#F8FAFC;border-left:3px solid #CBD5E1;padding:10px 14px;font-size:12px;color:#64748B;'>
                            <strong>Your original inquiry ({$safeSubject}):</strong><br>{$safeOrig}
                          </div>
                        </div>
                    ";
                    $mailSent = @sendEmail((string)$msgRow['email'], $mailSubject, $mailBody);
                }

                $flashMsg = $mailSent
                    ? "Reply saved and emailed to {$msgRow['email']} (#{$ticketRef})."
                    : "Reply saved to #{$ticketRef}. (Email notification skipped — verify SMTP credentials in .env if needed.)";
                $_SESSION['flash_success'] = $flashMsg;
                header('Location: ' . url('admin-message-detail') . '&id=' . $id);
                exit;
            }

            $statusMap = [
                'mark_read'   => 'read',
                'read'        => 'read',
                'mark_unread' => 'unread',
                'unread'      => 'unread',
                'mark_closed' => 'closed',
                'close'       => 'closed',
                'reopen'      => !empty($msgRow['admin_reply']) ? 'replied' : 'read',
            ];

            if (!isset($statusMap[$action])) {
                if ($isAjax) {
                    http_response_code(400);
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => 'Unknown status action.']);
                    exit;
                }
                $_SESSION['flash_error'] = 'Unknown status action.';
                header('Location: ' . $redirectUrl);
                exit;
            }

            $newStatus = $statusMap[$action];
            $pdo->prepare("UPDATE contact_messages SET status = :status, updated_at = NOW() WHERE id = :id")
                ->execute([':status' => $newStatus, ':id' => $id]);

            $flashMsg = "Inquiry #{$ticketRef} marked as " . ucfirst($newStatus) . '.';

            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => true,
                    'status'  => $newStatus,
                    'message' => $flashMsg,
                ]);
                exit;
            }

            $_SESSION['flash_success'] = $flashMsg;
            header('Location: ' . $redirectUrl);
            exit;
        } catch (PDOException $e) {
            error_log("AdminController updateMessageStatus error: " . $e->getMessage());
            if ($isAjax) {
                http_response_code(500);
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'Database error updating message.']);
                exit;
            }
            $_SESSION['flash_error'] = 'Database error updating support message.';
            header('Location: ' . $redirectUrl);
            exit;
        }
    }
}
