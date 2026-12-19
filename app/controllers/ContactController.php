<?php
/**
 * MediMax - Contact & Support Controller
 *
 * Handles customer contact form rendering, validation, database persistence
 * in contact_messages, and confirmation email notifications.
 */
class ContactController extends Controller {

    /**
     * Ensure contact_messages includes reply audit columns on existing databases.
     */
    public static function ensureSchemaColumns(PDO $pdo): void {
        try {
            $stmt = $pdo->query("SHOW COLUMNS FROM `contact_messages` LIKE 'admin_reply'");
            if (!$stmt || !$stmt->fetch()) {
                $pdo->exec("
                    ALTER TABLE `contact_messages`
                    ADD COLUMN `admin_reply` TEXT DEFAULT NULL COMMENT 'Reply sent by admin or pharmacist' AFTER `status`,
                    ADD COLUMN `replied_by` INT(10) UNSIGNED DEFAULT NULL COMMENT 'Admin user ID who replied' AFTER `admin_reply`,
                    ADD COLUMN `replied_at` TIMESTAMP NULL DEFAULT NULL AFTER `replied_by`
                ");
            }
        } catch (Throwable $e) {
            error_log("ContactController ensureSchemaColumns error: " . $e->getMessage());
        }
    }

    /**
     * Display contact page or dispatch POST submission.
     */
    public function index() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->submit();
            return;
        }

        $oldInput = $_SESSION['contact_old'] ?? [];
        unset($_SESSION['contact_old']);

        $user = $_SESSION['user'] ?? null;
        $prefillPhone = (string)($user['phone'] ?? '');
        if ($user && $prefillPhone === '' && !empty($user['id'])) {
            $pdo = Database::getConnection();
            if ($pdo) {
                try {
                    $st = $pdo->prepare("SELECT phone FROM users WHERE id = :id LIMIT 1");
                    $st->execute([':id' => (int)$user['id']]);
                    $prefillPhone = (string)($st->fetchColumn() ?: '');
                } catch (PDOException $e) {
                    error_log("ContactController prefill phone error: " . $e->getMessage());
                }
            }
        }

        $formValues = [
            'name'    => $oldInput['name']    ?? ($user['name'] ?? ''),
            'email'   => $oldInput['email']   ?? ($user['email'] ?? ''),
            'phone'   => $oldInput['phone']   ?? $prefillPhone,
            'subject' => $oldInput['subject'] ?? trim((string)($_GET['subject'] ?? '')),
            'message' => $oldInput['message'] ?? '',
        ];

        $this->view('pages/contact', [
            'formValues' => $formValues,
            'pageTitle'  => 'Contact Us - MediMax.com'
        ]);
    }

    /**
     * Validate and save a customer support inquiry.
     */
    public function submit() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . url('contact'));
            exit;
        }

        $name    = trim((string)($_POST['name'] ?? ''));
        $email   = strtolower(trim((string)($_POST['email'] ?? '')));
        $rawPhone= trim((string)($_POST['phone'] ?? ''));
        $phone   = mb_substr($rawPhone, 0, 20);
        $subject = trim((string)($_POST['subject'] ?? ''));
        $message = trim((string)($_POST['message'] ?? ''));

        $old = [
            'name'    => $name,
            'email'   => $email,
            'phone'   => $rawPhone,
            'subject' => $subject,
            'message' => $message,
        ];

        $errors = [];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 150) {
            $errors[] = 'Please enter your full name (2–150 characters).';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if ($rawPhone !== '') {
            $digits = preg_replace('/\D+/', '', $rawPhone);
            if (strlen($digits) < 7 || strlen($digits) > 15) {
                $errors[] = 'Please enter a valid phone number (7–15 digits) or leave it blank.';
            }
        }
        if (mb_strlen($subject) > 150) {
            $errors[] = 'Subject cannot exceed 150 characters.';
        }
        if (mb_strlen($message) < 10 || mb_strlen($message) > 2000) {
            $errors[] = 'Message must be between 10 and 2000 characters.';
        }

        if (!empty($errors)) {
            $_SESSION['contact_old'] = $old;
            $_SESSION['flash_error'] = implode(' ', $errors);
            header('Location: ' . url('contact'));
            exit;
        }

        $pdo = Database::getConnection();
        if (!$pdo) {
            $_SESSION['contact_old'] = $old;
            $_SESSION['flash_error'] = 'Could not submit your message right now. Please try again shortly.';
            header('Location: ' . url('contact'));
            exit;
        }

        if ($subject === '') {
            $subject = 'General Pharmacy Inquiry';
        }

        try {
            self::ensureSchemaColumns($pdo);

            $stmt = $pdo->prepare("
                INSERT INTO contact_messages (name, email, phone, subject, message, status, created_at)
                VALUES (:name, :email, :phone, :subject, :message, 'unread', NOW())
            ");
            $stmt->execute([
                ':name'    => $name,
                ':email'   => $email,
                ':phone'   => $phone !== '' ? $phone : null,
                ':subject' => $subject,
                ':message' => $message,
            ]);
            $msgId = (int)$pdo->lastInsertId();
            $ticketRef = 'MSG-' . str_pad((string)$msgId, 4, '0', STR_PAD_LEFT);

            // Best-effort confirmation email if SMTP is configured
            if (function_exists('sendEmail') && defined('SMTP_USERNAME') && SMTP_USERNAME !== '' && defined('SMTP_PASSWORD') && SMTP_PASSWORD !== '') {
                $safeName    = htmlspecialchars($name);
                $safeSubject = htmlspecialchars($subject);
                $safeMsg     = nl2br(htmlspecialchars($message));
                $mailBody = "
                    <div style='font-family:Arial,sans-serif;max-width:560px;margin:0 auto;color:#10293C;'>
                      <h2 style='color:#26547C;margin-bottom:8px;'>We received your message ({$ticketRef})</h2>
                      <p>Hi {$safeName},</p>
                      <p>Thank you for reaching out to MediMax. A registered pharmacist or support specialist will review your inquiry and reply within one working day.</p>
                      <div style='background:#F4F8FA;border:1px solid #DCE6EC;border-radius:8px;padding:12px 16px;margin:16px 0;'>
                        <div><strong>Subject:</strong> {$safeSubject}</div>
                        <div style='margin-top:8px;'><strong>Your message:</strong><br>{$safeMsg}</div>
                      </div>
                      <p style='font-size:12px;color:#5A6F7F;'>MediMax Licensed Chemist &middot; Support Desk</p>
                    </div>
                ";
                if (!@sendEmail($email, "[{$ticketRef}] We received your MediMax inquiry", $mailBody)) {
                    global $last_mail_error;
                    if (!empty($last_mail_error)) {
                        error_log("ContactController confirmation email skipped/failed: " . $last_mail_error);
                    }
                }
            }

            $successText = "Thank you, {$name}! Your message (#{$ticketRef}) has been sent. We'll reply within one working day.";
            $_SESSION['flash_toast'] = [
                'message' => $successText,
                'icon'    => 'fa-paper-plane',
                'type'    => 'success',
            ];
            $_SESSION['flash_success'] = $successText;

            header('Location: ' . url('contact'));
            exit;
        } catch (PDOException $e) {
            error_log("ContactController submit DB error: " . $e->getMessage());
            $_SESSION['contact_old'] = $old;
            $_SESSION['flash_error'] = 'Database error while saving your message. Please try again.';
            header('Location: ' . url('contact'));
            exit;
        }
    }
}
