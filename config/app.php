<?php
/**
 * MediMax Bootstrap - Application Configuration
 */

// Application paths
define('ROOT_PATH', dirname(__DIR__));
define('APP_PATH', dirname(__DIR__) . '/app');
define('PUBLIC_PATH', dirname(__DIR__) . '/public');
define('CONFIG_PATH', dirname(__DIR__) . '/config');

// Load environment variables (.env)
require_once APP_PATH . '/core/env.php';

// Base URL - adjust if project is in a different folder
define('BASE_URL', '/MediMax/');

// Application name
define('APP_NAME', env('APP_NAME', 'MediMax'));

// Database configuration (Default XAMPP MySQL)
if (!defined('DB_HOST'))    define('DB_HOST', env('DB_HOST', 'localhost'));
if (!defined('DB_PORT'))    define('DB_PORT', env('DB_PORT', '3306'));
if (!defined('DB_NAME'))    define('DB_NAME', env('DB_NAME', 'medimax_db'));
if (!defined('DB_USER'))    define('DB_USER', env('DB_USER', 'root'));
if (!defined('DB_PASS'))    define('DB_PASS', env('DB_PASS', ''));
if (!defined('DB_CHARSET')) define('DB_CHARSET', env('DB_CHARSET', 'utf8mb4'));

// Load Mailer helper (PHPMailer & SMTP settings)
require_once APP_PATH . '/core/mailer.php';

// Razorpay payment gateway configuration
if (!defined('RAZORPAY_KEY_ID'))     define('RAZORPAY_KEY_ID', trim((string)env('RAZORPAY_KEY_ID', '')));
if (!defined('RAZORPAY_KEY_SECRET')) define('RAZORPAY_KEY_SECRET', trim((string)env('RAZORPAY_KEY_SECRET', '')));
if (!defined('RAZORPAY_CURRENCY'))   define('RAZORPAY_CURRENCY', strtoupper(trim((string)env('RAZORPAY_CURRENCY', 'INR'))) ?: 'INR');

// Asset helper function with automatic subfolder resolution for images
function asset($path) {
    $cleanPath = ltrim($path, '/');
    
    // Automatically map legacy images/filename if not already in a specific subfolder
    if (str_starts_with($cleanPath, 'images/') && substr_count($cleanPath, '/') === 1) {
        $file = substr($cleanPath, 7);
        if (!empty($file)) {
            if (file_exists(PUBLIC_PATH . '/images/assets/' . $file)) {
                return BASE_URL . 'public/images/assets/' . $file;
            }
            if (file_exists(PUBLIC_PATH . '/images/profiles/' . $file)) {
                return BASE_URL . 'public/images/profiles/' . $file;
            }
            if (file_exists(PUBLIC_PATH . '/images/products/' . $file)) {
                return BASE_URL . 'public/images/products/' . $file;
            }
        }
    }
    
    $url = BASE_URL . 'public/' . $cleanPath;
    if (preg_match('/\.(css|js)$/i', $cleanPath)) {
        $fullPath = PUBLIC_PATH . '/' . $cleanPath;
        if (file_exists($fullPath)) {
            $url .= '?v=' . filemtime($fullPath);
        }
    }
    return $url;
}

// Helpers for specific image categories
function productImage($filename) {
    if (empty($filename)) {
        return asset('images/assets/placeholder.png');
    }
    return asset('images/products/' . ltrim($filename, '/'));
}

function profileImage($filename) {
    $file = trim((string)$filename);
    if ($file === '') {
        $file = 'default_pfp.jpg';
    }
    return asset('images/profiles/' . ltrim($file, '/'));
}

function brandAsset($filename) {
    return asset('images/assets/' . ltrim($filename, '/'));
}

// URL helper function
function url($page = '') {
    if (empty($page)) {
        return BASE_URL;
    }
    return BASE_URL . '?page=' . $page;
}

// Active page check helper
function isActive($page, $current) {
    return $page === $current ? 'active' : '';
}
