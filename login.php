<?php
// login.php
include 'config.php';

if ($_POST) {
    $database = new Database();
    $db = $database->getConnection();
    
    $email = $_POST['email'];
    $password = $_POST['password'];
    $role = $_POST['role'];
    
    // Validate inputs
    if (empty($email) || empty($password) || empty($role)) {
        echo json_encode(['success' => false, 'message' => 'All fields are required']);
        exit;
    }
    
    try {
        // Query to check user credentials
        $query = "SELECT user_id, username, password, full_name, role, email FROM users WHERE email = :email AND role = :role";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':email', $email);
        $stmt->bindParam(':role', $role);
        $stmt->execute();
        
        if ($stmt->rowCount() == 1) {
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $hashed_password = $row['password'];
            
            // Verify password
            if (password_verify($password, $hashed_password)) {
                // Password is correct, start session
                $_SESSION['user_id'] = $row['user_id'];
                $_SESSION['username'] = $row['username'];
                $_SESSION['full_name'] = $row['full_name'];
                $_SESSION['role'] = $row['role'];
                $_SESSION['email'] = $row['email'];
                $_SESSION['loggedin'] = true;
                
                echo json_encode([
                    'success' => true, 
                    'message' => 'Login successful!', 
                    'role' => $row['role'],
                    'redirect' => getRedirectUrl($row['role'])
                ]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Invalid password']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'No user found with these credentials']);
        }
    } catch(PDOException $exception) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $exception->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
}

function getRedirectUrl($role) {
    switch($role) {
        case 'MainAdmin':
            return 'mainadmin_dashboard.php';
        case 'Admin':
            return 'admin_dashboard.php';
        case 'Judge':
            return 'judge_dashboard.php';
        default:
            return 'dashboard.php';
    }
}
?>