<?php
// Smart Chrism Shop - Configuration Example
// 
// INSTRUCTIONS:
// 1. Copy this file to config.php
// 2. Update all placeholder values with your actual credentials
// 3. Never commit config.php to version control
//

// Database configuration
// Use environment variables for deployment (Git hosting, cloud servers)
// Set these in your server environment or .env file
// For local development, you can set values directly here
$servername = $_ENV['DB_HOST'] ?? $_ENV['MYSQL_HOST'] ?? 'localhost';
$username = $_ENV['DB_USER'] ?? $_ENV['MYSQL_USER'] ?? 'root';
$password = $_ENV['DB_PASSWORD'] ?? $_ENV['MYSQL_PASSWORD'] ?? '';
$dbname = $_ENV['DB_NAME'] ?? $_ENV['MYSQL_DATABASE'] ?? 'smartchrism';
$port = isset($_ENV['DB_PORT']) ? (int)$_ENV['DB_PORT'] : (isset($_ENV['MYSQL_PORT']) ? (int)$_ENV['MYSQL_PORT'] : 3306);

// Error reporting (production settings)
error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
ini_set('display_errors', 0); // Always 0 in production
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/error_log');

// Create connection with error handling
$conn = @new mysqli($servername, $username, $password, '', $port);

// If connection failed, try port 3307 (common XAMPP alternative)
if ($conn->connect_error) {
    error_log("MySQL connection failed on port $port: " . $conn->connect_error);
    $port = 3307;
    $conn = @new mysqli($servername, $username, $password, '', $port);
    
    if ($conn->connect_error) {
        error_log("MySQL connection also failed on port $port: " . $conn->connect_error);
    } else {
        error_log("MySQL connected successfully on port $port");
    }
}

// Check connection
if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    die("Connection failed: " . $conn->connect_error);
}

// Validate database name
if (!preg_match('/^[a-zA-Z0-9_]+$/', $dbname)) {
    error_log("Invalid database name: " . $dbname);
    die("Invalid database name");
}

// Create database if not exists
$createDbQuery = "CREATE DATABASE IF NOT EXISTS `$dbname` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
if (!$conn->query($createDbQuery)) {
    error_log("Failed to create database: " . $conn->error);
    die("Failed to create database: " . $conn->error);
}

// Select database
if (!$conn->select_db($dbname)) {
    error_log("Failed to select database: " . $conn->error);
    die("Failed to select database: " . $conn->error);
}

// Set charset to UTF-8
if (!$conn->set_charset("utf8mb4")) {
    error_log("Error setting charset: " . $conn->error);
    $conn->set_charset("utf8");
}

// Define root path
define("SITE_ROOT", dirname(__FILE__));

// Define base URL (auto-detects from server environment)
// For production: Can be overridden via environment variable BASE_URL
if (!defined("BASE_URL")) {
    if (isset($_ENV['BASE_URL']) && !empty($_ENV['BASE_URL'])) {
        // Use environment variable if set (recommended for production)
        define("BASE_URL", rtrim($_ENV['BASE_URL'], '/') . '/');
    } else {
        // Auto-detect from server (works for most hosting environments)
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || 
                    (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') ||
                    (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && $_SERVER['HTTP_X_FORWARDED_SSL'] === 'on')
                    ? 'https://' : 'http://';
        $host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost';
        $path = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? $_SERVER['PHP_SELF'] ?? ''), '/\\');
        $path = ($path === '.' || $path === '') ? '' : $path;
        define("BASE_URL", $protocol . $host . ($path ? $path . '/' : '/'));
    }
}

// PHPMailer path (optional)
$phpmailerPath = __DIR__ . '/admin/phpmailer/PHPMailerAutoload.php';
$phpmailerAltPath = __DIR__ . '/vendor/phpmailer/phpmailer/src/PHPMailer.php';

if (file_exists($phpmailerPath)) {
    require_once $phpmailerPath;
} elseif (file_exists($phpmailerAltPath)) {
    require_once __DIR__ . '/vendor/autoload.php';
} else {
    if (!class_exists('PHPMailer\PHPMailer\PHPMailer') && !class_exists('PHPMailer')) {
        class PHPMailer {
            public $Subject = '';
            public $Body = '';
            public $ErrorInfo = 'PHPMailer not installed';
            
            public function setFrom($email, $name = '') {
                return true;
            }
            
            public function addAddress($email, $name = '') {
                return true;
            }
            
            public function send() {
                error_log("PHPMailer not installed - email functionality disabled");
                return false;
            }
        }
    }
}

// Session configuration
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || 
                (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    ini_set('session.cookie_secure', $isHttps ? 1 : 0);
}

// Timezone setting
date_default_timezone_set('Africa/Nairobi');

// ================ Admin Account Configuration ================
// 
// For Git hosting: Set these via environment variables or uncomment and set here
// NEVER commit real credentials to Git!
//
// Option 1: Environment Variables (Recommended)
// Set ADMIN_EMAIL and ADMIN_PASSWORD in your server environment
//
// Option 2: Define constants here (uncomment and set)
// define('ADMIN_EMAIL', 'your-admin@example.com');
// define('ADMIN_PASSWORD', 'your-secure-password-here');
//
// Option 3: Use setup_admin.php to create admin account
// Visit: http://yourdomain.com/setup_admin.php
//
// ==============================================================

// ================ M-Pesa Configuration ================
// 
// GET YOUR CREDENTIALS FROM: https://developer.safaricom.co.ke/
//
// 1. Login to Daraja Portal
// 2. Create an App → Select "Lipa na M-Pesa Online"
// 3. Copy Consumer Key and Consumer Secret
// 4. Get Shortcode (Paybill) and Passkey
// 5. Update values below
//
// =====================================================

if (!defined('MPESA_ENV')) {
    define('MPESA_ENV', 'production'); // or 'sandbox' for testing
}

if (!defined('MPESA_CONSUMER_KEY')) {
    // From: Daraja Portal → My Apps → Your App → Consumer Key
    define('MPESA_CONSUMER_KEY', 'YOUR_CONSUMER_KEY_HERE');
}

if (!defined('MPESA_CONSUMER_SECRET')) {
    // From: Daraja Portal → My Apps → Your App → Consumer Secret
    define('MPESA_CONSUMER_SECRET', 'YOUR_CONSUMER_SECRET_HERE');
}

if (!defined('MPESA_SHORTCODE')) {
    // From: Daraja Portal → Lipa na M-Pesa Online → Shortcode
    // This is your actual Paybill number (NOT 600000)
    define('MPESA_SHORTCODE', 'YOUR_PAYBILL_NUMBER_HERE');
}

if (!defined('MPESA_PASSKEY')) {
    // From: Daraja Portal → Lipa na M-Pesa Online → Generate Password
    define('MPESA_PASSKEY', 'YOUR_PASSKEY_HERE');
}

if (!defined('MPESA_CALLBACK_URL')) {
    // Must be HTTPS and publicly accessible
    // Production: 'https://yourdomain.com/kk/mpesa_callback.php'
    // Local testing: Use ngrok → 'https://abc123.ngrok.io/kk/mpesa_callback.php'
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'https://';
    $host = $_SERVER['HTTP_HOST'] ?? 'yourdomain.com';
    $callbackPath = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/mpesa_callback.php';
    define('MPESA_CALLBACK_URL', $protocol . $host . $callbackPath);
}

?>
