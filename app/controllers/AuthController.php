<?php
/**
 * MediMax - Authentication Controller
 * 
 * Handles user registration, login authentication, and session termination.
 */
class AuthController extends Controller {

    /**
     * Display login form or process login authentication
     */
    public function login() {
        // If user is already authenticated, redirect them away from the login page
        if (!empty($_SESSION['user'])) {
            if (in_array($_SESSION['user']['role'] ?? '', ['admin', 'owner'])) {
                header('Location: ' . url('admin'));
            } else {
                header('Location: ' . url());
            }
            exit;
        }

        $errorMessage = $_SESSION['flash_error'] ?? '';
        unset($_SESSION['flash_error']);
        $errorField = '';
        $successMessage = $_SESSION['flash_success'] ?? ($_SESSION['flash_toast']['message'] ?? '');
        unset($_SESSION['flash_success'], $_SESSION['flash_toast']);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $identifier = trim($_POST['identifier'] ?? '');
            $password = $_POST['password'] ?? '';

            if (empty($identifier) || empty($password)) {
                $errorMessage = 'Please provide both your username or email and password.';
                $errorField = empty($identifier) ? 'identifier' : 'password';
            } else {
                $pdo = Database::getConnection();
                if (!$pdo) {
                    $errorMessage = 'Could not connect to database. Please make sure MySQL is running in XAMPP.';
                } else {
                    try {
                        // Look up by unique email OR unique username
                        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = :id1 OR username = :id2 LIMIT 1");
                        $stmt->execute([
                            ':id1' => $identifier,
                            ':id2' => $identifier
                        ]);
                        $user = $stmt->fetch();

                        if (!$user) {
                            $errorMessage = 'No account found with this email or username. Please check your credentials or create a new account.';
                            $errorField = 'identifier';
                        } elseif (!password_verify($password, $user['password'])) {
                            $errorMessage = 'Incorrect password. Please verify your password and try again.';
                            $errorField = 'password';
                        } elseif ($user['status'] !== 'active' || (isset($user['is_active']) && (int)$user['is_active'] === 0)) {
                            $errorField = 'identifier';
                            if (!empty($user['token'])) {
                                $errorMessage = 'Your account is inactive. Please check your email for the activation link to activate your account.';
                            } else {
                                $errorMessage = 'Your account is currently inactive. Please contact support or an administrator to reactivate your account.';
                            }
                        } else {
                            // User exists, password is valid, account is active
                            $_SESSION['user'] = [
                                'id'       => (int)$user['id'],
                                'username' => $user['username'] ?? '',
                                'name'     => $user['name'] ?? null,
                                'email'    => $user['email'],
                                'role'     => $user['role'],
                                'image'    => $user['image'],
                                'phone'    => $user['phone'] ?? ''
                            ];

                            // Migrate guest wishlist and cart items to database account
                            WishlistController::syncSessionWishlistToDb((int)$user['id']);
                            CartController::syncSessionCartToDb((int)$user['id']);

                            // Regenerate session ID for security and fresh authenticated session
                            session_regenerate_id(true);

                            $greetName = !empty($user['name']) ? $user['name'] : ($user['username'] ?? 'User');
                            $_SESSION['flash_success'] = 'Welcome back, ' . htmlspecialchars($greetName) . '!';

                            // Redirect to admin console if admin/owner, else storefront home
                            if (in_array($user['role'], ['admin', 'owner'])) {
                                header('Location: ' . url('admin'));
                            } else {
                                header('Location: ' . url());
                            }
                            exit;
                        }
                    } catch (PDOException $e) {
                        error_log("Login error: " . $e->getMessage());
                        $errorMessage = 'A database error occurred during sign in. Please try again.';
                    }
                }
            }
        }

        $this->view('pages/login', [
            'pageTitle'      => 'Login - MediMax.com',
            'errorMessage'   => $errorMessage,
            'errorField'     => $errorField,
            'successMessage' => $successMessage,
            'old'            => ['identifier' => $_POST['identifier'] ?? '']
        ]);
    }

    /**
     * Ensure OTP and rate-limit tables exist defensively (matching MCA_2026)
     */
    private function ensurePasswordResetTables(PDO $pdo): void {
        try {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS password_reset_otps (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    email VARCHAR(180) NOT NULL,
                    otp VARCHAR(10) NOT NULL,
                    expires_at DATETIME NOT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_email (email),
                    INDEX idx_expires (expires_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            ");
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS password_reset_attempts (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    email VARCHAR(180) NOT NULL,
                    ip_address VARCHAR(45) NULL DEFAULT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_email_time (email, created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            ");
        } catch (PDOException $e) {
            error_log("Password reset table ensure error: " . $e->getMessage());
        }
    }

    /**
     * Lightly mask an email address for UI display (e.g. vi***@medimax.com)
     */
    private function maskEmailAddress(string $email): string {
        $parts = explode('@', $email, 2);
        if (count($parts) !== 2) {
            return $email;
        }
        $local = $parts[0];
        $domain = $parts[1];
        $visible = min(2, strlen($local));
        $maskedLocal = substr($local, 0, $visible) . str_repeat('*', max(3, strlen($local) - $visible));
        return $maskedLocal . '@' . $domain;
    }

    /**
     * Generate, rate-limit, store, and email a 6-digit OTP valid for 2 minutes (matching MCA_2026)
     *
     * @return array{ok: bool, error: string, max_attempts: int}
     */
    private function dispatchPasswordResetOtp(PDO $pdo, array $user, bool $isResend = false): array {
        $maxAttempts = 5;
        $email = $user['email'];
        $displayName = !empty($user['name']) ? $user['name'] : ($user['username'] ?? 'Customer');

        // 1. Check 24-hour rate limit
        $attStmt = $pdo->prepare(
            "SELECT COUNT(*) AS c FROM password_reset_attempts WHERE email = :email AND created_at >= NOW() - INTERVAL 24 HOUR"
        );
        $attStmt->execute([':email' => $email]);
        $attemptsCount = (int)($attStmt->fetchColumn() ?? 0);

        if ($attemptsCount >= $maxAttempts) {
            return [
                'ok'           => false,
                'error'        => "You have reached the maximum allowed OTP requests ({$maxAttempts} attempts per 24 hours). Please try again after 24 hours.",
                'max_attempts' => $maxAttempts,
            ];
        }

        // 2. Generate 6-digit numeric OTP and 2-minute expiration
        $otp = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);

        // Clean previous OTPs for this email and save new one valid for exactly 2 minutes
        $delStmt = $pdo->prepare("DELETE FROM password_reset_otps WHERE email = :email");
        $delStmt->execute([':email' => $email]);

        $insOtpStmt = $pdo->prepare(
            "INSERT INTO password_reset_otps (email, otp, expires_at, created_at) VALUES (:email, :otp, NOW() + INTERVAL 2 MINUTE, NOW())"
        );
        $insOtpStmt->execute([
            ':email' => $email,
            ':otp'   => $otp,
        ]);

        // Record attempt for 24-hour limit
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        $insAttStmt = $pdo->prepare(
            "INSERT INTO password_reset_attempts (email, ip_address, created_at) VALUES (:email, :ip, NOW())"
        );
        $insAttStmt->execute([
            ':email' => $email,
            ':ip'    => $ip,
        ]);

        // 3. Send email via PHPMailer
        $appName = env('APP_NAME', 'MediMax');
        $subject = $isResend
            ? "Your New {$appName} Password Reset OTP"
            : "Your {$appName} Password Reset OTP";
        $introLine = $isResend
            ? "Here is your new One-Time Password (OTP) to reset your password:"
            : "We received a request to reset your password. Use the One-Time Password (OTP) below to proceed:";

        $body = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 24px; border: 1px solid #e2e8f0; border-radius: 10px; background-color: #ffffff;'>
                <h2 style='color: #26547C; margin-top: 0;'>{$appName} Password Reset</h2>
                <p style='color: #4a5568; font-size: 15px;'>Hello " . htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8') . ",</p>
                <p style='color: #4a5568; font-size: 15px;'>{$introLine}</p>
                <div style='text-align: center; margin: 30px 0;'>
                    <div style='display: inline-block; background-color: #f2f8f9; border: 2px dashed #2C7A80; padding: 14px 32px; font-size: 32px; font-weight: bold; letter-spacing: 8px; color: #26547C; border-radius: 10px;'>
                        {$otp}
                    </div>
                </div>
                <p style='color: #b4342b; font-size: 14px; font-weight: bold; text-align: center; margin-bottom: 24px;'>
                    <span style='font-size: 18px;'>&#9201;</span> This OTP is valid for exactly 2 minutes only.
                </p>
                <p style='color: #718096; font-size: 13px; line-height: 1.5;'>
                    If you did not request this password reset, please ignore this email. Your current password remains unchanged.
                </p>
                <hr style='border: none; border-top: 1px solid #e2e8f0; margin: 24px 0;'>
                <p style='color: #a0aec0; font-size: 12px; margin: 0;'>
                    Note: A maximum of {$maxAttempts} OTP requests are allowed every 24 hours.
                </p>
            </div>
        ";

        $mailSent = sendEmail($email, $subject, $body);
        if (!$mailSent) {
            $err = getMailError();
            error_log("Forgot password OTP mail error for {$email}: " . $err);
            $isPlaceholder = empty(SMTP_PASSWORD) || str_contains(SMTP_USERNAME, 'your_email') || str_contains(SMTP_PASSWORD, 'your_16_digit');
            return [
                'ok'           => false,
                'error'        => $isPlaceholder
                    ? 'Email service is not configured yet. Please set valid SMTP_USERNAME and SMTP_PASSWORD in your .env file.'
                    : 'Unable to send OTP email right now. Please verify your SMTP configuration and try again.',
                'max_attempts' => $maxAttempts,
            ];
        }

        return [
            'ok'           => true,
            'error'        => '',
            'max_attempts' => $maxAttempts,
        ];
    }

    /**
     * AJAX endpoint: Check if username or email exists and is active for Forgot Password
     */
    public function checkForgotAccount() {
        header('Content-Type: application/json; charset=UTF-8');
        $identifier = trim((string)($_REQUEST['identifier'] ?? $_REQUEST['email'] ?? ''));

        if ($identifier === '') {
            echo json_encode([
                'exists'  => false,
                'active'  => false,
                'message' => 'Please enter your username or email address.'
            ]);
            exit;
        }

        $pdo = Database::getConnection();
        if (!$pdo) {
            echo json_encode([
                'exists'  => false,
                'active'  => false,
                'message' => 'Database connection error.'
            ]);
            exit;
        }

        try {
            $stmt = $pdo->prepare("SELECT id, username, email, status, is_active, token FROM users WHERE email = :id1 OR username = :id2 LIMIT 1");
            $stmt->execute([':id1' => $identifier, ':id2' => $identifier]);
            $user = $stmt->fetch();

            if (!$user) {
                echo json_encode([
                    'exists'  => false,
                    'active'  => false,
                    'message' => 'No account found with this username or email address.'
                ]);
                exit;
            }

            $isActive = (strtolower((string)($user['status'] ?? '')) === 'active') && (!isset($user['is_active']) || (int)$user['is_active'] === 1);
            if (!$isActive) {
                $msg = !empty($user['token'])
                    ? 'Your account is inactive. Please activate your account via the activation link sent to your email.'
                    : 'Your account is inactive. Please contact support or an administrator to reactivate it.';
                echo json_encode([
                    'exists'  => true,
                    'active'  => false,
                    'message' => $msg
                ]);
                exit;
            }

            echo json_encode([
                'exists'  => true,
                'active'  => true,
                'message' => 'Active account found (' . $this->maskEmailAddress($user['email']) . '). Ready to send OTP.'
            ]);
        } catch (Exception $e) {
            echo json_encode([
                'exists'  => false,
                'active'  => false,
                'message' => 'Unable to verify account right now.'
            ]);
        }
        exit;
    }

    /**
     * Step 1: Forgot Password — Check user existence & active status, send 6-digit OTP email (matching MCA_2026)
     */
    public function forgotPassword() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (!empty($_SESSION['user'])) {
            header('Location: ' . url());
            exit;
        }

        $errorMessage = '';
        $identifier   = trim((string)($_POST['identifier'] ?? $_GET['email'] ?? ''));
        $maxAttempts  = 5;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if ($identifier === '') {
                $errorMessage = 'Please enter your registered username or email address.';
            } else {
                $pdo = Database::getConnection();
                if (!$pdo) {
                    $errorMessage = 'Could not connect to database. Please make sure MySQL is running in XAMPP.';
                } else {
                    try {
                        $this->ensurePasswordResetTables($pdo);

                        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = :id1 OR username = :id2 LIMIT 1");
                        $stmt->execute([
                            ':id1' => $identifier,
                            ':id2' => $identifier,
                        ]);
                        $user = $stmt->fetch();

                        if (!$user) {
                            $errorMessage = 'No account found with this username or email address.';
                        } elseif (strtolower((string)($user['status'] ?? '')) !== 'active' || (isset($user['is_active']) && (int)$user['is_active'] === 0)) {
                            if (!empty($user['token'])) {
                                $errorMessage = 'Your account is inactive. Please activate your account via the activation link sent to your email.';
                            } else {
                                $errorMessage = 'Your account is inactive. Please contact support or an administrator to reactivate your account.';
                            }
                        } else {
                            $dispatch = $this->dispatchPasswordResetOtp($pdo, $user, false);
                            if (!$dispatch['ok']) {
                                $errorMessage = $dispatch['error'];
                            } else {
                                $_SESSION['reset_email']        = $user['email'];
                                $_SESSION['reset_user_id']      = (int)$user['id'];
                                $_SESSION['reset_username']     = $user['username'] ?? $user['name'] ?? '';
                                $_SESSION['reset_otp_verified'] = false;
                                unset($_SESSION['reset_verified_at']);
                                $_SESSION['reset_flash'] = [
                                    'type'    => 'success',
                                    'message' => 'A 6-digit OTP has been sent to <strong>' . htmlspecialchars($this->maskEmailAddress($user['email'])) . '</strong>. It is valid for <strong>2 minutes</strong>.'
                                ];

                                header('Location: ' . url('verify-otp'));
                                exit;
                            }
                        }
                    } catch (PDOException $e) {
                        error_log("Forgot password DB error: " . $e->getMessage());
                        $errorMessage = 'Database error: ' . htmlspecialchars($e->getMessage());
                    }
                }
            }
        }

        $this->view('pages/forgot_password', [
            'pageTitle'    => 'Forgot Password - MediMax.com',
            'errorMessage' => $errorMessage,
            'identifier'   => $identifier,
            'maxAttempts'  => $maxAttempts,
        ]);
    }

    /**
     * Step 2: Verify OTP — 2-minute countdown timer, Resend OTP (rate limited), and redirect to reset-password
     */
    public function verifyOtp() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (!empty($_SESSION['user'])) {
            header('Location: ' . url());
            exit;
        }

        $email  = $_SESSION['reset_email'] ?? '';
        $userId = (int)($_SESSION['reset_user_id'] ?? 0);
        if (empty($email) || $userId <= 0) {
            header('Location: ' . url('forgot-password'));
            exit;
        }

        $flash = $_SESSION['reset_flash'] ?? null;
        unset($_SESSION['reset_flash']);

        $errorMessage = '';
        $remainingSeconds = 0;
        $pdo = Database::getConnection();

        if (!$pdo) {
            $errorMessage = 'Database connection failed. Please make sure MySQL is running in XAMPP.';
        } else {
            $this->ensurePasswordResetTables($pdo);
            $action = $_POST['action'] ?? ($_GET['action'] ?? '');

            // 1. Handle Resend OTP
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'resend') {
                try {
                    $uStmt = $pdo->prepare("SELECT * FROM users WHERE id = :id AND email = :email LIMIT 1");
                    $uStmt->execute([':id' => $userId, ':email' => $email]);
                    $user = $uStmt->fetch();

                    if (!$user || strtolower((string)($user['status'] ?? '')) !== 'active' || (isset($user['is_active']) && (int)$user['is_active'] === 0)) {
                        unset($_SESSION['reset_email'], $_SESSION['reset_user_id'], $_SESSION['reset_username'], $_SESSION['reset_otp_verified']);
                        $_SESSION['flash_error'] = 'Account is no longer active.';
                        header('Location: ' . url('forgot-password'));
                        exit;
                    }

                    $dispatch = $this->dispatchPasswordResetOtp($pdo, $user, true);
                    if (!$dispatch['ok']) {
                        $errorMessage = $dispatch['error'];
                    } else {
                        $_SESSION['reset_otp_verified'] = false;
                        $_SESSION['reset_flash'] = [
                            'type'    => 'success',
                            'message' => 'A new 6-digit OTP has been sent to <strong>' . htmlspecialchars($this->maskEmailAddress($email)) . '</strong>. Valid for <strong>2 minutes</strong>.'
                        ];
                        header('Location: ' . url('verify-otp'));
                        exit;
                    }
                } catch (PDOException $e) {
                    $errorMessage = 'Database error: ' . htmlspecialchars($e->getMessage());
                }
            }

            // 2. Handle Verify OTP Submission
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($action === 'verify_otp' || empty($action))) {
                $enteredOtp = trim((string)($_POST['otp'] ?? ''));

                if ($enteredOtp === '') {
                    $errorMessage = 'Please enter the 6-digit OTP sent to your email.';
                } elseif (strlen($enteredOtp) !== 6 || !ctype_digit($enteredOtp)) {
                    $errorMessage = 'The OTP must be a 6-digit number.';
                } else {
                    try {
                        $otpStmt = $pdo->prepare(
                            "SELECT *, TIMESTAMPDIFF(SECOND, NOW(), expires_at) AS remaining_seconds 
                             FROM password_reset_otps 
                             WHERE email = :email AND otp = :otp 
                             LIMIT 1"
                        );
                        $otpStmt->execute([
                            ':email' => $email,
                            ':otp'   => $enteredOtp,
                        ]);
                        $otpRecord = $otpStmt->fetch();

                        if (!$otpRecord) {
                            $errorMessage = 'Invalid OTP entered. Please check your email or click Resend OTP.';
                        } elseif ((int)$otpRecord['remaining_seconds'] <= 0) {
                            $errorMessage = 'This OTP has expired (validity was 2 minutes). Please click the "Resend OTP" button below to receive a new code.';
                        } else {
                            // OTP is valid and within 2 minutes! Delete OTP and unlock Change Password step
                            $delStmt = $pdo->prepare("DELETE FROM password_reset_otps WHERE email = :email");
                            $delStmt->execute([':email' => $email]);

                            $_SESSION['reset_otp_verified'] = true;
                            $_SESSION['reset_verified_at']  = time();
                            $_SESSION['reset_flash'] = [
                                'type'    => 'success',
                                'message' => 'OTP verified! Please enter and confirm your new password below.'
                            ];

                            header('Location: ' . url('reset-password'));
                            exit;
                        }
                    } catch (PDOException $e) {
                        $errorMessage = 'Database error: ' . htmlspecialchars($e->getMessage());
                    }
                }
            }

            // 3. Get active OTP remaining seconds for countdown timer
            try {
                $activeStmt = $pdo->prepare(
                    "SELECT *, TIMESTAMPDIFF(SECOND, NOW(), expires_at) AS remaining_seconds 
                     FROM password_reset_otps 
                     WHERE email = :email 
                     ORDER BY id DESC LIMIT 1"
                );
                $activeStmt->execute([':email' => $email]);
                $activeOtp = $activeStmt->fetch();
                $remainingSeconds = $activeOtp ? max(0, (int)$activeOtp['remaining_seconds']) : 0;
            } catch (PDOException $e) {
                $remainingSeconds = 0;
            }
        }

        $this->view('pages/verify_otp', [
            'pageTitle'        => 'Verify OTP - MediMax.com',
            'maskedEmail'      => $this->maskEmailAddress($email),
            'flash'            => $flash,
            'errorMessage'     => $errorMessage,
            'remainingSeconds' => $remainingSeconds,
        ]);
    }

    /**
     * Step 3: Change / Reset Password after OTP verification, then redirect to Home Page
     */
    public function resetPassword() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (!empty($_SESSION['user'])) {
            header('Location: ' . url());
            exit;
        }

        $email       = $_SESSION['reset_email'] ?? '';
        $userId      = (int)($_SESSION['reset_user_id'] ?? 0);
        $otpVerified = !empty($_SESSION['reset_otp_verified']);
        $verifiedAt  = (int)($_SESSION['reset_verified_at'] ?? 0);

        if (empty($email) || $userId <= 0) {
            header('Location: ' . url('forgot-password'));
            exit;
        }

        if (!$otpVerified || ($verifiedAt > 0 && (time() - $verifiedAt) > 900)) {
            $_SESSION['reset_otp_verified'] = false;
            $_SESSION['reset_flash'] = [
                'type'    => 'warning',
                'message' => 'Please verify your OTP before setting a new password.'
            ];
            header('Location: ' . url('verify-otp'));
            exit;
        }

        $flash = $_SESSION['reset_flash'] ?? null;
        unset($_SESSION['reset_flash']);

        $errorMessage = '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $newPassword     = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';

            $errors = [];

            if (empty($newPassword)) {
                $errors[] = 'New password is required.';
            } elseif (strlen($newPassword) < 8 || strlen($newPassword) > 25) {
                $errors[] = 'New password must be between 8 and 25 characters long.';
            } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]{8,25}$/', $newPassword)) {
                $errors[] = 'New password must include uppercase, lowercase, number, and special character (@$!%*?&).';
            }

            if (empty($confirmPassword)) {
                $errors[] = 'Please confirm your new password.';
            } elseif ($newPassword !== $confirmPassword) {
                $errors[] = 'New password and confirmation password do not match.';
            }

            if (!empty($errors)) {
                $errorMessage = implode('<br>', $errors);
            } else {
                $pdo = Database::getConnection();
                if (!$pdo) {
                    $errorMessage = 'Database connection failed. Please ensure MySQL is running in XAMPP.';
                } else {
                    try {
                        $hashedPassword = password_hash($newPassword, PASSWORD_BCRYPT);
                        $upd = $pdo->prepare("UPDATE users SET password = :password, updated_at = NOW() WHERE id = :id AND email = :email");
                        $upd->execute([
                            ':password' => $hashedPassword,
                            ':id'       => $userId,
                            ':email'    => $email,
                        ]);

                        // Clean up reset session state
                        unset(
                            $_SESSION['reset_email'],
                            $_SESSION['reset_user_id'],
                            $_SESSION['reset_username'],
                            $_SESSION['reset_otp_verified'],
                            $_SESSION['reset_verified_at'],
                            $_SESSION['reset_flash']
                        );

                        $_SESSION['flash_success'] = 'Your password has been reset successfully! You can now sign in with your new password.';
                        $_SESSION['flash_toast'] = [
                            'message' => 'Password updated successfully! You can now sign in with your new password.',
                            'icon'    => 'fa-circle-check',
                            'type'    => 'success',
                        ];

                        // Redirect to home page after saving password
                        header('Location: ' . url());
                        exit;
                    } catch (PDOException $e) {
                        error_log("Reset password DB error: " . $e->getMessage());
                        $errorMessage = 'Database error updating password: ' . htmlspecialchars($e->getMessage());
                    }
                }
            }
        }

        $this->view('pages/reset_password', [
            'pageTitle'    => 'Set New Password - MediMax.com',
            'maskedEmail'  => $this->maskEmailAddress($email),
            'username'     => $_SESSION['reset_username'] ?? '',
            'flash'        => $flash,
            'errorMessage' => $errorMessage,
        ]);
    }
    
    /**
     * Display registration form or process new user registration
     */
    public function register() {
        // If user is already authenticated, redirect them away from the register page
        if (!empty($_SESSION['user'])) {
            header('Location: ' . url());
            exit;
        }

        $errorMessage = '';
        $successMessage = '';
        $old = [
            'username' => '',
            'email'    => ''
        ];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $username = trim($_POST['username'] ?? '');
            $email    = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';
            $old['username'] = $username;
            $old['email']    = $email;

            $errors = [];

            // 1. Username validation: unique handle
            if (empty($username)) {
                $errors[] = 'A username is required.';
            } elseif (strlen($username) < 3 || strlen($username) > 30) {
                $errors[] = 'Username must be between 3 and 30 characters long.';
            } elseif (!preg_match('/^[A-Za-z0-9_]+$/', $username)) {
                $errors[] = 'Username can only contain letters, numbers, and underscores (no spaces).';
            }

            // 2. Email validation
            if (empty($email)) {
                $errors[] = 'Email address is required.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Please enter a valid email address.';
            }

            // 3. Password validation
            if (empty($password)) {
                $errors[] = 'Password is required.';
            } elseif (strlen($password) < 8 || strlen($password) > 25) {
                $errors[] = 'Password must be between 8 and 25 characters long.';
            } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]{8,25}$/', $password)) {
                $errors[] = 'Password must include uppercase, lowercase, number, and special character.';
            }

            if (!empty($errors)) {
                $errorMessage = implode('<br>', $errors);
            } else {
                $pdo = Database::getConnection();
                if (!$pdo) {
                    $errDetail = Database::getError() ? ' (' . htmlspecialchars(Database::getError()) . ')' : '';
                    $errorMessage = 'Database connection failed. Please ensure MySQL is started in XAMPP' . $errDetail;
                } else {
                    try {
                        // Check for duplicate username (case-insensitive in DB)
                        $checkUserStmt = $pdo->prepare("SELECT id FROM users WHERE username = :username LIMIT 1");
                        $checkUserStmt->execute([':username' => $username]);
                        if ($checkUserStmt->fetch()) {
                            $errorMessage = 'The username "' . htmlspecialchars($username) . '" is already taken. Please choose another username.';
                        } else {
                            // Check for duplicate registered email
                            $checkEmailStmt = $pdo->prepare("SELECT id FROM users WHERE email = :email LIMIT 1");
                            $checkEmailStmt->execute([':email' => $email]);
                            if ($checkEmailStmt->fetch()) {
                                $errorMessage = 'An account with this email address already exists. Please sign in or use another email.';
                            } else {
                                // Hash password securely with bcrypt
                                $hashedPassword = password_hash($password, PASSWORD_BCRYPT);
                                $token = bin2hex(random_bytes(24));

                                // Insert new user directly with status 'inactive', is_active = 0, and activation token (matching MCA_2026)
                                $insertStmt = $pdo->prepare(
                                    "INSERT INTO users (username, name, email, password, role, image, phone, status, token, is_active, created_at, updated_at) 
                                     VALUES (:username, NULL, :email, :password, 'customer', 'default_pfp.jpg', NULL, 'inactive', :token, 0, NOW(), NOW())"
                                );
                                $insertStmt->execute([
                                    ':username' => $username,
                                    ':email'    => $email,
                                    ':password' => $hashedPassword,
                                    ':token'    => $token
                                ]);

                                // Build Activation Link via standard query-parameter route
                                $appName = env('APP_NAME', 'MediMax');
                                $appUrl  = rtrim(env('APP_URL', 'http://localhost/MediMax'), '/');
                                $activationLink = "{$appUrl}/?page=verify-email&email=" . urlencode($email) . "&token=" . urlencode($token);

                                // Send Activation Email via PHPMailer
                                $subject = "Activate your {$appName} account";
                                $body    = "
                                    <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 24px; border: 1px solid #e2e8f0; border-radius: 8px; background-color: #ffffff;'>
                                        <h2 style='color: #2C7A80; margin-top: 0;'>Welcome to {$appName}, " . htmlspecialchars($username, ENT_QUOTES, 'UTF-8') . "!</h2>
                                        <p style='color: #4a5568; font-size: 15px; line-height: 1.6;'>
                                            Thank you for signing up. Please click the button below to verify your email address and activate your account:
                                        </p>
                                        <div style='text-align: center; margin: 30px 0;'>
                                            <a href='{$activationLink}' style='display: inline-block; background-color: #2C7A80; color: #ffffff; text-decoration: none; padding: 12px 28px; border-radius: 6px; font-weight: bold; font-size: 15px;'>
                                                Activate My Account
                                            </a>
                                        </div>
                                        <p style='color: #718096; font-size: 13px; line-height: 1.5;'>
                                            If the button above does not work, copy and paste this URL into your browser:<br>
                                            <a href='{$activationLink}' style='color: #2C7A80; word-break: break-all;'>{$activationLink}</a>
                                        </p>
                                        <hr style='border: none; border-top: 1px solid #e2e8f0; margin: 25px 0;'>
                                        <p style='color: #a0aec0; font-size: 12px; margin: 0;'>
                                            If you did not register for this account, please ignore this email.
                                        </p>
                                    </div>
                                ";

                                @sendEmail($email, $subject, $body);

                                $successMessage = 'Account created successfully! We have sent an activation link to <strong>' . htmlspecialchars($email) . '</strong>. Please check your inbox and click the link to activate your account.';
                                $old['username'] = '';
                                $old['email'] = '';
                            }
                        }
                    } catch (PDOException $e) {
                        error_log("Registration DB error: " . $e->getMessage());
                        $errorMessage = 'Database error creating your account: ' . htmlspecialchars($e->getMessage());
                    }
                }
            }
        }

        $this->view('pages/register', [
            'pageTitle'      => 'Register - MediMax.com',
            'errorMessage'   => $errorMessage,
            'successMessage' => $successMessage,
            'old'            => $old
        ]);
    }

    /**
     * Account Verification Handler (matching MCA_2026 verify_email.php)
     * Verifies email and token, then updates user status to 'active'.
     */
    public function verifyEmail() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $email = trim($_GET['email'] ?? '');
        $token = trim($_GET['token'] ?? '');

        $verified = false;
        $message  = '';
        $type     = 'danger'; // 'success', 'danger', or 'info'

        if ($email === '' || $token === '') {
            $message = 'Invalid verification link. Missing email or token.';
        } else {
            $pdo = Database::getConnection();
            if (!$pdo) {
                $message = 'Database connection failed. Please ensure MySQL is running in XAMPP.';
            } else {
                try {
                    // Find user with matching email and token
                    $stmt = $pdo->prepare("SELECT id, username, name, status, is_active, token FROM users WHERE email = :email AND token = :token LIMIT 1");
                    $stmt->execute([':email' => $email, ':token' => $token]);
                    $user = $stmt->fetch();

                    if ($user) {
                        if (strtolower($user['status']) === 'active' && (int)($user['is_active'] ?? 1) === 1) {
                            $verified = true;
                            $type     = 'info';
                            $message  = 'Your account is already active. You can sign in right away.';
                        } else {
                            // Update user status to active and clear token
                            $updateStmt = $pdo->prepare("UPDATE users SET status = 'active', is_active = 1, token = NULL WHERE id = :id");
                            $updateStmt->execute([':id' => $user['id']]);
                            $verified = true;
                            $type     = 'success';
                            $message  = 'Your account has been activated successfully! You can now sign in.';
                        }
                    } else {
                        // Check if user exists and is already active (token already cleared)
                        $checkStmt = $pdo->prepare("SELECT id, status, is_active FROM users WHERE email = :email LIMIT 1");
                        $checkStmt->execute([':email' => $email]);
                        $activeUser = $checkStmt->fetch();

                        if ($activeUser && strtolower($activeUser['status']) === 'active' && (int)($activeUser['is_active'] ?? 1) === 1) {
                            $verified = true;
                            $type     = 'info';
                            $message  = 'Your account has already been verified and is active. Please sign in.';
                        } else if ($activeUser) {
                            $message = 'Invalid or expired activation link. Please register again or request a new link.';
                        } else {
                            $message = 'The email address <strong>' . htmlspecialchars($email) . '</strong> is not registered. Please sign up first.';
                        }
                    }
                } catch (PDOException $e) {
                    $message = 'Database error during verification: ' . $e->getMessage();
                }
            }
        }

        // Store flash message in session for login page
        if ($verified) {
            $_SESSION['flash_success'] = $message;
        } else {
            $_SESSION['flash_error'] = $message;
        }

        $this->view('pages/verify_email', [
            'pageTitle' => 'Account Verification - MediMax.com',
            'verified'  => $verified,
            'message'   => $message,
            'type'      => $type,
            'email'     => $email
        ]);
    }

    /**
     * Check if email is already registered via AJAX (matching MCA_2026 check_duplicate_Email.php)
     */
    public function checkDuplicateEmail() {
        header('Content-Type: text/plain; charset=UTF-8');
        $email = trim($_REQUEST['email'] ?? ($_REQUEST['email1'] ?? ''));

        if ($email === '') {
            echo 'false';
            exit;
        }

        $pdo = Database::getConnection();
        if (!$pdo) {
            echo 'false';
            exit;
        }

        try {
            $stmt = $pdo->prepare("SELECT id, status FROM users WHERE email = :email LIMIT 1");
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            if ($user) {
                echo 'true';  // Email is registered
            } else {
                echo 'false'; // Email is not registered
            }
        } catch (Exception $e) {
            echo 'false';
        }
        exit;
    }

    /**
     * Customer Profile & Edit Name
     */
    public function profile() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (empty($_SESSION['user']['id'])) {
            $_SESSION['flash_error'] = 'Please sign in to access your profile settings.';
            header('Location: ' . url('login'));
            exit;
        }

        $userId = (int)$_SESSION['user']['id'];
        $pdo = Database::getConnection();
        $user = null;

        if ($pdo) {
            try {
                $stmt = $pdo->prepare("SELECT id, username, name, email, role, phone, image, created_at FROM users WHERE id = :id LIMIT 1");
                $stmt->execute([':id' => $userId]);
                $user = $stmt->fetch();
            } catch (PDOException $e) {
                error_log("Profile lookup error: " . $e->getMessage());
            }
        }

        if (!$user) {
            header('Location: ' . url());
            exit;
        }

        // Determine safe return URL
        $rawReturn = $_REQUEST['return_to'] ?? $_SERVER['HTTP_REFERER'] ?? '';
        $returnTo = $this->getSafeReturnUrl($rawReturn, url());

        $errorMessage = '';
        $successMessage = $_SESSION['flash_success'] ?? '';
        unset($_SESSION['flash_success']);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $name  = trim($_POST['name'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $returnTo = $this->getSafeReturnUrl($_POST['return_to'] ?? $rawReturn, url());

            $errors = [];
            if (!empty($name)) {
                if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
                    $errors[] = 'Full name must be between 2 and 100 characters long.';
                } elseif (!preg_match('/^[A-Za-z\s.\'-]+$/', $name)) {
                    $errors[] = 'Full name can only contain letters, spaces, and hyphens.';
                }
            }

            if (!empty($phone) && !preg_match('/^[0-9+\s-]{8,20}$/', $phone)) {
                $errors[] = 'Please enter a valid phone number (8 to 20 digits, spaces or dashes).';
            }

            $currentImage = $user['image'] ?? 'default_pfp.jpg';
            $imageName = $currentImage;
            $removeImage = !empty($_POST['remove_image']);

            // Handle Profile Picture Upload
            if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
                $file = $_FILES['image'];
                if ($file['error'] !== UPLOAD_ERR_OK) {
                    $errors[] = 'Failed to upload profile picture. Please try again.';
                } else {
                    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                    $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
                    if (!in_array($ext, $allowedExts, true)) {
                        $errors[] = 'Only JPG, JPEG, PNG, or WebP image files are allowed.';
                    } elseif ($file['size'] > 2 * 1024 * 1024) {
                        $errors[] = 'Profile picture file size must not exceed 2MB.';
                    } else {
                        $imgInfo = @getimagesize($file['tmp_name']);
                        if ($imgInfo === false) {
                            $errors[] = 'The uploaded file is not a valid image.';
                        } else {
                            $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
                            if (!in_array($imgInfo['mime'], $allowedMimes, true)) {
                                $errors[] = 'The uploaded image format is not supported.';
                            }
                        }
                    }

                    if (empty($errors)) {
                        $targetDir = PUBLIC_PATH . '/images/profiles/';
                        if (!is_dir($targetDir)) {
                            mkdir($targetDir, 0755, true);
                        }
                        $targetFileName = 'avatar_' . $userId . '_' . time() . '.' . $ext;
                        $saved = false;
                        if (is_uploaded_file($file['tmp_name'])) {
                            $saved = move_uploaded_file($file['tmp_name'], $targetDir . $targetFileName);
                        } else {
                            $saved = @copy($file['tmp_name'], $targetDir . $targetFileName);
                        }

                        if ($saved) {
                            // Delete previous uploaded avatar if it was custom for this user
                            if (!empty($currentImage) && $currentImage !== 'default_pfp.jpg' && $currentImage !== $targetFileName && str_starts_with($currentImage, 'avatar_' . $userId . '_') && file_exists($targetDir . $currentImage)) {
                                @unlink($targetDir . $currentImage);
                            }
                            $imageName = $targetFileName;
                        } else {
                            $errors[] = 'Failed to save uploaded profile picture.';
                        }
                    }
                }
            } elseif ($removeImage) {
                $imageName = 'default_pfp.jpg';
                $targetDir = PUBLIC_PATH . '/images/profiles/';
                if (!empty($currentImage) && $currentImage !== 'default_pfp.jpg' && str_starts_with($currentImage, 'avatar_' . $userId . '_') && file_exists($targetDir . $currentImage)) {
                    @unlink($targetDir . $currentImage);
                }
            }

            if (!empty($errors)) {
                $errorMessage = implode('<br>', $errors);
                // Retain entered values so inputs are not lost
                $user['name'] = $name;
                $user['phone'] = $phone;
            } else {
                if ($pdo) {
                    try {
                        $upd = $pdo->prepare("UPDATE users SET name = :name, phone = :phone, image = :image, updated_at = NOW() WHERE id = :id");
                        $upd->execute([
                            ':name'  => !empty($name) ? $name : null,
                            ':phone' => !empty($phone) ? $phone : null,
                            ':image' => $imageName,
                            ':id'    => $userId
                        ]);

                        // Update session so header updates immediately
                        $_SESSION['user']['name'] = !empty($name) ? $name : null;
                        $_SESSION['user']['phone'] = !empty($phone) ? $phone : null;
                        $_SESSION['user']['image'] = $imageName;
                        $user['name'] = !empty($name) ? $name : null;
                        $user['phone'] = !empty($phone) ? $phone : null;
                        $user['image'] = $imageName;

                        $_SESSION['flash_toast'] = [
                            'message' => 'Profile updated successfully!',
                            'icon'    => 'fa-circle-check',
                            'type'    => 'success'
                        ];
                        $_SESSION['flash_success'] = 'Profile updated successfully!';
                        header('Location: ' . $returnTo);
                        exit;
                    } catch (PDOException $e) {
                        error_log("Profile update DB error: " . $e->getMessage());
                        $errorMessage = 'Database error updating profile: ' . htmlspecialchars($e->getMessage());
                        $user['name'] = $name;
                        $user['phone'] = $phone;
                    }
                } else {
                    $errorMessage = 'Database connection error. Please try again.';
                    $user['name'] = $name;
                    $user['phone'] = $phone;
                }
            }
        }

        $this->view('pages/profile', [
            'user'           => $user,
            'errorMessage'   => $errorMessage,
            'successMessage' => $successMessage,
            'returnTo'       => $returnTo,
            'pageTitle'      => 'Edit Profile - MediMax.com'
        ]);
    }

    /**
     * Sanitize and validate return_to URL to prevent open redirects and loops
     */
    private function getSafeReturnUrl($rawReturn, $defaultUrl = null, array $disallowedPages = ['profile', 'edit-profile']) {
        if ($defaultUrl === null) {
            $defaultUrl = url();
        }
        if (empty($rawReturn) || !is_string($rawReturn)) {
            return $defaultUrl;
        }

        $rawReturn = trim($rawReturn);
        $parsed = parse_url($rawReturn);
        if ($parsed === false) {
            return $defaultUrl;
        }

        // If host is present, ensure it matches current HTTP_HOST
        if (!empty($parsed['host'])) {
            $currentHost = $_SERVER['HTTP_HOST'] ?? '';
            $hostOnly = explode(':', $currentHost)[0];
            $parsedHostOnly = explode(':', $parsed['host'])[0];
            if (!empty($hostOnly) && strcasecmp($parsedHostOnly, $hostOnly) !== 0) {
                return $defaultUrl;
            }
        }

        $path = $parsed['path'] ?? '';
        $query = !empty($parsed['query']) ? '?' . $parsed['query'] : '';
        $localUrl = $path . $query;

        if (empty($localUrl)) {
            return $defaultUrl;
        }

        // Must start with BASE_URL or root slash
        if (!str_starts_with($localUrl, BASE_URL) && !str_starts_with($localUrl, '/')) {
            return $defaultUrl;
        }

        // Prevent circular loop back to current form pages
        $queryParams = [];
        if (!empty($parsed['query'])) {
            parse_str($parsed['query'], $queryParams);
        }
        $targetPage = strtolower($queryParams['page'] ?? '');
        if (in_array($targetPage, $disallowedPages)) {
            return $defaultUrl;
        }

        return $localUrl;
    }

    /**
     * Customer Change Password
     */
    public function changePassword() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (empty($_SESSION['user']['id'])) {
            $_SESSION['flash_error'] = 'Please sign in to update your password.';
            header('Location: ' . url('login'));
            exit;
        }

        $userId = (int)$_SESSION['user']['id'];
        $pdo = Database::getConnection();
        $user = null;

        if ($pdo) {
            try {
                $stmt = $pdo->prepare("SELECT id, username, name, email, password, role, phone, image, created_at FROM users WHERE id = :id LIMIT 1");
                $stmt->execute([':id' => $userId]);
                $user = $stmt->fetch();
            } catch (PDOException $e) {
                error_log("User lookup error: " . $e->getMessage());
            }
        }

        if (!$user) {
            header('Location: ' . url());
            exit;
        }

        // Determine safe return URL (defaults to profile page)
        $rawReturn = $_REQUEST['return_to'] ?? $_SERVER['HTTP_REFERER'] ?? '';
        $returnTo = $this->getSafeReturnUrl($rawReturn, url('profile'), ['change-password', 'update-password']);

        $errorMessage = '';
        $successMessage = $_SESSION['flash_success'] ?? '';
        unset($_SESSION['flash_success']);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $oldPassword     = $_POST['old_password'] ?? '';
            $newPassword     = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';
            $returnTo        = $this->getSafeReturnUrl($_POST['return_to'] ?? $rawReturn, url('profile'), ['change-password', 'update-password']);

            $errors = [];

            // 1. Validate Current Password
            if (empty($oldPassword)) {
                $errors[] = 'Current password is required.';
            } elseif (!password_verify($oldPassword, $user['password'])) {
                $errors[] = 'Current password is incorrect. Please verify and try again.';
            }

            // 2. Validate New Password
            if (empty($newPassword)) {
                $errors[] = 'New password is required.';
            } elseif (strlen($newPassword) < 8 || strlen($newPassword) > 25) {
                $errors[] = 'New password must be between 8 and 25 characters long.';
            } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]/', $newPassword)) {
                $errors[] = 'New password must include uppercase, lowercase, number, and special character (@$!%*?&).';
            } elseif (empty($errors) && password_verify($newPassword, $user['password'])) {
                $errors[] = 'New password cannot be the same as your current password. Please choose a different password.';
            }

            // 3. Validate Confirm Password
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
                        $hashedPassword = password_hash($newPassword, PASSWORD_BCRYPT);
                        $upd = $pdo->prepare("UPDATE users SET password = :password, updated_at = NOW() WHERE id = :id");
                        $upd->execute([
                            ':password' => $hashedPassword,
                            ':id'       => $userId
                        ]);

                        $_SESSION['flash_toast'] = [
                            'message' => 'Password updated successfully!',
                            'icon'    => 'fa-key',
                            'type'    => 'success'
                        ];
                        $_SESSION['flash_success'] = 'Password updated successfully!';
                        header('Location: ' . $returnTo);
                        exit;
                    } catch (PDOException $e) {
                        error_log("Password update DB error: " . $e->getMessage());
                        $errorMessage = 'Database error updating password: ' . htmlspecialchars($e->getMessage());
                    }
                } else {
                    $errorMessage = 'Database connection error. Please try again.';
                }
            }
        }

        $this->view('pages/change_password', [
            'user'           => $user,
            'errorMessage'   => $errorMessage,
            'successMessage' => $successMessage,
            'returnTo'       => $returnTo,
            'pageTitle'      => 'Update Password - MediMax.com'
        ]);
    }

    /**
     * Soft-deactivate current logged-in user profile (sets is_active=0, status=inactive)
     */
    public function deactivateProfile() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $currentUserId = $_SESSION['user']['id'] ?? null;
        if (!$currentUserId) {
            header('Location: ' . url('login'));
            exit;
        }

        $pdo = Database::getConnection();
        $role = strtolower(trim((string)($_SESSION['user']['role'] ?? 'customer')));
        if ($pdo) {
            try {
                $rStmt = $pdo->prepare("SELECT role FROM users WHERE id = :id LIMIT 1");
                $rStmt->execute([':id' => (int)$currentUserId]);
                $dbRole = $rStmt->fetchColumn();
                if ($dbRole) {
                    $role = strtolower(trim((string)$dbRole));
                }
            } catch (PDOException $e) {
                error_log("Profile role lookup error: " . $e->getMessage());
            }
        }

        if ($role === 'owner') {
            $_SESSION['flash_error'] = 'Owner account cannot be deactivated.';
            header('Location: ' . url());
            exit;
        }

        if ($role === 'admin') {
            $_SESSION['flash_error'] = 'Administrator accounts can only be deactivated by the Owner.';
            header('Location: ' . url());
            exit;
        }

        if ($pdo) {
            try {
                $stmt = $pdo->prepare("UPDATE users SET is_active = 0, status = 'inactive', updated_at = NOW() WHERE id = :id");
                $stmt->execute([':id' => $currentUserId]);
            } catch (PDOException $e) {
                error_log("Profile deactivation error: " . $e->getMessage());
            }
        }

        // Wipe all session variables
        $_SESSION = [];

        // Expire the session cookie in the client browser
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }

        session_destroy();

        // Initialize a clean session for the flash notification
        session_start();
        session_regenerate_id(true);

        $_SESSION['flash_toast'] = [
            'message' => 'Your account has been deactivated successfully.',
            'icon'    => 'fa-circle-check',
            'type'    => 'success'
        ];
        $_SESSION['flash_success'] = 'Your account has been deactivated. Your data has been safely preserved, but you cannot log in until an administrator reactivates your account.';

        header('Location: ' . url('login'));
        exit;
    }

    /**
     * Terminate user session and redirect to home
     */
    public function logout() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        // Wipe all session variables (user, cart, wishlist, coupons)
        $_SESSION = [];

        // Expire the session cookie in the client browser
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }

        session_destroy();

        // Initialize a clean, independent guest session
        session_start();
        session_regenerate_id(true);

        $_SESSION['flash_toast'] = [
            'message' => 'You have been signed out successfully.',
            'icon'    => 'fa-right-from-bracket',
            'type'    => 'success'
        ];
        $_SESSION['flash_success'] = 'You have been signed out successfully.';

        header('Location: ' . url());
        exit;
    }
}
