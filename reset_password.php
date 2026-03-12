<?php
session_start();
require_once 'db_connection.php';

// Set the correct timezone for the Philippines
date_default_timezone_set('Asia/Manila');

$token = $_GET['token'] ?? '';
$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $token = $_POST['token'] ?? '';

    if (empty($token) || empty($new_password) || empty($confirm_password)) {
        $error = "All fields are required.";
    } elseif ($new_password !== $confirm_password) {
        $error = "Passwords do not match.";
    } elseif (strlen($new_password) < 6) {
        $error = "Password must be at least 6 characters long.";
    } else {
        try {
            // Check if token is valid and not expired (using Philippines timezone)
            $current_time = date('Y-m-d H:i:s');
            $stmt = $pdo->prepare("SELECT * FROM users WHERE reset_token = ? AND token_expiry > ?");
            $stmt->execute([$token, $current_time]);
            $user = $stmt->fetch();

            if (!$user) {
                $error = "Invalid or expired reset token. Please request a new reset link.";
            } else {
                // Hash new password
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                
                // Update password and clear reset token
                $stmt = $pdo->prepare("UPDATE users SET password = ?, reset_token = NULL, token_expiry = NULL WHERE user_id = ?");
                $stmt->execute([$hashed_password, $user['user_id']]);

                $success = "Password has been reset successfully. You can now login with your new password.";
            }
        } catch (PDOException $e) {
            $error = "Database error. Please try again.";
        }
    }
} elseif (!empty($token)) {
    // Check if token is valid
    try {
        $current_time = date('Y-m-d H:i:s');
        $stmt = $pdo->prepare("SELECT * FROM users WHERE reset_token = ? AND token_expiry > ?");
        $stmt->execute([$token, $current_time]);
        $user = $stmt->fetch();

        if (!$user) {
            $error = "Invalid or expired reset token. Please request a new reset link.";
        }
    } catch (PDOException $e) {
        $error = "Database error. Please try again.";
    }
} else {
    $error = "No reset token provided.";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - NISU Scoring System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Your existing CSS styles here */
        :root {
            --primary: #1a4b8c;
            --primary-dark: #0d3a73;
            --secondary: #b38e22;
            --light: #f8f9fa;
            --dark: #343a40;
            --success: #28a745;
            --danger: #dc3545;
            --shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }
        
        body {
            background: linear-gradient(rgba(26, 75, 140, 0.85), rgba(13, 58, 115, 0.9));
            background-size: cover;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }
        
        .reset-container {
            background-color: white;
            border-radius: 12px;
            box-shadow: var(--shadow);
            width: 100%;
            max-width: 450px;
            overflow: hidden;
            border: 3px solid var(--secondary);
        }
        
        .reset-header {
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: white;
            padding: 30px 25px;
            text-align: center;
            border-bottom: 4px solid var(--secondary);
        }
        
        .reset-form {
            padding: 35px;
        }
        
        .form-group {
            margin-bottom: 25px;
        }
        
        .form-control {
            width: 100%;
            padding: 14px 18px;
            border: 2px solid #e1e5eb;
            border-radius: 8px;
            font-size: 16px;
        }
        
        .btn-reset {
            width: 100%;
            padding: 15px;
            background: linear-gradient(135deg, var(--secondary), #8a6a1a);
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 17px;
            font-weight: 600;
            cursor: pointer;
        }
        
        .alert {
            padding: 14px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .alert-success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
    </style>
</head>
<body>
    <div class="reset-container">
        <div class="reset-header">
            <h1>Reset Your Password</h1>
            <p>NISU Scoring System</p>
        </div>
        
        <div class="reset-form">
            <?php if ($success): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?php echo $success; ?>
                </div>
                <div style="text-align: center;">
                    <a href="index.php" style="color: var(--secondary); text-decoration: none;">
                        <i class="fas fa-arrow-left"></i> Back to Login
                    </a>
                </div>
            <?php elseif ($error): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                </div>
                <div style="text-align: center;">
                    <a href="index.php" style="color: var(--secondary); text-decoration: none;">
                        <i class="fas fa-arrow-left"></i> Back to Login
                    </a>
                </div>
            <?php else: ?>
                <form method="POST">
                    <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
                    
                    <div class="form-group">
                        <label for="new_password">New Password</label>
                        <input type="password" id="new_password" name="new_password" class="form-control" 
                               placeholder="Enter new password" required minlength="6">
                    </div>
                    
                    <div class="form-group">
                        <label for="confirm_password">Confirm New Password</label>
                        <input type="password" id="confirm_password" name="confirm_password" class="form-control" 
                               placeholder="Confirm new password" required minlength="6">
                    </div>
                    
                    <button type="submit" class="btn-reset">
                        <i class="fas fa-key"></i> Reset Password
                    </button>
                </form>
                
                <div style="text-align: center; margin-top: 20px;">
                    <a href="index.php" style="color: var(--secondary); text-decoration: none;">
                        <i class="fas fa-arrow-left"></i> Back to Login
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>