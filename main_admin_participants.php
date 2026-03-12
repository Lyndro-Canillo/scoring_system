<?php
// main_admin_participants.php
session_start();
require_once 'db_connection.php';

// Check if user is logged in and is a MainAdmin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'MainAdmin') {
    header("Location: index.php");
    exit();
}

// Initialize variables to prevent undefined variable warnings
$total_participants_count = 0;
$events_with_participants = 0;
$participants_with_scores = 0;
$events = [];
$participants = [];
$total_pages = 1;
$page = 1;

// Handle form actions
$action = $_GET['action'] ?? '';
$participant_id = $_GET['id'] ?? '';
$event_id = $_GET['event_id'] ?? '';
$message = '';
$message_type = '';

try {
    // Handle delete action
    if ($action === 'delete' && $participant_id) {
        // Check if participant has scores before deleting
        $check_stmt = $pdo->prepare("SELECT COUNT(*) as count FROM scores WHERE participant_id = ?");
        $check_stmt->execute([$participant_id]);
        $score_count = $check_stmt->fetch()['count'];
        
        if ($score_count > 0) {
            $message = "Cannot delete participant with existing scores!";
            $message_type = "error";
        } else {
            $stmt = $pdo->prepare("DELETE FROM participants WHERE participant_id = ?");
            if ($stmt->execute([$participant_id])) {
                $message = "Participant deleted successfully!";
                $message_type = "success";
            } else {
                $message = "Error deleting participant!";
                $message_type = "error";
            }
        }
    }

    // Handle form submission for add/edit
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $participant_id = $_POST['participant_id'] ?? '';
        $event_id = $_POST['event_id'];
        $name = trim($_POST['name']);
        $organization = trim($_POST['organization']);

        // Validate inputs
        if (empty($event_id) || empty($name)) {
            $message = "Please fill in all required fields!";
            $message_type = "error";
        } else {
            // Check if participant already exists in the same event
            $check_stmt = $pdo->prepare("SELECT participant_id FROM participants WHERE event_id = ? AND LOWER(name) = LOWER(?) AND participant_id != ?");
            $check_stmt->execute([$event_id, $name, $participant_id]);
            
            if ($check_stmt->fetch()) {
                $message = "Participant with this name already exists in the selected event!";
                $message_type = "error";
            } else {
                if ($participant_id) {
                    // Update existing participant
                    $stmt = $pdo->prepare("UPDATE participants SET event_id = ?, name = ?, organization = ? WHERE participant_id = ?");
                    $stmt->execute([$event_id, $name, $organization, $participant_id]);
                    $message = "Participant updated successfully!";
                    $message_type = "success";
                } else {
                    // Add new participant
                    $stmt = $pdo->prepare("INSERT INTO participants (event_id, name, organization) VALUES (?, ?, ?)");
                    $stmt->execute([$event_id, $name, $organization]);
                    $message = "Participant added successfully!";
                    $message_type = "success";
                }
            }
        }
    }

    // Get participant data for editing
    $edit_participant = null;
    if ($action === 'edit' && $participant_id) {
        $stmt = $pdo->prepare("SELECT p.*, e.event_name FROM participants p JOIN events e ON p.event_id = e.event_id WHERE p.participant_id = ?");
        $stmt->execute([$participant_id]);
        $edit_participant = $stmt->fetch();
        
        if (!$edit_participant) {
            $message = "Participant not found!";
            $message_type = "error";
            $action = '';
        }
    }

    // Get all participants with pagination and event info
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $limit = 10;
    $offset = ($page - 1) * $limit;

    // Build base query
    $query = "
        SELECT p.*, e.event_name, 
               (SELECT COUNT(*) FROM scores s WHERE s.participant_id = p.participant_id) as score_count,
               (SELECT COALESCE(SUM(s.score * (c.percentage / 100)), 0) 
                FROM scores s 
                JOIN criteria c ON s.criteria_id = c.criteria_id 
                WHERE s.participant_id = p.participant_id) as total_score
        FROM participants p 
        JOIN events e ON p.event_id = e.event_id
    ";
    
    $count_query = "SELECT COUNT(*) FROM participants p JOIN events e ON p.event_id = e.event_id";
    
    // Add filters if provided
    $where_conditions = [];
    $params = [];
    
    if ($event_id) {
        $where_conditions[] = "p.event_id = ?";
        $params[] = $event_id;
    }
    
    if (!empty($where_conditions)) {
        $query .= " WHERE " . implode(" AND ", $where_conditions);
        $count_query .= " WHERE " . implode(" AND ", $where_conditions);
    }
    
    $query .= " ORDER BY p.created_at DESC LIMIT ? OFFSET ?";
    
    // Get total count
    $stmt = $pdo->prepare($count_query);
    $stmt->execute($params);
    $total_participants = $stmt->fetchColumn();
    $total_pages = ceil($total_participants / $limit);
    
    // Get participants
    $params[] = $limit;
    $params[] = $offset;
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $participants = $stmt->fetchAll();

    // Get participant statistics
    $stmt = $pdo->query("SELECT COUNT(*) as total_participants FROM participants");
    $total_participants_count = $stmt->fetch()['total_participants'];

    $stmt = $pdo->query("SELECT COUNT(DISTINCT event_id) as events_with_participants FROM participants");
    $events_with_participants = $stmt->fetch()['events_with_participants'];

    $stmt = $pdo->query("SELECT COUNT(*) as participants_with_scores FROM participants p WHERE EXISTS (SELECT 1 FROM scores s WHERE s.participant_id = p.participant_id)");
    $participants_with_scores = $stmt->fetch()['participants_with_scores'];

    // Get all events for dropdown
    $stmt = $pdo->query("SELECT event_id, event_name FROM events ORDER BY event_date DESC");
    $events = $stmt->fetchAll();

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
    <title>Manage Participants - Main Admin</title>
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
        
        .participant-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--secondary), var(--secondary-dark));
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 16px;
            margin-right: 10px;
        }
        
        .participant-info {
            display: flex;
            align-items: center;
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
        
        .no-participants {
            text-align: center;
            padding: 40px;
            color: #6c757d;
        }
        
        .no-participants i {
            font-size: 48px;
            margin-bottom: 15px;
            color: #dee2e6;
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
                <h1>Manage Participants</h1>
                <p>Add, edit, and manage participants across all events</p>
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
        
        <!-- Participant Statistics -->
        <div class="stats-cards">
            <div class="stat-card">
                <div class="stat-value"><?php echo $total_participants_count; ?></div>
                <div class="stat-label">Total Participants</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $events_with_participants; ?></div>
                <div class="stat-label">Events with Participants</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?php echo $participants_with_scores; ?></div>
                <div class="stat-label">Participants with Scores</div>
            </div>
        </div>
        
        <!-- Event Filter -->
        <div class="search-filter">
            <div class="filter-row">
                <div class="filter-group">
                    <label class="form-label">Search Participants</label>
                    <input type="text" id="searchInput" class="form-control" placeholder="Search by name or organization...">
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
                        <a href="main_admin_participants.php" class="btn btn-outline <?php echo !$event_id ? 'event-filter-active' : ''; ?>" style="padding: 8px 12px; font-size: 13px;">
                            All Events
                        </a>
                        <?php if (!empty($events)): ?>
                            <?php foreach (array_slice($events, 0, 3) as $event): ?>
                            <a href="main_admin_participants.php?event_id=<?php echo $event['event_id']; ?>" class="btn btn-outline <?php echo $event_id == $event['event_id'] ? 'event-filter-active' : ''; ?>" style="padding: 8px 12px; font-size: 13px;">
                                <?php echo htmlspecialchars(substr($event['event_name'], 0, 15)) . (strlen($event['event_name']) > 15 ? '...' : ''); ?>
                            </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Participants Table -->
        <div class="content-section">
            <div class="section-header">
                <h2 class="section-title">
                    <?php 
                    if ($event_id && !empty($events)) {
                        $event_key = array_search($event_id, array_column($events, 'event_id'));
                        if ($event_key !== false) {
                            echo 'Participants for: ' . htmlspecialchars($events[$event_key]['event_name']);
                        } else {
                            echo 'All Participants';
                        }
                    } else {
                        echo 'All Participants';
                    }
                    ?>
                </h2>
                <button class="btn btn-primary" onclick="showParticipantModal()">
                    <i class="fas fa-user-plus"></i> Add New Participant
                </button>
            </div>
            
            <div class="table-responsive">
                <table id="participantsTable">
                    <thead>
                        <tr>
                            <th>Participant</th>
                            <th>Organization</th>
                            <th>Event</th>
                            <th>Scores</th>
                            <th>Total Score</th>
                            <th>Date Added</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($participants)): ?>
                        <tr>
                            <td colspan="7">
                                <div class="no-participants">
                                    <i class="fas fa-users"></i>
                                    <h3>No Participants Found</h3>
                                    <p><?php echo $event_id ? 'No participants found for this event.' : 'No participants found in the system.'; ?></p>
                                    <button class="btn btn-primary" onclick="showParticipantModal()">
                                        <i class="fas fa-user-plus"></i> Add First Participant
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($participants as $participant): ?>
                        <tr>
                            <td>
                                <div class="participant-info">
                                    <div class="participant-avatar">
                                        <?php echo substr($participant['name'], 0, 1); ?>
                                    </div>
                                    <div>
                                        <strong><?php echo htmlspecialchars($participant['name']); ?></strong>
                                    </div>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars($participant['organization'] ?? 'N/A'); ?></td>
                            <td>
                                <span class="status-badge status-active">
                                    <?php echo htmlspecialchars($participant['event_name']); ?>
                                </span>
                            </td>
                            <td>
                                <span class="score-badge">
                                    <?php echo $participant['score_count']; ?> scores
                                </span>
                            </td>
                            <td>
                                <strong><?php echo number_format($participant['total_score'], 2); ?></strong>
                            </td>
                            <td><?php echo date('M j, Y', strtotime($participant['created_at'])); ?></td>
                            <td>
                                <div class="action-buttons">
                                    <a href="?action=edit&id=<?php echo $participant['participant_id']; ?>" class="action-btn edit-btn" title="Edit Participant">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <?php if ($participant['score_count'] == 0): ?>
                                    <a href="?action=delete&id=<?php echo $participant['participant_id']; ?>" class="action-btn delete-btn" onclick="return confirm('Are you sure you want to delete this participant?')" title="Delete Participant">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                    <?php else: ?>
                                    <button class="action-btn" style="background: #f8f9fa; color: #6c757d; cursor: not-allowed;" title="Cannot delete participant with scores">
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
    
    <!-- Participant Modal -->
    <div class="modal" id="participantModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title" id="modalTitle">Add New Participant</h3>
                <button class="close-modal" onclick="hideParticipantModal()">&times;</button>
            </div>
            <form method="POST" id="participantForm">
                <input type="hidden" name="participant_id" id="participantId">
                <div class="modal-body">
                    <div class="form-group">
                        <label class="form-label" for="event_id">Event *</label>
                        <select class="form-control" id="event_id" name="event_id" required>
                            <option value="">Select Event</option>
                            <?php foreach ($events as $event): ?>
                            <option value="<?php echo $event['event_id']; ?>">
                                <?php echo htmlspecialchars($event['event_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="name">Participant Name *</label>
                        <input type="text" class="form-control" id="name" name="name" required>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="organization">Organization</label>
                        <input type="text" class="form-control" id="organization" name="organization" placeholder="Optional organization name">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="hideParticipantModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Participant</button>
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
        
        function showParticipantModal() {
            document.getElementById('participantModal').style.display = 'flex';
            document.getElementById('modalTitle').textContent = 'Add New Participant';
            document.getElementById('participantForm').reset();
            document.getElementById('participantId').value = '';
            
            // Pre-select event if filtering by event
            const urlParams = new URLSearchParams(window.location.search);
            const eventId = urlParams.get('event_id');
            if (eventId) {
                document.getElementById('event_id').value = eventId;
            }
        }
        
        function hideParticipantModal() {
            document.getElementById('participantModal').style.display = 'none';
        }
        
        function filterByEvent(eventId) {
            if (eventId) {
                window.location.href = 'main_admin_participants.php?event_id=' + eventId;
            } else {
                window.location.href = 'main_admin_participants.php';
            }
        }
        
        // Search functionality
        document.getElementById('searchInput').addEventListener('input', filterParticipants);
        
        function filterParticipants() {
            const search = document.getElementById('searchInput').value.toLowerCase();
            const rows = document.querySelectorAll('#participantsTable tbody tr');
            
            rows.forEach(row => {
                if (row.cells.length < 7) return; // Skip the no-participants row
                
                const name = row.cells[0].textContent.toLowerCase();
                const organization = row.cells[1].textContent.toLowerCase();
                const event = row.cells[2].textContent.toLowerCase();
                
                const matchesSearch = name.includes(search) || organization.includes(search) || event.includes(search);
                row.style.display = matchesSearch ? '' : 'none';
            });
        }
        
        // Auto-fill form if editing
        <?php if ($action === 'edit' && $edit_participant): ?>
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('participantModal').style.display = 'flex';
            document.getElementById('modalTitle').textContent = 'Edit Participant';
            document.getElementById('participantId').value = '<?php echo $edit_participant['participant_id']; ?>';
            document.getElementById('event_id').value = '<?php echo $edit_participant['event_id']; ?>';
            document.getElementById('name').value = '<?php echo addslashes($edit_participant['name']); ?>';
            document.getElementById('organization').value = '<?php echo addslashes($edit_participant['organization'] ?? ''); ?>';
        });
        <?php endif; ?>
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('participantModal');
            if (event.target === modal) {
                hideParticipantModal();
            }
        }
    </script>
</body>
</html>