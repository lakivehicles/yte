<?php
require_once("config.php");
session_start();

$msg = "";
$msgType = "";
$token = $_GET['token'] ?? '';
$tokenValid = false;
$adminId = null;
$showPasswordForm = false;
$passwordChanged = false;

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

if (!empty($token)) {
    // Validate token
    $stmt = $conn->prepare("
        SELECT prt.admin_id, prt.used, prt.expires_at, a.email 
        FROM password_reset_tokens prt
        JOIN admins a ON prt.admin_id = a.id
        WHERE prt.token = ? AND prt.expires_at > NOW() AND prt.used = 0
        LIMIT 1
    ");
    
    if ($stmt) {
        $stmt->bind_param("s", $token);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $tokenData = $result->fetch_assoc();
            $tokenValid = true;
            $adminId = $tokenData['admin_id'];
            $showPasswordForm = true;
        } else {
            $msg = "Invalid or expired reset token. Please request a new password reset link.";
            $msgType = "error";
        }
        $stmt->close();
    }
} else {
    $msg = "No reset token provided.";
    $msgType = "error";
}

// Handle password change (optional)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password']) && $tokenValid) {
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    
    if (empty($newPassword)) {
        $msg = "Password is required.";
        $msgType = "error";
    } elseif (strlen($newPassword) < 8) {
        $msg = "Password must be at least 8 characters long.";
        $msgType = "error";
    } elseif ($newPassword !== $confirmPassword) {
        $msg = "Passwords do not match.";
        $msgType = "error";
    } else {
        // Update password
        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
        $updateStmt = $conn->prepare("UPDATE admins SET password = ? WHERE id = ?");
        if ($updateStmt) {
            $updateStmt->bind_param("si", $hashedPassword, $adminId);
            if ($updateStmt->execute()) {
                // Mark token as used
                $markUsedStmt = $conn->prepare("UPDATE password_reset_tokens SET used = 1 WHERE token = ?");
                if ($markUsedStmt) {
                    $markUsedStmt->bind_param("s", $token);
                    $markUsedStmt->execute();
                    $markUsedStmt->close();
                }
                
                $passwordChanged = true;
                $msg = "Password changed successfully! You can now login with your new password.";
                $msgType = "success";
            } else {
                $msg = "Error updating password. Please try again.";
                $msgType = "error";
            }
            $updateStmt->close();
        }
    }
}

// Handle activation (login directly)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['activate']) && $tokenValid) {
    // Mark token as used
    $markUsedStmt = $conn->prepare("UPDATE password_reset_tokens SET used = 1 WHERE token = ?");
    if ($markUsedStmt) {
        $markUsedStmt->bind_param("s", $token);
        $markUsedStmt->execute();
        $markUsedStmt->close();
    }
    
    // Get admin details and log them in
    $adminStmt = $conn->prepare("SELECT id, email FROM admins WHERE id = ? LIMIT 1");
    if ($adminStmt) {
        $adminStmt->bind_param("i", $adminId);
        $adminStmt->execute();
        $adminResult = $adminStmt->get_result();
        if ($adminResult->num_rows > 0) {
            $admin = $adminResult->fetch_assoc();
            $_SESSION['admin'] = $admin['email'];
            $_SESSION['admin_id'] = $admin['id'];
            session_regenerate_id(true);
            
            // Redirect to dashboard
            header("Location: dashboard.php");
            exit;
        }
        $adminStmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - Smart Chrism Shop</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="login-page">
    <div class="login-container">
        <div class="login-form-wrapper">
            <div class="login-header">
                <h1>Smart Chrism Shop</h1>
                <h2>Password Reset</h2>
            </div>
            
            <?php if ($msg): ?>
                <div class="message <?= htmlspecialchars($msgType, ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>
            
            <?php if ($tokenValid && !$passwordChanged): ?>
                <div style="text-align:center;margin-bottom:20px">
                    <form method="POST" action="" style="margin-bottom:20px">
                        <button type="submit" name="activate" class="btn btn-primary" style="width:100%;padding:14px;font-size:16px">
                            🚀 Activate & Access Admin Portal
                        </button>
                    </form>
                    
                    <p style="color:#666;margin:20px 0;font-size:14px">OR</p>
                    
                    <h3 style="margin-bottom:16px">Change Password (Optional)</h3>
                    <form method="POST" action="" class="login-form">
                        <div class="form-group">
                            <label for="new_password">New Password</label>
                            <input 
                                type="password" 
                                id="new_password"
                                name="new_password" 
                                placeholder="Enter new password (min 8 characters)" 
                                required
                                minlength="8"
                                autocomplete="new-password"
                            >
                        </div>
                        
                        <div class="form-group">
                            <label for="confirm_password">Confirm Password</label>
                            <input 
                                type="password" 
                                id="confirm_password"
                                name="confirm_password" 
                                placeholder="Confirm new password" 
                                required
                                minlength="8"
                                autocomplete="new-password"
                            >
                        </div>
                        
                        <button type="submit" name="change_password" class="btn btn-primary">Change Password</button>
                    </form>
                </div>
            <?php elseif ($passwordChanged): ?>
                <div style="text-align:center">
                    <p style="margin-bottom:20px">Your password has been changed successfully!</p>
                    <a href="login.php" class="btn btn-primary" style="display:inline-block">Go to Login</a>
                </div>
            <?php else: ?>
                <div style="text-align:center">
                    <p style="margin-bottom:20px">Invalid or expired reset token.</p>
                    <a href="forgot_password.php" class="btn btn-primary" style="display:inline-block">Request New Reset Link</a>
                    <a href="login.php" class="btn ghost" style="display:inline-block;margin-top:10px">Back to Login</a>
                </div>
            <?php endif; ?>
            
            <div class="login-footer" style="text-align:center;margin-top:20px">
                <p><a href="login.php">← Back to Login</a></p>
            </div>
        </div>
    </div>
</body>
</html>

