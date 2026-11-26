<?php
/**
 * check_duplicate_Email.php - AJAX Duplicate Email Checker (matching MCA_2026)
 */
require_once __DIR__ . '/config/app.php';
require_once APP_PATH . '/core/Database.php';
require_once APP_PATH . '/core/Controller.php';
require_once APP_PATH . '/controllers/AuthController.php';

$auth = new AuthController();
$auth->checkDuplicateEmail();
