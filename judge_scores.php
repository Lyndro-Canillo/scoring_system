<?php
// Start session and check if user is logged in as Judge - MUST BE AT THE VERY TOP
session_start();
require_once 'db_connection.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Judge') {
    header("Location: index.php");
    exit();
}

// Get judge information
$judge_id = $_SESSION['user_id'];
$judge_name = $_SESSION['full_name'];

// Handle filters
$event_filter = $_GET['event'] ?? 'all';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$participant_search = $_GET['participant'] ?? '';

// Build query for scores
$where_conditions = ["s.judge_id = ?"];
$params = [$judge_id];

// Event filter
if ($event_filter !== 'all') {
    $where_conditions[] = "s.event_id = ?";
    $params[] = $event_filter;
}

// Date range filter
if (!empty($date_from)) {
    $where_conditions[] = "DATE(s.created_at) >= ?";
    $params[] = $date_from;
}

if (!empty($date_to)) {
    $where_conditions[] = "DATE(s.created_at) <= ?";
    $params[] = $date_to;
}

// Participant search
if (!empty($participant_search)) {
    $where_conditions[] = "(p.name LIKE ? OR p.name LIKE ?)";
    $params[] = "%$participant_search%";
    $params[] = "$participant_search%";
}

$where_clause = implode(" AND ", $where_conditions);

// Get scores with detailed information
$query = "SELECT 
            s.*,
            e.event_name,
            e.event_date,
            p.name as participant_name,
            p.organization,
            c.criteria_name,
            c.percentage,
            (s.score * c.percentage / 100) as weighted_score
          FROM scores s
          JOIN events e ON s.event_id = e.event_id
          JOIN participants p ON s.participant_id = p.participant_id
          JOIN criteria c ON s.criteria_id = c.criteria_id
          WHERE $where_clause
          ORDER BY s.created_at DESC, e.event_name, p.name";

try {
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $scores = $stmt->fetchAll();

    // Get events for filter dropdown
    $events_stmt = $pdo->prepare("
        SELECT DISTINCT e.event_id, e.event_name 
        FROM scores s 
        JOIN events e ON s.event_id = e.event_id 
        WHERE s.judge_id = ? 
        ORDER BY e.event_name
    ");
    $events_stmt->execute([$judge_id]);
    $events = $events_stmt->fetchAll();

    // Get statistics
    $stats_stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_scores,
            COUNT(DISTINCT s.event_id) as events_scored,
            COUNT(DISTINCT s.participant_id) as participants_scored,
            AVG(s.score) as average_score,
            MAX(s.created_at) as last_score_date
        FROM scores s 
        WHERE s.judge_id = ?
    ");
    $stats_stmt->execute([$judge_id]);
    $stats = $stats_stmt->fetch();

    // Calculate total weighted score
    $weighted_stmt = $pdo->prepare("
        SELECT SUM(s.score * c.percentage / 100) as total_weighted
        FROM scores s 
        JOIN criteria c ON s.criteria_id = c.criteria_id 
        WHERE s.judge_id = ?
    ");
    $weighted_stmt->execute([$judge_id]);
    $total_weighted = $weighted_stmt->fetch()['total_weighted'];

} catch (PDOException $e) {
    error_log("Database error: " . $e->getMessage());
    $error = "Unable to load scores data.";
    $scores = [];
    $events = [];
    $stats = ['total_scores' => 0, 'events_scored' => 0, 'participants_scored' => 0, 'average_score' => 0];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Scores - Judge Dashboard</title>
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

        /* Sidebar Styles */
        .sidebar {
            width: var(--sidebar-width);
            background: linear-gradient(180deg, var(--primary), var(--primary-dark));
            color: white;
            height: 100vh;
            position: fixed;
            left: 0;
            top: 0;
            overflow-y: auto;
            transition: all 0.3s;
            z-index: 1000;
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
        }

        .sidebar-header {
            padding: 25px 20px;
            text-align: center;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            background-color: rgba(0, 0, 0, 0.1);
        }

        .sidebar-header .logo {
            width: 70px;
            height: 70px;
            margin: 0 auto 15px;
            background-color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 3px solid var(--secondary);
        }

        .sidebar-header h2 {
            font-size: 20px;
            font-weight: 600;
            margin-bottom: 5px;
        }

        .sidebar-header p {
            font-size: 14px;
            opacity: 0.8;
        }

        .sidebar-menu {
            padding: 20px 0;
        }

        .menu-item {
            padding: 14px 25px;
            display: flex;
            align-items: center;
            cursor: pointer;
            transition: all 0.3s;
            border-left: 4px solid transparent;
            text-decoration: none;
            color: white;
        }

        .menu-item:hover {
            background-color: rgba(255, 255, 255, 0.1);
            border-left-color: var(--secondary);
        }

        .menu-item.active {
            background-color: rgba(255, 255, 255, 0.15);
            border-left-color: var(--secondary);
        }

        .menu-item i {
            margin-right: 15px;
            font-size: 18px;
            width: 20px;
            text-align: center;
        }

        .menu-item span {
            font-size: 15px;
            font-weight: 500;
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

        /* Statistics Cards */
        .stats-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: var(--shadow);
            text-align: center;
        }

        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            font-size: 20px;
            color: white;
        }

        .stat-icon.scores { background: linear-gradient(135deg, #4e73df, #2e59d9); }
        .stat-icon.events { background: linear-gradient(135deg, #1cc88a, #17a673); }
        .stat-icon.participants { background: linear-gradient(135deg, #f6c23e, #dda20a); }
        .stat-icon.average { background: linear-gradient(135deg, #e74a3b, #be2617); }

        .stat-value {
            font-size: 28px;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 5px;
        }

        .stat-label {
            font-size: 14px;
            color: #6c757d;
        }

        /* Filters Section */
        .filters-section {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: var(--shadow);
            margin-bottom: 25px;
        }

        .filters-title {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 15px;
            color: var(--primary);
        }

        .filters-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
        }

        .filter-label {
            font-size: 14px;
            font-weight: 500;
            margin-bottom: 5px;
            color: #495057;
        }

        .filter-input {
            padding: 10px;
            border: 1px solid #d1d3e2;
            border-radius: 5px;
            font-size: 14px;
        }

        .filter-actions {
            display: flex;
            gap: 10px;
            align-items: end;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .btn-primary {
            background: var(--secondary);
            color: white;
        }

        .btn-primary:hover {
            background: var(--secondary-dark);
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

        /* Scores Table */
        .scores-section {
            background: white;
            border-radius: 10px;
            box-shadow: var(--shadow);
            overflow: hidden;
        }

        .section-header {
            padding: 20px;
            border-bottom: 1px solid #e3e6f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .section-title {
            font-size: 20px;
            font-weight: 600;
            color: var(--primary);
        }

        .export-btn {
            background: var(--success);
            color: white;
            padding: 8px 15px;
            border-radius: 5px;
            text-decoration: none;
            font-size: 14px;
        }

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

        .score-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }

        .score-excellent { background: #d4edda; color: #155724; }
        .score-good { background: #fff3cd; color: #856404; }
        .score-average { background: #ffeaa7; color: #8a6a1a; }
        .score-poor { background: #f8d7da; color: #721c24; }

        .action-buttons {
            display: flex;
            gap: 5px;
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

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 50px 20px;
            color: #6c757d;
        }

        .empty-state i {
            font-size: 64px;
            margin-bottom: 20px;
            opacity: 0.5;
        }

        .empty-state h3 {
            margin-bottom: 10px;
            color: var(--dark);
        }

        /* Responsive Styles */
        @media (max-width: 992px) {
            .sidebar {
                width: 70px;
                overflow: visible;
            }
            
            .sidebar-header h2,
            .sidebar-header p,
            .menu-item span {
                display: none;
            }
            
            .menu-item {
                justify-content: center;
                padding: 15px;
            }
            
            .menu-item i {
                margin-right: 0;
                font-size: 20px;
            }
            
            .main-content {
                margin-left: 70px;
            }
        }

        @media (max-width: 768px) {
            .stats-cards {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .filters-grid {
                grid-template-columns: 1fr;
            }
            
            .filter-actions {
                grid-column: 1;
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
            }
            
            .sidebar {
                width: 100%;
                height: auto;
                position: relative;
            }
            
            .main-content {
                margin-left: 0;
            }
            
            body {
                flex-direction: column;
            }
            
            .stats-cards {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <div class="logo">
                <i class="fas fa-balance-scale"></i>
            </div>
            <h2>Scoring System</h2>
            <p>Judge Panel</p>
        </div>
        
        <div class="sidebar-menu">
            <a href="judge_dashboard.php" class="menu-item">
                <i class="fas fa-tachometer-alt"></i>
                <span>Dashboard</span>
            </a>
            <a href="judge_events.php" class="menu-item">
                <i class="fas fa-calendar-alt"></i>
                <span>Events</span>
            </a>
            <a href="judge_scores.php" class="menu-item active">
                <i class="fas fa-check-circle"></i>
                <span>My Scores</span>
            </a>
            <a href="judge_profile.php" class="menu-item">
                <i class="fas fa-user"></i>
                <span>Profile</span>
            </a>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <!-- Topbar -->
        <div class="topbar">
            <div class="page-title">
                <h1>My Scores</h1>
                <p>View and manage your scoring history</p>
            </div>
            
            <div class="user-info">
                <div class="user-avatar"><?php echo substr($judge_name, 0, 1); ?></div>
                <div class="user-details">
                    <h4><?php echo htmlspecialchars($judge_name); ?></h4>
                    <p>Judge</p>
                </div>
                <button class="logout-btn" onclick="logout()">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </button>
            </div>
        </div>
        
        <!-- Statistics Cards -->
        <div class="stats-cards">
            <div class="stat-card">
                <div class="stat-icon scores">
                    <i class="fas fa-star"></i>
                </div>
                <div class="stat-value"><?php echo $stats['total_scores']; ?></div>
                <div class="stat-label">Total Scores Given</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon events">
                    <i class="fas fa-calendar"></i>
                </div>
                <div class="stat-value"><?php echo $stats['events_scored']; ?></div>
                <div class="stat-label">Events Scored</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon participants">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-value"><?php echo $stats['participants_scored']; ?></div>
                <div class="stat-label">Participants Scored</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon average">
                    <i class="fas fa-chart-line"></i>
                </div>
                <div class="stat-value"><?php echo number_format($stats['average_score'], 1); ?></div>
                <div class="stat-label">Average Score</div>
            </div>
        </div>
        
        <!-- Filters Section -->
        <div class="filters-section">
            <div class="filters-title">
                <i class="fas fa-filter"></i> Filter Scores
            </div>
            <form method="GET" class="filters-grid">
                <div class="filter-group">
                    <label class="filter-label">Event</label>
                    <select name="event" class="filter-input">
                        <option value="all">All Events</option>
                        <?php foreach ($events as $event): ?>
                        <option value="<?php echo $event['event_id']; ?>" <?php echo $event_filter == $event['event_id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($event['event_name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="filter-group">
                    <label class="filter-label">Date From</label>
                    <input type="date" name="date_from" class="filter-input" value="<?php echo htmlspecialchars($date_from); ?>">
                </div>
                
                <div class="filter-group">
                    <label class="filter-label">Date To</label>
                    <input type="date" name="date_to" class="filter-input" value="<?php echo htmlspecialchars($date_to); ?>">
                </div>
                
                <div class="filter-group">
                    <label class="filter-label">Participant Name</label>
                    <input type="text" name="participant" class="filter-input" placeholder="Search participant..." value="<?php echo htmlspecialchars($participant_search); ?>">
                </div>
                
                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-search"></i> Apply Filters
                    </button>
                    <a href="judge_scores.php" class="btn btn-outline">
                        <i class="fas fa-times"></i> Clear
                    </a>
                </div>
            </form>
        </div>
        
        <!-- Scores Table -->
        <div class="scores-section">
            <div class="section-header">
                <h2 class="section-title">Scoring History</h2>
                <a href="export_scores.php?<?php echo http_build_query($_GET); ?>" class="export-btn">
                    <i class="fas fa-download"></i> Export to CSV
                </a>
            </div>
            
            <div class="table-responsive">
                <?php if (empty($scores)): ?>
                <div class="empty-state">
                    <i class="fas fa-clipboard-list"></i>
                    <h3>No Scores Found</h3>
                    <p>No scores match your current filters. Try adjusting your search criteria.</p>
                </div>
                <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Event</th>
                            <th>Participant</th>
                            <th>Criteria</th>
                            <th>Score</th>
                            <th>Weighted</th>
                            <th>Date Scored</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $current_event = null;
                        foreach ($scores as $score): 
                            // Determine score badge class
                            $score_class = '';
                            if ($score['score'] >= 90) $score_class = 'score-excellent';
                            elseif ($score['score'] >= 80) $score_class = 'score-good';
                            elseif ($score['score'] >= 70) $score_class = 'score-average';
                            else $score_class = 'score-poor';
                        ?>
                        <tr>
                            <td>
                                <strong><?php echo htmlspecialchars($score['event_name']); ?></strong>
                                <br>
                                <small style="color: #6c757d;">
                                    <?php echo date('M j, Y', strtotime($score['event_date'])); ?>
                                </small>
                            </td>
                            <td>
                                <strong><?php echo htmlspecialchars($score['participant_name']); ?></strong>
                                <?php if ($score['organization']): ?>
                                <br>
                                <small style="color: #6c757d;"><?php echo htmlspecialchars($score['organization']); ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php echo htmlspecialchars($score['criteria_name']); ?>
                                <br>
                                <small style="color: #6c757d;">(<?php echo $score['percentage']; ?>%)</small>
                            </td>
                            <td>
                                <span class="score-badge <?php echo $score_class; ?>">
                                    <?php echo number_format($score['score'], 1); ?> / 100
                                </span>
                            </td>
                            <td>
                                <strong><?php echo number_format($score['weighted_score'], 2); ?></strong>
                            </td>
                            <td>
                                <?php echo date('M j, Y g:i A', strtotime($score['created_at'])); ?>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <button class="action-btn edit-btn" onclick="editScore(<?php echo $score['score_id']; ?>)">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button class="action-btn delete-btn" onclick="deleteScore(<?php echo $score['score_id']; ?>)">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        function logout() {
            if (confirm('Are you sure you want to logout?')) {
                window.location.href = 'logout.php';
            }
        }
        
        function editScore(scoreId) {
            // This would open a modal to edit the score
            alert('Edit score functionality would open here for score ID: ' + scoreId);
            // In a real implementation, this would open a modal with the score form
        }
        
        function deleteScore(scoreId) {
            if (confirm('Are you sure you want to delete this score? This action cannot be undone.')) {
                // AJAX request to delete the score
                fetch('delete_score.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'score_id=' + scoreId
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('Score deleted successfully!');
                        location.reload();
                    } else {
                        alert('Error: ' + data.message);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Error deleting score. Please try again.');
                });
            }
        }
        
        // Auto-submit form when date inputs change
        document.querySelectorAll('input[type="date"]').forEach(input => {
            input.addEventListener('change', function() {
                this.form.submit();
            });
        });
    </script>
</body>
</html>