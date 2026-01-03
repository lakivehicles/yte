<?php
// Create Order - Manual Payment Method

// CORS headers (if needed for cross-origin requests)
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json');

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Error handling (production settings)
error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/error_log');

require_once('config.php');

// Check database connection
if (!$conn || $conn->connect_error) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database connection failed']);
    exit;
}

session_start();

// Only allow POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

// Read JSON body
$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
    $data = $_POST;
}

$name     = trim($data['name'] ?? '');
$email    = trim($data['email'] ?? '');
$phone    = trim($data['phone'] ?? '');
$county   = trim($data['county'] ?? '');
$division = trim($data['division'] ?? '');
$address  = trim($data['address'] ?? '');
$mpesaCode = isset($data['mpesa_code']) ? trim(strtoupper($data['mpesa_code'])) : null;
$total    = isset($data['total']) ? (float)$data['total'] : 0;
$items    = $data['items'] ?? [];

// Validate M-Pesa code if provided
if ($mpesaCode !== null && $mpesaCode !== '') {
    if (!preg_match('/^[A-Z0-9]{10,20}$/', $mpesaCode)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid M-Pesa code format. It should be 10-20 alphanumeric characters.']);
        exit;
    }
}

// Validation
if ($name === '' || $email === '' || $phone === '' || $county === '' || $division === '' || $address === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Name, email, phone, county, division and address are required']);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid email address']);
    exit;
}

if ($total <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid order amount']);
    exit;
}

// Normalize Kenyan phone number to 2547XXXXXXXX format
$phoneDigits = preg_replace('/\D+/', '', $phone);
if (strpos($phoneDigits, '0') === 0 && strlen($phoneDigits) === 10) {
    $phoneDigits = '254' . substr($phoneDigits, 1);
} elseif (strpos($phoneDigits, '254') === 0 && strlen($phoneDigits) === 12) {
    $phoneDigits = $phoneDigits;
} elseif (strpos($phoneDigits, '7') === 0 && strlen($phoneDigits) === 9) {
    $phoneDigits = '254' . $phoneDigits;
} else {
    http_response_code(400);
    echo json_encode([
        'ok' => false, 
        'error' => 'Invalid Kenyan phone number format. Use: 0712345678, +254712345678, or 254712345678'
    ]);
    exit;
}

// Get Paybill and Account from settings or use defaults
$paybill = '247247';
$account = '0705399169';

$settingsQuery = $conn->query("SELECT paybill, account FROM settings LIMIT 1");
if ($settingsQuery && $settingsQuery->num_rows > 0) {
    $settings = $settingsQuery->fetch_assoc();
    if (!empty($settings['paybill'])) {
        $paybill = $settings['paybill'];
    }
    if (!empty($settings['account'])) {
        $account = $settings['account'];
    }
}

// Ensure orders table has correct structure
$conn->query("
    CREATE TABLE IF NOT EXISTS orders (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED DEFAULT NULL,
        customer_name VARCHAR(150) NOT NULL,
        customer_email VARCHAR(190) NOT NULL,
        customer_phone VARCHAR(60),
        county VARCHAR(100),
        division VARCHAR(100),
        shipping_addr VARCHAR(255) NOT NULL,
        payment_method VARCHAR(50) DEFAULT 'mpesa',
        mpesa_code VARCHAR(60) DEFAULT NULL,
        total_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
        status VARCHAR(20) DEFAULT 'pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_status (status),
        INDEX idx_created_at (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

// Add county and division columns if they don't exist (for existing tables)
// Check if columns exist before adding (MySQL compatibility)
$checkCounty = $conn->query("SHOW COLUMNS FROM orders LIKE 'county'");
if (!$checkCounty || $checkCounty->num_rows == 0) {
    $conn->query("ALTER TABLE orders ADD COLUMN county VARCHAR(100) AFTER customer_phone");
}
$checkDivision = $conn->query("SHOW COLUMNS FROM orders LIKE 'division'");
if (!$checkDivision || $checkDivision->num_rows == 0) {
    $conn->query("ALTER TABLE orders ADD COLUMN division VARCHAR(100) AFTER county");
}
// Ensure mpesa_code column exists (for M-Pesa confirmation code)
$checkMpesaCode = $conn->query("SHOW COLUMNS FROM orders LIKE 'mpesa_code'");
if (!$checkMpesaCode || $checkMpesaCode->num_rows == 0) {
    $conn->query("ALTER TABLE orders ADD COLUMN mpesa_code VARCHAR(60) DEFAULT NULL AFTER payment_method");
}

// Ensure order_items table exists
$conn->query("
    CREATE TABLE IF NOT EXISTS order_items (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        order_id INT UNSIGNED NOT NULL,
        product_id INT UNSIGNED DEFAULT 0,
        title VARCHAR(255) NOT NULL,
        quantity INT NOT NULL,
        unit_price DECIMAL(10,2) NOT NULL,
        INDEX idx_order_id (order_id),
        INDEX idx_product_id (product_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

// Create order record as pending
$orderId = null;
$errorMsg = '';

// Build full address with county and division
$fullAddress = trim($address);
if (!empty($county) || !empty($division)) {
    $locationParts = array_filter([$division, $county]);
    if (!empty($locationParts)) {
        $fullAddress = trim($address . (empty($address) ? '' : ', ') . implode(', ', $locationParts));
    }
}

// Determine status based on whether M-Pesa code is provided
$orderStatus = ($mpesaCode && $mpesaCode !== '') ? 'paid' : 'pending';

// Try to insert order - handle different table structures
$stmt = $conn->prepare("
    INSERT INTO orders (user_id, customer_name, customer_email, customer_phone, county, division, shipping_addr, payment_method, mpesa_code, total_amount, status)
    VALUES (NULL, ?, ?, ?, ?, ?, ?, 'mpesa', ?, ?, ?)
");

if ($stmt) {
    $stmt->bind_param('sssssssds', $name, $email, $phoneDigits, $county, $division, $fullAddress, $mpesaCode, $total, $orderStatus);
    if ($stmt->execute()) {
        $orderId = $conn->insert_id;
        
        // Save order items if provided and table exists
        if (!empty($items) && is_array($items)) {
            $itemStmt = $conn->prepare("
                INSERT INTO order_items (order_id, product_id, title, quantity, unit_price)
                VALUES (?, ?, ?, ?, ?)
            ");
            
            if ($itemStmt) {
                foreach ($items as $item) {
                    $productId = isset($item['id']) ? intval($item['id']) : 0;
                    $title = $item['title'] ?? ($item['name'] ?? 'Product');
                    $quantity = isset($item['qty']) ? intval($item['qty']) : (isset($item['quantity']) ? intval($item['quantity']) : 1);
                    $unitPrice = isset($item['price']) ? floatval($item['price']) : 0;
                    
                    $itemStmt->bind_param('iisid', $orderId, $productId, $title, $quantity, $unitPrice);
                    if (!$itemStmt->execute()) {
                        error_log("Failed to insert order item: " . $itemStmt->error);
                    }
                }
                $itemStmt->close();
            } else {
                error_log("Failed to prepare order_items statement: " . $conn->error);
            }
        }
    } else {
        $errorMsg = $stmt->error;
        error_log("Failed to create order: " . $errorMsg);
    }
    $stmt->close();
} else {
    $errorMsg = $conn->error;
    error_log("Failed to prepare order statement: " . $errorMsg);
}

if (!$orderId) {
    http_response_code(500);
    // Log detailed error for debugging, but don't expose in response
    error_log("Order creation failed: " . ($errorMsg ?: 'Unknown database error'));
    echo json_encode([
        'ok' => false, 
        'error' => 'Failed to create order record. Please try again or contact support.'
    ]);
    exit;
}

// Return success with order details
echo json_encode([
    'ok' => true,
    'order_id' => $orderId,
    'total' => $total,
    'paybill' => $paybill,
    'account' => $account,
    'message' => 'Order created successfully. Please complete payment using the instructions provided.'
]);

?>

