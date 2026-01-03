<?php
require_once("config.php");

$msg = "";
$msgType = "";
$email = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    
    if (empty($email)) {
        $msg = "Email is required.";
        $msgType = "error";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $msg = "Invalid email format.";
        $msgType = "error";
    } else {
        // Check if admin exists
        $stmt = $conn->prepare("SELECT id, email, name FROM admins WHERE email = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $admin = $result->fetch_assoc();
                
                // Create password_reset_tokens table if it doesn't exist
                $createTableQuery = "
                    CREATE TABLE IF NOT EXISTS password_reset_tokens (
                        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        admin_id INT UNSIGNED NOT NULL,
                        token VARCHAR(64) NOT NULL UNIQUE,
                        expires_at TIMESTAMP NOT NULL,
                        used TINYINT(1) DEFAULT 0,
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        INDEX idx_token (token),
                        INDEX idx_admin_id (admin_id)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ";
                $conn->query($createTableQuery);
                
                // Generate secure token
                $token = bin2hex(random_bytes(32));
                $expiresAt = date('Y-m-d H:i:s', strtotime('+1 hour')); // Token valid for 1 hour
                
                // Delete old tokens for this admin
                $deleteStmt = $conn->prepare("DELETE FROM password_reset_tokens WHERE admin_id = ? AND (used = 1 OR expires_at < NOW())");
                if ($deleteStmt) {
                    $deleteStmt->bind_param("i", $admin['id']);
                    $deleteStmt->execute();
                    $deleteStmt->close();
                }
                
                // Insert new token
                $insertStmt = $conn->prepare("INSERT INTO password_reset_tokens (admin_id, token, expires_at) VALUES (?, ?, ?)");
                if ($insertStmt) {
                    $insertStmt->bind_param("iss", $admin['id'], $token, $expiresAt);
                    if ($insertStmt->execute()) {
                        // Generate reset URL
                        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
                        $host = $_SERVER['HTTP_HOST'] ?? '';
                        $path = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
                        $baseUrl = $protocol . $host . ($path !== '.' ? $path . '/' : '/');
                        $resetUrl = $baseUrl . 'reset_password.php?token=' . $token;
                        
                        // Send email with reset link
                        $toEmail = $email; // Send to the admin who requested reset
                        $subject = 'Password Reset Request - Smart Chrism Shop Admin';
                        $emailBody = '
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
        .button { display: inline-block; padding: 12px 24px; background-color: #0ea5a4; color: white; text-decoration: none; border-radius: 5px; margin: 10px 5px; }
        .button:hover { background-color: #0c8a89; }
    </style>
</head>
<body>
    <div class="container">
        <h2>Password Reset Request</h2>
        <p>Hello ' . htmlspecialchars($admin['name'] ?? 'Admin', ENT_QUOTES, 'UTF-8') . ',</p>
        <p>You have requested to reset your password for the Smart Chrism Shop Admin Portal.</p>
        <p><strong>Click the button below to activate your account and access the admin portal:</strong></p>
        <p style="text-align: center;">
            <a href="' . htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8') . '" class="button">Activate & Access Admin Portal</a>
        </p>
        <p>Or copy and paste this link into your browser:</p>
        <p style="word-break: break-all; color: #666;">' . htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8') . '</p>
        <p><strong>Note:</strong> This link will expire in 1 hour for security reasons.</p>
        <p>If you did not request this password reset, please ignore this email.</p>
        <hr>
        <p style="font-size: 12px; color: #666;">This is an automated message from Smart Chrism Shop Admin Portal.</p>
    </div>
</body>
</html>';
                        
                        // Send email using PHPMailer or mail()
                        $emailSent = false;
                        if (class_exists('PHPMailer')) {
                            try {
                                $mail = new PHPMailer();
                                $mail->setFrom('noreply@smartchrism.com', 'Smart Chrism Shop');
                                $mail->addAddress($toEmail);
                                $mail->Subject = $subject;
                                $mail->Body = $emailBody;
                                $mail->isHTML(true);
                                $emailSent = $mail->send();
                            } catch (Exception $e) {
                                error_log("PHPMailer Error: " . $e->getMessage());
                            }
                        } else {
                            // Fallback to mail() function
                            $headers = "MIME-Version: 1.0\r\n";
                            $headers .= "Content-type:text/html;charset=UTF-8\r\n";
                            $headers .= "From: noreply@smartchrism.com\r\n";
                            $emailSent = @mail($toEmail, $subject, $emailBody, $headers);
                        }
                        
                        if ($emailSent) {
                            $msg = "If that email exists in our system, a password reset link has been sent. Please check your email.";
                            $msgType = "success";
                            $email = ""; // Clear email field
                        } else {
                            $msg = "Failed to send email. Please try again later or contact support.";
                            $msgType = "error";
                            error_log("Failed to send password reset email to: " . $toEmail);
                        }
                    } else {
                        $msg = "Error generating reset link. Please try again.";
                        $msgType = "error";
                        error_log("Failed to insert password reset token: " . $insertStmt->error);
                    }
                    $insertStmt->close();
                } else {
                    $msg = "Database error. Please try again.";
                    $msgType = "error";
                    error_log("Failed to prepare insert statement: " . $conn->error);
                }
            } else {
                // Don't reveal if email exists for security
                $msg = "If that email exists in our system, a password reset link has been sent.";
                $msgType = "success";
            }
            
            $stmt->close();
        } else {
            $msg = "Database error. Please try again.";
            $msgType = "error";
            error_log("Database error in forgot password: " . $conn->error);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - Smart Chrism Shop</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="login-page">
    <div class="login-container">
        <div class="login-form-wrapper">
            <div class="login-header">
                <h1>Smart Chrism Shop</h1>
                <h2>Forgot Password</h2>
            </div>
            
            <?php if ($msg): ?>
                <div class="message <?= htmlspecialchars($msgType, ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" class="login-form" action="">
                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input 
                        type="email" 
                        id="email"
                        name="email" 
                        placeholder="Enter your email" 
                        value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                        required
                        autocomplete="email"
                        autofocus
                    >
                </div>
                
                <button type="submit" class="btn btn-primary">Send Reset Link</button>
                
                <div class="login-footer" style="text-align:center;margin-top:12px">
                    <p><a href="login.php">← Back to Login</a></p>
                </div>
            </form>
        </div>
    </div>
</body>
</html>

