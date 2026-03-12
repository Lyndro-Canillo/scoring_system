<?php
// main_admin_criteria.php
session_start();
require_once 'db_connection.php';

// Check if user is logged in and is a MainAdmin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'MainAdmin') {
    header("Location: index.php");
    exit();
}

// Initialize variables to prevent undefined variable warnings
$total_criteria_count = 0;
$events_with_criteria = 0;
$complete_criteria_sets = 0;
$events = [];
$criteria = [];
$events_summary = [];
$total_pages = 1;
$page = 1;

// Handle form actions
$action = $_GET['action'] ?? '';
$criteria_id = $_GET['id'] ?? '';
$event_id = $_GET['event_id'] ?? '';
$message = '';
$message_type = '';

try {
    // Handle delete action
    if ($action === 'delete' && $criteria_id) {
        // Check if criteria has scores before deleting
        $check_stmt = $pdo->prepare("SELECT COUNT(*) as count FROM scores WHERE criteria_id = ?");
        $check_stmt->execute([$criteria_id]);
        $score_count = $check_stmt->fetch()['count'];
        
        if ($score_count > 0) {
            $message = "Cannot delete criteria with existing scores!";
            $message_type = "error";
        } else {
            $stmt = $pdo->prepare("DELETE FROM criteria WHERE criteria_id = ?");
            if ($stmt->execute([$criteria_id])) {
                $message = "Criteria deleted successfully!";
                $message_type = "success";
            } else {
                $message = "Error deleting criteria!";
                $message_type = "error";
            }
        }
    }

    // Handle form submission for add/edit
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $criteria_id = $_POST['criteria_id'] ?? '';
        $event_id = $_POST['event_id'];
        $criteria_name = trim($_POST['criteria_name']);
        $percentage = $_POST['percentage'];
        $description = trim($_POST['description']);
        $display_order = $_POST['display_order'] ?? 0;

        // Validate inputs
        if (empty($event_id) || empty($criteria_name) || empty($percentage)) {
            $message = "Please fill in all required fields!";
            $message_type = "error";
        } elseif (!is_numeric($percentage) || $percentage < 0 || $percentage > 100) {
            $message = "Percentage must be a number between 0 and 100!";
            $message_type = "error";
        } else {
            // Check if criteria already exists in the same event
            $check_stmt = $pdo->prepare("SELECT criteria_id FROM criteria WHERE event_id = ? AND LOWER(criteria_name) = LOWER(?) AND criteria_id != ?");
            $check_stmt->execute([$event_id, $criteria_name, $criteria_id]);
            
            if ($check_stmt->fetch()) {
                $message = "Criteria with this name already exists in the selected event!";
                $message_type = "error";
            } else {
                // Check total percentage for the event
                $total_stmt = $pdo->prepare("SELECT COALESCE(SUM(percentage), 0) as total_percentage FROM criteria WHERE event_id = ? AND criteria_id != ?");
                $total_stmt->execute([$event_id, $criteria_id]);
                $current_total = $total_stmt->fetch()['total_percentage'];
                
                $new_total = $current_total + $percentage;
                
                if ($new_total > 100) {
                    $message = "Total percentage for this event would exceed 100%! Current total: " . $current_total . "%, New total: " . $new_total . "%";
                    $message_type = "error";
                } else {
                    if ($criteria_id) {
                        // Update existing criteria
                        $stmt = $pdo->prepare("UPDATE criteria SET event_id = ?, criteria_name = ?, percentage = ?, description = ?, display_order = ? WHERE criteria_id = ?");
                        $stmt->execute([$event_id, $criteria_name, $percentage, $description, $display_order, $criteria_id]);
                        $message = "Criteria updated successfully!";
                        $message_type = "success";
                    } else {
                        // Add new criteria
                        $stmt = $pdo->prepare("INSERT INTO criteria (event_id, criteria_name, percentage, description, display_order) VALUES (?, ?, ?, ?, ?)");
                        $stmt->execute([$event_id, $criteria_name, $percentage, $description, $display_order]);
                        $message = "Criteria added successfully!";
                        $message_type = "success";
                    }
                }
            }
        }
    }

    // Get criteria data for editing
    $edit_criteria = null;
    if ($action === 'edit' && $criteria_id) {
        $stmt = $pdo->prepare("SELECT c.*, e.event_name FROM criteria c JOIN events e ON c.event_id = e.event_id WHERE c.criteria_id = ?");
        $stmt->execute([$criteria_id]);
        $edit_criteria = $stmt->fetch();
        
        if (!$edit_criteria) {
            $message = "Criteria not found!";
            $message_type = "error";
            $action = '';
        }
    }

    // Get all criteria with pagination and event info
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $limit = 10;
    $offset = ($page - 1) * $limit;

    // Build base query
    $query = "
        SELECT c.*, e.event_name,
               (SELECT COUNT(*) FROM scores s WHERE s.criteria_id = c.criteria_id) as score_count
        FROM criteria c 
        JOIN events e ON c.event_id = e.event_id
    ";
    
    $count_query = "SELECT COUNT(*) FROM criteria c JOIN events e ON c.event_id = e.event_id";
    
    // Add filters if provided
    $where_conditions = [];
    $params = [];
    
    if ($event_id) {
        $where_conditions[] = "c.event_id = ?";
        $params[] = $event_id;
    }
    
    if (!empty($where_conditions)) {
        $query .= " WHERE " . implode(" AND ", $where_conditions);
        $count_query .= " WHERE " . implode(" AND ", $where_conditions);
    }
    
    $query .= " ORDER BY c.event_id, c.display_order, c.criteria_name LIMIT ? OFFSET ?";
    
    // Get total count
    $stmt = $pdo->prepare($count_query);
    $stmt->execute($params);
    $total_criteria = $stmt->fetchColumn();
    $total_pages = ceil($total_criteria / $limit);
    
    // Get criteria
    $params[] = $limit;
    $params[] = $offset;
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $criteria = $stmt->fetchAll();

    // Get criteria statistics
    $stmt = $pdo->query("SELECT COUNT(*) as total_criteria FROM criteria");
    $total_criteria_count = $stmt->fetch()['total_criteria'];

    $stmt = $pdo->query("SELECT COUNT(DISTINCT event_id) as events_with_criteria FROM criteria");
    $events_with_criteria = $stmt->fetch()['events_with_criteria'];

    // Get events with complete criteria sets (total percentage = 100)
    $stmt = $pdo->query("
        SELECT e.event_id 
        FROM events e 
        JOIN (SELECT event_id, SUM(percentage) as total_percentage FROM criteria GROUP BY event_id) c 
        ON e.event_id = c.event_id 
        WHERE c.total_percentage = 100
    ");
    $complete_criteria_sets = $stmt->rowCount();

    // Get all events for dropdown
    $stmt = $pdo->query("SELECT event_id, event_name FROM events ORDER BY event_date DESC");
    $events = $stmt->fetchAll();

    // Get events with criteria summary for the status section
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
    $events_summary = $stmt->fetchAll();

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
    <title>Manage Criteria - Main Admin</title>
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
        
        .criteria-icon {
            width: 40px;
            height: 40px;
            border-radius: 8px;
            background: linear-gradient(135deg, var(--secondary), var(--secondary-dark));
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 18px;
            margin-right: 10px;
        }
        
        .criteria-info {
            display: flex;
            align-items: center;
        }
        
        .percentage-badge {
            background: #e8f4fd;
            color: #17a2b8;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .score-badge {
            background: #e8f5e8;
            color: #28a745;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 500;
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
        
        .event-filter-active {
            background: var(--secondary) !important;
            color: white !important;
        }
        
        .no-criteria {
            text-align: center;
            padding: 40px;
            color: #6c757d;
        }
        
        .no-criteria i {
            font-size: 48px;
            margin-bottom: 15px;
            color: #dee2e6;
        }
        
        .progress-bar {
            width: 100%;
            height: 8px;
            background: #e9ecef;
            border-radius: 4px;
            overflow: hidden;
            margin-top: 5px;
        }
        
        .progress-fill {
            height: 100%;
            background: linear-gradient(135deg, var(--secondary), var(--secondary-dark));
            border-radius: 4px;
            transition: width 0.3s ease;
        }
        
        .percentage-warning {
            color: #dc3545;
            font-size: 12px;
            margin-top: 5px;
        }
        
        .percentage-success {
            color: #28a745;
            font-size: 12px;
            margin-top: 5px;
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
                <h1>Manage Criteria</h1>
                <p>Create, edit, and manage scoring criteria across all events</p>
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
        
        <!-- Criteria Statistics -->
        <div class="stats-cards">
            <div class="stat-card">
                <div class="stat-value"><?php echo $total_criteria_count; ?></div>
                <div class="stat-label">Total Criteria</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $events_with_criteria; ?></div>
                <div class="stat-label">Events with Criteria</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $complete_criteria_sets; ?></div>
                <div class="stat-label">Complete Sets (100%)</div>
            </div>
        </div>
        
        <!-- Events Criteria Status -->
        <div class="content-section">
            <div class="section-header">
                <h2 class="section-title">Events Criteria Status</h2>
                <a href="main_admin_events.php" class="btn btn-outline">
                    <i class="fas fa-calendar-alt"></i> View All Events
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
                            <th>Progress</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($events_summary)): ?>
                            <?php foreach ($events_summary as $event): 
                                $status = $event['total_percentage'] == 100 ? 'Complete' : ($event['total_percentage'] > 0 ? 'Incomplete' : 'Empty');
                                $status_class = $event['total_percentage'] == 100 ? 'status-complete' : ($event['total_percentage'] > 0 ? 'status-incomplete' : 'status-inactive');
                            ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($event['event_name']); ?></strong></td>
                                <td><?php echo $event['criteria_count']; ?></td>
                                <td><?php echo $event['total_percentage']; ?>%</td>
                                <td>
                                    <span class="status-badge <?php echo $status_class; ?>">
                                        <?php echo $status; ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="progress-bar">
                                        <div class="progress-fill" style="width: <?php echo $event['total_percentage']; ?>%"></div>
                                    </div>
                                    <?php if ($event['total_percentage'] == 100): ?>
                                        <div class="percentage-success">✓ Complete</div>
                                    <?php elseif ($event['total_percentage'] > 100): ?>
                                        <div class="percentage-warning">⚠ Exceeds 100%</div>
                                    <?php else: ?>
                                        <div class="percentage-warning">Needs <?php echo 100 - $event['total_percentage']; ?>% more</div>
                                    <?php endif; ?>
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
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="no-criteria">
                                    <i class="fas fa-list-alt"></i>
                                    <h3>No Events with Criteria</h3>
                                    <p>No events have criteria defined yet.</p>
                                    <button class="btn btn-primary" onclick="showCriteriaModal()">
                                        <i class="fas fa-plus"></i> Add First Criteria
                                    </button>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Search and Filter -->
        <div class="search-filter">
            <div class="filter-row">
                <div class="filter-group">
                    <label class="form-label">Search Criteria</label>
                    <input type="text" id="searchInput" class="form-control" placeholder="Search by criteria name or description...">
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
                    <label class="form-label">Quick Event Filters</label>
                    <div style="display: flex; gap: 10px; margin-top: 8px;">
                        <a href="main_admin_criteria.php" class="btn btn-outline <?php echo !$event_id ? 'event-filter-active' : ''; ?>" style="padding: 8px 12px; font-size: 13px;">
                            All Events
                        </a>
                        <?php if (!empty($events)): ?>
                            <?php foreach (array_slice($events, 0, 3) as $event): ?>
                            <a href="main_admin_criteria.php?event_id=<?php echo $event['event_id']; ?>" class="btn btn-outline <?php echo $event_id == $event['event_id'] ? 'event-filter-active' : ''; ?>" style="padding: 8px 12px; font-size: 13px;">
                                <?php echo htmlspecialchars(substr($event['event_name'], 0, 15)) . (strlen($event['event_name']) > 15 ? '...' : ''); ?>
                            </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Criteria Table -->
        <div class="content-section">
            <div class="section-header">
                <h2 class="section-title">
                    <?php 
                    if ($event_id && !empty($events)) {
                        $event_key = array_search($event_id, array_column($events, 'event_id'));
                        if ($event_key !== false) {
                            echo 'Criteria for: ' . htmlspecialchars($events[$event_key]['event_name']);
                        } else {
                            echo 'All Criteria';
                        }
                    } else {
                        echo 'All Criteria';
                    }
                    ?>
                </h2>
                <button class="btn btn-primary" onclick="showCriteriaModal()">
                    <i class="fas fa-plus"></i> Add New Criteria
                </button>
            </div>
            
            <div class="table-responsive">
                <table id="criteriaTable">
                    <thead>
                        <tr>
                            <th>Criteria</th>
                            <th>Event</th>
                            <th>Percentage</th>
                            <th>Description</th>
                            <th>Display Order</th>
                            <th>Scores</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($criteria)): ?>
                        <tr>
                            <td colspan="7">
                                <div class="no-criteria">
                                    <i class="fas fa-list-alt"></i>
                                    <h3>No Criteria Found</h3>
                                    <p><?php echo $event_id ? 'No criteria found for this event.' : 'No criteria found in the system.'; ?></p>
                                    <button class="btn btn-primary" onclick="showCriteriaModal()">
                                        <i class="fas fa-plus"></i> Add First Criteria
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($criteria as $criterion): ?>
                        <tr>
                            <td>
                                <div class="criteria-info">
                                    <div class="criteria-icon">
                                        <i class="fas fa-star"></i>
                                    </div>
                                    <div>
                                        <strong><?php echo htmlspecialchars($criterion['criteria_name']); ?></strong>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="status-badge status-active">
                                    <?php echo htmlspecialchars($criterion['event_name']); ?>
                                </span>
                            </td>
                            <td>
                                <span class="percentage-badge">
                                    <?php echo $criterion['percentage']; ?>%
                                </span>
                            </td>
                            <td><?php echo htmlspecialchars($criterion['description'] ?? 'No description'); ?></td>
                            <td><?php echo $criterion['display_order']; ?></td>
                            <td>
                                <span class="score-badge">
                                    <?php echo $criterion['score_count']; ?> scores
                                </span>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <a href="?action=edit&id=<?php echo $criterion['criteria_id']; ?>" class="action-btn edit-btn" title="Edit Criteria">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <?php if ($criterion['score_count'] == 0): ?>
                                    <a href="?action=delete&id=<?php echo $criterion['criteria_id']; ?>" class="action-btn delete-btn" onclick="return confirm('Are you sure you want to delete this criteria?')" title="Delete Criteria">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                    <?php else: ?>
                                    <button class="action-btn" style="background: #f8f9fa; color: #6c757d; cursor: not-allowed;" title="Cannot delete criteria with scores">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                    <?php endif; ?>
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
                    <a href="?page=<?php echo $i; ?><?php echo $event_id ? '&event_id=' . $event_id : ''; ?>" class="page-link <?php echo $i == $page ? 'active' : ''; ?>">
                        <?php echo $i; ?>
                    </a>
                <?php endfor; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Criteria Modal -->
    <div class="modal" id="criteriaModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title" id="modalTitle">Add New Criteria</h3>
                <button class="close-modal" onclick="hideCriteriaModal()">&times;</button>
            </div>
            <form method="POST" id="criteriaForm">
                <input type="hidden" name="criteria_id" id="criteriaId">
                <div class="modal-body">
                    <div class="form-group">
                        <label class="form-label" for="event_id">Event *</label>
                        <select class="form-control" id="event_id" name="event_id" required onchange="updatePercentageInfo()">
                            <option value="">Select Event</option>
                            <?php foreach ($events as $event): ?>
                            <option value="<?php echo $event['event_id']; ?>">
                                <?php echo htmlspecialchars($event['event_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="criteria_name">Criteria Name *</label>
                        <input type="text" class="form-control" id="criteria_name" name="criteria_name" required>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="percentage">Percentage *</label>
                        <input type="number" class="form-control" id="percentage" name="percentage" min="0" max="100" step="0.01" required onchange="updatePercentageInfo()">
                        <small class="text-muted">Enter a value between 0 and 100</small>
                        <div id="percentageInfo" style="margin-top: 5px; font-size: 12px;"></div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="description">Description</label>
                        <textarea class="form-control" id="description" name="description" rows="3" placeholder="Optional description for this criteria"></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="display_order">Display Order</label>
                        <input type="number" class="form-control" id="display_order" name="display_order" value="0" min="0">
                        <small class="text-muted">Lower numbers appear first (optional)</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="hideCriteriaModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Criteria</button>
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
        
        function showCriteriaModal() {
            document.getElementById('criteriaModal').style.display = 'flex';
            document.getElementById('modalTitle').textContent = 'Add New Criteria';
            document.getElementById('criteriaForm').reset();
            document.getElementById('criteriaId').value = '';
            document.getElementById('percentageInfo').innerHTML = '';
            
            // Pre-select event if filtering by event
            const urlParams = new URLSearchParams(window.location.search);
            const eventId = urlParams.get('event_id');
            if (eventId) {
                document.getElementById('event_id').value = eventId;
                updatePercentageInfo();
            }
        }
        
        function hideCriteriaModal() {
            document.getElementById('criteriaModal').style.display = 'none';
        }
        
        function filterByEvent(eventId) {
            if (eventId) {
                window.location.href = 'main_admin_criteria.php?event_id=' + eventId;
            } else {
                window.location.href = 'main_admin_criteria.php';
            }
        }
        
        function updatePercentageInfo() {
            const eventId = document.getElementById('event_id').value;
            const percentage = parseFloat(document.getElementById('percentage').value) || 0;
            const infoDiv = document.getElementById('percentageInfo'];
            
            if (!eventId) {
                infoDiv.innerHTML = '';
                return;
            }
            
            // In a real application, you would fetch current total via AJAX
            // For now, we'll show a generic message
            infoDiv.innerHTML = `<span style="color: #6c757d;">Make sure total percentage for this event doesn't exceed 100%</span>`;
            
            if (percentage > 100) {
                infoDiv.innerHTML = `<span style="color: #dc3545;">⚠ Percentage cannot exceed 100%</span>`;
            } else if (percentage < 0) {
                infoDiv.innerHTML = `<span style="color: #dc3545;">⚠ Percentage cannot be negative</span>`;
            }
        }
        
        // Search functionality
        document.getElementById('searchInput').addEventListener('input', filterCriteria);
        
        function filterCriteria() {
            const search = document.getElementById('searchInput').value.toLowerCase();
            const rows = document.querySelectorAll('#criteriaTable tbody tr');
            
            rows.forEach(row => {
                if (row.cells.length < 7) return; // Skip the no-criteria row
                
                const criteriaName = row.cells[0].textContent.toLowerCase();
                const eventName = row.cells[1].textContent.toLowerCase();
                const description = row.cells[3].textContent.toLowerCase();
                
                const matchesSearch = criteriaName.includes(search) || eventName.includes(search) || description.includes(search);
                row.style.display = matchesSearch ? '' : 'none';
            });
        }
        
        // Auto-fill form if editing
        <?php if ($action === 'edit' && $edit_criteria): ?>
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('criteriaModal').style.display = 'flex';
            document.getElementById('modalTitle').textContent = 'Edit Criteria';
            document.getElementById('criteriaId').value = '<?php echo $edit_criteria['criteria_id']; ?>';
            document.getElementById('event_id').value = '<?php echo $edit_criteria['event_id']; ?>';
            document.getElementById('criteria_name').value = '<?php echo addslashes($edit_criteria['criteria_name']); ?>';
            document.getElementById('percentage').value = '<?php echo $edit_criteria['percentage']; ?>';
            document.getElementById('description').value = '<?php echo addslashes($edit_criteria['description'] ?? ''); ?>';
            document.getElementById('display_order').value = '<?php echo $edit_criteria['display_order']; ?>';
            updatePercentageInfo();
        });
        <?php endif; ?>
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('criteriaModal');
            if (event.target === modal) {
                hideCriteriaModal();
            }
        }
    </script>
</body>
</html>