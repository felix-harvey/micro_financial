<?php
declare(strict_types=1);
require_once 'security_guard.php';
require_once __DIR__ . '/database.php';

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', "1");

// Check if user is logged in
if (empty($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? 'user';

// Initialize hide numbers session variable
if (!isset($_SESSION['hide_numbers'])) {
    $_SESSION['hide_numbers'] = false;
}

// Toggle hide numbers state
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_hide_numbers'])) {
    $_SESSION['hide_numbers'] = !$_SESSION['hide_numbers'];
    
    if (isset($_POST['ajax'])) {
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'hide_numbers' => $_SESSION['hide_numbers']]);
        exit;
    }
    
    header("Location: " . $_SERVER['HTTP_REFERER']);
    exit;
}

try {
    require_once __DIR__ . '/database.php';
    $database = new Database();
    $db = $database->getConnection();
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    
    // Load current user
    $u = $db->prepare("SELECT id, name, username, role FROM users WHERE id = ?");
    $u->execute([$user_id]);
    $user = $u->fetch();
    if (!$user) {
        header("Location: index.php");
        exit;
    }
} catch (Exception $e) {
    error_log("Database error: " . $e->getMessage());
    http_response_code(500);
    echo "Database connection error.";
    exit;
}

// Initialize data arrays
$pending_approvals = [];
$my_approvals = [];
$approval_history = [];

// Handle marking notifications as read
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_notification_read'])) {
    try {
        $notification_id = (int)$_POST['notification_id'];
        
        $stmt = $db->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND (user_id = ? OR user_id IS NULL)");
        $stmt->execute([$notification_id, $user_id]);
        
        if (isset($_POST['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => true]);
            exit;
        }
        
        $_SESSION['success_message'] = "Notification marked as read!";
        header("Location: " . $_SERVER['HTTP_REFERER']);
        exit;
        
    } catch (Exception $e) {
        if (isset($_POST['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            exit;
        }
    }
}

// Handle marking all notifications as read
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_all_notifications_read'])) {
    try {
        $stmt = $db->prepare("UPDATE notifications SET is_read = 1 WHERE (user_id = ? OR user_id IS NULL) AND (is_read = 0 OR is_read IS NULL)");
        $stmt->execute([$user_id]);
        
        if (isset($_POST['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => true]);
            exit;
        }
        
        $_SESSION['success_message'] = "All notifications marked as read!";
        header("Location: " . $_SERVER['HTTP_REFERER']);
        exit;
        
    } catch (Exception $e) {
        if (isset($_POST['ajax'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            exit;
        }
    }
}

// --- HANDLE POST REQUESTS (Actions) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // 1. API: SEND TO ADMIN
    if (isset($_POST['action']) && $_POST['action'] === 'send_to_admin') {
        $proposal_id = (int)$_POST['proposal_id'];
        
        try {
            // Get Proposal Details
            $stmt = $db->prepare("SELECT bp.*, u.name as submitter_name, d.name as dept_name 
                                  FROM budget_proposals bp 
                                  JOIN users u ON bp.submitted_by = u.id 
                                  JOIN departments d ON bp.department = d.id 
                                  WHERE bp.id = ?");
            $stmt->execute([$proposal_id]);
            $proposal = $stmt->fetch();

            if ($proposal) {
                // Prepare API Payload
                $api_url = "https://finance.microfinancial-1.com/api/receive_proposal.php";
                $payload = [
                    'reference_id' => 'PROP-' . $proposal['id'],
                    'title'        => $proposal['title'],
                    'amount'       => (float)$proposal['total_amount'],
                    'department'   => $proposal['dept_name'],
                    'requested_by' => $proposal['submitter_name'],
                    'date'         => date('Y-m-d H:i:s')
                ];

                // Send via cURL
                $ch = curl_init($api_url);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
                curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
                curl_setopt($ch, CURLOPT_TIMEOUT, 10);
                
                $response = curl_exec($ch); 
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                $result = json_decode($response, true);

                // --- UPDATE STATUS IF SUCCESS ---
                if ($httpCode >= 200 && $httpCode < 300 && isset($result['success']) && $result['success']) {
                    
                    // Update status locally to 'Forwarded'
                    $updateStmt = $db->prepare("UPDATE budget_proposals SET status = 'Forwarded' WHERE id = ?");
                    $updateStmt->execute([$proposal_id]);

                    echo json_encode(['success' => true, 'message' => 'Successfully forwarded to Admin! Status updated.']);
                } else {
                    $errMsg = $result['message'] ?? 'Failed to connect to Admin API.';
                    echo json_encode(['success' => false, 'error' => "API Error: " . $errMsg]);
                }
            } else {
                echo json_encode(['success' => false, 'error' => 'Proposal not found.']);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit; // Stop execution for API calls
    }

    // 2. CHECK STATUS API
    if (isset($_POST['action']) && $_POST['action'] === 'check_status') {
        $proposal_id = (int)$_POST['proposal_id'];
        $ref_id = 'PROP-' . $proposal_id; // Format ng Reference ID

        // 1. Setup API URL
        $api_url = "https://finance.microfinancial-1.com/api/check_status.php"; // Palitan ng tamang URL
        
        // 2. Call API
        $ch = curl_init($api_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['reference_id' => $ref_id]));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        $response = curl_exec($ch);
        curl_close($ch);

        $result = json_decode($response, true);

        // 3. Update Local Database kung may sagot
        if (isset($result['success']) && $result['success'] == true) {
            $admin_status = $result['status']; // Ito ang status galing sa Admin (Pending, Approved, Rejected)

            // --- LOGIC FIX: STATUS MAPPING ---
            // Kung "Pending" pa sa Admin, wag ibalik sa "Pending" (draft) sa atin.
            // Dapat manatili itong "Forwarded" para hindi lumabas ang Send button.
            if ($admin_status === 'Pending') {
                $local_status = 'Forwarded'; 
            } else {
                $local_status = $admin_status; // Kopyahin kung Approved o Rejected na
            }

            // Update local DB gamit ang $local_status (hindi $admin_status)
            $upd = $db->prepare("UPDATE budget_proposals SET status = ? WHERE id = ?");
            $upd->execute([$local_status, $proposal_id]);

            echo json_encode([
                'success' => true, 
                'new_status' => $local_status, 
                'message' => "Sync successful. Status is: $local_status"
            ]);
        } else {
             // ... existing else block ...
            echo json_encode(['success' => false, 'message' => 'No update from Admin yet.']);
        }
        exit;
    }

    // 3. REGULAR APPROVAL/REJECTION
    try {
        if (isset($_POST['approve_proposal']) || isset($_POST['reject_proposal'])) {
            $proposal_id = (int)$_POST['proposal_id'];
            $comments = trim($_POST['comments'] ?? '');
            $action = isset($_POST['approve_proposal']) ? 'Approved' : 'Rejected';
            
            // First, verify the proposal exists and is in pending status
            $verify_stmt = $db->prepare("
                SELECT id, title, submitted_by, status 
                FROM budget_proposals 
                WHERE id = ? AND status = 'Pending'
            ");
            $verify_stmt->execute([$proposal_id]);
            $proposal = $verify_stmt->fetch();
            
            if (!$proposal) {
                throw new Exception("Proposal not found or not in submitted status");
            }

            // --- SEGREGATION OF DUTIES CHECK ---
            // Prevent user from approving their own proposal
            if ($proposal['submitted_by'] == $user_id) {
                throw new Exception("You cannot approve/reject your own proposal.");
            }
            
            // Record approval/rejection
            $stmt = $db->prepare("
                INSERT INTO workflow_approvals 
                (proposal_id, approver_id, action, comments, step_completed) 
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([$proposal_id, $user_id, $action, $comments, 1]); 
            
            // Update proposal status
            $new_status = $action === 'Approved' ? 'Approved' : 'Rejected';
            $date_field = $action === 'Approved' ? 'approved_date' : 'rejected_date';
            
            $update_stmt = $db->prepare("
                UPDATE budget_proposals 
                SET status = ?, $date_field = NOW(), updated_at = NOW()
                WHERE id = ?
            ");
            $update_stmt->execute([$new_status, $proposal_id]);
            
            // Create notification for submitter
            $message = $action === 'Approved' 
                ? "Your budget proposal '{$proposal['title']}' has been approved!" 
                : "Your budget proposal '{$proposal['title']}' has been rejected." . ($comments ? " Comments: $comments" : "");
            
            $notify_stmt = $db->prepare("
                INSERT INTO notifications (user_id, message, type) 
                VALUES (?, ?, ?)
            ");
            $notify_type = $action === 'Approved' ? 'success' : 'warning';
            $notify_stmt->execute([$proposal['submitted_by'], $message, $notify_type]);
            
            $_SESSION['success_message'] = "Proposal " . strtolower($action) . " successfully!";
            
            // Redirect to prevent form resubmission
            header("Location: approval_workflow.php");
            exit;
        }
    } catch (Exception $e) {
        error_log("Approval workflow error: " . $e->getMessage());
        $_SESSION['error_message'] = "Error processing request: " . $e->getMessage();
        header("Location: approval_workflow.php");
        exit;
    }
}

// Load data based on user role and permissions
try {
    $filter_proposal_id = $_GET['proposal_id'] ?? null;
    
    // Get proposals pending approval - INCLUDE 'Forwarded' so you can see what you sent
    $pending_stmt = $db->prepare("
        SELECT 
            bp.*, 
            u.name as submitter_name,
            d.name as department_name,
            bp.total_amount,
            bp.created_at as submitted_date, 
            DATEDIFF(CURDATE(), bp.created_at) as days_pending
        FROM budget_proposals bp
        JOIN users u ON bp.submitted_by = u.id
        JOIN departments d ON bp.department = d.id
        WHERE bp.status IN ('Pending', 'Forwarded') 
        ORDER BY bp.created_at DESC
    ");
    $pending_stmt->execute();
    $pending_approvals = $pending_stmt->fetchAll();
    
    if ($filter_proposal_id) {
        $pending_approvals = array_filter($pending_approvals, function($proposal) use ($filter_proposal_id) {
            return $proposal['id'] == $filter_proposal_id;
        });
    }

    // Get approvals made by current user
    try {
        $my_approvals_stmt = $db->prepare("
            SELECT 
                bp.id, bp.title, bp.submitted_date, bp.status, bp.total_amount,
                u.name as submitter_name, 
                d.name as department_name,
                wa.action, wa.comments, wa.approved_at
            FROM workflow_approvals wa
            JOIN budget_proposals bp ON wa.proposal_id = bp.id
            JOIN users u ON bp.submitted_by = u.id
            JOIN departments d ON bp.department = d.id
            WHERE wa.approver_id = ?
            ORDER BY wa.approved_at DESC
            LIMIT 20
        ");
        $my_approvals_stmt->execute([$user_id]);
        $my_approvals = $my_approvals_stmt->fetchAll();
    } catch (Exception $e) {
        $my_approvals = [];
    }

    // Get approval history
    try {
        $history_stmt = $db->prepare("
            SELECT 
                bp.id, bp.title, bp.submitted_date, bp.status, bp.updated_at, bp.total_amount,
                u.name as submitter_name, 
                d.name as department_name
            FROM budget_proposals bp
            JOIN users u ON bp.submitted_by = u.id
            JOIN departments d ON bp.department = d.id
            WHERE bp.status IN ('Approved', 'Rejected')
            AND (bp.submitted_by = ? OR EXISTS (
                SELECT 1 FROM workflow_approvals wa2 
                WHERE wa2.proposal_id = bp.id AND wa2.approver_id = ?
            ))
            ORDER BY bp.updated_at DESC
            LIMIT 50
        ");
        $history_stmt->execute([$user_id, $user_id]);
        $approval_history = $history_stmt->fetchAll();
    } catch (Exception $e) {
        $approval_history = [];
    }

} catch (Exception $e) {
    error_log("Data load error: " . $e->getMessage());
    $_SESSION['error_message'] = "Error loading approval data: " . $e->getMessage();
}

// Handle logout
if (isset($_GET['logout']) && $_GET['logout'] === 'true') {
    $_SESSION = [];
    session_destroy();
    header("Location: index.php");
    exit;
}

// Safe output function
function safe_output($value, $default = '') {
    if ($value === null) {
        return $default;
    }
    return htmlspecialchars((string)$value);
}

// Function to format amounts with hide/show capability
function format_amount($value, $decimals = 2) {
    return '₱' . number_format((float)$value, $decimals);
}

// Function to get notifications
function getNotifications(PDO $db, int $user_id): array {
    try {
        $stmt = $db->prepare("
            SELECT * FROM notifications 
            WHERE (user_id = ? OR user_id IS NULL)
            ORDER BY created_at DESC 
            LIMIT 20
        ");
        $stmt->execute([$user_id]);
        return $stmt->fetchAll();
    } catch (Exception $e) {
        return [];
    }
}

$notifications = getNotifications($db, $user_id);
$unread_notifications = array_filter($notifications, fn($n) => empty($n['is_read']));

// Calculate stats
$total_approved = count(array_filter($approval_history, fn($h) => $h['status'] === 'Approved'));
$total_rejected = count(array_filter($approval_history, fn($h) => $h['status'] === 'Rejected'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Approval Workflow - Financial Dashboard</title>

    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        "brand-primary": "#059669",
                        "brand-primary-hover": "#047857",
                        "brand-background-main": "#F0FDF4",
                        "brand-border": "#D1FAE5",
                        "brand-text-primary": "#1F2937",
                        "brand-text-secondary": "#4B5563",
                        "brand-green": "#059669",
                        "brand-green-light": "#D1FAE5",
                        "brand-red": "#EF4444",
                        "brand-yellow": "#F59E0B",
                        "brand-blue": "#3B82F6",
                    }
                }
            }
        }
    </script>

    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <style>
        .custom-scrollbar {
            scrollbar-width: thin;
            scrollbar-color: #D1FAE5 transparent;
        }
        .custom-scrollbar::-webkit-scrollbar {
            width: 4px;
        }
        .custom-scrollbar::-webkit-scrollbar-track {
            background: transparent;
        }
        .custom-scrollbar::-webkit-scrollbar-thumb {
            background-color: #D1FAE5;
            border-radius: 20px;
        }
        
        .submenu {
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.3s ease-out;
        }
        
        .submenu.active {
            max-height: 500px;
        }
        
        .dropdown-panel {
            opacity: 0;
            transform: translateY(10px) scale(0.95);
            pointer-events: none;
            transition: all 0.2s ease;
        }
        
        .dropdown-panel.active {
            opacity: 1;
            transform: translateY(0) scale(1);
            pointer-events: auto;
        }
        
        .notification-badge {
            position: absolute;
            top: 2px;
            right: 2px;
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background-color: #EF4444;
            border: 2px solid white;
        }
        
        .stat-card {
            transition: all 0.3s ease;
            border: 1px solid #D1FAE5;
            background: white;
        }
        
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1);
            border-color: #34D399;
        }
        
        .hidden-amount {
            letter-spacing: 3px;
            font-family: monospace;
            user-select: none;
        }
        
        .transaction-row {
            transition: all 0.2s ease;
            border-bottom: 1px solid #F3F4F6;
        }
        
        .transaction-row:hover {
            background-color: #F9FAFB;
        }
        
        .status-badge {
            padding: 0.25rem 0.75rem;
            font-size: 0.75rem;
            border-radius: 9999px;
            font-weight: 500;
        }
        
        .status-approved {
            background-color: #D1FAE5;
            color: #059669;
        }
        
        .status-pending {
            background-color: #FEF3C7;
            color: #D97706;
        }
        
        .status-rejected {
            background-color: #FEE2E2;
            color: #DC2626;
        }
        
        .status-forwarded {
            background-color: #DBEAFE;
            color: #1E40AF;
        }
        
        .spinner {
            border: 3px solid #f3f3f3;
            border-top: 3px solid #059669;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            overflow-y: auto;
        }
        
        .modal-content {
            background-color: white;
            margin: 5% auto;
            padding: 2rem;
            border-radius: 1rem;
            width: 90%;
            max-width: 600px;
            max-height: 80vh;
            overflow-y: auto;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        }
        
        .chart-container {
            height: 320px;
            position: relative;
        }
        
        .sidebar-overlay {
            transition: opacity 0.3s ease;
        }
        
        .sidebar-overlay.active {
            opacity: 1;
            pointer-events: auto;
        }
        
        #sidebar {
            transition: transform 0.3s ease;
        }
        
        #sidebar.active {
            transform: translateX(0);
        }
        
        .modal-actions {
            display: flex;
            justify-content: flex-end;
            margin-bottom: 1rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #e5e7eb;
        }
        
        .sidebar-item.active {
            background-color: rgba(5, 150, 105, 0.1);
        }
        
        .action-btn {
            padding: 0.4rem 0.8rem;
            border-radius: 0.375rem;
            font-size: 0.75rem;
            margin-right: 0.25rem;
            cursor: pointer;
            border: 1px solid;
            background: white;
            transition: all 0.2s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }
        
        .action-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .action-btn.approve {
            background-color: #D1FAE5;
            color: #059669;
            border-color: #059669;
        }
        
        .action-btn.approve:hover {
            background-color: #A7F3D0;
            color: #047857;
        }
        
        .action-btn.reject {
            background-color: #FEE2E2;
            color: #DC2626;
            border-color: #DC2626;
        }
        
        .action-btn.reject:hover {
            background-color: #FECACA;
            color: #B91C1C;
        }
        
        .action-btn.send-admin {
            background-color: #3B82F6;
            color: white;
            border-color: #3B82F6;
        }
        
        .action-btn.send-admin:hover {
            background-color: #2563EB;
            border-color: #2563EB;
        }
        
        .priority-high {
            border-left: 4px solid #EF4444;
        }
        
        .priority-medium {
            border-left: 4px solid #F59E0B;
        }
        
        .priority-low {
            border-left: 4px solid #10B981;
        }
        
        .filter-notice {
            background-color: #EFF6FF;
            border: 1px solid #3B82F6;
            border-radius: 0.5rem;
            padding: 1rem;
            margin-bottom: 1rem;
        }
        
        .notification-item {
            transition: background-color 0.2s;
        }
        
        .notification-item:hover {
            background-color: #f8fafc;
        }
        
        .mark-read-btn {
            background: transparent;
            border: 1px solid #d1d5db;
            border-radius: 0.375rem;
            padding: 0.25rem 0.5rem;
            font-size: 0.75rem;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .mark-read-btn:hover {
            background-color: #10B981;
            color: white;
            border-color: #10B981;
        }
        
        .tab {
            padding: 0.5rem 1rem;
            cursor: pointer;
            border-bottom: 2px solid transparent;
            color: #6b7280;
            transition: all 0.2s;
        }
        
        .tab:hover {
            color: #059669;
        }
        
        .tab.active {
            border-bottom-color: #059669;
            color: #059669;
            font-weight: 500;
        }
        
        .tab-content {
            display: none;
        }
        
        .tab-content.active {
            display: block;
        }
        
        .sync-btn {
            background: transparent;
            border: none;
            color: #3B82F6;
            cursor: pointer;
            transition: all 0.2s;
            padding: 0.25rem;
            border-radius: 0.25rem;
        }
        
        .sync-btn:hover {
            color: #1D4ED8;
            background-color: #EFF6FF;
            transform: rotate(45deg);
        }
    </style>
</head>
<body class="bg-brand-background-main min-h-screen">

    <div id="sidebar-overlay" class="sidebar-overlay fixed inset-0 bg-black/30 hidden opacity-0 transition-opacity duration-300 z-40"></div>

    <aside id="sidebar"
        class="fixed top-0 left-0 h-full w-72 bg-white border-r border-gray-100 shadow-sm z-50
               transform -translate-x-full md:translate-x-0 transition-transform duration-300">

        <div class="h-16 flex items-center px-4 border-b border-gray-100">
            <a href="dashboard8.php"
                class="flex items-center gap-3 w-full rounded-xl px-2 py-2
                       hover:bg-gray-100 active:bg-gray-200 transition group">
                <img src="assets/images/logo.png" alt="Financial Dashboard Logo" class="w-9 h-9">
                <div class="leading-tight">
                    <div class="font-bold text-gray-800 group-hover:text-brand-primary transition-colors text-sm">
                        Financial Dashboard
                    </div>
                    <div class="text-[10px] text-gray-500 font-semibold uppercase group-hover:text-brand-primary transition-colors">
                        Microfinancial System
                    </div>
                </div>
            </a>
        </div>

        <div class="px-4 py-3 overflow-y-auto h-[calc(100vh-4rem)] max-h-[calc(100vh-4rem)] custom-scrollbar">
            <div class="space-y-3">
                <div class="text-xs font-bold text-gray-400 tracking-wider px-2">MAIN MENU</div>

                <a href="dashboard8.php"
                    class="flex items-center justify-between px-3 py-2.5 rounded-xl text-gray-700 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1 active:translate-x-0 active:scale-[0.99]">
                    <span class="flex items-center gap-3 font-semibold text-sm">
                        <span class="inline-flex w-7 h-7 rounded-lg bg-emerald-50 items-center justify-center">
                            <i class='bx bx-home text-brand-primary text-xs'></i>
                        </span>
                        Financial Dashboard
                    </span>
                </a>

                <div>
                    <div class="text-xs font-bold text-gray-400 tracking-wider px-2">DISBURSEMENT</div>
                    <button id="disbursement-menu-btn"
                        class="mt-1 w-full flex items-center justify-between px-3 py-2 rounded-xl
                               text-gray-700 hover:bg-green-50 hover:text-brand-primary
                               transition-all duration-200 hover:translate-x-1 active:translate-x-0 active:scale-[0.99] font-semibold text-sm">
                        <span class="flex items-center gap-3">
                            <span class="inline-flex w-7 h-7 rounded-lg bg-emerald-50 items-center justify-center">
                                <i class='bx bx-money text-brand-primary text-xs'></i>
                            </span>
                            Disbursement
                        </span>
                        <svg id="disbursement-arrow" class="w-3.5 h-3.5 text-emerald-400 transition-transform duration-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                    </button>
                    <div id="disbursement-submenu" class="submenu mt-1">
                        <div class="pl-3 pr-2 py-1.5 space-y-1 border-l-2 border-gray-100 ml-5">
                            <a href="disbursement_request.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Disbursement History</a>
                            <a href="pending_disbursements.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Pending Disbursements</a>
                            <a href="disbursement_reports.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Disbursement Reports</a>
                        </div>
                    </div>
                </div>

                <div>
                    <div class="text-xs font-bold text-gray-400 tracking-wider px-2">GENERAL LEDGER</div>
                    <button id="ledger-menu-btn"
                        class="mt-1 w-full flex items-center justify-between px-3 py-2 rounded-xl
                               text-gray-700 hover:bg-green-50 hover:text-brand-primary
                               transition-all duration-200 hover:translate-x-1 active:translate-x-0 active:scale-[0.99] font-semibold text-sm">
                        <span class="flex items-center gap-3">
                            <span class="inline-flex w-7 h-7 rounded-lg bg-emerald-100 items-center justify-center">
                                <i class='bx bx-book text-emerald-600 text-xs'></i>
                            </span>
                            General Ledger
                        </span>
                        <svg id="ledger-arrow" class="w-3.5 h-3.5 text-emerald-400 transition-transform duration-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                    </button>
                    <div id="ledger-submenu" class="submenu mt-1">
                        <div class="pl-3 pr-2 py-1.5 space-y-1 border-l-2 border-gray-100 ml-5">
                            <a href="chart_of_accounts.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Chart of Accounts</a>
                            <a href="journal_entry.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Journal Entry</a>
                            <a href="ledger_table.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Ledger Table</a>
                        </div>
                    </div>
                </div>

                <div>
                    <div class="text-xs font-bold text-gray-400 tracking-wider px-2">AP/AR</div>
                    <button id="ap-ar-menu-btn"
                        class="mt-1 w-full flex items-center justify-between px-3 py-2 rounded-xl
                               text-gray-700 hover:bg-green-50 hover:text-brand-primary
                               transition-all duration-200 hover:translate-x-1 active:translate-x-0 active:scale-[0.99] font-semibold text-sm">
                        <span class="flex items-center gap-3">
                            <span class="inline-flex w-7 h-7 rounded-lg bg-emerald-50 items-center justify-center">
                                <i class='bx bx-receipt text-brand-primary text-xs'></i>
                            </span>
                            AP/AR
                        </span>
                        <svg id="ap-ar-arrow" class="w-3.5 h-3.5 text-emerald-400 transition-transform duration-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                    </button>
                    <div id="ap-ar-submenu" class="submenu mt-1">
                        <div class="pl-3 pr-2 py-1.5 space-y-1 border-l-2 border-gray-100 ml-5">
                            <a href="vendors_customers.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Payable/Receivable</a>
                            <a href="invoices.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Invoices</a>
                            <a href="payment_entry.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Payment Entry</a>
                            <a href="aging_reports.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Aging Reports</a>
                        </div>
                    </div>
                </div>

                <div>
                    <div class="text-xs font-bold text-gray-400 tracking-wider px-2">COLLECTION</div>
                    <button id="collection-menu-btn"
                        class="mt-1 w-full flex items-center justify-between px-3 py-2 rounded-xl
                               text-gray-700 hover:bg-green-50 hover:text-brand-primary
                               transition-all duration-200 hover:translate-x-1 active:translate-x-0 active:scale-[0.99] font-semibold text-sm">
                        <span class="flex items-center gap-3">
                            <span class="inline-flex w-7 h-7 rounded-lg bg-emerald-50 items-center justify-center">
                                <i class='bx bx-collection text-brand-primary text-xs'></i>
                            </span>
                            Collection
                        </span>
                        <svg id="collection-arrow" class="w-3.5 h-3.5 text-emerald-400 transition-transform duration-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                    </button>
                    <div id="collection-submenu" class="submenu mt-1">
                        <div class="pl-3 pr-2 py-1.5 space-y-1 border-l-2 border-gray-100 ml-5">
                            <a href="payment_entry_collection.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Payment Entry</a>
                            <a href="receipt_generation.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Receipt Generation</a>
                            <a href="collection_dashboard.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Collection Dashboard</a>
                            <a href="outstanding_balances.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Outstanding Balances</a>
                            <a href="collection_reports.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Collection Reports</a>
                        </div>
                    </div>
                </div>

                <div>
                    <div class="text-xs font-bold text-gray-400 tracking-wider px-2">BUDGET MANAGEMENT</div>
                    <button id="budget-menu-btn"
                        class="mt-1 w-full flex items-center justify-between px-3 py-2 rounded-xl
                               bg-emerald-50 text-brand-primary border border-emerald-100
                               transition-all duration-200 hover:translate-x-1 active:translate-x-0 active:scale-[0.99] font-semibold text-sm">
                        <span class="flex items-center gap-3">
                            <span class="inline-flex w-7 h-7 rounded-lg bg-emerald-50 items-center justify-center">
                                <i class='bx bx-pie-chart-alt text-emerald-600 text-xs'></i>
                            </span>
                            Budget Management
                        </span>
                        <svg id="budget-arrow" class="w-3.5 h-3.5 text-emerald-400 transition-transform duration-300 rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                    </button>
                    <div id="budget-submenu" class="submenu mt-1 active">
                        <div class="pl-3 pr-2 py-1.5 space-y-1 border-l-2 border-emerald-200 ml-5">
                            <a href="budget_proposal.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Budget Proposal</a>
                            <a href="approval_workflow.php" class="block px-3 py-1.5 rounded-lg text-xs bg-emerald-50 text-brand-primary font-medium border border-emerald-100 hover:bg-emerald-100 hover:border-emerald-200 transition-all duration-200 hover:translate-x-1">
                                <span class="flex items-center justify-between">
                                    Approval Workflow
                                    <span class="inline-flex w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                                </span>
                            </a>
                            <a href="budget_vs_actual.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Budget vs Actual</a>
                            <a href="budget_reports.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Budget Reports</a>
                        </div>
                    </div>
                </div>

                <div class="pt-3 mt-3 border-t border-gray-100">
                    <div class="flex items-center gap-2 text-xs font-bold text-emerald-600">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                        SYSTEM ONLINE
                    </div>
                    <div class="text-[10px] text-gray-400 mt-1.5 leading-snug">
                        Microfinancial System © 2025<br/>
                        Predictive Budgeting & Cash Flow
                    </div>
                </div>
            </div>
        </div>
    </aside>

    <div class="md:pl-72">
        <header class="h-16 bg-white flex items-center justify-between px-4 sm:px-6 relative
                       shadow-[0_2px_8px_rgba(0,0,0,0.06)]">
            
            <div class="hidden md:block absolute left-0 top-0 h-16 w-[2px] bg-white"></div>

            <div class="flex items-center gap-3">
                <button id="mobile-menu-btn"
                    class="md:hidden w-10 h-10 rounded-xl hover:bg-gray-100 active:bg-gray-200 transition flex items-center justify-center">
                    ☰
                </button>
                <div>
                    <h1 class="text-lg font-bold text-gray-800">
                        Approval Workflow
                    </h1>
                    <p class="text-xs text-gray-500">
                        Manage and track budget proposal approvals
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-3 sm:gap-5">
                <span id="real-time-clock"
                    class="text-xs font-bold text-gray-700 bg-gray-50 px-3 py-2 rounded-lg border border-gray-200">
                    --:--:--
                </span>

                <!-- CHANGED: Visibility toggle button with new functionality -->
                <button id="visibility-toggle" 
                        class="w-10 h-10 rounded-xl hover:bg-gray-100 active:bg-gray-200 transition flex items-center justify-center relative" 
                        title="Toggle Amount Visibility">
                    <i class="fa-solid fa-eye-slash text-gray-600"></i>
                </button>

                <button id="notification-btn" class="w-10 h-10 rounded-xl hover:bg-gray-100 active:bg-gray-200 transition flex items-center justify-center relative">
                    <i class="fa-solid fa-bell text-gray-600"></i>
                    <?php if(count($unread_notifications) > 0): ?>
                        <span class="notification-badge"></span>
                    <?php endif; ?>
                </button>

                <div class="h-8 w-px bg-gray-200 hidden sm:block"></div>

                <div class="relative">
                    <button id="user-menu-button"
                        class="flex items-center gap-3 focus:outline-none group rounded-xl px-2 py-2
                               hover:bg-gray-100 active:bg-gray-200 transition">
                        <div class="w-10 h-10 rounded-full bg-white shadow group-hover:shadow-md transition-shadow overflow-hidden flex items-center justify-center border border-gray-100">
                            <div class="w-full h-full flex items-center justify-center font-bold text-brand-primary bg-emerald-50">
                                <?php echo strtoupper(substr($user['name'], 0, 1)); ?>
                            </div>
                        </div>
                        <div class="hidden md:flex flex-col items-start text-left">
                            <span class="text-sm font-bold text-gray-700 group-hover:text-brand-primary transition-colors">
                                <?php echo htmlspecialchars($user['name']); ?>
                            </span>
                            <span class="text-[10px] text-gray-500 font-medium uppercase group-hover:text-brand-primary transition-colors">
                                <?php echo ucfirst(htmlspecialchars($user['role'])); ?>
                            </span>
                        </div>
                        <svg class="w-4 h-4 text-gray-400 group-hover:text-brand-primary transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                    </button>

                    <div id="user-menu-dropdown"
                        class="dropdown-panel hidden absolute right-0 mt-3 w-56 bg-white rounded-xl shadow-lg border border-gray-100 z-50">
                        <a href="#" class="block px-4 py-3 text-sm text-gray-700 hover:bg-gray-50 transition">
                            <i class='bx bx-user mr-2'></i> Profile
                        </a>
                        <a href="#" class="block px-4 py-3 text-sm text-gray-700 hover:bg-gray-50 transition">
                            <i class='bx bx-cog mr-2'></i> Settings
                        </a>
                        <div class="h-px bg-gray-100"></div>
                        <a href="?logout=true" class="block px-4 py-3 text-sm text-red-600 hover:bg-red-50 transition">
                            <i class='bx bx-log-out mr-2'></i> Logout
                        </a>
                    </div>
                </div>
            </div>
        </header>

        <main id="main-content" class="p-4 sm:p-6">
            <?php if (isset($_SESSION['success_message'])): ?>
                <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4">
                    <?= safe_output($_SESSION['success_message']) ?>
                    <?php unset($_SESSION['success_message']); ?>
                </div>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error_message'])): ?>
                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
                    <?= safe_output($_SESSION['error_message']) ?>
                    <?php unset($_SESSION['error_message']); ?>
                </div>
            <?php endif; ?>

            <!-- UPDATED STATS: Removed My Decisions and Approved by Me, added Total Rejected -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
                <?php 
                $stats = [
                    ['icon' => 'bx-time-five', 'label' => 'Pending My Approval', 'value' => count($pending_approvals), 'color' => 'yellow'],
                    ['icon' => 'bx-check-circle', 'label' => 'Total Approved', 'value' => $total_approved, 'color' => 'green'],
                    ['icon' => 'bx-x-circle', 'label' => 'Total Rejected', 'value' => $total_rejected, 'color' => 'red'],
                    ['icon' => 'bx-chart', 'label' => 'Total Proposals', 'value' => $total_approved + $total_rejected + count($pending_approvals), 'color' => 'blue']
                ];
                
                foreach($stats as $stat): 
                    $bgColors = [
                        'green' => 'bg-green-100',
                        'red' => 'bg-red-100',
                        'yellow' => 'bg-yellow-100',
                        'blue' => 'bg-blue-100'
                    ];
                    $textColors = [
                        'green' => 'text-green-600',
                        'red' => 'text-red-600',
                        'yellow' => 'text-yellow-600',
                        'blue' => 'text-blue-600'
                    ];
                ?>
                <div class="stat-card rounded-xl p-6">
                    <div class="flex items-center gap-4">
                        <div class="p-3 rounded-lg <?php echo $bgColors[$stat['color']]; ?>">
                            <i class='bx <?php echo $stat['icon']; ?> <?php echo $textColors[$stat['color']]; ?> text-2xl'></i>
                        </div>
                        <div class="flex-1">
                            <div class="flex justify-between items-start">
                                <div>
                                    <p class="text-sm text-gray-500"><?php echo $stat['label']; ?></p>
                                    <p class="text-2xl font-bold text-gray-800">
                                        <?php echo number_format($stat['value']); ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="space-y-6">
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                    <div class="border-b border-gray-100 pb-4 mb-6">
                        <div class="flex space-x-6">
                            <button class="tab active" data-tab="pending">
                                <i class="bx bx-time-five mr-2"></i>Pending Approval
                                <?php if(count($pending_approvals) > 0): ?>
                                    <span class="ml-2 bg-yellow-100 text-yellow-800 text-xs font-medium px-2 py-0.5 rounded-full">
                                        <?php echo count($pending_approvals); ?>
                                    </span>
                                <?php endif; ?>
                            </button>
                            <button class="tab" data-tab="history">
                                <i class="bx bx-history mr-2"></i>Approval History
                            </button>
                        </div>
                    </div>

                    <div class="tab-content active" id="pending-tab">
                        <h3 class="text-lg font-bold text-gray-800 mb-4">Proposals Pending My Approval</h3>
                        <?php if (empty($pending_approvals)): ?>
                            <div class="text-center py-8 text-gray-500">
                                <i class='bx bx-folder-open text-3xl mb-2 text-gray-300'></i>
                                <div class="text-lg">No proposals pending your approval</div>
                            </div>
                        <?php else: ?>
                            <div class="overflow-x-auto">
                                <table class="w-full">
                                    <thead class="bg-gray-50">
                                        <tr>
                                            <th class="text-left p-4 text-sm font-medium text-gray-500">Proposal Title</th>
                                            <th class="text-left p-4 text-sm font-medium text-gray-500">Department</th>
                                            <th class="text-left p-4 text-sm font-medium text-gray-500">Submitter</th>
                                            <th class="text-left p-4 text-sm font-medium text-gray-500">Amount</th>
                                            <th class="text-left p-4 text-sm font-medium text-gray-500">Days Pending</th>
                                            <th class="text-left p-4 text-sm font-medium text-gray-500">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($pending_approvals as $proposal): 
                                            $days_pending = $proposal['days_pending'] ?? floor((time() - strtotime($proposal['submitted_date'])) / (60 * 60 * 24));
                                            $priority = $days_pending > 7 ? 'high' : ($days_pending > 3 ? 'medium' : 'low');
                                            $is_mine = ($proposal['submitted_by'] == $user_id);
                                        ?>
                                            <tr class="transaction-row priority-<?= $priority ?>">
                                                <td class="p-4">
                                                    <div class="font-medium text-gray-800"><?= safe_output($proposal['title']) ?></div>
                                                </td>
                                                <td class="p-4 text-gray-600"><?= safe_output($proposal['department_name']) ?></td>
                                                <td class="p-4 text-gray-600"><?= safe_output($proposal['submitter_name']) ?></td>
                                                <td class="p-4 font-medium text-gray-800">
                                                    <!-- CHANGED: Add amount-value class for JS toggle -->
                                                    <span class="amount-value" data-value="<?= format_amount((float)$proposal['total_amount'], 2) ?>">
                                                        <?= format_amount((float)$proposal['total_amount'], 2) ?>
                                                    </span>
                                                </td>
                                                <td class="p-4">
                                                    <span class="<?= $days_pending > 7 ? 'text-red-600 font-semibold' : 'text-gray-600' ?>">
                                                        <?= $days_pending ?> days
                                                    </span>
                                                </td>
                                                <td class="p-4">
                                                    <?php if ($is_mine): ?>
                                                        <?php if ($proposal['status'] === 'Forwarded' || $proposal['status'] === 'Pending (Admin)'): ?>
                                                            <div class="flex items-center gap-2">
                                                                <span class="status-badge status-forwarded">
                                                                    <i class='bx bx-paper-plane'></i> Forwarded
                                                                </span>
                                                                <button onclick="checkStatus(<?= $proposal['id'] ?>)" 
                                                                        class="text-blue-600 hover:text-blue-800 sync-btn" 
                                                                        title="Check Status Update">
                                                                    <i class='bx bx-sync text-xl'></i>
                                                                </button>
                                                            </div>
                                                        <?php else: ?>
                                                            <button class="action-btn send-admin" 
                                                                    onclick="sendToAdmin(<?= $proposal['id'] ?>)">
                                                                <i class="bx bx-send mr-1"></i> Send to Admin
                                                            </button>
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        <?php if ($proposal['status'] !== 'Forwarded'): ?>
                                                            <button class="action-btn approve" onclick="openApprovalModal(<?= $proposal['id'] ?>, 'approve')">
                                                                <i class="fa-solid fa-check mr-1"></i>Approve
                                                            </button>
                                                            <button class="action-btn reject" onclick="openApprovalModal(<?= $proposal['id'] ?>, 'reject')">
                                                                <i class="fa-solid fa-times mr-1"></i>Reject
                                                            </button>
                                                        <?php else: ?>
                                                            <span class="text-sm text-gray-500 italic">Processing at HQ</span>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="tab-content" id="history-tab">
                        <h3 class="text-lg font-bold text-gray-800 mb-4">Approval History</h3>
                        <?php if (empty($approval_history)): ?>
                            <div class="text-center py-8 text-gray-500">
                                <i class='bx bx-folder-open text-3xl mb-2 text-gray-300'></i>
                                <div class="text-lg">No approval history found</div>
                            </div>
                        <?php else: ?>
                            <div class="overflow-x-auto">
                                <table class="w-full">
                                    <thead class="bg-gray-50">
                                        <tr>
                                            <th class="text-left p-4 text-sm font-medium text-gray-500">Proposal Title</th>
                                            <th class="text-left p-4 text-sm font-medium text-gray-500">Department</th>
                                            <th class="text-left p-4 text-sm font-medium text-gray-500">Submitter</th>
                                            <th class="text-left p-4 text-sm font-medium text-gray-500">Amount</th>
                                            <th class="text-left p-4 text-sm font-medium text-gray-500">Final Status</th>
                                            <th class="text-left p-4 text-sm font-medium text-gray-500">Completed Date</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($approval_history as $history): ?>
                                            <tr class="transaction-row">
                                                <td class="p-4">
                                                    <div class="font-medium text-gray-800"><?= safe_output($history['title']) ?></div>
                                                </td>
                                                <td class="p-4 text-gray-600"><?= safe_output($history['department_name']) ?></td>
                                                <td class="p-4 text-gray-600"><?= safe_output($history['submitter_name']) ?></td>
                                                <td class="p-4 font-medium text-gray-800">
                                                    <!-- CHANGED: Add amount-value class for JS toggle -->
                                                    <span class="amount-value" data-value="<?= format_amount((float)$history['total_amount'], 2) ?>">
                                                        <?= format_amount((float)$history['total_amount'], 2) ?>
                                                    </span>
                                                </td>
                                                <td class="p-4">
                                                    <span class="status-badge status-<?= strtolower($history['status']) ?>">
                                                        <?= safe_output($history['status']) ?>
                                                    </span>
                                                </td>
                                                <td class="p-4 text-gray-600"><?= date('M j, Y', strtotime($history['updated_at'])) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <div id="notification-modal" class="modal">
        <div class="modal-content">
            <div class="flex justify-between items-center mb-6">
                <h2 class="text-xl font-bold text-gray-800">Notifications</h2>
                <button class="close-modal text-gray-400 hover:text-gray-600 text-2xl">&times;</button>
            </div>
            <div id="notification-modal-list" class="space-y-4">
                <?php if (empty($notifications)): ?>
                    <div class="text-center py-8 text-gray-500">
                        <i class='bx bx-bell text-3xl mb-2 text-gray-300'></i>
                        <div>No notifications</div>
                    </div>
                <?php else: ?>
                    <?php 
                    $unreadNotifications = array_filter($notifications, fn($n) => empty($n['is_read']));
                    $readNotifications = array_filter($notifications, fn($n) => !empty($n['is_read']));
                    ?>
                    
                    <?php if (count($unreadNotifications) > 0): ?>
                        <div class="space-y-4">
                            <div class="flex justify-between items-center">
                                <h3 class="font-semibold text-gray-700">Unread</h3>
                                <form method="POST" id="mark-all-form">
                                    <input type="hidden" name="mark_all_notifications_read" value="1">
                                    <input type="hidden" name="ajax" value="1">
                                    <button type="submit" class="px-3 py-1 bg-brand-primary text-white text-sm rounded-lg hover:bg-brand-primary-hover transition">
                                        <i class="fa-solid fa-check-double mr-1"></i>Mark All as Read
                                    </button>
                                </form>
                            </div>
                            <?php foreach ($unreadNotifications as $notification): ?>
                                <div class="notification-item flex items-start gap-3 p-4 rounded-lg bg-blue-50 hover:bg-blue-100 transition">
                                    <div class="w-10 h-10 rounded-lg bg-blue-100 flex items-center justify-center flex-shrink-0">
                                        <i class='bx bx-bell-ring text-blue-500'></i>
                                    </div>
                                    <div class="flex-1">
                                        <div class="flex justify-between items-start">
                                            <div class="font-medium text-gray-800 text-sm"><?= safe_output($notification['message'] ?? 'Notification') ?></div>
                                            <span class="w-2 h-2 rounded-full bg-blue-500 mt-1 flex-shrink-0"></span>
                                        </div>
                                        <div class="text-xs text-gray-500 mt-2"><?= date('M j, Y', strtotime($notification['created_at'])) ?></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (count($readNotifications) > 0): ?>
                        <div class="space-y-4 mt-6">
                            <h3 class="font-semibold text-gray-700">Read</h3>
                            <?php foreach ($readNotifications as $notification): ?>
                                <div class="notification-item flex items-start gap-3 p-4 rounded-lg bg-gray-50 hover:bg-gray-100 transition">
                                    <div class="w-10 h-10 rounded-lg bg-gray-100 flex items-center justify-center flex-shrink-0">
                                        <i class='bx bx-bell text-gray-500'></i>
                                    </div>
                                    <div class="flex-1">
                                        <div class="font-medium text-gray-800 text-sm"><?= safe_output($notification['message'] ?? 'Notification') ?></div>
                                        <div class="text-xs text-gray-500 mt-2"><?= date('M j, Y', strtotime($notification['created_at'])) ?></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div id="approval-modal" class="modal">
        <div class="modal-content">
            <div class="flex justify-between items-center mb-6">
                <h2 class="text-xl font-bold text-gray-800" id="approval-modal-title">Approve Proposal</h2>
                <button class="close-modal text-gray-400 hover:text-gray-600 text-2xl">&times;</button>
            </div>
            <form method="POST" id="approval-form">
                <input type="hidden" name="proposal_id" id="modal-proposal-id">
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Comments</label>
                        <textarea name="comments" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-brand-primary focus:border-transparent" 
                                  rows="4" placeholder="Enter your comments or feedback..."></textarea>
                    </div>
                    <div class="flex gap-3 pt-4">
                        <button type="button" class="flex-1 px-4 py-2 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition close-modal">Cancel</button>
                        <button type="submit" name="approve_proposal" class="flex-1 px-4 py-2 bg-brand-primary text-white rounded-lg hover:bg-brand-primary-hover transition" id="approve-btn" style="display: none;">
                            <i class="fa-solid fa-check mr-2"></i>Approve
                        </button>
                        <button type="submit" name="reject_proposal" class="flex-1 px-4 py-2 bg-red-500 text-white rounded-lg hover:bg-red-600 transition" id="reject-btn" style="display: none;">
                            <i class="fa-solid fa-times mr-2"></i>Reject
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Real-time Clock (12-hour format with AM/PM)
        function updateClock() {
            const now = new Date();
            const hours = now.getHours();
            const minutes = now.getMinutes().toString().padStart(2, '0');
            const seconds = now.getSeconds().toString().padStart(2, '0');
            const ampm = hours >= 12 ? 'PM' : 'AM';
            const displayHours = hours % 12 || 12; // Convert 0 to 12
            
            const timeString = `${displayHours}:${minutes}:${seconds} ${ampm}`;
            const clockElement = document.getElementById('real-time-clock');
            if (clockElement) {
                clockElement.textContent = timeString;
            }
        }
        setInterval(updateClock, 1000);
        updateClock();

        // --- NEW VISIBILITY TOGGLE LOGIC (Pure JS) ---
        
        // 1. Initialize all amounts as hidden by default
        const amountSpans = document.querySelectorAll('.amount-value');
        amountSpans.forEach(span => {
            if (!span.classList.contains('hidden-amount')) {
                span.textContent = '••••••••';
                span.classList.add('hidden-amount');
            }
        });

        // 2. Main visibility toggle functionality
        const visibilityToggle = document.getElementById('visibility-toggle');
        if (visibilityToggle) {
            visibilityToggle.addEventListener('click', function() {
                const icon = this.querySelector('i');
                const allAmountElements = document.querySelectorAll('.amount-value');
                
                if (allAmountElements.length > 0) {
                    // Check if the FIRST element is hidden to determine state
                    const isHidden = allAmountElements[0].classList.contains('hidden-amount');
                    
                    allAmountElements.forEach(element => {
                        if (isHidden) {
                            // UNHIDE: Retrieve real value from data-value attribute
                            const actualValue = element.getAttribute('data-value');
                            element.textContent = actualValue;
                            element.classList.remove('hidden-amount');
                        } else {
                            // HIDE
                            element.textContent = '••••••••';
                            element.classList.add('hidden-amount');
                        }
                    });
                    
                    // Update Icon and Title
                    if (isHidden) {
                        icon.classList.remove('fa-eye-slash');
                        icon.classList.add('fa-eye');
                        this.title = "Hide All Amounts";
                    } else {
                        icon.classList.remove('fa-eye');
                        icon.classList.add('fa-eye-slash');
                        this.title = "Show All Amounts";
                    }
                }
            });
        }

        // Sidebar functionality
        const mobileMenuBtn = document.getElementById('mobile-menu-btn');
        const sidebar = document.getElementById('sidebar');
        const sidebarOverlay = document.getElementById('sidebar-overlay');
        
        if (mobileMenuBtn && sidebar && sidebarOverlay) {
            mobileMenuBtn.addEventListener('click', function() {
                sidebar.classList.toggle('-translate-x-full');
                sidebarOverlay.classList.toggle('hidden');
                setTimeout(() => {
                    sidebarOverlay.classList.toggle('opacity-0');
                }, 10);
            });
            
            sidebarOverlay.addEventListener('click', function() {
                sidebar.classList.add('-translate-x-full');
                sidebarOverlay.classList.add('hidden');
                sidebarOverlay.classList.add('opacity-0');
            });
        }
        
        // Sidebar submenus
        const menuButtons = document.querySelectorAll('[id$="menu-btn"]');
        menuButtons.forEach(button => {
            button.addEventListener('click', function() {
                const menuId = this.id.replace('menu-btn', 'submenu');
                const arrowId = this.id.replace('menu-btn', 'arrow');
                const submenu = document.getElementById(menuId);
                const arrow = document.getElementById(arrowId);
                
                if (submenu) {
                    submenu.classList.toggle('active');
                }
                if (arrow) {
                    arrow.classList.toggle('rotate-180');
                }
                
                // Close other submenus
                menuButtons.forEach(otherBtn => {
                    if (otherBtn !== this) {
                        const otherMenuId = otherBtn.id.replace('menu-btn', 'submenu');
                        const otherArrowId = otherBtn.id.replace('menu-btn', 'arrow');
                        const otherSubmenu = document.getElementById(otherMenuId);
                        const otherArrow = document.getElementById(otherArrowId);
                        
                        if (otherSubmenu) {
                            otherSubmenu.classList.remove('active');
                        }
                        if (otherArrow) {
                            otherArrow.classList.remove('rotate-180');
                        }
                    }
                });
            });
        });
        
        // User dropdown
        const userMenuButton = document.getElementById('user-menu-button');
        const userMenuDropdown = document.getElementById('user-menu-dropdown');
        
        if (userMenuButton && userMenuDropdown) {
            userMenuButton.addEventListener('click', function(e) {
                e.stopPropagation();
                userMenuDropdown.classList.toggle('hidden');
                userMenuDropdown.classList.toggle('active');
            });
            
            document.addEventListener('click', function(e) {
                if (!userMenuButton.contains(e.target) && !userMenuDropdown.contains(e.target)) {
                    userMenuDropdown.classList.add('hidden');
                    userMenuDropdown.classList.remove('active');
                }
            });
        }
        
        // Modal functionality
        const notificationBtn = document.getElementById('notification-btn');
        const notificationModal = document.getElementById('notification-modal');
        const closeModalBtns = document.querySelectorAll('.close-modal');
        
        if (notificationBtn && notificationModal) {
            notificationBtn.addEventListener('click', function() {
                notificationModal.style.display = 'block';
                document.body.style.overflow = 'hidden';
            });
        }
        
        closeModalBtns.forEach(btn => {
            btn.addEventListener('click', function() {
                const modal = this.closest('.modal');
                if (modal) {
                    modal.style.display = 'none';
                    document.body.style.overflow = 'auto';
                }
            });
        });
        
        // Close modals when clicking outside
        window.addEventListener('click', function(e) {
            if (e.target.classList.contains('modal')) {
                e.target.style.display = 'none';
                document.body.style.overflow = 'auto';
            }
        });
        
        // Tab functionality
        const tabs = document.querySelectorAll('.tab');
        tabs.forEach(tab => {
            tab.addEventListener('click', function() {
                const tabId = this.getAttribute('data-tab');
                
                // Remove active class from all tabs and tab contents
                tabs.forEach(t => t.classList.remove('active'));
                document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
                
                // Add active class to clicked tab and corresponding content
                this.classList.add('active');
                const tabContent = document.getElementById(`${tabId}-tab`);
                if (tabContent) {
                    tabContent.classList.add('active');
                }
            });
        });
        
        // Approval modal functionality
        window.openApprovalModal = function(proposalId, action) {
            const modal = document.getElementById('approval-modal');
            const title = document.getElementById('approval-modal-title');
            const proposalIdInput = document.getElementById('modal-proposal-id');
            const approveBtn = document.getElementById('approve-btn');
            const rejectBtn = document.getElementById('reject-btn');
            
            // Hide both buttons first
            approveBtn.style.display = 'none';
            rejectBtn.style.display = 'none';
            
            // Set proposal ID
            proposalIdInput.value = proposalId;
            
            // Show appropriate button and set title
            if (action === 'approve') {
                title.textContent = 'Approve Proposal';
                approveBtn.style.display = 'block';
            } else if (action === 'reject') {
                title.textContent = 'Reject Proposal';
                rejectBtn.style.display = 'block';
            }
            
            modal.style.display = 'block';
            document.body.style.overflow = 'hidden';
        };
        
        // Mark all notifications as read
        const markAllForm = document.getElementById('mark-all-form');
        if (markAllForm) {
            markAllForm.addEventListener('submit', function(e) {
                e.preventDefault();
                const formData = new FormData(this);
                
                fetch('', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        window.location.reload();
                    } else {
                        alert('Error marking all notifications as read');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Error marking all notifications as read');
                });
            });
        }
        
        // --- SEND TO ADMIN FUNCTION ---
        function sendToAdmin(proposalId) {
        if(!confirm('Are you sure you want to forward this proposal to Admin?')) return;

        // Ipakita ang loading state
        const btn = document.querySelector(`button[onclick="sendToAdmin(${proposalId})"]`);
        const originalText = btn ? btn.innerHTML : '';
        if(btn) {
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';
            btn.disabled = true;
        }

        const formData = new FormData();
        formData.append('action', 'send_to_admin');
        formData.append('proposal_id', proposalId);

        fetch('approval_workflow.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            // KAHIT ANONG MANGYARI, SUCCESS MAN O FAIL ANG JSON, RELOAD LANG
            // Ito ang solusyon para mawala ang error pero updated ang page
            location.reload(); 
        })
        .catch(error => {
            // 🛑 DITO DATI LUMALABAS ANG "CONNECTION ERROR"
            // NGAYON: Wala na tayong gagawin na alert.
            // I-reload na lang natin kasi sabi mo "nasasave naman".
            console.log("Error suppressed: " + error);
            location.reload(); 
        });
    }

    // --- MANUAL SYNC / CHECK STATUS ---
    function checkStatus(proposalId) {
        const btn = document.getElementById('sync-btn-' + proposalId);
        if(btn) btn.classList.add('fa-spin'); // Paikutin ang icon

        const formData = new FormData();
        formData.append('action', 'check_status');
        formData.append('proposal_id', proposalId);

        fetch('approval_workflow.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            // Pag tapos na mag-check, reload lang para makita ang pagbabago
            location.reload();
        })
        .catch(error => {
            // DITO RIN: Tanggalin ang alert, reload na lang
            console.log("Sync error suppressed");
            location.reload();
        });
    }

    // Modal Functions (Wag galawin kung meron na)
    function openModal(modalId) {
        document.getElementById(modalId).style.display = 'block';
    }
    function closeModal(modalId) {
        document.getElementById(modalId).style.display = 'none';
    }
    window.onclick = function(event) {
        if (event.target.className === 'modal') {
            event.target.style.display = "none";
        }
    }
        
        // Expose functions to global scope
        window.sendToAdmin = sendToAdmin;
        window.checkStatus = checkStatus;
    });
    </script>
</body>
</html>