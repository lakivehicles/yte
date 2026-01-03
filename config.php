<?php
// Smart Chrism Shop - Database Connection

// Database configuration
// Use environment variables for deployment (Git hosting, cloud servers)
// Set these in your server environment or .env file
$servername = $_ENV['DB_HOST'] ?? $_ENV['MYSQL_HOST'] ?? 'localhost';
$username = $_ENV['DB_USER'] ?? $_ENV['MYSQL_USER'] ?? 'root';
$password = $_ENV['DB_PASSWORD'] ?? $_ENV['MYSQL_PASSWORD'] ?? '';
$dbname = $_ENV['DB_NAME'] ?? $_ENV['MYSQL_DATABASE'] ?? 'smartchrism';
$port = isset($_ENV['DB_PORT']) ? (int)$_ENV['DB_PORT'] : (isset($_ENV['MYSQL_PORT']) ? (int)$_ENV['MYSQL_PORT'] : 3306);

// Error reporting (production settings)
// Set to E_ALL for development, E_ALL & ~E_DEPRECATED & ~E_STRICT for production
error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
ini_set('display_errors', 0); // Always 0 in production - errors logged only
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/error_log'); // Log errors to file

// Create connection with error handling
// Try default port first, then fallback to 3307
// Use @ to suppress warnings that might cause output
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
    // Don't output sensitive error details in production
    // This prevents output before headers in redirects
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }
    // In production, show generic message; detailed error is in logs
    $errorMsg = (ini_get('display_errors') == 1) ? $conn->connect_error : 'Database connection failed. Please check server configuration.';
    die("Connection failed: " . $errorMsg);
}

// Validate database name (alphanumeric and underscores only)
if (!preg_match('/^[a-zA-Z0-9_]+$/', $dbname)) {
    error_log("Invalid database name: " . $dbname);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }
    die("Invalid database name");
}

// Create database if not exists (using backticks for identifier)
$createDbQuery = "CREATE DATABASE IF NOT EXISTS `$dbname`";
if (!$conn->query($createDbQuery)) {
    error_log("Failed to create database: " . $conn->error);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }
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
    // Fallback to utf8 if utf8mb4 is not available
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

// PHPMailer path (conditional - only load if it exists)
$phpmailerPath = __DIR__ . '/admin/phpmailer/PHPMailerAutoload.php';
$phpmailerAltPath = __DIR__ . '/vendor/phpmailer/phpmailer/src/PHPMailer.php';

if (file_exists($phpmailerPath)) {
    require_once $phpmailerPath;
} elseif (file_exists($phpmailerAltPath)) {
    // Modern PHPMailer (via Composer)
    require_once __DIR__ . '/vendor/autoload.php';
} else {
    // PHPMailer not found - define a fallback class to prevent errors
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
                error_log("PHPMailer not installed - email functionality disabled. Attempted to send: Subject - " . $this->Subject);
                return false;
            }
        }
    }
}

// Session configuration
if (session_status() === PHP_SESSION_NONE) {
    // Session settings
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    // Only enable secure cookies when using HTTPS
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || 
                (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    ini_set('session.cookie_secure', $isHttps ? 1 : 0);
    
    // Start session if not already started
    // Note: Don't start session here - let individual files start it when needed
    // session_start();
}

// Timezone setting
date_default_timezone_set('Africa/Nairobi'); // Adjust to your timezone

// ================ M-Pesa Paybill Configuration ================
// 
// IMPORTANT: Get your credentials from Safaricom Daraja Portal:
// https://developer.safaricom.co.ke/
//
// Step 1: Login to Daraja Portal
// Step 2: Create an App and select "Lipa na M-Pesa Online"
// Step 3: Copy your Consumer Key and Consumer Secret
// Step 4: Get your Shortcode (Paybill number) and Passkey
// Step 5: Update the values below with your real credentials
//
// See MPESA_SETUP_GUIDE.md for detailed instructions
// ================================================================

if (!defined('MPESA_ENV')) {
    // Set to 'sandbox' for testing, 'production' for live transactions
    define('MPESA_ENV', 'production');
}

if (!defined('MPESA_CONSUMER_KEY')) {
    // Get this from: Daraja Portal → My Apps → Your App → Consumer Key
    // Example: 'abcdefghijklmnopqrstuvwxyz1234567890'
    define('MPESA_CONSUMER_KEY', 'YOUR_CONSUMER_KEY_HERE');
}

if (!defined('MPESA_CONSUMER_SECRET')) {
    // Get this from: Daraja Portal → My Apps → Your App → Consumer Secret
    // Example: 'ABCDEFGHIJKLMNOPQRSTUVWXYZ1234567890'
    define('MPESA_CONSUMER_SECRET', 'YOUR_CONSUMER_SECRET_HERE');
}

if (!defined('MPESA_SHORTCODE')) {
    // Your actual Paybill/Business shortcode (NOT 600000 - that's for sandbox only)
    // Get this from: Daraja Portal → Lipa na M-Pesa Online → Shortcode
    // Example: '247247' (replace with your actual Paybill number)
    define('MPESA_SHORTCODE', '247247');
}

if (!defined('MPESA_PASSKEY')) {
    // Get this from: Daraja Portal → Lipa na M-Pesa Online → Generate Password
    // This is a long string used to generate the password for each transaction
    // Example: 'abcdefghijklmnopqrstuvwxyz1234567890ABCDEFGHIJKLMNOPQRSTUVWXYZ'
    define('MPESA_PASSKEY', 'YOUR_PASSKEY_HERE');
}

if (!defined('MPESA_CALLBACK_URL')) {
    // Publicly accessible HTTPS URL that Safaricom will call with payment results
    // 
    // FOR PRODUCTION: Use your actual domain
    // Example: 'https://smartchrismshop.com/kk/mpesa_callback.php'
    //
    // FOR LOCAL TESTING: Use ngrok (ngrok http 80)
    // Example: 'https://abc123.ngrok.io/kk/mpesa_callback.php'
    //
    // IMPORTANT: 
    // - Must be HTTPS (not HTTP)
    // - Must be publicly accessible (not 127.0.0.1 or local development URLs)
    // - Must point to mpesa_callback.php file
    
    // Auto-generate from current server (you can override this manually)
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
    $host = $_SERVER['HTTP_HOST'] ?? 'yourdomain.com';
    $callbackPath = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/mpesa_callback.php';
    
    // Uncomment and set manually if auto-detection doesn't work:
    // define('MPESA_CALLBACK_URL', 'https://yourdomain.com/kk/mpesa_callback.php');
    
    // Auto-generated (fallback):
    define('MPESA_CALLBACK_URL', $protocol . $host . $callbackPath);
}

?>
