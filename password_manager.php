<?php
// password_manager.php
// Comprehensive Password Management Tool

// I-display ang form para sa password management
echo '
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Password Manager - Scoring System</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 800px;
            margin: 50px auto;
            padding: 20px;
            background-color: #f5f5f5;
        }
        .container {
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        h2 {
            color: #1a4b8c;
            text-align: center;
            margin-bottom: 30px;
        }
        .tabs {
            display: flex;
            margin-bottom: 20px;
            border-bottom: 2px solid #e1e5eb;
        }
        .tab {
            padding: 12px 20px;
            cursor: pointer;
            background: #f8f9fa;
            border: 1px solid #e1e5eb;
            border-bottom: none;
            margin-right: 5px;
            border-radius: 5px 5px 0 0;
        }
        .tab.active {
            background: #1a4b8c;
            color: white;
            border-color: #1a4b8c;
        }
        .tab-content {
            display: none;
        }
        .tab-content.active {
            display: block;
        }
        .form-group {
            margin-bottom: 20px;
        }
        label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
            color: #34495e;
        }
        input[type="password"], input[type="text"], select {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 16px;
        }
        button {
            background: #1a4b8c;
            color: white;
            padding: 12px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 16px;
            width: 100%;
        }
        button:hover {
            background: #0d3a73;
        }
        .result {
            margin-top: 20px;
            padding: 15px;
            background: #e8f5e9;
            border: 1px solid #4caf50;
            border-radius: 4px;
            word-break: break-all;
        }
        .error {
            margin-top: 20px;
            padding: 15px;
            background: #ffebee;
            border: 1px solid #f44336;
            border-radius: 4px;
        }
        .warning {
            margin-top: 20px;
            padding: 15px;
            background: #fff3cd;
            border: 1px solid #ffc107;
            border-radius: 4px;
            color: #856404;
        }
        .info {
            background: #e3f2fd;
            padding: 15px;
            border-radius: 4px;
            margin-bottom: 20px;
            border-left: 4px solid #2196f3;
        }
        .sql-code {
            background: #f5f5f5;
            padding: 15px;
            border-radius: 4px;
            margin-top: 20px;
            font-family: monospace;
            white-space: pre-wrap;
            border: 1px solid #ddd;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        th {
            background: #1a4b8c;
            color: white;
        }
        tr:hover {
            background: #f5f5f5;
        }
        .danger-btn {
            background: #dc3545;
        }
        .danger-btn:hover {
            background: #c82333;
        }
    </style>
</head>
<body>
    <div class="container">
        <h2>🔐 Password Manager - Scoring System</h2>
        
        <div class="tabs">
            <div class="tab active" onclick="switchTab(\'hash\')">Generate Hash</div>
            <div class="tab" onclick="switchTab(\'convert\')">Convert to Plain Text</div>
            <div class="tab" onclick="switchTab(\'users\')">View Users</div>
        </div>

        <!-- Hash Generation Tab -->
        <div id="hash-tab" class="tab-content active">
            <div class="info">
                <strong>🔒 Secure Password Hashing:</strong> This tool generates secure password hashes using PHP\'s password_hash() function. 
                Always use hashed passwords in production for security.
            </div>

            <form method="POST">
                <input type="hidden" name="action" value="generate_hash">
                <div class="form-group">
                    <label for="password">Enter Password to Hash:</label>
                    <input type="password" id="password" name="password" required 
                           placeholder="Enter plain text password">
                </div>
                
                <div class="form-group">
                    <label for="username">Username (for SQL generation):</label>
                    <input type="text" id="username" name="username" 
                           placeholder="Enter username">
                </div>
                
                <button type="submit">Generate Secure Hash</button>
            </form>';

// Process hash generation
if ($_SERVER['REQUEST_METHOD'] == 'POST' && $_POST['action'] == 'generate_hash') {
    $plain_password = $_POST['password'];
    $username = $_POST['username'];
    
    if (!empty($plain_password)) {
        // Generate the hash
        $hashed_password = password_hash($plain_password, PASSWORD_DEFAULT);
        
        echo '<div class="result">';
        echo '<strong>✅ Generated Secure Hash:</strong><br>';
        echo '<code>' . htmlspecialchars($hashed_password) . '</code>';
        echo '</div>';
        
        // Generate SQL statement
        if (!empty($username)) {
            $sql = "UPDATE users SET password = '" . $hashed_password . "' WHERE username = '" . $username . "';";
            
            echo '<div class="sql-code">';
            echo '<strong>📝 SQL Update Statement:</strong><br>';
            echo htmlspecialchars($sql);
            echo '</div>';
        }
        
        // Test verification
        echo '<div class="result">';
        echo '<strong>🔍 Verification Test:</strong><br>';
        if (password_verify($plain_password, $hashed_password)) {
            echo '✅ Password verification: SUCCESS - The hash works correctly!';
        } else {
            echo '❌ Password verification: FAILED - There is an issue with the hash.';
        }
        echo '</div>';
        
    } else {
        echo '<div class="error">Please enter a password to hash.</div>';
    }
}

echo '
        </div>

        <!-- Convert to Plain Text Tab -->
        <div id="convert-tab" class="tab-content">
            <div class="warning">
                <strong>⚠️ SECURITY WARNING:</strong> Converting hashed passwords to plain text is NOT recommended for production use. 
                This feature is for testing and development purposes only. Hashed passwords provide security by being irreversible.
            </div>

            <form method="POST">
                <input type="hidden" name="action" value="convert_to_plain">
                <div class="form-group">
                    <label for="hash_input">Enter Hashed Password:</label>
                    <input type="text" id="hash_input" name="hash_input" required 
                           placeholder="Enter the hashed password" style="font-family: monospace;">
                </div>
                
                <div class="form-group">
                    <label for="possible_passwords">Possible Passwords (one per line):</label>
                    <textarea id="possible_passwords" name="possible_passwords" rows="5" 
                              placeholder="Enter possible passwords to test, one per line"></textarea>
                </div>
                
                <button type="submit" class="danger-btn">Attempt to Find Plain Text</button>
            </form>';

// Process plain text conversion attempt
if ($_SERVER['REQUEST_METHOD'] == 'POST' && $_POST['action'] == 'convert_to_plain') {
    $hash_input = $_POST['hash_input'];
    $possible_passwords = $_POST['possible_passwords'];
    
    if (!empty($hash_input)) {
        echo '<div class="result">';
        echo '<strong>🔍 Hash Analysis:</strong><br>';
        echo 'Hash: <code>' . htmlspecialchars($hash_input) . '</code><br><br>';
        
        // Try common passwords first
        $common_passwords = ['password', '123456', 'admin', 'test', 'secret'];
        
        if (!empty($possible_passwords)) {
            $user_passwords = explode("\n", $possible_passwords);
            $common_passwords = array_merge($common_passwords, $user_passwords);
        }
        
        $found = false;
        foreach ($common_passwords as $test_password) {
            $test_password = trim($test_password);
            if (!empty($test_password) && password_verify($test_password, $hash_input)) {
                echo '<div style="color: #28a745; font-weight: bold;">✅ MATCH FOUND: "' . htmlspecialchars($test_password) . '"</div>';
                $found = true;
                break;
            }
        }
        
        if (!$found) {
            echo '<div style="color: #dc3545;">❌ No match found with provided passwords.</div>';
            echo '<br><strong>Note:</strong> Modern password hashing is designed to be irreversible. Without the original password or a successful brute-force attempt, the plain text cannot be recovered.';
        }
        
        echo '</div>';
        
    } else {
        echo '<div class="error">Please enter a hashed password.</div>';
    }
}

echo '
        </div>

        <!-- View Users Tab -->
        <div id="users-tab" class="tab-content">
            <div class="info">
                <strong>👥 User Database Overview:</strong> View all users and their password status.
            </div>';

// Display current users from database
try {
    // Database connection - adjust credentials as needed
    $host = '127.0.0.1';
    $dbname = 'scoring_system_db';
    $db_username = 'root';
    $db_password = '';
    
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $db_username, $db_password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    $stmt = $pdo->query("SELECT user_id, username, password, full_name, role, email, is_active FROM users");
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (count($users) > 0) {
        echo '<table>';
        echo '<tr>';
        echo '<th>ID</th>';
        echo '<th>Username</th>';
        echo '<th>Full Name</th>';
        echo '<th>Role</th>';
        echo '<th>Status</th>';
        echo '<th>Password Type</th>';
        echo '<th>Quick Actions</th>';
        echo '</tr>';
        
        foreach ($users as $user) {
            echo '<tr>';
            echo '<td>' . $user['user_id'] . '</td>';
            echo '<td>' . htmlspecialchars($user['username']) . '</td>';
            echo '<td>' . htmlspecialchars($user['full_name']) . '</td>';
            echo '<td>' . $user['role'] . '</td>';
            echo '<td>' . ($user['is_active'] ? '✅ Active' : '❌ Inactive') . '</td>';
            
            // Check password type
            $password_type = '✅ Hashed';
            $password_color = '#28a745';
            
            // Test if it\'s a common plain text password
            $common_plain = ['password', '123456', 'admin'];
            foreach ($common_plain as $test_pass) {
                if ($user['password'] === $test_pass || password_verify($test_pass, $user['password'])) {
                    if ($user['password'] === $test_pass) {
                        $password_type = '❌ Plain Text';
                        $password_color = '#dc3545';
                    }
                    break;
                }
            }
            
            echo '<td style="color: ' . $password_color . '; font-weight: bold;">' . $password_type . '</td>';
            
            echo '<td>';
            echo '<button onclick="setUserForHash(\'' . htmlspecialchars($user['username']) . '\')" 
                    style="padding: 5px 10px; font-size: 12px; width: auto; margin: 2px;">Set Hash</button>';
            echo '</td>';
            echo '</tr>';
        }
        echo '</table>';
        
        // Password security summary
        $plain_count = 0;
        foreach ($users as $user) {
            if ($user['password'] === 'password' || $user['password'] === '123456') {
                $plain_count++;
            }
        }
        
        if ($plain_count > 0) {
            echo '<div class="warning" style="margin-top: 20px;">';
            echo '<strong>Security Alert:</strong> ' . $plain_count . ' user(s) have plain text passwords. This is a security risk!';
            echo '</div>';
        }
        
    } else {
        echo '<p>No users found in the database.</p>';
    }
    
} catch (PDOException $e) {
    echo '<div class="error">Database connection failed: ' . $e->getMessage() . '</div>';
    echo '<div class="info">Make sure your database credentials are correct in the script.</div>';
}

echo '
        </div>
    </div>

    <script>
        function switchTab(tabName) {
            // Hide all tabs
            document.querySelectorAll(\'.tab-content\').forEach(tab => {
                tab.classList.remove(\'active\');
            });
            document.querySelectorAll(\'.tab\').forEach(tab => {
                tab.classList.remove(\'active\');
            });
            
            // Show selected tab
            document.getElementById(tabName + \'-tab\').classList.add(\'active\');
            event.target.classList.add(\'active\');
        }
        
        function setUserForHash(username) {
            switchTab(\'hash\');
            document.getElementById(\'username\').value = username;
            document.getElementById(\'username\').focus();
        }
        
        // Auto-switch to hash tab if there\'s a success message
        ' . (($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) ? 
           'switchTab(\'' . ($_POST['action'] == 'generate_hash' ? 'hash' : 'convert') . '\');' : '') . '
    </script>
</body>
</html>';
?> 