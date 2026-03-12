<?php
// main_admin_dashboard.php
session_start();
require_once 'db_connection.php';

// Check if user is logged in and is a MainAdmin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'MainAdmin') {
    header("Location: index.php");
    exit();
}

// Get dashboard statistics
try {
    // Total events
    $stmt = $pdo->prepare("SELECT COUNT(*) as total_events FROM events");
    $stmt->execute();
    $total_events = $stmt->fetch()['total_events'];
    
    // Total participants
    $stmt = $pdo->prepare("SELECT COUNT(*) as total_participants FROM participants");
    $stmt->execute();
    $total_participants = $stmt->fetch()['total_participants'];
    
    // Total judges
    $stmt = $pdo->prepare("SELECT COUNT(*) as total_judges FROM users WHERE role = 'Judge'");
    $stmt->execute();
    $total_judges = $stmt->fetch()['total_judges'];
    
    // Total admins
    $stmt = $pdo->prepare("SELECT COUNT(*) as total_admins FROM users WHERE role = 'Admin'");
    $stmt->execute();
    $total_admins = $stmt->fetch()['total_admins'];
    
    // Total criteria sets
    $stmt = $pdo->prepare("SELECT COUNT(*) as total_criteria FROM criteria");
    $stmt->execute();
    $total_criteria = $stmt->fetch()['total_criteria'];
    
    // Recent events
    $stmt = $pdo->prepare("SELECT e.*, u.full_name as created_by_name FROM events e LEFT JOIN users u ON e.created_by = u.user_id ORDER BY e.created_at DESC LIMIT 5");
    $stmt->execute();
    $recent_events = $stmt->fetchAll();
    
    // Recent users
    $stmt = $pdo->prepare("SELECT * FROM users ORDER BY created_at DESC LIMIT 5");
    $stmt->execute();
    $recent_users = $stmt->fetchAll();
    
    // System statistics
    $stmt = $pdo->prepare("SELECT COUNT(*) as total_scores FROM scores");
    $stmt->execute();
    $total_scores = $stmt->fetch()['total_scores'];
    
    // Get events with criteria status
    $stmt = $pdo->prepare("
        SELECT e.event_id, e.event_name, 
               COUNT(c.criteria_id) as criteria_count,
               COALESCE(SUM(c.percentage), 0) as total_percentage
        FROM events e
        LEFT JOIN criteria c ON e.event_id = c.event_id
        GROUP BY e.event_id, e.event_name
        ORDER BY e.event_date DESC
        LIMIT 5
    ");
    $stmt->execute();
    $events_with_criteria = $stmt->fetchAll();
    
} catch (PDOException $e) {
    error_log("Database error: " . $e->getMessage());
    $error = "Unable to load dashboard data.";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Main Admin Dashboard - Scoring System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #1a4b8c;
            --primary-dark: #0d3a73;
            --secondary: #b38e22;
            --secondary-light: #f5d76e;
            --secondary-dark: #8a6a1a;
            --light: #f8f9fa;
            --dark: #343a40;
            --success: #28a745;
            --danger: #dc3545;
            --warning: #ffc107;
            --info: #17a2b8;
            --shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            --sidebar-width: 250px;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background-color: #f0f2f5;
            color: var(--dark);
            display: flex;
            min-height: 100vh;
        }

        /* Main Content Styles */
        .main-content {
            flex: 1;
            margin-left: var(--sidebar-width);
            padding: 20px;
            transition: all 0.3s;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background-color: white;
            padding: 15px 25px;
            border-radius: 10px;
            box-shadow: var(--shadow);
            margin-bottom: 25px;
        }

        .page-title h1 {
            font-size: 24px;
            font-weight: 600;
            color: var(--primary);
        }

        .page-title p {
            font-size: 14px;
            color: #6c757d;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .user-avatar {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--secondary), var(--secondary-dark));
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 18px;
        }

        .user-details h4 {
            font-size: 16px;
            font-weight: 600;
        }

        .user-details p {
            font-size: 13px;
            color: #6c757d;
        }

        .logout-btn {
            background: var(--secondary);
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.3s;
        }

        .logout-btn:hover {
            background: var(--secondary-dark);
        }

        /* Dashboard Cards */
        .dashboard-cards {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .card {
            background-color: white;
            border-radius: 10px;
            box-shadow: var(--shadow);
            padding: 25px;
            transition: transform 0.3s;
        }

        .card:hover {
            transform: translateY(-5px);
        }

        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .card-title {
            font-size: 16px;
            font-weight: 600;
            color: #6c757d;
        }

        .card-icon {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            color: white;
        }

        .card-icon.events {
            background: linear-gradient(135deg, #4e73df, #2e59d9);
        }

        .card-icon.participants {
            background: linear-gradient(135deg, #1cc88a, #17a673);
        }

        .card-icon.judges {
            background: linear-gradient(135deg, #f6c23e, #dda20a);
        }

        .card-icon.admins {
            background: linear-gradient(135deg, #36b9cc, #258391);
        }

        .card-icon.criteria {
            background: linear-gradient(135deg, #e74a3b, #be2617);
        }

        .card-icon.scores {
            background: linear-gradient(135deg, #6f42c1, #59359a);
        }

        .card-value {
            font-size: 28px;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 5px;
        }

        .card-footer {
            font-size: 13px;
            color: #6c757d;
            display: flex;
            align-items: center;
        }

        .card-footer i {
            margin-right: 5px;
            color: var(--success);
        }

        /* Content Sections */
        .content-section {
            background-color: white;
            border-radius: 10px;
            box-shadow: var(--shadow);
            padding: 25px;
            margin-bottom: 25px;
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #e3e6f0;
        }

        .section-title {
            font-size: 20px;
            font-weight: 600;
            color: var(--primary);
        }

        .btn {
            padding: 10px 20px;
            border-radius: 5px;
            border: none;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            font-size: 14px;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--secondary), var(--secondary-dark));
            color: white;
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, var(--secondary-light), var(--secondary));
            box-shadow: 0 4px 10px rgba(179, 142, 34, 0.3);
        }

        .btn-outline {
            background: transparent;
            border: 1px solid var(--secondary);
            color: var(--secondary-dark);
        }

        .btn-outline:hover {
            background: var(--secondary);
            color: white;
        }

        /* Table Styles */
        .table-responsive {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            background-color: #f8f9fc;
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: var(--primary);
            border-bottom: 1px solid #e3e6f0;
        }

        td {
            padding: 15px;
            border-bottom: 1px solid #e3e6f0;
        }

        tr:hover {
            background-color: #f8f9fc;
        }

        .status-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }

        .status-active {
            background-color: #d4edda;
            color: #155724;
        }

        .status-pending {
            background-color: #fff3cd;
            color: #856404;
        }

        .status-inactive {
            background-color: #f8d7da;
            color: #721c24;
        }

        .status-complete {
            background-color: #d1ecf1;
            color: #0c5460;
        }

        .status-incomplete {
            background-color: #ffeaa7;
            color: #856404;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
        }

        .action-btn {
            width: 35px;
            height: 35px;
            border-radius: 5px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
        }

        .edit-btn {
            background-color: #e8f4fd;
            color: #17a2b8;
        }

        .edit-btn:hover {
            background-color: #17a2b8;
            color: white;
        }

        .delete-btn {
            background-color: #fde8e8;
            color: #dc3545;
        }

        .delete-btn:hover {
            background-color: #dc3545;
            color: white;
        }

        .view-btn {
            background-color: #e8f5e8;
            color: #28a745;
        }

        .view-btn:hover {
            background-color: #28a745;
            color: white;
        }

        /* Responsive Styles */
        @media (max-width: 992px) {
            .main-content {
                margin-left: 70px;
            }
        }

        @media (max-width: 768px) {
            .dashboard-cards {
                grid-template-columns: 1fr;
            }
            
            .topbar {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }
            
            .user-info {
                width: 100%;
                justify-content: space-between;
            }
        }

        @media (max-width: 576px) {
            .main-content {
                padding: 15px;
                margin-left: 0;
            }
            
            body {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <!-- Include Sidebar -->
    <?php include 'main_admin_sidebar.php'; ?>
    
    <!-- Main Content -->
    <div class="main-content">
        <!-- Topbar -->
        <div class="topbar">
            <div class="page-title">
                <h1>Main Admin Dashboard</h1>
                <p>Welcome back, <?php echo $_SESSION['full_name']; ?>! Here's the complete system overview.</p>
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
        
        <!-- Dashboard Cards -->
        <div class="dashboard-cards">
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Total Events</div>
                    <div class="card-icon events">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                </div>
                <div class="card-value"><?php echo $total_events; ?></div>
                <div class="card-footer">
                    <i class="fas fa-arrow-up"></i> All system events
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Total Participants</div>
                    <div class="card-icon participants">
                        <i class="fas fa-users"></i>
                    </div>
                </div>
                <div class="card-value"><?php echo $total_participants; ?></div>
                <div class="card-footer">
                    <i class="fas fa-arrow-up"></i> Across all events
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Judges</div>
                    <div class="card-icon judges">
                        <i class="fas fa-user-tie"></i>
                    </div>
                </div>
                <div class="card-value"><?php echo $total_judges; ?></div>
                <div class="card-footer">
                    <i class="fas fa-check-circle"></i> System judges
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Admins</div>
                    <div class="card-icon admins">
                        <i class="fas fa-user-shield"></i>
                    </div>
                </div>
                <div class="card-value"><?php echo $total_admins; ?></div>
                <div class="card-footer">
                    <i class="fas fa-users"></i> Event administrators
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Criteria Sets</div>
                    <div class="card-icon criteria">
                        <i class="fas fa-list-alt"></i>
                    </div>
                </div>
                <div class="card-value"><?php echo $total_criteria; ?></div>
                <div class="card-footer">
                    <i class="fas fa-plus-circle"></i> All criteria sets
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Scores Recorded</div>
                    <div class="card-icon scores">
                        <i class="fas fa-chart-bar"></i>
                    </div>
                </div>
                <div class="card-value"><?php echo $total_scores; ?></div>
                <div class="card-footer">
                    <i class="fas fa-database"></i> Total score entries
                </div>
            </div>
        </div>
        
        <!-- Recent Events Section -->
        <div class="content-section">
            <div class="section-header">
                <h2 class="section-title">Recent Events</h2>
                <a href="main_admin_events.php" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Manage All Events
                </a>
            </div>
            
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Event Name</th>
                            <th>Date</th>
                            <th>Created By</th>
                            <th>Participants</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_events as $event): 
                            // Get participant count for this event
                            $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM participants WHERE event_id = ?");
                            $stmt->execute([$event['event_id']]);
                            $participant_count = $stmt->fetch()['count'];
                            
                            $status = (strtotime($event['event_date']) > time()) ? 'Active' : 'Completed';
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars($event['event_name']); ?></td>
                            <td><?php echo date('M j, Y', strtotime($event['event_date'])); ?></td>
                            <td><?php echo htmlspecialchars($event['created_by_name']); ?></td>
                            <td><?php echo $participant_count; ?></td>
                            <td>
                                <span class="status-badge <?php echo $status === 'Active' ? 'status-active' : 'status-inactive'; ?>">
                                    <?php echo $status; ?>
                                </span>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <a href="main_admin_events.php?action=view&id=<?php echo $event['event_id']; ?>" class="action-btn view-btn">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="main_admin_events.php?action=edit&id=<?php echo $event['event_id']; ?>" class="action-btn edit-btn">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <a href="main_admin_events.php?action=delete&id=<?php echo $event['event_id']; ?>" class="action-btn delete-btn" onclick="return confirm('Are you sure?')">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Recent Users Section -->
        <div class="content-section">
            <div class="section-header">
                <h2 class="section-title">Recent Users</h2>
                <a href="main_admin_users.php" class="btn btn-primary">
                    <i class="fas fa-user-plus"></i> Add New User
                </a>
            </div>
            
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Full Name</th>
                            <th>Username</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_users as $user): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($user['full_name']); ?></td>
                            <td><?php echo htmlspecialchars($user['username']); ?></td>
                            <td><?php echo htmlspecialchars($user['email']); ?></td>
                            <td>
                                <span class="status-badge <?php echo $user['role'] === 'MainAdmin' ? 'status-active' : ($user['role'] === 'Admin' ? 'status-pending' : 'status-inactive'); ?>">
                                    <?php echo $user['role']; ?>
                                </span>
                            </td>
                            <td>
                                <span class="status-badge <?php echo $user['is_active'] ? 'status-active' : 'status-inactive'; ?>">
                                    <?php echo $user['is_active'] ? 'Active' : 'Inactive'; ?>
                                </span>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <a href="main_admin_users.php?action=edit&id=<?php echo $user['user_id']; ?>" class="action-btn edit-btn">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <a href="main_admin_users.php?action=delete&id=<?php echo $user['user_id']; ?>" class="action-btn delete-btn" onclick="return confirm('Are you sure?')">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Events Criteria Status Section -->
        <div class="content-section">
            <div class="section-header">
                <h2 class="section-title">Events Criteria Status</h2>
                <a href="main_admin_criteria.php" class="btn btn-outline">
                    <i class="fas fa-list-alt"></i> Manage Criteria
                </a>
            </div>
            
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Event Name</th>
                            <th>Criteria Count</th>
                            <th>Total Percentage</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($events_with_criteria as $event): 
                            $status = $event['total_percentage'] == 100 ? 'Complete' : 'Incomplete';
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars($event['event_name']); ?></td>
                            <td><?php echo $event['criteria_count']; ?></td>
                            <td><?php echo $event['total_percentage']; ?>%</td>
                            <td>
                                <span class="status-badge <?php echo $status === 'Complete' ? 'status-complete' : 'status-incomplete'; ?>">
                                    <?php echo $status; ?>
                                </span>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <a href="main_admin_criteria.php?event_id=<?php echo $event['event_id']; ?>" class="action-btn view-btn">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="main_admin_criteria.php?action=add&event_id=<?php echo $event['event_id']; ?>" class="action-btn edit-btn">
                                        <i class="fas fa-plus"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        function logout() {
            if (confirm('Are you sure you want to logout?')) {
                window.location.href = 'logout.php';
            }
        }
    </script>
</body>
</html>