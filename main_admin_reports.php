<?php
// main_admin_reports.php
session_start();
require_once 'db_connection.php';

// Check if user is logged in and is a MainAdmin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'MainAdmin') {
    header("Location: index.php");
    exit();
}

// Initialize variables
$events = [];
$reports_data = [];
$selected_event_id = $_GET['event_id'] ?? '';
$report_type = $_GET['report_type'] ?? 'overview';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';

try {
    // Get all events for dropdown
    $stmt = $pdo->query("SELECT event_id, event_name FROM events ORDER BY event_date DESC");
    $events = $stmt->fetchAll();

    // Generate reports based on type
    switch ($report_type) {
        case 'event_details':
            if ($selected_event_id) {
                // Event details report
                $stmt = $pdo->prepare("
                    SELECT 
                        e.event_name,
                        e.event_date,
                        u.full_name as created_by,
                        (SELECT COUNT(*) FROM participants p WHERE p.event_id = e.event_id) as participant_count,
                        (SELECT COUNT(*) FROM criteria c WHERE c.event_id = e.event_id) as criteria_count,
                        (SELECT COUNT(*) FROM scores s WHERE s.event_id = e.event_id) as score_count,
                        (SELECT COUNT(DISTINCT judge_id) FROM scores s WHERE s.event_id = e.event_id) as judge_count,
                        (SELECT COALESCE(SUM(c.percentage), 0) FROM criteria c WHERE c.event_id = e.event_id) as total_percentage
                    FROM events e 
                    LEFT JOIN users u ON e.created_by = u.user_id 
                    WHERE e.event_id = ?
                ");
                $stmt->execute([$selected_event_id]);
                $reports_data['event_info'] = $stmt->fetch();

                // Get participants with scores
                $stmt = $pdo->prepare("
                    SELECT 
                        p.participant_id,
                        p.name as participant_name,
                        p.organization,
                        COUNT(DISTINCT s.judge_id) as judges_count,
                        COUNT(s.score_id) as scores_count,
                        COALESCE(SUM(s.score * (c.percentage / 100)), 0) as total_score,
                        COALESCE(AVG(s.score), 0) as average_score
                    FROM participants p
                    LEFT JOIN scores s ON p.participant_id = s.participant_id
                    LEFT JOIN criteria c ON s.criteria_id = c.criteria_id
                    WHERE p.event_id = ?
                    GROUP BY p.participant_id, p.name, p.organization
                    ORDER BY total_score DESC
                ");
                $stmt->execute([$selected_event_id]);
                $reports_data['participants'] = $stmt->fetchAll();

                // Get criteria breakdown
                $stmt = $pdo->prepare("
                    SELECT 
                        c.criteria_name,
                        c.percentage,
                        COUNT(s.score_id) as score_count,
                        COALESCE(AVG(s.score), 0) as average_score,
                        COALESCE(MAX(s.score), 0) as max_score,
                        COALESCE(MIN(s.score), 0) as min_score
                    FROM criteria c
                    LEFT JOIN scores s ON c.criteria_id = s.criteria_id AND s.event_id = ?
                    WHERE c.event_id = ?
                    GROUP BY c.criteria_id, c.criteria_name, c.percentage
                    ORDER BY c.display_order, c.criteria_name
                ");
                $stmt->execute([$selected_event_id, $selected_event_id]);
                $reports_data['criteria'] = $stmt->fetchAll();

                // Get judge activity
                $stmt = $pdo->prepare("
                    SELECT 
                        u.user_id,
                        u.full_name as judge_name,
                        COUNT(s.score_id) as scores_given,
                        MIN(s.created_at) as first_score,
                        MAX(s.created_at) as last_score
                    FROM users u
                    JOIN scores s ON u.user_id = s.judge_id
                    WHERE s.event_id = ?
                    GROUP BY u.user_id, u.full_name
                    ORDER BY scores_given DESC
                ");
                $stmt->execute([$selected_event_id]);
                $reports_data['judges'] = $stmt->fetchAll();
            }
            break;

        case 'judge_activity':
            // Judge activity report
            $where_conditions = [];
            $params = [];

            if ($date_from) {
                $where_conditions[] = "s.created_at >= ?";
                $params[] = $date_from . ' 00:00:00';
            }
            if ($date_to) {
                $where_conditions[] = "s.created_at <= ?";
                $params[] = $date_to . ' 23:59:59';
            }

            $where_clause = '';
            if (!empty($where_conditions)) {
                $where_clause = "WHERE " . implode(" AND ", $where_conditions);
            }

            $stmt = $pdo->prepare("
                SELECT 
                    u.user_id,
                    u.full_name as judge_name,
                    u.email,
                    u.last_login,
                    COUNT(s.score_id) as total_scores,
                    COUNT(DISTINCT s.event_id) as events_judged,
                    COUNT(DISTINCT s.participant_id) as participants_judged,
                    MIN(s.created_at) as first_activity,
                    MAX(s.created_at) as last_activity,
                    COALESCE(AVG(s.score), 0) as average_score_given
                FROM users u
                LEFT JOIN scores s ON u.user_id = s.judge_id
                WHERE u.role = 'Judge'
                GROUP BY u.user_id, u.full_name, u.email, u.last_login
                ORDER BY total_scores DESC
            ");
            $stmt->execute();
            $reports_data['judges'] = $stmt->fetchAll();
            break;

        case 'system_usage':
            // System usage statistics
            $stmt = $pdo->query("
                SELECT 
                    (SELECT COUNT(*) FROM users) as total_users,
                    (SELECT COUNT(*) FROM users WHERE role = 'MainAdmin') as main_admins,
                    (SELECT COUNT(*) FROM users WHERE role = 'Admin') as event_admins,
                    (SELECT COUNT(*) FROM users WHERE role = 'Judge') as judges,
                    (SELECT COUNT(*) FROM events) as total_events,
                    (SELECT COUNT(*) FROM events WHERE event_date >= CURDATE()) as upcoming_events,
                    (SELECT COUNT(*) FROM events WHERE event_date < CURDATE()) as completed_events,
                    (SELECT COUNT(*) FROM participants) as total_participants,
                    (SELECT COUNT(*) FROM criteria) as total_criteria,
                    (SELECT COUNT(*) FROM scores) as total_scores,
                    (SELECT COUNT(DISTINCT event_id) FROM scores) as events_with_scores,
                    (SELECT COUNT(DISTINCT judge_id) FROM scores) as active_judges,
                    (SELECT COUNT(DISTINCT participant_id) FROM scores) as scored_participants
            ");
            $reports_data['system_stats'] = $stmt->fetch();

            // Monthly activity
            $stmt = $pdo->query("
                SELECT 
                    DATE_FORMAT(created_at, '%Y-%m') as month,
                    COUNT(*) as score_count,
                    COUNT(DISTINCT judge_id) as active_judges,
                    COUNT(DISTINCT event_id) as active_events
                FROM scores 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
                GROUP BY DATE_FORMAT(created_at, '%Y-%m')
                ORDER BY month DESC
            ");
            $reports_data['monthly_activity'] = $stmt->fetchAll();

            // Event completion status
            $stmt = $pdo->query("
                SELECT 
                    e.event_name,
                    e.event_date,
                    (SELECT COUNT(*) FROM participants p WHERE p.event_id = e.event_id) as participant_count,
                    (SELECT COUNT(*) FROM criteria c WHERE c.event_id = e.event_id) as criteria_count,
                    (SELECT COALESCE(SUM(c.percentage), 0) FROM criteria c WHERE c.event_id = e.event_id) as total_percentage,
                    (SELECT COUNT(*) FROM scores s WHERE s.event_id = e.event_id) as score_count,
                    CASE 
                        WHEN (SELECT COALESCE(SUM(c.percentage), 0) FROM criteria c WHERE c.event_id = e.event_id) = 100 THEN 'Complete'
                        WHEN (SELECT COALESCE(SUM(c.percentage), 0) FROM criteria c WHERE c.event_id = e.event_id) > 0 THEN 'Incomplete'
                        ELSE 'No Criteria'
                    END as criteria_status
                FROM events e
                ORDER BY e.event_date DESC
                LIMIT 10
            ");
            $reports_data['event_status'] = $stmt->fetchAll();
            break;

        case 'overview':
        default:
            // Overview report - default
            $stmt = $pdo->query("
                SELECT 
                    e.event_id,
                    e.event_name,
                    e.event_date,
                    (SELECT COUNT(*) FROM participants p WHERE p.event_id = e.event_id) as participant_count,
                    (SELECT COUNT(*) FROM scores s WHERE s.event_id = e.event_id) as score_count,
                    (SELECT COUNT(DISTINCT s.judge_id) FROM scores s WHERE s.event_id = e.event_id) as judge_count,
                    (SELECT COALESCE(SUM(s.score * (c.percentage / 100)), 0) 
                     FROM scores s 
                     JOIN criteria c ON s.criteria_id = c.criteria_id 
                     WHERE s.event_id = e.event_id AND s.participant_id = (
                         SELECT p2.participant_id 
                         FROM participants p2 
                         LEFT JOIN scores s2 ON p2.participant_id = s2.participant_id 
                         LEFT JOIN criteria c2 ON s2.criteria_id = c2.criteria_id 
                         WHERE p2.event_id = e.event_id 
                         GROUP BY p2.participant_id 
                         ORDER BY COALESCE(SUM(s2.score * (c2.percentage / 100)), 0) DESC 
                         LIMIT 1
                     )
                    ) as winning_score
                FROM events e
                WHERE e.event_date >= DATE_SUB(NOW(), INTERVAL 3 MONTH)
                ORDER BY e.event_date DESC
                LIMIT 10
            ");
            $reports_data['recent_events'] = $stmt->fetchAll();

            // Top performers
            $stmt = $pdo->query("
                SELECT 
                    p.name as participant_name,
                    p.organization,
                    e.event_name,
                    COUNT(DISTINCT s.judge_id) as judges_count,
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
            $reports_data['top_performers'] = $stmt->fetchAll();

            // Most active judges
            $stmt = $pdo->query("
                SELECT 
                    u.full_name as judge_name,
                    COUNT(s.score_id) as scores_given,
                    COUNT(DISTINCT s.event_id) as events_judged,
                    MAX(s.created_at) as last_activity
                FROM users u
                JOIN scores s ON u.user_id = s.judge_id
                WHERE u.role = 'Judge'
                GROUP BY u.user_id, u.full_name
                ORDER BY scores_given DESC
                LIMIT 5
            ");
            $reports_data['active_judges'] = $stmt->fetchAll();
            break;
    }

} catch (PDOException $e) {
    error_log("Database error: " . $e->getMessage());
    $message = "Database error occurred while generating report!";
    $message_type = "error";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports & Analytics - Main Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        <?php include 'admin_styles.php'; ?>
        
        .report-filters {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: var(--shadow);
            margin-bottom: 25px;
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
        
        .report-type-tabs {
            display: flex;
            background: white;
            border-radius: 8px;
            box-shadow: var(--shadow);
            margin-bottom: 25px;
            overflow: hidden;
        }
        
        .report-tab {
            flex: 1;
            padding: 15px 20px;
            text-align: center;
            background: #f8f9fa;
            border: none;
            cursor: pointer;
            transition: all 0.3s;
            font-weight: 500;
            color: #6c757d;
            text-decoration: none;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        
        .report-tab:hover {
            background: #e9ecef;
        }
        
        .report-tab.active {
            background: var(--primary);
            color: white;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }
        
        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 8px;
            box-shadow: var(--shadow);
            text-align: center;
        }
        
        .stat-value {
            font-size: 32px;
            font-weight: bold;
            color: var(--primary);
            margin-bottom: 8px;
        }
        
        .stat-label {
            color: #6c757d;
            font-size: 14px;
            font-weight: 500;
        }
        
        .stat-trend {
            font-size: 12px;
            margin-top: 5px;
        }
        
        .trend-up { color: #28a745; }
        .trend-down { color: #dc3545; }
        
        .chart-container {
            background: white;
            padding: 25px;
            border-radius: 8px;
            box-shadow: var(--shadow);
            margin-bottom: 25px;
        }
        
        .chart-title {
            font-size: 18px;
            font-weight: 600;
            color: var(--primary);
            margin-bottom: 20px;
            text-align: center;
        }
        
        .report-actions {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            margin-bottom: 20px;
        }
        
        .winner-badge {
            background: linear-gradient(135deg, #ffd700, #ffed4e);
            color: #000;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: bold;
        }
        
        .ranking-badge {
            width: 25px;
            height: 25px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 12px;
            margin-right: 10px;
        }
        
        .rank-1 { background: #ffd700; color: #000; }
        .rank-2 { background: #c0c0c0; color: #000; }
        .rank-3 { background: #cd7f32; color: #000; }
        .rank-other { background: #e9ecef; color: #6c757d; }
        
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
        
        .criteria-progress {
            width: 100%;
            height: 8px;
            background: #e9ecef;
            border-radius: 4px;
            overflow: hidden;
            margin-top: 5px;
        }
        
        .criteria-progress-fill {
            height: 100%;
            background: linear-gradient(135deg, var(--secondary), var(--secondary-dark));
            border-radius: 4px;
        }
        
        .no-data {
            text-align: center;
            padding: 40px;
            color: #6c757d;
        }
        
        .no-data i {
            font-size: 48px;
            margin-bottom: 15px;
            color: #dee2e6;
        }
        
        @media print {
            .report-filters,
            .report-type-tabs,
            .report-actions,
            .sidebar,
            .topbar {
                display: none !important;
            }
            
            .main-content {
                margin-left: 0 !important;
                padding: 20px !important;
            }
            
            .content-section {
                box-shadow: none !important;
                border: 1px solid #ddd !important;
                page-break-inside: avoid;
            }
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
                <h1>Reports & Analytics</h1>
                <p>Comprehensive reporting and system analytics</p>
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
        
        <!-- Report Type Tabs -->
        <div class="report-type-tabs">
            <a href="?report_type=overview" class="report-tab <?php echo $report_type === 'overview' ? 'active' : ''; ?>">
                <i class="fas fa-chart-pie"></i> Overview
            </a>
            <a href="?report_type=event_details" class="report-tab <?php echo $report_type === 'event_details' ? 'active' : ''; ?>">
                <i class="fas fa-calendar-alt"></i> Event Details
            </a>
            <a href="?report_type=judge_activity" class="report-tab <?php echo $report_type === 'judge_activity' ? 'active' : ''; ?>">
                <i class="fas fa-user-tie"></i> Judge Activity
            </a>
            <a href="?report_type=system_usage" class="report-tab <?php echo $report_type === 'system_usage' ? 'active' : ''; ?>">
                <i class="fas fa-chart-line"></i> System Usage
            </a>
        </div>
        
        <!-- Report Filters -->
        <div class="report-filters">
            <form method="GET" id="reportForm">
                <input type="hidden" name="report_type" value="<?php echo $report_type; ?>">
                
                <div class="filter-row">
                    <?php if ($report_type === 'event_details'): ?>
                    <div class="filter-group">
                        <label class="form-label">Select Event</label>
                        <select name="event_id" class="form-control" onchange="this.form.submit()">
                            <option value="">Select an event...</option>
                            <?php foreach ($events as $event): ?>
                            <option value="<?php echo $event['event_id']; ?>" <?php echo $selected_event_id == $event['event_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($event['event_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                    
                    <?php if ($report_type === 'judge_activity'): ?>
                    <div class="filter-group">
                        <label class="form-label">Date From</label>
                        <input type="date" name="date_from" class="form-control" value="<?php echo $date_from; ?>" onchange="this.form.submit()">
                    </div>
                    <div class="filter-group">
                        <label class="form-label">Date To</label>
                        <input type="date" name="date_to" class="form-control" value="<?php echo $date_to; ?>" onchange="this.form.submit()">
                    </div>
                    <?php endif; ?>
                    
                    <div class="filter-group">
                        <label class="form-label">Report Actions</label>
                        <div class="report-actions">
                            <button type="button" class="btn btn-primary" onclick="printReport()">
                                <i class="fas fa-print"></i> Print Report
                            </button>
                            <button type="button" class="btn btn-outline" onclick="exportToPDF()">
                                <i class="fas fa-file-pdf"></i> Export PDF
                            </button>
                            <button type="button" class="btn btn-outline" onclick="exportToExcel()">
                                <i class="fas fa-file-excel"></i> Export Excel
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
        
        <!-- Report Content -->
        <?php if ($report_type === 'overview'): ?>
            <!-- Overview Report -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-value"><?php echo count($reports_data['recent_events'] ?? []); ?></div>
                    <div class="stat-label">Recent Events (3 months)</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value"><?php echo count($reports_data['top_performers'] ?? []); ?></div>
                    <div class="stat-label">Top Performers</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value"><?php echo count($reports_data['active_judges'] ?? []); ?></div>
                    <div class="stat-label">Active Judges</div>
                </div>
            </div>
            
            <div class="content-section">
                <div class="section-header">
                    <h2 class="section-title">Recent Events Performance</h2>
                </div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Event Name</th>
                                <th>Date</th>
                                <th>Participants</th>
                                <th>Judges</th>
                                <th>Scores</th>
                                <th>Winning Score</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($reports_data['recent_events'])): ?>
                                <?php foreach ($reports_data['recent_events'] as $event): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($event['event_name']); ?></strong></td>
                                    <td><?php echo date('M j, Y', strtotime($event['event_date'])); ?></td>
                                    <td><?php echo $event['participant_count']; ?></td>
                                    <td><?php echo $event['judge_count']; ?></td>
                                    <td><?php echo $event['score_count']; ?></td>
                                    <td><strong><?php echo number_format($event['winning_score'], 2); ?></strong></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="no-data">
                                        <i class="fas fa-calendar-times"></i>
                                        <h3>No Recent Events</h3>
                                        <p>No events found in the last 3 months.</p>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <div class="content-section">
                <div class="section-header">
                    <h2 class="section-title">Top Performers</h2>
                </div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Rank</th>
                                <th>Participant</th>
                                <th>Event</th>
                                <th>Judges</th>
                                <th>Total Score</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($reports_data['top_performers'])): ?>
                                <?php foreach ($reports_data['top_performers'] as $index => $performer): ?>
                                <tr>
                                    <td>
                                        <div class="ranking-badge <?php echo 'rank-' . ($index + 1); ?>">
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
                                    <td><strong><?php echo number_format($performer['total_score'], 2); ?></strong></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="no-data">
                                        <i class="fas fa-users"></i>
                                        <h3>No Top Performers</h3>
                                        <p>No participants have been scored yet.</p>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
        <?php elseif ($report_type === 'event_details' && $selected_event_id): ?>
            <!-- Event Details Report -->
            <?php if (!empty($reports_data['event_info'])): ?>
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-value"><?php echo $reports_data['event_info']['participant_count']; ?></div>
                    <div class="stat-label">Participants</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value"><?php echo $reports_data['event_info']['criteria_count']; ?></div>
                    <div class="stat-label">Criteria</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value"><?php echo $reports_data['event_info']['score_count']; ?></div>
                    <div class="stat-label">Scores Given</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value"><?php echo $reports_data['event_info']['judge_count']; ?></div>
                    <div class="stat-label">Active Judges</div>
                </div>
            </div>
            
            <div class="content-section">
                <div class="section-header">
                    <h2 class="section-title">Event Information</h2>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px;">
                    <div>
                        <strong>Event Name:</strong><br>
                        <?php echo htmlspecialchars($reports_data['event_info']['event_name']); ?>
                    </div>
                    <div>
                        <strong>Event Date:</strong><br>
                        <?php echo date('F j, Y g:i A', strtotime($reports_data['event_info']['event_date'])); ?>
                    </div>
                    <div>
                        <strong>Created By:</strong><br>
                        <?php echo htmlspecialchars($reports_data['event_info']['created_by']); ?>
                    </div>
                    <div>
                        <strong>Criteria Status:</strong><br>
                        <span class="status-badge <?php echo $reports_data['event_info']['total_percentage'] == 100 ? 'status-complete' : 'status-incomplete'; ?>">
                            <?php echo $reports_data['event_info']['total_percentage']; ?>% Complete
                        </span>
                    </div>
                </div>
            </div>
            
            <!-- Participants Ranking -->
            <div class="content-section">
                <div class="section-header">
                    <h2 class="section-title">Participants Ranking</h2>
                </div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Rank</th>
                                <th>Participant</th>
                                <th>Organization</th>
                                <th>Judges</th>
                                <th>Scores</th>
                                <th>Average Score</th>
                                <th>Total Score</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($reports_data['participants'])): ?>
                                <?php foreach ($reports_data['participants'] as $index => $participant): ?>
                                <tr>
                                    <td>
                                        <div class="ranking-badge <?php echo 'rank-' . ($index + 1 <= 3 ? $index + 1 : 'other'); ?>">
                                            <?php echo $index + 1; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="participant-info">
                                            <div class="participant-avatar">
                                                <?php echo substr($participant['participant_name'], 0, 1); ?>
                                            </div>
                                            <div>
                                                <strong><?php echo htmlspecialchars($participant['participant_name']); ?></strong>
                                            </div>
                                        </div>
                                    </td>
                                    <td><?php echo htmlspecialchars($participant['organization'] ?? 'N/A'); ?></td>
                                    <td><?php echo $participant['judges_count']; ?></td>
                                    <td><?php echo $participant['scores_count']; ?></td>
                                    <td><?php echo number_format($participant['average_score'], 2); ?></td>
                                    <td><strong><?php echo number_format($participant['total_score'], 2); ?></strong></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="no-data">
                                        <i class="fas fa-users"></i>
                                        <h3>No Participants</h3>
                                        <p>No participants found for this event.</p>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <!-- Criteria Breakdown -->
            <div class="content-section">
                <div class="section-header">
                    <h2 class="section-title">Criteria Breakdown</h2>
                </div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Criteria</th>
                                <th>Weight</th>
                                <th>Scores</th>
                                <th>Average</th>
                                <th>Max</th>
                                <th>Min</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($reports_data['criteria'])): ?>
                                <?php foreach ($reports_data['criteria'] as $criterion): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($criterion['criteria_name']); ?></strong></td>
                                    <td><?php echo $criterion['percentage']; ?>%</td>
                                    <td><?php echo $criterion['score_count']; ?></td>
                                    <td><?php echo number_format($criterion['average_score'], 2); ?></td>
                                    <td><?php echo number_format($criterion['max_score'], 2); ?></td>
                                    <td><?php echo number_format($criterion['min_score'], 2); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="no-data">
                                        <i class="fas fa-list-alt"></i>
                                        <h3>No Criteria</h3>
                                        <p>No criteria defined for this event.</p>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php else: ?>
            <div class="content-section">
                <div class="no-data">
                    <i class="fas fa-calendar-times"></i>
                    <h3>No Event Selected</h3>
                    <p>Please select an event from the dropdown above to view detailed reports.</p>
                </div>
            </div>
            <?php endif; ?>
            
        <?php elseif ($report_type === 'system_usage'): ?>
            <!-- System Usage Report -->
            <?php if (!empty($reports_data['system_stats'])): ?>
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-value"><?php echo $reports_data['system_stats']['total_users']; ?></div>
                    <div class="stat-label">Total Users</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value"><?php echo $reports_data['system_stats']['total_events']; ?></div>
                    <div class="stat-label">Total Events</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value"><?php echo $reports_data['system_stats']['total_participants']; ?></div>
                    <div class="stat-label">Total Participants</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value"><?php echo $reports_data['system_stats']['total_scores']; ?></div>
                    <div class="stat-label">Total Scores</div>
                </div>
            </div>
            
            <div class="content-section">
                <div class="section-header">
                    <h2 class="section-title">User Distribution</h2>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px;">
                    <div class="stat-card">
                        <div class="stat-value"><?php echo $reports_data['system_stats']['main_admins']; ?></div>
                        <div class="stat-label">Main Admins</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value"><?php echo $reports_data['system_stats']['event_admins']; ?></div>
                        <div class="stat-label">Event Admins</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value"><?php echo $reports_data['system_stats']['judges']; ?></div>
                        <div class="stat-label">Judges</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value"><?php echo $reports_data['system_stats']['active_judges']; ?></div>
                        <div class="stat-label">Active Judges</div>
                    </div>
                </div>
            </div>
            
            <!-- Event Status -->
            <div class="content-section">
                <div class="section-header">
                    <h2 class="section-title">Event Completion Status</h2>
                </div>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th>Event Name</th>
                                <th>Date</th>
                                <th>Participants</th>
                                <th>Criteria</th>
                                <th>Total Weight</th>
                                <th>Scores</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($reports_data['event_status'])): ?>
                                <?php foreach ($reports_data['event_status'] as $event): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($event['event_name']); ?></strong></td>
                                    <td><?php echo date('M j, Y', strtotime($event['event_date'])); ?></td>
                                    <td><?php echo $event['participant_count']; ?></td>
                                    <td><?php echo $event['criteria_count']; ?></td>
                                    <td><?php echo $event['total_percentage']; ?>%</td>
                                    <td><?php echo $event['score_count']; ?></td>
                                    <td>
                                        <span class="status-badge <?php 
                                            echo $event['criteria_status'] === 'Complete' ? 'status-complete' : 
                                                 ($event['criteria_status'] === 'Incomplete' ? 'status-incomplete' : 'status-inactive');
                                        ?>">
                                            <?php echo $event['criteria_status']; ?>
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="no-data">
                                        <i class="fas fa-calendar-times"></i>
                                        <h3>No Events</h3>
                                        <p>No events found in the system.</p>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
            
        <?php else: ?>
            <!-- Default/No Data -->
            <div class="content-section">
                <div class="no-data">
                    <i class="fas fa-chart-bar"></i>
                    <h3>No Report Data</h3>
                    <p>Select a report type and apply filters to generate reports.</p>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script>
        function logout() {
            if (confirm('Are you sure you want to logout?')) {
                window.location.href = 'logout.php';
            }
        }
        
        function printReport() {
            window.print();
        }
        
        function exportToPDF() {
            alert('PDF export functionality would be implemented here. This would generate a PDF version of the current report.');
            // In a real implementation, this would make an AJAX call to generate and download a PDF
        }
        
        function exportToExcel() {
            alert('Excel export functionality would be implemented here. This would generate an Excel file of the current report data.');
            // In a real implementation, this would make an AJAX call to generate and download an Excel file
        }
        
        // Initialize charts if needed
        document.addEventListener('DOMContentLoaded', function() {
            // Chart initialization would go here for visual analytics
            // This is a placeholder for future chart implementations
        });
    </script>
</body>
</html>