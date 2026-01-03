<?php
require_once('config.php');
session_start();

// CORS headers - Set before any output
$requestOrigin = $_SERVER['HTTP_ORIGIN'] ?? null;
$serverOrigin = ($_SERVER['HTTPS'] ?? 'off') === 'on' ? 'https' : 'http';
$serverOrigin .= '://' . ($_SERVER['HTTP_HOST'] ?? '');

// Handle CORS properly - if origin is provided and different, use it; otherwise allow all
if ($requestOrigin && $requestOrigin !== $serverOrigin) {
    // Cross-origin request
    header('Access-Control-Allow-Origin: ' . $requestOrigin);
    header('Access-Control-Allow-Credentials: true');
    header('Vary: Origin');
} else {
    // Same-origin or no origin - allow all
    header('Access-Control-Allow-Origin: *');
}

header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept, Authorization, X-Requested-With');
header('Access-Control-Max-Age: 86400'); // Cache preflight for 24 hours
header('Content-Type: application/json');

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Verify request method is POST
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($requestMethod !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'ok' => false, 
        'error' => 'Method not allowed. Use POST.'
    ]);
    exit;
}

$input = file_get_contents('php://input');
$data = json_decode($input, true);
if (!is_array($data)) {
    $data = $_POST;
}

$email = trim($data['email'] ?? '');
$password = $data['password'] ?? '';

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Valid email is required']);
    exit;
}
if ($password === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Password is required']);
    exit;
}

// Default admin credentials (for auto-creation on first install)
// These can be overridden via environment variables or config
// For Git hosting: Set ADMIN_EMAIL and ADMIN_PASSWORD in environment or config.php
$defaultEmail = $_ENV['ADMIN_EMAIL'] ?? (defined('ADMIN_EMAIL') ? ADMIN_EMAIL : 'admin@example.com');
$defaultPassword = $_ENV['ADMIN_PASSWORD'] ?? (defined('ADMIN_PASSWORD') ? ADMIN_PASSWORD : 'ChangeThisPassword123!');

// Ensure admins table exists
$conn->query("
    CREATE TABLE IF NOT EXISTS admins (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(190) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        name VARCHAR(120) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

// Check if admin exists
$checkAdmin = $conn->prepare('SELECT id, email, password FROM admins WHERE email = ? LIMIT 1');
if (!$checkAdmin) {
    error_log("Database prepare error in admin_login.php: " . $conn->error);
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database error. Please try again.']);
    exit;
}
$checkAdmin->bind_param('s', $email);
$checkAdmin->execute();
$result = $checkAdmin->get_result();
$admin = $result ? $result->fetch_assoc() : null;
$checkAdmin->close();

// Auto-create admin if it doesn't exist (for first-time setup)
if (!$admin) {
    // Check if there are any admins in the system
    $anyAdmin = $conn->query('SELECT id FROM admins LIMIT 1');
    $noAdminsExist = (!$anyAdmin || $anyAdmin->num_rows === 0);
    
    // Auto-create admin if:
    // 1. No admins exist at all (first-time setup), OR
    // 2. Using default credentials (if configured)
    if ($noAdminsExist || ($email === $defaultEmail && $password === $defaultPassword)) {
        // Use provided email/password for first admin, or default if using default credentials
        $adminEmail = $noAdminsExist ? $email : $defaultEmail;
        $adminPassword = $noAdminsExist ? $password : $defaultPassword;
        $adminName = 'Smart Chrism Admin';
        
        $hashedPassword = password_hash($adminPassword, PASSWORD_DEFAULT);
        $insertStmt = $conn->prepare('INSERT INTO admins (email, password, name) VALUES (?, ?, ?)');
        
        if ($insertStmt) {
            $insertStmt->bind_param('sss', $adminEmail, $hashedPassword, $adminName);
            if ($insertStmt->execute()) {
                $admin = [
                    'id' => $conn->insert_id,
                    'email' => $adminEmail,
                    'password' => $hashedPassword
                ];
                error_log("Auto-created admin account: " . $adminEmail . ($noAdminsExist ? " (first admin)" : " (default credentials)"));
            }
            $insertStmt->close();
        }
    }
}

// If admin still doesn't exist, reject login
if (!$admin) {
    error_log("Failed admin login attempt - account not found for email: " . $email);
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Invalid email or password']);
    exit;
}

// Verify password
$passwordValid = password_verify($password, $admin['password']);

// If password doesn't match but it's the default password, update the hash
if (!$passwordValid && $email === $defaultEmail && $password === $defaultPassword) {
    $newHash = password_hash($defaultPassword, PASSWORD_DEFAULT);
    $updateStmt = $conn->prepare('UPDATE admins SET password = ? WHERE email = ?');
    if ($updateStmt) {
        $updateStmt->bind_param('ss', $newHash, $email);
        $updateStmt->execute();
        $updateStmt->close();
        
        // Verify with new hash
        if (password_verify($password, $newHash)) {
            $admin['password'] = $newHash;
            $passwordValid = true;
            error_log("Updated password hash for admin: " . $email);
        }
    }
}

// Final password check
if (!$passwordValid) {
    error_log("Failed admin login attempt for email: " . $email);
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Invalid email or password']);
    exit;
}

$_SESSION['admin'] = $admin['email'];
$_SESSION['admin_id'] = $admin['id'];
session_regenerate_id(true);

echo json_encode([
    'ok' => true,
    'email' => $admin['email']
]);

