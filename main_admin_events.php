<?php
// main_admin_events.php
session_start();
require_once 'db_connection.php';

// Check if user is logged in and is a MainAdmin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'MainAdmin') {
    header("Location: index.php");
    exit();
}

// Handle form actions
$action = $_GET['action'] ?? '';
$event_id = $_GET['id'] ?? '';
$message = '';
$message_type = '';

try {
    // Handle delete action
    if ($action === 'delete' && $event_id) {
        // Check if event has participants or scores before deleting
        $check_stmt = $pdo->prepare("SELECT COUNT(*) as count FROM participants WHERE event_id = ?");
        $check_stmt->execute([$event_id]);
        $participant_count = $check_stmt->fetch()['count'];
        
        $check_stmt = $pdo->prepare("SELECT COUNT(*) as count FROM scores WHERE event_id = ?");
        $check_stmt->execute([$event_id]);
        $score_count = $check_stmt->fetch()['count'];
        
        if ($participant_count > 0 || $score_count > 0) {
            $message = "Cannot delete event with existing participants or scores!";
            $message_type = "error";
        } else {
            $stmt = $pdo->prepare("DELETE FROM events WHERE event_id = ?");
            if ($stmt->execute([$event_id])) {
                $message = "Event deleted successfully!";
                $message_type = "success";
            } else {
                $message = "Error deleting event!";
                $message_type = "error";
            }
        }
    }

    // Handle form submission for add/edit
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $event_id = $_POST['event_id'] ?? '';
        $event_name = trim($_POST['event_name']);
        $event_date = $_POST['event_date'];
        $created_by = $_POST['created_by'] ?? $_SESSION['user_id'];

        // Validate inputs
        if (empty($event_name) || empty($event_date)) {
            $message = "Please fill in all required fields!";
            $message_type = "error";
        } else {
            if ($event_id) {
                // Update existing event
                $stmt = $pdo->prepare("UPDATE events SET event_name = ?, event_date = ?, created_by = ? WHERE event_id = ?");
                $stmt->execute([$event_name, $event_date, $created_by, $event_id]);
                $message = "Event updated successfully!";
                $message_type = "success";
            } else {
                // Add new event
                $stmt = $pdo->prepare("INSERT INTO events (event_name, event_date, created_by) VALUES (?, ?, ?)");
                $stmt->execute([$event_name, $event_date, $created_by]);
                $message = "Event added successfully!";
                $message_type = "success";
            }
        }
    }

    // Get event data for editing
    $edit_event = null;
    if ($action === 'edit' && $event_id) {
        $stmt = $pdo->prepare("SELECT * FROM events WHERE event_id = ?");
        $stmt->execute([$event_id]);
        $edit_event = $stmt->fetch();
        
        if (!$edit_event) {
            $message = "Event not found!";
            $message_type = "error";
            $action = '';
        }
    }

    // Get event data for viewing
    $view_event = null;
    if ($action === 'view' && $event_id) {
        $stmt = $pdo->prepare("SELECT e.*, u.full_name as created_by_name FROM events e LEFT JOIN users u ON e.created_by = u.user_id WHERE e.event_id = ?");
        $stmt->execute([$event_id]);
        $view_event = $stmt->fetch();
        
        if (!$view_event) {
            $message = "Event not found!";
            $message_type = "error";
            $action = '';
        } else {
            // Get event statistics
            $stmt = $pdo->prepare("SELECT COUNT(*) as participant_count FROM participants WHERE event_id = ?");
            $stmt->execute([$event_id]);
            $participant_count = $stmt->fetch()['participant_count'];
            
            $stmt = $pdo->prepare("SELECT COUNT(*) as criteria_count FROM criteria WHERE event_id = ?");
            $stmt->execute([$event_id]);
            $criteria_count = $stmt->fetch()['criteria_count'];
            
            $stmt = $pdo->prepare("SELECT COUNT(*) as score_count FROM scores WHERE event_id = ?");
            $stmt->execute([$event_id]);
            $score_count = $stmt->fetch()['score_count'];
            
            $stmt = $pdo->prepare("SELECT COUNT(DISTINCT judge_id) as judge_count FROM scores WHERE event_id = ?");
            $stmt->execute([$event_id]);
            $judge_count = $stmt->fetch()['judge_count'];
        }
    }

    // Get all events with pagination and statistics
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $limit = 10;
    $offset = ($page - 1) * $limit;

    // Get total count
    $stmt = $pdo->query("SELECT COUNT(*) FROM events");
    $total_events = $stmt->fetchColumn();
    $total_pages = ceil($total_events / $limit);

    // Get events with statistics
    $stmt = $pdo->prepare("
        SELECT e.*, 
               u.full_name as created_by_name,
               (SELECT COUNT(*) FROM participants p WHERE p.event_id = e.event_id) as participant_count,
               (SELECT COUNT(*) FROM criteria c WHERE c.event_id = e.event_id) as criteria_count,
               (SELECT COUNT(*) FROM scores s WHERE s.event_id = e.event_id) as score_count
        FROM events e 
        LEFT JOIN users u ON e.created_by = u.user_id 
        ORDER BY e.event_date DESC 
        LIMIT ? OFFSET ?
    ");
    $stmt->bindValue(1, $limit, PDO::PARAM_INT);
    $stmt->bindValue(2, $offset, PDO::PARAM_INT);
    $stmt->execute();
    $events = $stmt->fetchAll();

    // Get event statistics for cards
    $stmt = $pdo->query("SELECT COUNT(*) as total_events FROM events");
    $total_events_count = $stmt->fetch()['total_events'];

    $stmt = $pdo->query("SELECT COUNT(*) as active_events FROM events WHERE event_date >= CURDATE()");
    $active_events = $stmt->fetch()['active_events'];

    $stmt = $pdo->query("SELECT COUNT(*) as completed_events FROM events WHERE event_date < CURDATE()");
    $completed_events = $stmt->fetch()['completed_events'];

    // Get all admins for dropdown
    $stmt = $pdo->query("SELECT user_id, full_name FROM users WHERE role IN ('MainAdmin', 'Admin') ORDER BY full_name");
    $admins = $stmt->fetchAll();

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
    <title>Manage Events - Main Admin</title>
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
        
        .event-details {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .detail-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-top: 15px;
        }
        
        .detail-item {
            text-align: center;
            padding: 15px;
            background: white;
            border-radius: 8px;
            box-shadow: var(--shadow);
        }
        
        .detail-value {
            font-size: 24px;
            font-weight: bold;
            color: var(--primary);
            margin-bottom: 5px;
        }
        
        .detail-label {
            color: #6c757d;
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
                <h1>Manage Events</h1>
                <p>Create, edit, and manage all system events</p>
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
        
        <!-- Event Statistics -->
        <div class="stats-cards">
            <div class="stat-card">
                <div class="stat-value"><?php echo $total_events_count; ?></div>
                <div class="stat-label">Total Events</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $active_events; ?></div>
                <div class="stat-label">Active Events</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $completed_events; ?></div>
                <div class="stat-label">Completed Events</div>
            </div>
        </div>
        
        <!-- Event Details View -->
        <?php if ($action === 'view' && $view_event): ?>
        <div class="content-section">
            <div class="section-header">
                <h2 class="section-title">Event Details: <?php echo htmlspecialchars($view_event['event_name']); ?></h2>
                <div>
                    <a href="main_admin_events.php" class="btn btn-outline">
                        <i class="fas fa-arrow-left"></i> Back to Events
                    </a>
                    <a href="?action=edit&id=<?php echo $view_event['event_id']; ?>" class="btn btn-primary">
                        <i class="fas fa-edit"></i> Edit Event
                    </a>
                </div>
            </div>
            
            <div class="event-details">
                <h3>Event Information</h3>
                <div class="detail-grid">
                    <div class="detail-item">
                        <div class="detail-value"><?php echo $participant_count; ?></div>
                        <div class="detail-label">Participants</div>
                    </div>
                    <div class="detail-item">
                        <div class="detail-value"><?php echo $criteria_count; ?></div>
                        <div class="detail-label">Criteria</div>
                    </div>
                    <div class="detail-item">
                        <div class="detail-value"><?php echo $score_count; ?></div>
                        <div class="detail-label">Scores</div>
                    </div>
                    <div class="detail-item">
                        <div class="detail-value"><?php echo $judge_count; ?></div>
                        <div class="detail-label">Judges</div>
                    </div>
                </div>
                
                <div style="margin-top: 20px;">
                    <h4>Event Details</h4>
                    <p><strong>Event Name:</strong> <?php echo htmlspecialchars($view_event['event_name']); ?></p>
                    <p><strong>Event Date:</strong> <?php echo date('F j, Y g:i A', strtotime($view_event['event_date'])); ?></p>
                    <p><strong>Created By:</strong> <?php echo htmlspecialchars($view_event['created_by_name']); ?></p>
                    <p><strong>Created At:</strong> <?php echo date('F j, Y g:i A', strtotime($view_event['created_at'])); ?></p>
                    <p><strong>Status:</strong> 
                        <span class="status-badge <?php echo (strtotime($view_event['event_date']) > time()) ? 'status-active' : 'status-inactive'; ?>">
                            <?php echo (strtotime($view_event['event_date']) > time()) ? 'Active' : 'Completed'; ?>
                        </span>
                    </p>
                </div>
                
                <div class="quick-actions">
                    <a href="main_admin_participants.php?event_id=<?php echo $view_event['event_id']; ?>" class="quick-action-btn">
                        <i class="fas fa-users"></i> Manage Participants
                    </a>
                    <a href="main_admin_criteria.php?event_id=<?php echo $view_event['event_id']; ?>" class="quick-action-btn">
                        <i class="fas fa-list-alt"></i> Manage Criteria
                    </a>
                    <a href="main_admin_scores.php?event_id=<?php echo $view_event['event_id']; ?>" class="quick-action-btn">
                        <i class="fas fa-chart-bar"></i> View Scores
                    </a>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Search and Filter -->
        <div class="search-filter">
            <div class="filter-row">
                <div class="filter-group">
                    <label class="form-label">Search Events</label>
                    <input type="text" id="searchInput" class="form-control" placeholder="Search by event name...">
                </div>
                <div class="filter-group">
                    <label class="form-label">Filter by Status</label>
                    <select id="statusFilter" class="form-control">
                        <option value="">All Status</option>
                        <option value="active">Active</option>
                        <option value="completed">Completed</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label class="form-label">Filter by Date</label>
                    <input type="date" id="dateFilter" class="form-control">
                </div>
            </div>
        </div>
        
        <!-- Events Table -->
        <div class="content-section">
            <div class="section-header">
                <h2 class="section-title">All Events</h2>
                <button class="btn btn-primary" onclick="showEventModal()">
                    <i class="fas fa-plus"></i> Add New Event
                </button>
            </div>
            
            <div class="table-responsive">
                <table id="eventsTable">
                    <thead>
                        <tr>
                            <th>Event Name</th>
                            <th>Date & Time</th>
                            <th>Created By</th>
                            <th>Participants</th>
                            <th>Criteria</th>
                            <th>Scores</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($events as $event): 
                            $status = (strtotime($event['event_date']) > time()) ? 'Active' : 'Completed';
                        ?>
                        <tr>
                            <td>
                                <strong><?php echo htmlspecialchars($event['event_name']); ?></strong>
                            </td>
                            <td><?php echo date('M j, Y g:i A', strtotime($event['event_date'])); ?></td>
                            <td><?php echo htmlspecialchars($event['created_by_name']); ?></td>
                            <td><?php echo $event['participant_count']; ?></td>
                            <td><?php echo $event['criteria_count']; ?></td>
                            <td><?php echo $event['score_count']; ?></td>
                            <td>
                                <span class="status-badge <?php echo $status === 'Active' ? 'status-active' : 'status-inactive'; ?>">
                                    <?php echo $status; ?>
                                </span>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <a href="?action=view&id=<?php echo $event['event_id']; ?>" class="action-btn view-btn" title="View Details">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="?action=edit&id=<?php echo $event['event_id']; ?>" class="action-btn edit-btn" title="Edit Event">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <?php if ($event['participant_count'] == 0 && $event['score_count'] == 0): ?>
                                    <a href="?action=delete&id=<?php echo $event['event_id']; ?>" class="action-btn delete-btn" onclick="return confirm('Are you sure you want to delete this event?')" title="Delete Event">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                    <?php else: ?>
                                    <button class="action-btn" style="background: #f8f9fa; color: #6c757d; cursor: not-allowed;" title="Cannot delete event with participants or scores">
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
    
    <!-- Event Modal -->
    <div class="modal" id="eventModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title" id="modalTitle">Add New Event</h3>
                <button class="close-modal" onclick="hideEventModal()">&times;</button>
            </div>
            <form method="POST" id="eventForm">
                <input type="hidden" name="event_id" id="eventId">
                <div class="modal-body">
                    <div class="form-group">
                        <label class="form-label" for="event_name">Event Name *</label>
                        <input type="text" class="form-control" id="event_name" name="event_name" required>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="event_date">Event Date & Time *</label>
                        <input type="datetime-local" class="form-control" id="event_date" name="event_date" required>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="created_by">Event Administrator</label>
                        <select class="form-control" id="created_by" name="created_by">
                            <?php foreach ($admins as $admin): ?>
                            <option value="<?php echo $admin['user_id']; ?>" <?php echo $admin['user_id'] == $_SESSION['user_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($admin['full_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="hideEventModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Event</button>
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
        
        function showEventModal() {
            document.getElementById('eventModal').style.display = 'flex';
            document.getElementById('modalTitle').textContent = 'Add New Event';
            document.getElementById('eventForm').reset();
            document.getElementById('eventId').value = '';
            
            // Set default datetime to next hour
            const now = new Date();
            now.setHours(now.getHours() + 1);
            now.setMinutes(0);
            document.getElementById('event_date').value = now.toISOString().slice(0, 16);
        }
        
        function hideEventModal() {
            document.getElementById('eventModal').style.display = 'none';
        }
        
        // Search and filter functionality
        document.getElementById('searchInput').addEventListener('input', filterEvents);
        document.getElementById('statusFilter').addEventListener('change', filterEvents);
        document.getElementById('dateFilter').addEventListener('change', filterEvents);
        
        function filterEvents() {
            const search = document.getElementById('searchInput').value.toLowerCase();
            const status = document.getElementById('statusFilter').value;
            const date = document.getElementById('dateFilter').value;
            const rows = document.querySelectorAll('#eventsTable tbody tr');
            
            rows.forEach(row => {
                const eventName = row.cells[0].textContent.toLowerCase();
                const eventDate = row.cells[1].textContent;
                const statusText = row.cells[6].textContent.trim().toLowerCase();
                
                const matchesSearch = eventName.includes(search);
                const matchesStatus = !status || statusText === status;
                const matchesDate = !date || eventDate.includes(date);
                
                row.style.display = matchesSearch && matchesStatus && matchesDate ? '' : 'none';
            });
        }
        
        // Auto-fill form if editing
        <?php if ($action === 'edit' && $edit_event): ?>
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('eventModal').style.display = 'flex';
            document.getElementById('modalTitle').textContent = 'Edit Event';
            document.getElementById('eventId').value = '<?php echo $edit_event['event_id']; ?>';
            document.getElementById('event_name').value = '<?php echo addslashes($edit_event['event_name']); ?>';
            
            // Format datetime for datetime-local input
            const eventDate = new Date('<?php echo $edit_event['event_date']; ?>');
            const formattedDate = eventDate.toISOString().slice(0, 16);
            document.getElementById('event_date').value = formattedDate;
            
            document.getElementById('created_by').value = '<?php echo $edit_event['created_by']; ?>';
        });
        <?php endif; ?>
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('eventModal');
            if (event.target === modal) {
                hideEventModal();
            }
        }
    </script>
</body>
</html>