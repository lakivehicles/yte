<?php
// Submit M-Pesa Code - Update order with customer's M-Pesa confirmation code

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json');

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once('config.php');

// Only allow POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed. Use POST.']);
    exit;
}

// Read JSON body
$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
    $data = $_POST;
}

$orderId = isset($data['order_id']) ? intval($data['order_id']) : 0;
$mpesaCode = trim($data['mpesa_code'] ?? '');

// Validation
if ($orderId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid order ID']);
    exit;
}

if (empty($mpesaCode)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'M-Pesa code is required']);
    exit;
}

// Sanitize M-Pesa code (alphanumeric, at least 10 characters)
$mpesaCode = preg_replace('/[^A-Z0-9]/', '', strtoupper($mpesaCode));
if (empty($mpesaCode) || strlen($mpesaCode) < 10) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid M-Pesa code format. It should be at least 10 alphanumeric characters.']);
    exit;
}
if (strlen($mpesaCode) > 20) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid M-Pesa code format. It should be 10-20 alphanumeric characters.']);
    exit;
}

// Check if order exists
$checkStmt = $conn->prepare("SELECT id, status FROM orders WHERE id = ?");
if (!$checkStmt) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database error']);
    exit;
}

$checkStmt->bind_param('i', $orderId);
$checkStmt->execute();
$result = $checkStmt->get_result();
$order = $result->fetch_assoc();
$checkStmt->close();

if (!$order) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Order not found']);
    exit;
}

// Update order with M-Pesa code
$updateStmt = $conn->prepare("UPDATE orders SET mpesa_code = ? WHERE id = ?");
if (!$updateStmt) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database error']);
    exit;
}

$updateStmt->bind_param('si', $mpesaCode, $orderId);
if ($updateStmt->execute()) {
    // Log the update
    error_log("M-Pesa code submitted for order #{$orderId}: {$mpesaCode}");
    
    echo json_encode([
        'ok' => true,
        'message' => 'M-Pesa code submitted successfully. We will verify your payment and update your order status soon.',
        'order_id' => $orderId
    ]);
} else {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Failed to update order']);
}

$updateStmt->close();

