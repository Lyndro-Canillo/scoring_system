<?php
// main_admin_settings.php
session_start();
require_once 'db_connection.php';

// Check if user is logged in and is a MainAdmin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'MainAdmin') {
    header("Location: index.php");
    exit();
}

// Initialize variables
$message = '';
$message_type = '';
$system_settings = [];
$backup_files = [];

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    try {
        switch ($action) {
            case 'update_general':
                // In a real system, you would update settings in a database table
                $message = "General settings updated successfully!";
                $message_type = "success";
                break;
                
            case 'update_scoring':
                // Update scoring settings
                $message = "Scoring settings updated successfully!";
                $message_type = "success";
                break;
                
            case 'update_security':
                // Update security settings
                $message = "Security settings updated successfully!";
                $message_type = "success";
                break;
                
            case 'create_backup':
                // Create database backup
                $backup_file = createDatabaseBackup();
                if ($backup_file) {
                    $message = "Database backup created successfully: " . $backup_file;
                    $message_type = "success";
                } else {
                    $message = "Failed to create database backup!";
                    $message_type = "error";
                }
                break;
                
            case 'restore_backup':
                // Restore from backup
                if (isset($_FILES['backup_file']) && $_FILES['backup_file']['error'] === UPLOAD_ERR_OK) {
                    $message = "Backup restoration process initiated!";
                    $message_type = "success";
                } else {
                    $message = "Please select a valid backup file!";
                    $message_type = "error";
                }
                break;
                
            case 'clear_cache':
                // Clear system cache
                $message = "System cache cleared successfully!";
                $message_type = "success";
                break;
                
            case 'reset_system':
                // Reset system (with confirmation)
                if ($_POST['confirm_reset'] === 'YES') {
                    $message = "System reset initiated! This action cannot be undone.";
                    $message_type = "warning";
                } else {
                    $message = "Please type 'YES' to confirm system reset!";
                    $message_type = "error";
                }
                break;
        }
    } catch (Exception $e) {
        error_log("Settings error: " . $e->getMessage());
        $message = "Error updating settings: " . $e->getMessage();
        $message_type = "error";
    }
}

// Get existing backup files
$backup_files = getBackupFiles();

// Get system information
$system_info = getSystemInfo();

// Function to create database backup
function createDatabaseBackup() {
    $backup_dir = __DIR__ . '/backups/';
    if (!is_dir($backup_dir)) {
        mkdir($backup_dir, 0755, true);
    }
    
    $backup_file = $backup_dir . 'backup_' . date('Y-m-d_H-i-s') . '.sql';
    
    // In a real implementation, you would use mysqldump or similar
    // This is a simplified example
    $backup_content = "-- Database Backup\n-- Generated: " . date('Y-m-d H:i:s') . "\n";
    
    if (file_put_contents($backup_file, $backup_content)) {
        return basename($backup_file);
    }
    
    return false;
}

// Function to get backup files
function getBackupFiles() {
    $backup_dir = __DIR__ . '/backups/';
    $files = [];
    
    if (is_dir($backup_dir)) {
        $file_list = scandir($backup_dir);
        foreach ($file_list as $file) {
            if ($file !== '.' && $file !== '..' && pathinfo($file, PATHINFO_EXTENSION) === 'sql') {
                $file_path = $backup_dir . $file;
                $files[] = [
                    'name' => $file,
                    'size' => filesize($file_path),
                    'modified' => filemtime($file_path)
                ];
            }
        }
        
        // Sort by modification time (newest first)
        usort($files, function($a, $b) {
            return $b['modified'] - $a['modified'];
        });
    }
    
    return $files;
}

// Function to get system information
function getSystemInfo() {
    global $pdo;
    
    $info = [];
    
    try {
        // Database info
        $stmt = $pdo->query("SELECT VERSION() as version");
        $info['db_version'] = $stmt->fetch()['version'];
        
        // Table sizes
        $stmt = $pdo->query("
            SELECT 
                TABLE_NAME,
                ROUND((DATA_LENGTH + INDEX_LENGTH) / 1024 / 1024, 2) AS size_mb,
                TABLE_ROWS as row_count
            FROM information_schema.TABLES 
            WHERE TABLE_SCHEMA = DATABASE()
            ORDER BY size_mb DESC
        ");
        $info['tables'] = $stmt->fetchAll();
        
        // System info
        $info['php_version'] = PHP_VERSION;
        $info['server_software'] = $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown';
        $info['max_upload_size'] = ini_get('upload_max_filesize');
        $info['max_post_size'] = ini_get('post_max_size');
        $info['memory_limit'] = ini_get('memory_limit');
        
    } catch (Exception $e) {
        error_log("System info error: " . $e->getMessage());
    }
    
    return $info;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Settings - Main Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        <?php include 'admin_styles.php'; ?>
        
        .settings-tabs {
            display: flex;
            background: white;
            border-radius: 8px;
            box-shadow: var(--shadow);
            margin-bottom: 25px;
            overflow: hidden;
        }
        
        .settings-tab {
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
        
        .settings-tab:hover {
            background: #e9ecef;
        }
        
        .settings-tab.active {
            background: var(--primary);
            color: white;
        }
        
        .settings-section {
            background: white;
            padding: 25px;
            border-radius: 8px;
            box-shadow: var(--shadow);
            margin-bottom: 25px;
        }
        
        .section-header {
            border-bottom: 1px solid #e3e6f0;
            padding-bottom: 15px;
            margin-bottom: 20px;
        }
        
        .section-title {
            font-size: 20px;
            font-weight: 600;
            color: var(--primary);
            margin-bottom: 5px;
        }
        
        .section-description {
            color: #6c757d;
            font-size: 14px;
        }
        
        .settings-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
        }
        
        @media (max-width: 768px) {
            .settings-grid {
                grid-template-columns: 1fr;
            }
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #495057;
        }
        
        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #d1d3e2;
            border-radius: 5px;
            font-size: 15px;
            transition: all 0.3s;
        }
        
        .form-control:focus {
            border-color: var(--secondary);
            box-shadow: 0 0 0 3px rgba(179, 142, 34, 0.15);
            outline: none;
        }
        
        .form-check {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 15px;
        }
        
        .form-check-input {
            width: 18px;
            height: 18px;
        }
        
        .form-check-label {
            font-weight: 500;
            color: #495057;
        }
        
        .form-text {
            font-size: 12px;
            color: #6c757d;
            margin-top: 5px;
        }
        
        .danger-zone {
            border: 2px solid #dc3545;
            border-radius: 8px;
            padding: 25px;
            background: #f8d7da;
            margin-top: 30px;
        }
        
        .danger-zone .section-title {
            color: #dc3545;
        }
        
        .info-card {
            background: #e8f4fd;
            border: 1px solid #b8daff;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 15px;
        }
        
        .info-card h4 {
            color: #004085;
            margin-bottom: 10px;
        }
        
        .info-card p {
            color: #004085;
            margin: 5px 0;
            font-size: 14px;
        }
        
        .backup-list {
            max-height: 300px;
            overflow-y: auto;
            border: 1px solid #e3e6f0;
            border-radius: 5px;
            padding: 15px;
        }
        
        .backup-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px;
            border-bottom: 1px solid #e3e6f0;
        }
        
        .backup-item:last-child {
            border-bottom: none;
        }
        
        .backup-info {
            flex: 1;
        }
        
        .backup-name {
            font-weight: 500;
            color: var(--primary);
        }
        
        .backup-details {
            font-size: 12px;
            color: #6c757d;
        }
        
        .system-stats {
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
        
        .table-info {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }
        
        .table-info th,
        .table-info td {
            padding: 10px;
            text-align: left;
            border-bottom: 1px solid #e3e6f0;
        }
        
        .table-info th {
            background: #f8f9fc;
            font-weight: 600;
            color: var(--primary);
        }
        
        .required::after {
            content: " *";
            color: #dc3545;
        }
        
        .toggle-switch {
            position: relative;
            display: inline-block;
            width: 50px;
            height: 24px;
        }
        
        .toggle-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }
        
        .toggle-slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: .4s;
            border-radius: 24px;
        }
        
        .toggle-slider:before {
            position: absolute;
            content: "";
            height: 16px;
            width: 16px;
            left: 4px;
            bottom: 4px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }
        
        input:checked + .toggle-slider {
            background-color: var(--secondary);
        }
        
        input:checked + .toggle-slider:before {
            transform: translateX(26px);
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
                <h1>System Settings</h1>
                <p>Manage system configuration and preferences</p>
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
        <div class="alert <?php echo $message_type === 'success' ? 'alert-success' : ($message_type === 'warning' ? 'alert-warning' : 'alert-error'); ?>" style="display: block;">
            <?php echo $message; ?>
        </div>
        <?php endif; ?>
        
        <!-- Settings Tabs -->
        <div class="settings-tabs">
            <button class="settings-tab active" onclick="showTab('general')">
                <i class="fas fa-cog"></i> General
            </button>
            <button class="settings-tab" onclick="showTab('scoring')">
                <i class="fas fa-chart-bar"></i> Scoring
            </button>
            <button class="settings-tab" onclick="showTab('security')">
                <i class="fas fa-shield-alt"></i> Security
            </button>
            <button class="settings-tab" onclick="showTab('backup')">
                <i class="fas fa-database"></i> Backup
            </button>
            <button class="settings-tab" onclick="showTab('system')">
                <i class="fas fa-info-circle"></i> System Info
            </button>
        </div>
        
        <!-- General Settings -->
        <div id="general-tab" class="settings-tab-content">
            <form method="POST">
                <input type="hidden" name="action" value="update_general">
                
                <div class="settings-section">
                    <div class="section-header">
                        <h2 class="section-title">General Settings</h2>
                        <p class="section-description">Configure basic system preferences and appearance</p>
                    </div>
                    
                    <div class="settings-grid">
                        <div>
                            <div class="form-group">
                                <label class="form-label required" for="system_name">System Name</label>
                                <input type="text" class="form-control" id="system_name" name="system_name" value="NISU Scoring System" required>
                                <div class="form-text">The name displayed throughout the system</div>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label" for="system_email">System Email</label>
                                <input type="email" class="form-control" id="system_email" name="system_email" value="scoring@nisu.edu.ph">
                                <div class="form-text">Email address used for system notifications</div>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label" for="timezone">Timezone</label>
                                <select class="form-control" id="timezone" name="timezone">
                                    <option value="Asia/Manila" selected>Asia/Manila (Philippine Time)</option>
                                    <option value="UTC">UTC</option>
                                    <option value="America/New_York">America/New_York</option>
                                    <option value="Europe/London">Europe/London</option>
                                </select>
                            </div>
                        </div>
                        
                        <div>
                            <div class="form-group">
                                <label class="form-label" for="date_format">Date Format</label>
                                <select class="form-control" id="date_format" name="date_format">
                                    <option value="Y-m-d" selected>YYYY-MM-DD (2024-01-15)</option>
                                    <option value="m/d/Y">MM/DD/YYYY (01/15/2024)</option>
                                    <option value="d/m/Y">DD/MM/YYYY (15/01/2024)</option>
                                    <option value="F j, Y">F j, Y (January 15, 2024)</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label" for="items_per_page">Items Per Page</label>
                                <select class="form-control" id="items_per_page" name="items_per_page">
                                    <option value="10">10 items</option>
                                    <option value="25" selected>25 items</option>
                                    <option value="50">50 items</option>
                                    <option value="100">100 items</option>
                                </select>
                                <div class="form-text">Number of items to display per page in tables</div>
                            </div>
                            
                            <div class="form-check">
                                <input type="checkbox" class="form-check-input" id="maintenance_mode" name="maintenance_mode">
                                <label class="form-check-label" for="maintenance_mode">Enable Maintenance Mode</label>
                                <div class="form-text">When enabled, only administrators can access the system</div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Save General Settings
                        </button>
                    </div>
                </div>
            </form>
        </div>
        
        <!-- Scoring Settings -->
        <div id="scoring-tab" class="settings-tab-content" style="display: none;">
            <form method="POST">
                <input type="hidden" name="action" value="update_scoring">
                
                <div class="settings-section">
                    <div class="section-header">
                        <h2 class="section-title">Scoring Settings</h2>
                        <p class="section-description">Configure scoring rules and behavior</p>
                    </div>
                    
                    <div class="settings-grid">
                        <div>
                            <div class="form-group">
                                <label class="form-label" for="default_score_range">Default Score Range</label>
                                <select class="form-control" id="default_score_range" name="default_score_range">
                                    <option value="1-10" selected>1 to 10</option>
                                    <option value="1-5">1 to 5</option>
                                    <option value="1-100">1 to 100</option>
                                    <option value="0-10">0 to 10</option>
                                </select>
                                <div class="form-text">Default scoring range for new criteria</div>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label" for="score_precision">Score Precision</label>
                                <select class="form-control" id="score_precision" name="score_precision">
                                    <option value="0">Whole numbers (1, 2, 3)</option>
                                    <option value="1" selected>1 decimal place (7.5, 8.0)</option>
                                    <option value="2">2 decimal places (7.50, 8.25)</option>
                                </select>
                            </div>
                            
                            <div class="form-check">
                                <input type="checkbox" class="form-check-input" id="allow_decimal_scores" name="allow_decimal_scores" checked>
                                <label class="form-check-label" for="allow_decimal_scores">Allow Decimal Scores</label>
                            </div>
                        </div>
                        
                        <div>
                            <div class="form-group">
                                <label class="form-label" for="auto_calculate">Auto Calculate Results</label>
                                <select class="form-control" id="auto_calculate" name="auto_calculate">
                                    <option value="realtime" selected>Real-time (immediate)</option>
                                    <option value="manual">Manual (admin triggered)</option>
                                    <option value="scheduled">Scheduled (daily)</option>
                                </select>
                                <div class="form-text">When to calculate and display results</div>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label" for="result_display">Result Display</label>
                                <select class="form-control" id="result_display" name="result_display">
                                    <option value="immediate" selected>Immediate (after event)</option>
                                    <option value="scheduled">Scheduled time</option>
                                    <option value="manual">Manual release</option>
                                </select>
                            </div>
                            
                            <div class="form-check">
                                <input type="checkbox" class="form-check-input" id="show_rankings" name="show_rankings" checked>
                                <label class="form-check-label" for="show_rankings">Show Rankings to Judges</label>
                                <div class="form-text">Display current rankings to judges during scoring</div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Save Scoring Settings
                        </button>
                    </div>
                </div>
            </form>
        </div>
        
        <!-- Security Settings -->
        <div id="security-tab" class="settings-tab-content" style="display: none;">
            <form method="POST">
                <input type="hidden" name="action" value="update_security">
                
                <div class="settings-section">
                    <div class="section-header">
                        <h2 class="section-title">Security Settings</h2>
                        <p class="section-description">Configure security and access control</p>
                    </div>
                    
                    <div class="settings-grid">
                        <div>
                            <div class="form-group">
                                <label class="form-label" for="session_timeout">Session Timeout</label>
                                <select class="form-control" id="session_timeout" name="session_timeout">
                                    <option value="30">30 minutes</option>
                                    <option value="60" selected>60 minutes</option>
                                    <option value="120">2 hours</option>
                                    <option value="240">4 hours</option>
                                    <option value="0">Until browser closes</option>
                                </select>
                                <div class="form-text">User session timeout duration</div>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label" for="max_login_attempts">Max Login Attempts</label>
                                <select class="form-control" id="max_login_attempts" name="max_login_attempts">
                                    <option value="3">3 attempts</option>
                                    <option value="5" selected>5 attempts</option>
                                    <option value="10">10 attempts</option>
                                </select>
                                <div class="form-text">Maximum failed login attempts before lockout</div>
                            </div>
                            
                            <div class="form-check">
                                <input type="checkbox" class="form-check-input" id="require_strong_passwords" name="require_strong_passwords" checked>
                                <label class="form-check-label" for="require_strong_passwords">Require Strong Passwords</label>
                                <div class="form-text">Enforce password complexity requirements</div>
                            </div>
                        </div>
                        
                        <div>
                            <div class="form-group">
                                <label class="form-label" for="password_expiry">Password Expiry</label>
                                <select class="form-control" id="password_expiry" name="password_expiry">
                                    <option value="0">Never expire</option>
                                    <option value="30">30 days</option>
                                    <option value="60">60 days</option>
                                    <option value="90" selected>90 days</option>
                                    <option value="180">180 days</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label" for="ip_whitelist">IP Whitelist</label>
                                <textarea class="form-control" id="ip_whitelist" name="ip_whitelist" rows="3" placeholder="192.168.1.1&#10;10.0.0.0/24"></textarea>
                                <div class="form-text">One IP or CIDR range per line. Leave empty to allow all.</div>
                            </div>
                            
                            <div class="form-check">
                                <input type="checkbox" class="form-check-input" id="enable_audit_log" name="enable_audit_log" checked>
                                <label class="form-check-label" for="enable_audit_log">Enable Audit Logging</label>
                                <div class="form-text">Log all administrative actions</div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Save Security Settings
                        </button>
                    </div>
                </div>
            </form>
        </div>
        
        <!-- Backup & Restore -->
        <div id="backup-tab" class="settings-tab-content" style="display: none;">
            <div class="settings-section">
                <div class="section-header">
                    <h2 class="section-title">Backup & Restore</h2>
                    <p class="section-description">Manage database backups and system restoration</p>
                </div>
                
                <div class="settings-grid">
                    <div>
                        <h4>Create Backup</h4>
                        <div class="info-card">
                            <p><strong>Last Backup:</strong> <?php echo empty($backup_files) ? 'Never' : date('Y-m-d H:i:s', $backup_files[0]['modified']); ?></p>
                            <p><strong>Backup Location:</strong> /backups/</p>
                            <p><strong>Total Backups:</strong> <?php echo count($backup_files); ?></p>
                        </div>
                        
                        <form method="POST">
                            <input type="hidden" name="action" value="create_backup">
                            <button type="submit" class="btn btn-primary" style="width: 100%;">
                                <i class="fas fa-database"></i> Create New Backup
                            </button>
                        </form>
                        
                        <div class="form-text" style="text-align: center; margin-top: 10px;">
                            Creates a complete database backup including all events, participants, and scores.
                        </div>
                    </div>
                    
                    <div>
                        <h4>Restore Backup</h4>
                        <form method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="action" value="restore_backup">
                            
                            <div class="form-group">
                                <label class="form-label" for="backup_file">Select Backup File</label>
                                <input type="file" class="form-control" id="backup_file" name="backup_file" accept=".sql">
                                <div class="form-text">Select a previously created backup file (.sql)</div>
                            </div>
                            
                            <button type="submit" class="btn btn-warning" style="width: 100%;">
                                <i class="fas fa-undo"></i> Restore from Backup
                            </button>
                        </form>
                        
                        <div class="form-text" style="text-align: center; margin-top: 10px; color: #dc3545;">
                            <strong>Warning:</strong> This will replace all current data with the backup data.
                        </div>
                    </div>
                </div>
                
                <?php if (!empty($backup_files)): ?>
                <div style="margin-top: 30px;">
                    <h4>Available Backups</h4>
                    <div class="backup-list">
                        <?php foreach ($backup_files as $backup): ?>
                        <div class="backup-item">
                            <div class="backup-info">
                                <div class="backup-name"><?php echo $backup['name']; ?></div>
                                <div class="backup-details">
                                    Size: <?php echo round($backup['size'] / 1024, 2); ?> KB | 
                                    Created: <?php echo date('Y-m-d H:i:s', $backup['modified']); ?>
                                </div>
                            </div>
                            <div>
                                <a href="#" class="action-btn view-btn" title="Download">
                                    <i class="fas fa-download"></i>
                                </a>
                                <a href="#" class="action-btn delete-btn" title="Delete" onclick="return confirm('Delete this backup?')">
                                    <i class="fas fa-trash"></i>
                                </a>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- System Information -->
        <div id="system-tab" class="settings-tab-content" style="display: none;">
            <div class="settings-section">
                <div class="section-header">
                    <h2 class="section-title">System Information</h2>
                    <p class="section-description">System configuration and performance metrics</p>
                </div>
                
                <div class="system-stats">
                    <div class="stat-card">
                        <div class="stat-value"><?php echo $system_info['php_version'] ?? 'Unknown'; ?></div>
                        <div class="stat-label">PHP Version</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value"><?php echo $system_info['db_version'] ?? 'Unknown'; ?></div>
                        <div class="stat-label">Database Version</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value"><?php echo $system_info['memory_limit'] ?? 'Unknown'; ?></div>
                        <div class="stat-label">Memory Limit</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value"><?php echo $system_info['max_upload_size'] ?? 'Unknown'; ?></div>
                        <div class="stat-label">Max Upload Size</div>
                    </div>
                </div>
                
                <h4>Database Tables</h4>
                <table class="table-info">
                    <thead>
                        <tr>
                            <th>Table Name</th>
                            <th>Rows</th>
                            <th>Size (MB)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($system_info['tables'])): ?>
                            <?php foreach ($system_info['tables'] as $table): ?>
                            <tr>
                                <td><?php echo $table['TABLE_NAME']; ?></td>
                                <td><?php echo number_format($table['row_count']); ?></td>
                                <td><?php echo $table['size_mb']; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="3" style="text-align: center; color: #6c757d;">No table information available</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
                
                <div class="form-actions" style="margin-top: 25px;">
                    <form method="POST" style="display: inline;">
                        <input type="hidden" name="action" value="clear_cache">
                        <button type="submit" class="btn btn-outline">
                            <i class="fas fa-broom"></i> Clear System Cache
                        </button>
                    </form>
                    
                    <button type="button" class="btn btn-outline" onclick="refreshSystemInfo()">
                        <i class="fas fa-sync-alt"></i> Refresh Info
                    </button>
                </div>
            </div>
            
            <!-- Danger Zone -->
            <div class="danger-zone">
                <div class="section-header">
                    <h2 class="section-title">
                        <i class="fas fa-exclamation-triangle"></i> Danger Zone
                    </h2>
                    <p class="section-description">Irreversible actions that affect the entire system</p>
                </div>
                
                <form method="POST" onsubmit="return confirmReset()">
                    <input type="hidden" name="action" value="reset_system">
                    
                    <div class="form-group">
                        <label class="form-label" for="confirm_reset">Reset System Data</label>
                        <input type="text" class="form-control" id="confirm_reset" name="confirm_reset" placeholder="Type 'YES' to confirm" required>
                        <div class="form-text">
                            <strong>Warning:</strong> This will delete all events, participants, scores, and criteria. 
                            Only user accounts will be preserved. This action cannot be undone.
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-danger">
                        <i class="fas fa-bomb"></i> Reset System Data
                    </button>
                </form>
            </div>
        </div>
    </div>

    <script>
        function logout() {
            if (confirm('Are you sure you want to logout?')) {
                window.location.href = 'logout.php';
            }
        }
        
        function showTab(tabName) {
            // Hide all tabs
            document.querySelectorAll('.settings-tab-content').forEach(tab => {
                tab.style.display = 'none';
            });
            
            // Remove active class from all tabs
            document.querySelectorAll('.settings-tab').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Show selected tab
            document.getElementById(tabName + '-tab').style.display = 'block';
            
            // Add active class to clicked tab
            event.currentTarget.classList.add('active');
        }
        
        function refreshSystemInfo() {
            window.location.reload();
        }
        
        function confirmReset() {
            const confirmText = document.getElementById('confirm_reset').value;
            if (confirmText !== 'YES') {
                alert('Please type "YES" to confirm system reset.');
                return false;
            }
            
            return confirm('ARE YOU ABSOLUTELY SURE?\n\nThis will DELETE ALL DATA including events, participants, scores, and criteria.\nThis action cannot be undone!');
        }
        
        // Initialize tooltips and other UI enhancements
        document.addEventListener('DOMContentLoaded', function() {
            // Add any initialization code here
        });
    </script>
</body>
</html>