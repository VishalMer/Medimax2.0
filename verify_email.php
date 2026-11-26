<?php
/**
 * verify_email.php - Direct Entry Point (matching MCA_2026)
 * Forwards to AuthController@verifyEmail
 */
require_once __DIR__ . '/config/app.php';
require_once APP_PATH . '/core/Database.php';
require_once APP_PATH . '/core/Controller.php';
require_once APP_PATH . '/controllers/AuthController.php';

$auth = new AuthController();
$auth->verifyEmail();
