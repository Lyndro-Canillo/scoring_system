<?php
// main_admin_scores.php
session_start();
require_once 'db_connection.php';

// Check if user is logged in and is a MainAdmin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'MainAdmin') {
    header("Location: index.php");
    exit();
}

// Initialize variables to prevent undefined variable warnings
$total_scores_count = 0;
$events_with_scores = 0;
$judges_with_scores = 0;
$events = [];
$scores = [];
$event_results = [];
$total_pages = 1;
$page = 1;

// Handle parameters
$action = $_GET['action'] ?? '';
$event_id = $_GET['event_id'] ?? '';
$judge_id = $_GET['judge_id'] ?? '';
$participant_id = $_GET['participant_id'] ?? '';
$message = '';
$message_type = '';

try {
    // Handle delete action
    if ($action === 'delete' && isset($_GET['score_id'])) {
        $score_id = $_GET['score_id'];
        
        $stmt = $pdo->prepare("DELETE FROM scores WHERE score_id = ?");
        if ($stmt->execute([$score_id])) {
            $message = "Score deleted successfully!";
            $message_type = "success";
        } else {
            $message = "Error deleting score!";
            $message_type = "error";
        }
    }

    // Get all scores with pagination and related info
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $limit = 10;
    $offset = ($page - 1) * $limit;

    // Build base query for scores
    $query = "
        SELECT s.*, 
               e.event_name,
               p.name as participant_name,
               p.organization,
               c.criteria_name,
               c.percentage,
               u.full_name as judge_name
        FROM scores s 
        JOIN events e ON s.event_id = e.event_id
        JOIN participants p ON s.participant_id = p.participant_id
        JOIN criteria c ON s.criteria_id = c.criteria_id
        JOIN users u ON s.judge_id = u.user_id
    ";
    
    $count_query = "
        SELECT COUNT(*) 
        FROM scores s 
        JOIN events e ON s.event_id = e.event_id
        JOIN participants p ON s.participant_id = p.participant_id
        JOIN criteria c ON s.criteria_id = c.criteria_id
        JOIN users u ON s.judge_id = u.user_id
    ";
    
    // Add filters if provided
    $where_conditions = [];
    $params = [];
    
    if ($event_id) {
        $where_conditions[] = "s.event_id = ?";
        $params[] = $event_id;
    }
    
    if ($judge_id) {
        $where_conditions[] = "s.judge_id = ?";
        $params[] = $judge_id;
    }
    
    if ($participant_id) {
        $where_conditions[] = "s.participant_id = ?";
        $params[] = $participant_id;
    }
    
    if (!empty($where_conditions)) {
        $query .= " WHERE " . implode(" AND ", $where_conditions);
        $count_query .= " WHERE " . implode(" AND ", $where_conditions);
    }
    
    $query .= " ORDER BY s.created_at DESC LIMIT ? OFFSET ?";
    
    // Get total count
    $stmt = $pdo->prepare($count_query);
    $stmt->execute($params);
    $total_scores = $stmt->fetchColumn();
    $total_pages = ceil($total_scores / $limit);
    
    // Get scores
    $params[] = $limit;
    $params[] = $offset;
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $scores = $stmt->fetchAll();

    // Get score statistics
    $stmt = $pdo->query("SELECT COUNT(*) as total_scores FROM scores");
    $total_scores_count = $stmt->fetch()['total_scores'];

    $stmt = $pdo->query("SELECT COUNT(DISTINCT event_id) as events_with_scores FROM scores");
    $events_with_scores = $stmt->fetch()['events_with_scores'];

    $stmt = $pdo->query("SELECT COUNT(DISTINCT judge_id) as judges_with_scores FROM scores");
    $judges_with_scores = $stmt->fetch()['judges_with_scores'];

    // Get all events for dropdown
    $stmt = $pdo->query("SELECT event_id, event_name FROM events ORDER BY event_date DESC");
    $events = $stmt->fetchAll();

    // Get all judges for dropdown
    $stmt = $pdo->query("SELECT user_id, full_name FROM users WHERE role = 'Judge' ORDER BY full_name");
    $judges = $stmt->fetchAll();

    // Get all participants for dropdown
    $stmt = $pdo->query("SELECT participant_id, name, event_id FROM participants ORDER BY name");
    $participants = $stmt->fetchAll();

    // Get event results summary
    if ($event_id) {
        $stmt = $pdo->prepare("
            SELECT p.participant_id, p.name as participant_name, p.organization,
                   COUNT(DISTINCT s.judge_id) as judges_count,
                   COUNT(s.score_id) as scores_count,
                   COALESCE(SUM(s.score * (c.percentage / 100)), 0) as total_score
            FROM participants p
            LEFT JOIN scores s ON p.participant_id = s.participant_id
            LEFT JOIN criteria c ON s.criteria_id = c.criteria_id
            WHERE p.event_id = ?
            GROUP BY p.participant_id, p.name, p.organization
            ORDER BY total_score DESC
        ");
        $stmt->execute([$event_id]);
        $event_results = $stmt->fetchAll();
    }

    // Get top performers across all events
    $stmt = $pdo->query("
        SELECT p.participant_id, p.name as participant_name, p.organization, e.event_name,
               COUNT(DISTINCT s.judge_id) as judges_count,
               COUNT(s.score_id) as scores_count,
               COALESCE(SUM(s.score * (c.percentage / 100)), 0) as total_score
        FROM participants p
        JOIN events e ON p.event_id = e.event_id
        LEFT JOIN scores s ON p.participant_id = s.participant_id
        LEFT JOIN criteria c ON s.criteria_id = c.criteria_id
        GROUP BY p.participant_id, p.name, p.organization, e.event_name
        HAVING total_score > 0
        ORDER BY total_score DESC
        LIMIT 5
    ");
    $top_performers = $stmt->fetchAll();

    // Get most active judges
    $stmt = $pdo->query("
        SELECT u.user_id, u.full_name as judge_name,
               COUNT(s.score_id) as scores_given,
               MAX(s.created_at) as last_activity
        FROM users u
        LEFT JOIN scores s ON u.user_id = s.judge_id
        WHERE u.role = 'Judge'
        GROUP BY u.user_id, u.full_name
        ORDER BY scores_given DESC
        LIMIT 5
    ");
    $active_judges = $stmt->fetchAll();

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
    <title>Manage Scores - Main Admin</title>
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
        
        .score-badge {
            background: #e8f5e8;
            color: #28a745;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .score-value {
            font-weight: bold;
            color: var(--primary);
        }
        
        .participant-avatar {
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
            margin-right: 10px;
        }
        
        .participant-info {
            display: flex;
            align-items: center;
        }
        
        .judge-avatar {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: linear-gradient(135deg, #36b9cc, #258391);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 12px;
            margin-right: 8px;
        }
        
        .judge-info {
            display: flex;
            align-items: center;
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
        
        .no-scores {
            text-align: center;
            padding: 40px;
            color: #6c757d;
        }
        
        .no-scores i {
            font-size: 48px;
            margin-bottom: 15px;
            color: #dee2e6;
        }
        
        .rank-badge {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 14px;
            margin-right: 10px;
        }
        
        .rank-1 { background: #ffd700; color: #000; }
        .rank-2 { background: #c0c0c0; color: #000; }
        .rank-3 { background: #cd7f32; color: #000; }
        .rank-other { background: #e9ecef; color: #6c757d; }
        
        .results-table th:nth-child(1) { width: 60px; }
        .results-table th:nth-child(2) { width: 200px; }
        .results-table th:nth-child(3) { width: 150px; }
        .results-table th:nth-child(4) { width: 100px; }
        .results-table th:nth-child(5) { width: 100px; }
        .results-table th:nth-child(6) { width: 120px; }
        
        .quick-actions {
            display: flex;
            gap: 10px;
            margin-top: 10px;
        }
        
        .quick-action-btn {
            padding: 8px 15px;
            border: 1px solid #ddd;
            border-radius: 5px;
            background: white;
            color: var(--primary);
            text-decoration: none;
            font-size: 13px;
            display: flex;
            align-items: center;
            gap: 5px;
            transition: all 0.3s;
        }
        
        .quick-action-btn:hover {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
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
                <h1>Manage Scores</h1>
                <p>View and manage all scoring data across the system</p>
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
        
        <!-- Score Statistics -->
        <div class="stats-cards">
            <div class="stat-card">
                <div class="stat-value"><?php echo $total_scores_count; ?></div>
                <div class="stat-label">Total Scores</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $events_with_scores; ?></div>
                <div class="stat-label">Events with Scores</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $judges_with_scores; ?></div>
                <div class="stat-label">Active Judges</div>
            </div>
        </div>
        
        <!-- Top Performers Section -->
        <?php if (!empty($top_performers)): ?>
        <div class="content-section">
            <div class="section-header">
                <h2 class="section-title">Top Performers</h2>
                <a href="main_admin_participants.php" class="btn btn-outline">
                    <i class="fas fa-users"></i> View All Participants
                </a>
            </div>
            
            <div class="table-responsive">
                <table class="results-table">
                    <thead>
                        <tr>
                            <th>Rank</th>
                            <th>Participant</th>
                            <th>Event</th>
                            <th>Judges</th>
                            <th>Scores</th>
                            <th>Total Score</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($top_performers as $index => $performer): ?>
                        <tr>
                            <td>
                                <div class="rank-badge <?php echo 'rank-' . ($index + 1); ?>">
                                    <?php echo $index + 1; ?>
                                </div>
                            </td>
                            <td>
                                <div class="participant-info">
                                    <div class="participant-avatar">
                                        <?php echo substr($performer['participant_name'], 0, 1); ?>
                                    </div>
                                    <div>
                                        <strong><?php echo htmlspecialchars($performer['participant_name']); ?></strong>
                                        <?php if ($performer['organization']): ?>
                                        <br><small><?php echo htmlspecialchars($performer['organization']); ?></small>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars($performer['event_name']); ?></td>
                            <td><?php echo $performer['judges_count']; ?></td>
                            <td><?php echo $performer['scores_count']; ?></td>
                            <td>
                                <span class="score-value"><?php echo number_format($performer['total_score'], 2); ?></span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Event Results Section -->
        <?php if ($event_id && !empty($event_results)): ?>
        <div class="content-section">
            <div class="section-header">
                <h2 class="section-title">Event Results</h2>
                <div class="quick-actions">
                    <button class="btn btn-primary" onclick="printResults()">
                        <i class="fas fa-print"></i> Print Results
                    </button>
                    <button class="btn btn-outline" onclick="exportResults()">
                        <i class="fas fa-download"></i> Export CSV
                    </button>
                </div>
            </div>
            
            <div class="table-responsive">
                <table class="results-table">
                    <thead>
                        <tr>
                            <th>Rank</th>
                            <th>Participant</th>
                            <th>Organization</th>
                            <th>Judges</th>
                            <th>Scores</th>
                            <th>Total Score</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($event_results as $index => $result): ?>
                        <tr>
                            <td>
                                <div class="rank-badge <?php echo 'rank-' . ($index + 1 <= 3 ? $index + 1 : 'other'); ?>">
                                    <?php echo $index + 1; ?>
                                </div>
                            </td>
                            <td>
                                <div class="participant-info">
                                    <div class="participant-avatar">
                                        <?php echo substr($result['participant_name'], 0, 1); ?>
                                    </div>
                                    <div>
                                        <strong><?php echo htmlspecialchars($result['participant_name']); ?></strong>
                                    </div>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars($result['organization'] ?? 'N/A'); ?></td>
                            <td><?php echo $result['judges_count']; ?></td>
                            <td><?php echo $result['scores_count']; ?></td>
                            <td>
                                <span class="score-value"><?php echo number_format($result['total_score'], 2); ?></span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Search and Filter -->
        <div class="search-filter">
            <div class="filter-row">
                <div class="filter-group">
                    <label class="form-label">Search Scores</label>
                    <input type="text" id="searchInput" class="form-control" placeholder="Search by participant, judge, or criteria...">
                </div>
                <div class="filter-group">
                    <label class="form-label">Filter by Event</label>
                    <select id="eventFilter" class="form-control" onchange="filterByEvent(this.value)">
                        <option value="">All Events</option>
                        <?php foreach ($events as $event): ?>
                        <option value="<?php echo $event['event_id']; ?>" <?php echo $event_id == $event['event_id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($event['event_name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label class="form-label">Filter by Judge</label>
                    <select id="judgeFilter" class="form-control" onchange="filterByJudge(this.value)">
                        <option value="">All Judges</option>
                        <?php foreach ($judges as $judge): ?>
                        <option value="<?php echo $judge['user_id']; ?>" <?php echo $judge_id == $judge['user_id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($judge['full_name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="filter-row" style="margin-top: 15px;">
                <div class="filter-group">
                    <label class="form-label">Quick Event Filters</label>
                    <div style="display: flex; gap: 10px; margin-top: 8px;">
                        <a href="main_admin_scores.php" class="btn btn-outline <?php echo !$event_id ? 'event-filter-active' : ''; ?>" style="padding: 8px 12px; font-size: 13px;">
                            All Events
                        </a>
                        <?php if (!empty($events)): ?>
                            <?php foreach (array_slice($events, 0, 3) as $event): ?>
                            <a href="main_admin_scores.php?event_id=<?php echo $event['event_id']; ?>" class="btn btn-outline <?php echo $event_id == $event['event_id'] ? 'event-filter-active' : ''; ?>" style="padding: 8px 12px; font-size: 13px;">
                                <?php echo htmlspecialchars(substr($event['event_name'], 0, 15)) . (strlen($event['event_name']) > 15 ? '...' : ''); ?>
                            </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="filter-group">
                    <label class="form-label">Quick Actions</label>
                    <div style="display: flex; gap: 10px; margin-top: 8px;">
                        <a href="main_admin_scores.php?action=clear_filters" class="btn btn-outline" style="padding: 8px 12px; font-size: 13px;">
                            <i class="fas fa-times"></i> Clear Filters
                        </a>
                        <button class="btn btn-outline" onclick="refreshPage()" style="padding: 8px 12px; font-size: 13px;">
                            <i class="fas fa-sync-alt"></i> Refresh
                        </button>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Scores Table -->
        <div class="content-section">
            <div class="section-header">
                <h2 class="section-title">
                    <?php 
                    if ($event_id && !empty($events)) {
                        $event_key = array_search($event_id, array_column($events, 'event_id'));
                        if ($event_key !== false) {
                            echo 'Scores for: ' . htmlspecialchars($events[$event_key]['event_name']);
                        } else {
                            echo 'All Scores';
                        }
                    } elseif ($judge_id && !empty($judges)) {
                        $judge_key = array_search($judge_id, array_column($judges, 'user_id'));
                        if ($judge_key !== false) {
                            echo 'Scores by: ' . htmlspecialchars($judges[$judge_key]['full_name']);
                        } else {
                            echo 'All Scores';
                        }
                    } else {
                        echo 'All Scores';
                    }
                    ?>
                </h2>
                <div>
                    <span class="score-badge" style="margin-right: 15px;">
                        <?php echo $total_scores; ?> scores found
                    </span>
                </div>
            </div>
            
            <div class="table-responsive">
                <table id="scoresTable">
                    <thead>
                        <tr>
                            <th>Participant</th>
                            <th>Event</th>
                            <th>Criteria</th>
                            <th>Score</th>
                            <th>Weighted</th>
                            <th>Judge</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($scores)): ?>
                        <tr>
                            <td colspan="8">
                                <div class="no-scores">
                                    <i class="fas fa-chart-bar"></i>
                                    <h3>No Scores Found</h3>
                                    <p><?php echo $event_id || $judge_id ? 'No scores match your current filters.' : 'No scores have been recorded in the system yet.'; ?></p>
                                    <?php if ($event_id || $judge_id): ?>
                                    <a href="main_admin_scores.php" class="btn btn-primary">
                                        <i class="fas fa-times"></i> Clear Filters
                                    </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($scores as $score): ?>
                        <tr>
                            <td>
                                <div class="participant-info">
                                    <div class="participant-avatar">
                                        <?php echo substr($score['participant_name'], 0, 1); ?>
                                    </div>
                                    <div>
                                        <strong><?php echo htmlspecialchars($score['participant_name']); ?></strong>
                                        <?php if ($score['organization']): ?>
                                        <br><small><?php echo htmlspecialchars($score['organization']); ?></small>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="status-badge status-active">
                                    <?php echo htmlspecialchars($score['event_name']); ?>
                                </span>
                            </td>
                            <td>
                                <strong><?php echo htmlspecialchars($score['criteria_name']); ?></strong>
                                <br><small><?php echo $score['percentage']; ?>% weight</small>
                            </td>
                            <td>
                                <span class="score-value"><?php echo $score['score']; ?></span>
                            </td>
                            <td>
                                <span class="score-badge">
                                    <?php echo number_format($score['score'] * ($score['percentage'] / 100), 2); ?>
                                </span>
                            </td>
                            <td>
                                <div class="judge-info">
                                    <div class="judge-avatar">
                                        <?php echo substr($score['judge_name'], 0, 1); ?>
                                    </div>
                                    <div>
                                        <?php echo htmlspecialchars($score['judge_name']); ?>
                                    </div>
                                </div>
                            </td>
                            <td><?php echo date('M j, Y g:i A', strtotime($score['created_at'])); ?></td>
                            <td>
                                <div class="action-buttons">
                                    <a href="?action=delete&score_id=<?php echo $score['score_id']; ?>" class="action-btn delete-btn" onclick="return confirm('Are you sure you want to delete this score?')" title="Delete Score">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                    <a href="?page=<?php echo $i; ?><?php echo $event_id ? '&event_id=' . $event_id : ''; ?><?php echo $judge_id ? '&judge_id=' . $judge_id : ''; ?>" class="page-link <?php echo $i == $page ? 'active' : ''; ?>">
                        <?php echo $i; ?>
                    </a>
                <?php endfor; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        function logout() {
            if (confirm('Are you sure you want to logout?')) {
                window.location.href = 'logout.php';
            }
        }
        
        function filterByEvent(eventId) {
            const urlParams = new URLSearchParams(window.location.search);
            if (eventId) {
                urlParams.set('event_id', eventId);
            } else {
                urlParams.delete('event_id');
            }
            urlParams.delete('page'); // Reset to first page
            window.location.href = 'main_admin_scores.php?' + urlParams.toString();
        }
        
        function filterByJudge(judgeId) {
            const urlParams = new URLSearchParams(window.location.search);
            if (judgeId) {
                urlParams.set('judge_id', judgeId);
            } else {
                urlParams.delete('judge_id');
            }
            urlParams.delete('page'); // Reset to first page
            window.location.href = 'main_admin_scores.php?' + urlParams.toString();
        }
        
        function refreshPage() {
            window.location.reload();
        }
        
        function printResults() {
            window.print();
        }
        
        function exportResults() {
            alert('Export functionality would be implemented here. This would generate a CSV file of the current results.');
            // In a real implementation, this would make an AJAX call to generate and download a CSV
        }
        
        // Search functionality
        document.getElementById('searchInput').addEventListener('input', filterScores);
        
        function filterScores() {
            const search = document.getElementById('searchInput').value.toLowerCase();
            const rows = document.querySelectorAll('#scoresTable tbody tr');
            
            rows.forEach(row => {
                if (row.cells.length < 8) return; // Skip the no-scores row
                
                const participant = row.cells[0].textContent.toLowerCase();
                const event = row.cells[1].textContent.toLowerCase();
                const criteria = row.cells[2].textContent.toLowerCase();
                const judge = row.cells[5].textContent.toLowerCase();
                
                const matchesSearch = participant.includes(search) || event.includes(search) || criteria.includes(search) || judge.includes(search);
                row.style.display = matchesSearch ? '' : 'none';
            });
        }
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const modals = document.getElementsByClassName('modal');
            for (let modal of modals) {
                if (event.target === modal) {
                    modal.style.display = 'none';
                }
            }
        }
    </script>
</body>
</html>