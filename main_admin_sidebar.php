<?php
// main_admin_sidebar.php
?>
<!-- Sidebar -->
<div class="sidebar">
    <div class="sidebar-header">
        <div class="logo">
            <img src="nisu.png" alt="University Logo">
        </div>
        <h2>Scoring System</h2>
        <p>Main Administrator</p>
    </div>
    
    <div class="sidebar-menu">
        <a href="mainadmin_dashboard.php" class="menu-item active">
            <i class="fas fa-tachometer-alt"></i>
            <span>Dashboard</span>
        </a>
        <a href="main_admin_users.php" class="menu-item">
            <i class="fas fa-users"></i>
            <span>Manage Users</span>
        </a>
        <a href="main_admin_events.php" class="menu-item">
            <i class="fas fa-calendar-alt"></i>
            <span>All Events</span>
        </a>
        <a href="main_admin_participants.php" class="menu-item">
            <i class="fas fa-user-friends"></i>
            <span>All Participants</span>
        </a>
        <a href="main_admin_criteria.php" class="menu-item">
            <i class="fas fa-list-alt"></i>
            <span>All Criteria</span>
        </a>
        <a href="main_admin_scores.php" class="menu-item">
            <i class="fas fa-chart-bar"></i>
            <span>Scores & Results</span>
        </a>
        <a href="main_admin_reports.php" class="menu-item">
            <i class="fas fa-file-alt"></i>
            <span>Reports</span>
        </a>
        <a href="main_admin_settings.php" class="menu-item">
            <i class="fas fa-cog"></i>
            <span>System Settings</span>
        </a>
    </div>
</div>

<style>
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

    .sidebar-header .logo img {
        width: 80%;
        height: auto;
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
    }

    @media (max-width: 576px) {
        .sidebar {
            width: 100%;
            height: auto;
            position: relative;
        }
    }
</style>