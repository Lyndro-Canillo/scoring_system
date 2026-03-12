<?php
// main_admin_users.php
session_start();
require_once 'db_connection.php';

// Check if user is logged in and is a MainAdmin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'MainAdmin') {
    header("Location: index.php");
    exit();
}

// Handle form actions
$action = $_GET['action'] ?? '';
$user_id = $_GET['id'] ?? '';
$message = '';
$message_type = '';

try {
    // Handle delete action
    if ($action === 'delete' && $user_id) {
        // Prevent deleting own account
        if ($user_id == $_SESSION['user_id']) {
            $message = "You cannot delete your own account!";
            $message_type = "error";
        } else {
            $stmt = $pdo->prepare("DELETE FROM users WHERE user_id = ?");
            if ($stmt->execute([$user_id])) {
                $message = "User deleted successfully!";
                $message_type = "success";
            } else {
                $message = "Error deleting user!";
                $message_type = "error";
            }
        }
    }

    // Handle form submission for add/edit
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $user_id = $_POST['user_id'] ?? '';
        $username = trim($_POST['username']);
        $password = $_POST['password'];
        $full_name = trim($_POST['full_name']);
        $email = trim($_POST['email']);
        $role = $_POST['role'];
        $is_active = isset($_POST['is_active']) ? 1 : 0;

        // Validate inputs
        if (empty($username) || empty($full_name) || empty($email) || empty($role)) {
            $message = "Please fill in all required fields!";
            $message_type = "error";
        } else {
            // Check if username already exists (for new users or when changing username)
            $check_stmt = $pdo->prepare("SELECT user_id FROM users WHERE username = ? AND user_id != ?");
            $check_stmt->execute([$username, $user_id]);
            
            if ($check_stmt->fetch()) {
                $message = "Username already exists!";
                $message_type = "error";
            } else {
                if ($user_id) {
                    // Update existing user
                    if (!empty($password)) {
                        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                        $stmt = $pdo->prepare("UPDATE users SET username = ?, password = ?, full_name = ?, email = ?, role = ?, is_active = ? WHERE user_id = ?");
                        $stmt->execute([$username, $hashed_password, $full_name, $email, $role, $is_active, $user_id]);
                    } else {
                        $stmt = $pdo->prepare("UPDATE users SET username = ?, full_name = ?, email = ?, role = ?, is_active = ? WHERE user_id = ?");
                        $stmt->execute([$username, $full_name, $email, $role, $is_active, $user_id]);
                    }
                    $message = "User updated successfully!";
                    $message_type = "success";
                } else {
                    // Add new user
                    if (empty($password)) {
                        $message = "Password is required for new users!";
                        $message_type = "error";
                    } else {
                        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                        $stmt = $pdo->prepare("INSERT INTO users (username, password, full_name, email, role, is_active) VALUES (?, ?, ?, ?, ?, ?)");
                        $stmt->execute([$username, $hashed_password, $full_name, $email, $role, $is_active]);
                        $message = "User added successfully!";
                        $message_type = "success";
                    }
                }
            }
        }
    }

    // Get user data for editing
    $edit_user = null;
    if ($action === 'edit' && $user_id) {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $edit_user = $stmt->fetch();
        
        if (!$edit_user) {
            $message = "User not found!";
            $message_type = "error";
            $action = '';
        }
    }

    // Get all users with pagination
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $limit = 10;
    $offset = ($page - 1) * $limit;

    // Get total count
    $stmt = $pdo->query("SELECT COUNT(*) FROM users");
    $total_users = $stmt->fetchColumn();
    $total_pages = ceil($total_users / $limit);

    // Get users with pagination
    $stmt = $pdo->prepare("SELECT * FROM users ORDER BY created_at DESC LIMIT ? OFFSET ?");
    $stmt->bindValue(1, $limit, PDO::PARAM_INT);
    $stmt->bindValue(2, $offset, PDO::PARAM_INT);
    $stmt->execute();
    $users = $stmt->fetchAll();

    // Get user statistics
    $stmt = $pdo->query("SELECT role, COUNT(*) as count FROM users GROUP BY role");
    $role_stats = $stmt->fetchAll();

    $stmt = $pdo->query("SELECT COUNT(*) as active_count FROM users WHERE is_active = 1");
    $active_users = $stmt->fetch()['active_count'];

} catch (PDOException $e) {
    error_log("Database error: " . $e->getMessage());
    $message = "Database error occurred!";
    $message_type = "error";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users - Main Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        <?php include 'admin_styles.php'; ?>
        
        .stats-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }
        
        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: var(--shadow);
            text-align: center;
        }
        
        .stat-value {
            font-size: 24px;
            font-weight: bold;
            color: var(--primary);
            margin-bottom: 5px;
        }
        
        .stat-label {
            color: #6c757d;
            font-size: 14px;
        }
        
        .search-filter {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: var(--shadow);
            margin-bottom: 20px;
        }
        
        .filter-row {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
        }
        
        .filter-group {
            flex: 1;
            min-width: 200px;
        }
        
        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-top: 10px;
        }
        
        .user-avatar-small {
            width: 35px;
            height: 35px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--secondary), var(--secondary-dark));
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 14px;
        }
        
        .pagination {
            display: flex;
            justify-content: center;
            gap: 5px;
            margin-top: 20px;
        }
        
        .page-link {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
            text-decoration: none;
            color: var(--primary);
        }
        
        .page-link.active {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }
        
        .page-link:hover:not(.active) {
            background: #f8f9fa;
        }
        
        .form-actions {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            margin-top: 20px;
        }
        
        .password-toggle {
            position: absolute;
            right: 10px;
            top: 38px;
            cursor: pointer;
            color: #6c757d;
        }
        
        .password-field {
            position: relative;
        }
    </style>
</head>
<body>
    <?php include 'main_admin_sidebar.php'; ?>
    
    <!-- Main Content -->
    <div class="main-content">
        <!-- Topbar -->
        <div class="topbar">
            <div class="page-title">
                <h1>Manage Users</h1>
                <p>Create, edit, and manage system users</p>
            </div>
            
            <div class="user-info">
                <div class="user-avatar"><?php echo substr($_SESSION['full_name'], 0, 1); ?></div>
                <div class="user-details">
                    <h4><?php echo $_SESSION['full_name']; ?></h4>
                    <p>Main Administrator</p>
                </div>
                <button class="logout-btn" onclick="logout()">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </button>
            </div>
        </div>
        
        <!-- Message Alert -->
        <?php if ($message): ?>
        <div class="alert <?php echo $message_type === 'success' ? 'alert-success' : 'alert-error'; ?>" style="display: block;">
            <?php echo $message; ?>
        </div>
        <?php endif; ?>
        
        <!-- User Statistics -->
        <div class="stats-cards">
            <div class="stat-card">
                <div class="stat-value"><?php echo $total_users; ?></div>
                <div class="stat-label">Total Users</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $active_users; ?></div>
                <div class="stat-label">Active Users</div>
            </div>
            <?php foreach ($role_stats as $stat): ?>
            <div class="stat-card">
                <div class="stat-value"><?php echo $stat['count']; ?></div>
                <div class="stat-label"><?php echo $stat['role']; ?>s</div>
            </div>
            <?php endforeach; ?>
        </div>
        
        <!-- Search and Filter -->
        <div class="search-filter">
            <div class="filter-row">
                <div class="filter-group">
                    <label class="form-label">Search Users</label>
                    <input type="text" id="searchInput" class="form-control" placeholder="Search by name, username, or email...">
                </div>
                <div class="filter-group">
                    <label class="form-label">Filter by Role</label>
                    <select id="roleFilter" class="form-control">
                        <option value="">All Roles</option>
                        <option value="MainAdmin">Main Admin</option>
                        <option value="Admin">Admin</option>
                        <option value="Judge">Judge</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label class="form-label">Filter by Status</label>
                    <select id="statusFilter" class="form-control">
                        <option value="">All Status</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
            </div>
        </div>
        
        <!-- Users Table -->
        <div class="content-section">
            <div class="section-header">
                <h2 class="section-title">All Users</h2>
                <button class="btn btn-primary" onclick="showUserModal()">
                    <i class="fas fa-user-plus"></i> Add New User
                </button>
            </div>
            
            <div class="table-responsive">
                <table id="usersTable">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Username</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user): ?>
                        <tr>
                            <td>
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <div class="user-avatar-small">
                                        <?php echo substr($user['full_name'], 0, 1); ?>
                                    </div>
                                    <div>
                                        <strong><?php echo htmlspecialchars($user['full_name']); ?></strong>
                                    </div>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars($user['username']); ?></td>
                            <td><?php echo htmlspecialchars($user['email']); ?></td>
                            <td>
                                <span class="status-badge <?php 
                                    echo $user['role'] === 'MainAdmin' ? 'status-active' : 
                                         ($user['role'] === 'Admin' ? 'status-pending' : 'status-inactive'); 
                                ?>">
                                    <?php echo $user['role']; ?>
                                </span>
                            </td>
                            <td>
                                <span class="status-badge <?php echo $user['is_active'] ? 'status-active' : 'status-inactive'; ?>">
                                    <?php echo $user['is_active'] ? 'Active' : 'Inactive'; ?>
                                </span>
                            </td>
                            <td><?php echo date('M j, Y', strtotime($user['created_at'])); ?></td>
                            <td>
                                <div class="action-buttons">
                                    <button class="action-btn edit-btn" onclick="editUser(<?php echo $user['user_id']; ?>)">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <?php if ($user['user_id'] != $_SESSION['user_id']): ?>
                                    <a href="?action=delete&id=<?php echo $user['user_id']; ?>" class="action-btn delete-btn" onclick="return confirm('Are you sure you want to delete this user?')">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                    <?php else: ?>
                                    <button class="action-btn" style="background: #f8f9fa; color: #6c757d; cursor: not-allowed;" title="Cannot delete your own account">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                    <a href="?page=<?php echo $i; ?>" class="page-link <?php echo $i == $page ? 'active' : ''; ?>">
                        <?php echo $i; ?>
                    </a>
                <?php endfor; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- User Modal -->
    <div class="modal" id="userModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title" id="modalTitle">Add New User</h3>
                <button class="close-modal" onclick="hideUserModal()">&times;</button>
            </div>
            <form method="POST" id="userForm">
                <input type="hidden" name="user_id" id="userId">
                <div class="modal-body">
                    <div class="form-group">
                        <label class="form-label" for="full_name">Full Name *</label>
                        <input type="text" class="form-control" id="full_name" name="full_name" required>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="username">Username *</label>
                        <input type="text" class="form-control" id="username" name="username" required>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="email">Email Address *</label>
                        <input type="email" class="form-control" id="email" name="email" required>
                    </div>
                    
                    <div class="form-group password-field">
                        <label class="form-label" for="password">
                            Password <?php echo $action === 'edit' ? '(leave blank to keep current)' : '*'; ?>
                        </label>
                        <input type="password" class="form-control" id="password" name="password" <?php echo $action !== 'edit' ? 'required' : ''; ?>>
                        <span class="password-toggle" onclick="togglePassword()">
                            <i class="fas fa-eye"></i>
                        </span>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="role">Role *</label>
                        <select class="form-control" id="role" name="role" required>
                            <option value="">Select Role</option>
                            <option value="MainAdmin">Main Admin</option>
                            <option value="Admin">Admin</option>
                            <option value="Judge">Judge</option>
                        </select>
                    </div>
                    
                    <div class="checkbox-group">
                        <input type="checkbox" id="is_active" name="is_active" value="1" checked>
                        <label for="is_active">Active User</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="hideUserModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save User</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function logout() {
            if (confirm('Are you sure you want to logout?')) {
                window.location.href = 'logout.php';
            }
        }
        
        function showUserModal() {
            document.getElementById('userModal').style.display = 'flex';
            document.getElementById('modalTitle').textContent = 'Add New User';
            document.getElementById('userForm').reset();
            document.getElementById('userId').value = '';
            document.getElementById('password').required = true;
        }
        
        function hideUserModal() {
            document.getElementById('userModal').style.display = 'none';
        }
        
        function editUser(userId) {
            // In a real application, you would fetch user data via AJAX
            // For now, we'll redirect to the edit page
            window.location.href = '?action=edit&id=' + userId;
        }
        
        function togglePassword() {
            const passwordField = document.getElementById('password');
            const toggleIcon = document.querySelector('.password-toggle i');
            
            if (passwordField.type === 'password') {
                passwordField.type = 'text';
                toggleIcon.className = 'fas fa-eye-slash';
            } else {
                passwordField.type = 'password';
                toggleIcon.className = 'fas fa-eye';
            }
        }
        
        // Search and filter functionality
        document.getElementById('searchInput').addEventListener('input', filterUsers);
        document.getElementById('roleFilter').addEventListener('change', filterUsers);
        document.getElementById('statusFilter').addEventListener('change', filterUsers);
        
        function filterUsers() {
            const search = document.getElementById('searchInput').value.toLowerCase();
            const role = document.getElementById('roleFilter').value;
            const status = document.getElementById('statusFilter').value;
            const rows = document.querySelectorAll('#usersTable tbody tr');
            
            rows.forEach(row => {
                const name = row.cells[0].textContent.toLowerCase();
                const username = row.cells[1].textContent.toLowerCase();
                const email = row.cells[2].textContent.toLowerCase();
                const userRole = row.cells[3].textContent.trim();
                const userStatus = row.cells[4].textContent.trim();
                
                const matchesSearch = name.includes(search) || username.includes(search) || email.includes(search);
                const matchesRole = !role || userRole === role;
                const matchesStatus = !status || 
                    (status === 'active' && userStatus === 'Active') ||
                    (status === 'inactive' && userStatus === 'Inactive');
                
                row.style.display = matchesSearch && matchesRole && matchesStatus ? '' : 'none';
            });
        }
        
        // Auto-fill form if editing
        <?php if ($action === 'edit' && $edit_user): ?>
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('userModal').style.display = 'flex';
            document.getElementById('modalTitle').textContent = 'Edit User';
            document.getElementById('userId').value = '<?php echo $edit_user['user_id']; ?>';
            document.getElementById('full_name').value = '<?php echo addslashes($edit_user['full_name']); ?>';
            document.getElementById('username').value = '<?php echo addslashes($edit_user['username']); ?>';
            document.getElementById('email').value = '<?php echo addslashes($edit_user['email']); ?>';
            document.getElementById('role').value = '<?php echo $edit_user['role']; ?>';
            document.getElementById('is_active').checked = <?php echo $edit_user['is_active'] ? 'true' : 'false'; ?>;
            document.getElementById('password').required = false;
        });
        <?php endif; ?>
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('userModal');
            if (event.target === modal) {
                hideUserModal();
            }
        }
    </script>
</body>
</html>