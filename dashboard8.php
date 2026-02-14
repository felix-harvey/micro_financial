<?php
declare(strict_types=1);
require_once 'security_guard.php';
require_once __DIR__ . '/database.php';

try {
    // Database connection
    $database = new Database();
    $db = $database->getConnection();
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    http_response_code(500);
    echo "Database connection error.";
    exit;
}

// Authentication check
if (empty($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$user_id = (int)$_SESSION['user_id'];

// Logout functionality
if (isset($_GET['logout']) && $_GET['logout'] === 'true') {
    $_SESSION = [];
    session_destroy();
    header("Location: index.php");
    exit;
}

// Load current user
$u = $db->prepare("SELECT id, name, username, role FROM users WHERE id = ?");
$u->execute([$user_id]);
$user = $u->fetch();
if (!$user) {
    header("Location: index.php");
    exit;
}

// --- Handle AJAX Actions ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Handle mark all as read
    if (isset($_POST['action']) && $_POST['action'] === 'mark_all_read') {
        try {
            $stmt = $db->prepare("UPDATE user_notifications SET is_read = TRUE WHERE user_id = ? AND is_read = FALSE");
            $stmt->execute([$user_id]);
            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }
    
    // Handle mark single notification as read
    if (isset($_POST['action']) && $_POST['action'] === 'mark_notification_read') {
        $notification_id = (int)($_POST['notification_id'] ?? 0);
        
        if ($notification_id > 0) {
            try {
                $stmt = $db->prepare("UPDATE user_notifications SET is_read = TRUE WHERE id = ? AND user_id = ?");
                $stmt->execute([$notification_id, $user_id]);
                echo json_encode(['success' => true]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
        } else {
            echo json_encode(['success' => false, 'error' => 'Invalid notification ID']);
        }
        exit;
    }
}

// Load notifications from database
function loadNotificationsFromDatabase(PDO $db, int $user_id): array {
    // Check if user_notifications table exists, if not create it
    try {
        $db->query("SELECT 1 FROM user_notifications LIMIT 1");
    } catch (PDOException $e) {
        // Table doesn't exist, create it
        $db->exec("CREATE TABLE IF NOT EXISTS user_notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT,
            notification_type VARCHAR(50),
            title VARCHAR(255),
            message TEXT,
            is_read BOOLEAN DEFAULT FALSE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id)
        )");
        
        // Insert default notifications for this user
        $defaultNotifications = [
            ['success', 'Request Approved', 'Your disbursement request DISB-20250128-0001 has been approved.'],
            ['warning', 'Pending Review', 'New disbursement request requires your approval.'],
            ['info', 'System Update', 'New features added to the disbursement module.']
        ];
        
        $insertStmt = $db->prepare("INSERT INTO user_notifications (user_id, notification_type, title, message, is_read, created_at) VALUES (?, ?, ?, ?, ?, NOW() - INTERVAL ? DAY)");
        
        $timeIntervals = [0, 0, 1, 2];
        
        foreach ($defaultNotifications as $index => $notification) {
            $isRead = ($index === 3);
            $insertStmt->execute([
                $user_id, 
                $notification[0], 
                $notification[1], 
                $notification[2], 
                $isRead,
                $timeIntervals[$index]
            ]);
        }
    }
    
    // Load notifications from database
    $stmt = $db->prepare("SELECT * FROM user_notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
    $stmt->execute([$user_id]);
    $dbNotifications = $stmt->fetchAll();
    
    // Convert to the format expected by the frontend
    $notifications = [];
    foreach ($dbNotifications as $notification) {
        $notifications[] = [
            'type' => $notification['notification_type'],
            'title' => $notification['title'],
            'message' => $notification['message'],
            'time' => getTimeAgo($notification['created_at']),
            'read' => (bool)$notification['is_read'],
            'db_id' => $notification['id']
        ];
    }
    
    return $notifications;
}

// Helper function to format time ago
function getTimeAgo(string $datetime): string {
    $time = strtotime($datetime);
    $timeDiff = time() - $time;
    
    if ($timeDiff < 60) {
        return 'Just now';
    } elseif ($timeDiff < 3600) {
        $minutes = floor($timeDiff / 60);
        return $minutes . ' mins ago';
    } elseif ($timeDiff < 86400) {
        $hours = floor($timeDiff / 3600);
        return $hours . ' hours ago';
    } else {
        $days = floor($timeDiff / 86400);
        return $days . ' days ago';
    }
}

// Get disbursement requests data (SHOW ALL HISTORY for Finance View)
function getDisbursementRequests(PDO $db, int $user_id): array {
    $sql = "SELECT dr.*, 
                   COALESCE(u.name, 'System/API') AS user_name, 
                   u2.name AS approved_by_name, 
                   bp.title as budget_title,
                   c.name as contact_name, c.type as contact_type
            FROM disbursement_requests dr
            LEFT JOIN users u ON dr.requested_by = u.id
            LEFT JOIN users u2 ON dr.approved_by = u2.id
            LEFT JOIN budget_proposals bp ON dr.budget_proposal_id = bp.id
            LEFT JOIN business_contacts c ON dr.contact_id = c.id
            WHERE dr.status IN ('Approved', 'Rejected', 'Released', 'Completed')
            ORDER BY dr.date_requested DESC, dr.id DESC";
            
    $stmt = $db->prepare($sql);
    $stmt->execute();
    return $stmt->fetchAll();
}

// Get statistics for the dashboard (GLOBAL STATS)
function getDisbursementStats(PDO $db, int $user_id): array {
    $stats = [
        'total_requests' => 0,
        'total_amount' => 0,
        'approved_count' => 0,
        'approved_amount' => 0,
        'rejected_count' => 0,
        'rejected_amount' => 0,
        'this_month_count' => 0,
        'this_month_amount' => 0
    ];
    
    try {
        // Total requests and amount
        $stmt = $db->prepare("SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as total FROM disbursement_requests WHERE status IN ('Approved', 'Rejected', 'Released', 'Completed')");
        $stmt->execute();
        $total = $stmt->fetch();
        $stats['total_requests'] = (int)($total['count'] ?? 0);
        $stats['total_amount'] = (float)($total['total'] ?? 0);
        
        // Approved stats
        $stmt = $db->prepare("SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as total FROM disbursement_requests WHERE status IN ('Approved', 'Released', 'Completed')");
        $stmt->execute();
        $approved = $stmt->fetch();
        $stats['approved_count'] = (int)($approved['count'] ?? 0);
        $stats['approved_amount'] = (float)($approved['total'] ?? 0);
        
        // Rejected stats
        $stmt = $db->prepare("SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as total FROM disbursement_requests WHERE status = 'Rejected'");
        $stmt->execute();
        $rejected = $stmt->fetch();
        $stats['rejected_count'] = (int)($rejected['count'] ?? 0);
        $stats['rejected_amount'] = (float)($rejected['total'] ?? 0);
        
        // This month stats
        $stmt = $db->prepare("SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as total FROM disbursement_requests WHERE status IN ('Approved', 'Rejected', 'Released', 'Completed') AND MONTH(date_requested) = MONTH(CURRENT_DATE()) AND YEAR(date_requested) = YEAR(CURRENT_DATE())");
        $stmt->execute();
        $this_month = $stmt->fetch();
        $stats['this_month_count'] = (int)($this_month['count'] ?? 0);
        $stats['this_month_amount'] = (float)($this_month['total'] ?? 0);
        
    } catch (Exception $e) {
        error_log("Error getting disbursement stats: " . $e->getMessage());
    }
    
    return $stats;
}

// Function to get dashboard stats for main dashboard
function getDashboardStats(PDO $db): array {
    $stats = [
        'total_income' => 0,
        'total_expenses' => 0,
        'cash_flow' => 0,
        'upcoming_payments' => 0
    ];
    
    try {
        // Total Income (from invoices where type = 'Receivable' and paid)
        $stmt = $db->query("SELECT COALESCE(SUM(paid_amount), 0) as total FROM invoices WHERE type = 'Receivable'");
        $stats['total_income'] = (float)($stmt->fetch()['total'] ?? 0);
        
        // Total Expenses (from invoices where type = 'Payable' and paid + disbursements)
        $stmt = $db->query("SELECT COALESCE(SUM(paid_amount), 0) as total FROM invoices WHERE type = 'Payable'");
        $stats['total_expenses'] = (float)($stmt->fetch()['total'] ?? 0);
        
        // Add approved disbursements to expenses
        $stmt = $db->query("SELECT COALESCE(SUM(amount), 0) as total FROM disbursement_requests WHERE status IN ('Approved', 'Released', 'Completed')");
        $stats['total_expenses'] += (float)($stmt->fetch()['total'] ?? 0);
        
        // Cash Flow
        $stats['cash_flow'] = $stats['total_income'] - $stats['total_expenses'];
        
        // Upcoming Payments (pending invoices)
        $stmt = $db->query("SELECT COALESCE(SUM(amount - COALESCE(paid_amount, 0)), 0) as total FROM invoices WHERE status IN ('Pending', 'Overdue') AND type = 'Payable'");
        $stats['upcoming_payments'] = (float)($stmt->fetch()['total'] ?? 0);
        
    } catch (Exception $e) {
        error_log("Error getting dashboard stats: " . $e->getMessage());
    }
    
    return $stats;
}

// Function to get recent transactions
function getRecentTransactions(PDO $db, int $limit = 5): array {
    $transactions = [];
    
    try {
        // Get recent disbursement requests
        $stmt = $db->query("
            SELECT 
                'Disbursement' as type,
                id,
                request_id as ref,
                description as name,
                date_requested as date,
                amount,
                status
            FROM disbursement_requests 
            ORDER BY date_requested DESC 
            LIMIT " . $limit
        );
        $disbursements = $stmt->fetchAll();
        
        // Get recent payments/invoices
        $stmt = $db->query("
            SELECT 
                'Payment' as type,
                id,
                invoice_number as ref,
                CONCAT('Payment for ', invoice_number) as name,
                created_at as date,
                amount,
                status
            FROM invoices 
            ORDER BY created_at DESC 
            LIMIT " . $limit
        );
        $payments = $stmt->fetchAll();
        
        // Merge and sort by date
        $transactions = array_merge($disbursements, $payments);
        usort($transactions, function($a, $b) {
            return strtotime($b['date']) - strtotime($a['date']);
        });
        
        // Limit to requested number
        $transactions = array_slice($transactions, 0, $limit);
        
    } catch (Exception $e) {
        error_log("Error getting recent transactions: " . $e->getMessage());
    }
    
    return $transactions;
}

// Function to get upcoming due dates
function getUpcomingDueDates(PDO $db, int $limit = 5): array {
    $dueDates = [];
    
    try {
        $stmt = $db->query("
            SELECT 
                i.id,
                i.invoice_number,
                i.due_date,
                i.amount,
                i.paid_amount,
                i.status,
                c.name as vendor_name
            FROM invoices i
            LEFT JOIN business_contacts c ON i.contact_id = c.id
            WHERE i.type = 'Payable' 
            AND i.status IN ('Pending', 'Overdue')
            ORDER BY 
                CASE WHEN i.status = 'Overdue' THEN 0 ELSE 1 END,
                i.due_date ASC
            LIMIT " . $limit
        );
        
        $results = $stmt->fetchAll();
        
        foreach($results as $row) {
            $name = $row['vendor_name'] 
                ? $row['vendor_name'] . ' (#' . $row['invoice_number'] . ')' 
                : 'Invoice #' . $row['invoice_number'];
            
            $outstanding = (float)($row['amount'] - ($row['paid_amount'] ?? 0));
            
            $dueDates[] = [
                'id' => $row['id'],
                'name' => $name,
                'date' => $row['due_date'],
                'amount' => $outstanding,
                'status' => $row['status'],
                'original_amount' => (float)$row['amount'],
                'paid_amount' => (float)($row['paid_amount'] ?? 0)
            ];
        }
    } catch (Exception $e) {
        error_log("Error getting upcoming due dates: " . $e->getMessage());
    }
    
    return $dueDates;
}

// Function to get chart data
function getMonthlyChartData(PDO $db): array {
    $labels = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    $income = array_fill(0, 12, 0);
    $expense = array_fill(0, 12, 0);
    
    try {
        // Get monthly income from invoices
        $stmt = $db->query("
            SELECT 
                MONTH(created_at) as month,
                SUM(paid_amount) as total
            FROM invoices
            WHERE type = 'Receivable'
            AND YEAR(created_at) = YEAR(CURDATE())
            GROUP BY MONTH(created_at)
        ");
        
        while($row = $stmt->fetch()) {
            $income[$row['month'] - 1] = (float)($row['total'] ?? 0);
        }
        
        // Get monthly expenses from invoices and disbursements
        $stmt = $db->query("
            SELECT 
                MONTH(created_at) as month,
                SUM(paid_amount) as total
            FROM invoices
            WHERE type = 'Payable'
            AND YEAR(created_at) = YEAR(CURDATE())
            GROUP BY MONTH(created_at)
        ");
        
        while($row = $stmt->fetch()) {
            $expense[$row['month'] - 1] = (float)($row['total'] ?? 0);
        }
        
        // Add disbursements to expenses
        $stmt = $db->query("
            SELECT 
                MONTH(date_approved) as month,
                SUM(amount) as total
            FROM disbursement_requests
            WHERE status IN ('Approved', 'Released', 'Completed')
            AND YEAR(date_approved) = YEAR(CURDATE())
            GROUP BY MONTH(date_approved)
        ");
        
        while($row = $stmt->fetch()) {
            $expense[$row['month'] - 1] += (float)($row['total'] ?? 0);
        }
        
    } catch (Exception $e) {
        error_log("Error getting chart data: " . $e->getMessage());
    }
    
    return [
        'labels' => $labels,
        'income' => $income,
        'expense' => $expense
    ];
}

// Function to get budget distribution data
function getBudgetDistribution(PDO $db): array {
    $labels = [];
    $data = [];
    $colors = [
        '#059669', '#DC2626', '#2563EB', '#D97706', '#7C3AED',
        '#0891B2', '#DB2777', '#CA8A04', '#16A34A', '#9333EA'
    ];
    
    try {
        $stmt = $db->query("
            SELECT 
                department,
                SUM(amount) as total
            FROM disbursement_requests
            WHERE status IN ('Approved', 'Pending', 'Completed')
            GROUP BY department
            ORDER BY total DESC
            LIMIT 5
        ");
        
        while($row = $stmt->fetch()) {
            if (!empty($row['department']) && $row['total'] > 0) {
                $labels[] = $row['department'];
                $data[] = (float)$row['total'];
            }
        }
        
    } catch (Exception $e) {
        error_log("Error getting budget distribution: " . $e->getMessage());
    }
    
    if (empty($data)) {
        return [
            'labels' => ['No Data'], 
            'data' => [1], 
            'colors' => ['#e5e7eb']
        ];
    }
    
    $assignedColors = array_slice($colors, 0, count($data));
    
    return [
        'labels' => $labels, 
        'data' => $data, 
        'colors' => $assignedColors
    ];
}

// Load notifications
$notifications = loadNotificationsFromDatabase($db, $user_id);

// Load disbursement requests
$disbursement_requests = getDisbursementRequests($db, $user_id);

// Load disbursement stats
$disbursement_stats = getDisbursementStats($db, $user_id);

// Load dashboard stats
$dashboard_stats = getDashboardStats($db);

// Load recent transactions
$recent_transactions = getRecentTransactions($db, 5);

// Load upcoming due dates
$upcoming_due_dates = getUpcomingDueDates($db, 5);

// Load chart data
$chart_data = getMonthlyChartData($db);

// Load budget distribution data
$budget_data = getBudgetDistribution($db);

// Check if we're showing all transactions
$show_all_transactions = isset($_GET['view']) && $_GET['view'] === 'all_transactions';

// Count Unread
$unreadCount = 0;
foreach($notifications as $n) { if(!$n['read']) $unreadCount++; }

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title><?php echo $show_all_transactions ? 'All Transactions - Financial Dashboard' : 'Financial Dashboard'; ?></title>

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
        
        .status-overdue {
            background-color: #FEE2E2;
            color: #DC2626;
            font-weight: 600;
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
            max-width: 500px;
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
        
        .clickable-stat-card {
            cursor: pointer;
            position: relative;
        }
        
        .clickable-stat-card::after {
            content: '→';
            position: absolute;
            right: 1.5rem;
            top: 50%;
            transform: translateY(-50%);
            opacity: 0;
            transition: all 0.2s ease;
            color: #059669;
        }
        
        .clickable-stat-card:hover::after {
            opacity: 1;
            right: 1rem;
        }
        
        .budget-badge {
            background-color: #8B5CF6;
            color: white;
            font-size: 0.7rem;
            padding: 0.2rem 0.5rem;
            border-radius: 0.25rem;
            margin-left: 0.5rem;
        }
        
        .contact-badge {
            background-color: #3B82F6;
            color: white;
            font-size: 0.7rem;
            padding: 0.2rem 0.5rem;
            border-radius: 0.25rem;
            margin-left: 0.5rem;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .animate-fade-in {
            animation: fadeIn 0.3s ease-out;
        }
        
        .overdue-item {
            background-color: #FEF2F2 !important;
            border-left: 4px solid #EF4444;
        }
        
        .overdue-text {
            color: #DC2626;
            font-weight: 600;
        }
        
        .due-soon-item {
            background-color: #FFFBEB;
            border-left: 4px solid #F59E0B;
        }
    </style>
</head>
<body class="bg-brand-background-main min-h-screen dashboard-container">

    <div id="sidebar-overlay" class="sidebar-overlay fixed inset-0 bg-black/30 hidden opacity-0 transition-opacity duration-300 z-40"></div>

    <!-- SIDEBAR -->
    <aside id="sidebar"
        class="fixed top-0 left-0 h-full w-72 bg-white border-r border-gray-100 shadow-sm z-50
               transform -translate-x-full md:translate-x-0 transition-transform duration-300">

        <div class="h-16 flex items-center px-4 border-b border-gray-100">
            <a href="dashboard8.php"
                class="flex items-center gap-3 w-full rounded-xl px-2 py-2
                       hover:bg-gray-100 active:bg-gray-200 transition group">
                <img src="assets/images/logo.png" alt="Financial Dashboard Logo" class="w-10 h-10">
                <div class="leading-tight">
                    <div class="font-bold text-gray-800 group-hover:text-brand-primary transition-colors">
                        Financial Dashboard
                    </div>
                    <div class="text-[11px] text-gray-500 font-semibold uppercase group-hover:text-brand-primary transition-colors">
                        Microfinancial System
                    </div>
                </div>
            </a>
        </div>

        <div class="px-4 py-4 overflow-y-auto h-[calc(100vh-4rem)] max-h-[calc(100vh-4rem)] custom-scrollbar">
            <div class="space-y-4">
                <div class="text-xs font-bold text-gray-400 tracking-wider px-2">HOME</div>

                <a href="dashboard8.php"
                    class="flex items-center justify-between px-4 py-3 rounded-xl bg-brand-primary text-white shadow
                           transition-all duration-200 active:scale-[0.99]">
                    <span class="flex items-center gap-3 font-semibold">
                        <span class="inline-flex w-8 h-8 rounded-lg bg-white/15 items-center justify-center">
                            <i class='bx bx-home text-white text-sm'></i>
                        </span>
                        Financial Dashboard
                    </span>
                </a>

                <div class="space-y-4">
                    <!-- DISBURSEMENT DROPDOWN -->
                    <div>
                        <div class="text-xs font-bold text-gray-400 tracking-wider px-2">DISBURSEMENT</div>
                        <button id="disbursement-menu-btn"
                            class="mt-2 w-full flex items-center justify-between px-4 py-2.5 rounded-xl
                                   text-gray-700 hover:bg-green-50 hover:text-brand-primary
                                   transition-all duration-200 hover:translate-x-1 active:translate-x-0 active:scale-[0.99] font-semibold text-sm">
                            <span class="flex items-center gap-3">
                                <span class="inline-flex w-8 h-8 rounded-lg bg-emerald-50 items-center justify-center">
                                    <i class='bx bx-money text-brand-primary text-sm'></i>
                                </span>
                                Disbursement
                            </span>
                            <svg id="disbursement-arrow" class="w-4 h-4 text-emerald-400 transition-transform duration-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                            </svg>
                        </button>
                        <div id="disbursement-submenu" class="submenu mt-1">
                            <div class="pl-4 pr-2 py-1.5 space-y-1 border-l-2 border-gray-100 ml-5">
                                <a href="disbursement_request.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Disbursement History</a>
                                <a href="pending_disbursements.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Pending Disbursements</a>
                                <a href="disbursement_reports.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Disbursement Reports</a>
                            </div>
                        </div>
                    </div>

                    <!-- GENERAL LEDGER DROPDOWN -->
                    <div>
                        <div class="text-xs font-bold text-gray-400 tracking-wider px-2">GENERAL LEDGER</div>
                        <button id="ledger-menu-btn"
                            class="mt-2 w-full flex items-center justify-between px-4 py-2.5 rounded-xl
                                   text-gray-700 hover:bg-green-50 hover:text-brand-primary
                                   transition-all duration-200 hover:translate-x-1 active:translate-x-0 active:scale-[0.99] font-semibold text-sm">
                            <span class="flex items-center gap-3">
                                <span class="inline-flex w-8 h-8 rounded-lg bg-emerald-50 items-center justify-center">
                                    <i class='bx bx-book text-brand-primary text-sm'></i>
                                </span>
                                General Ledger
                            </span>
                            <svg id="ledger-arrow" class="w-4 h-4 text-emerald-400 transition-transform duration-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                            </svg>
                        </button>
                        <div id="ledger-submenu" class="submenu mt-1">
                            <div class="pl-4 pr-2 py-1.5 space-y-1 border-l-2 border-gray-100 ml-5">
                                <a href="chart_of_accounts.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Chart of Accounts</a>
                                <a href="journal_entry.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Journal Entry</a>
                                <a href="ledger_table.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Ledger Table</a>
                            </div>
                        </div>
                    </div>

                    <!-- AP/AR DROPDOWN -->
                    <div>
                        <div class="text-xs font-bold text-gray-400 tracking-wider px-2">AP/AR</div>
                        <button id="ap-ar-menu-btn"
                            class="mt-2 w-full flex items-center justify-between px-4 py-2.5 rounded-xl
                                   text-gray-700 hover:bg-green-50 hover:text-brand-primary
                                   transition-all duration-200 hover:translate-x-1 active:translate-x-0 active:scale-[0.99] font-semibold text-sm">
                            <span class="flex items-center gap-3">
                                <span class="inline-flex w-8 h-8 rounded-lg bg-emerald-50 items-center justify-center">
                                    <i class='bx bx-receipt text-brand-primary text-sm'></i>
                                </span>
                                AP/AR
                            </span>
                            <svg id="ap-ar-arrow" class="w-4 h-4 text-emerald-400 transition-transform duration-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                            </svg>
                        </button>
                        <div id="ap-ar-submenu" class="submenu mt-1">
                            <div class="pl-4 pr-2 py-1.5 space-y-1 border-l-2 border-gray-100 ml-5">
                                <a href="vendors_customers.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Payable/Receivable</a>
                                <a href="invoices.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Invoices</a>
                                <a href="payment_entry.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Payment Entry</a>
                                <a href="aging_reports.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Aging Reports</a>
                            </div>
                        </div>
                    </div>

                    <!-- COLLECTION DROPDOWN -->
                    <div>
                        <div class="text-xs font-bold text-gray-400 tracking-wider px-2">COLLECTION</div>
                        <button id="collection-menu-btn"
                            class="mt-2 w-full flex items-center justify-between px-4 py-2.5 rounded-xl
                                   text-gray-700 hover:bg-green-50 hover:text-brand-primary
                                   transition-all duration-200 hover:translate-x-1 active:translate-x-0 active:scale-[0.99] font-semibold text-sm">
                            <span class="flex items-center gap-3">
                                <span class="inline-flex w-8 h-8 rounded-lg bg-emerald-50 items-center justify-center">
                                    <i class='bx bx-collection text-brand-primary text-sm'></i>
                                </span>
                                Collection
                            </span>
                            <svg id="collection-arrow" class="w-4 h-4 text-emerald-400 transition-transform duration-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                            </svg>
                        </button>
                        <div id="collection-submenu" class="submenu mt-1">
                            <div class="pl-4 pr-2 py-1.5 space-y-1 border-l-2 border-gray-100 ml-5">
                                <a href="payment_entry_collection.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Payment Entry</a>
                                <a href="receipt_generation.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Receipt Generation</a>
                                <a href="collection_dashboard.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Collection Dashboard</a>
                                <a href="outstanding_balances.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Outstanding Balances</a>
                                <a href="collection_reports.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Collection Reports</a>
                            </div>
                        </div>
                    </div>

                    <!-- BUDGET DROPDOWN -->
                    <div>
                        <div class="text-xs font-bold text-gray-400 tracking-wider px-2">BUDGET MANAGEMENT</div>
                        <button id="budget-menu-btn"
                            class="mt-2 w-full flex items-center justify-between px-4 py-2.5 rounded-xl
                                   text-gray-700 hover:bg-green-50 hover:text-brand-primary
                                   transition-all duration-200 hover:translate-x-1 active:translate-x-0 active:scale-[0.99] font-semibold text-sm">
                            <span class="flex items-center gap-3">
                                <span class="inline-flex w-8 h-8 rounded-lg bg-emerald-50 items-center justify-center">
                                    <i class='bx bx-pie-chart-alt text-brand-primary text-sm'></i>
                                </span>
                                Budget Management
                            </span>
                            <svg id="budget-arrow" class="w-4 h-4 text-emerald-400 transition-transform duration-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                            </svg>
                        </button>
                        <div id="budget-submenu" class="submenu mt-1">
                            <div class="pl-4 pr-2 py-1.5 space-y-1 border-l-2 border-gray-100 ml-5">
                                <a href="budget_proposal.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Budget Proposal</a>
                                <a href="approval_workflow.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Approval Workflow</a>
                                <a href="budget_vs_actual.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Budget vs Actual</a>
                                <a href="budget_reports.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Budget Reports</a>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="pt-4 mt-4 border-t border-gray-100">
                    <div class="flex items-center gap-2 text-xs font-bold text-emerald-600">
                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                        SYSTEM ONLINE
                    </div>
                    <div class="text-[10px] text-gray-400 mt-2 leading-snug">
                        Microfinancial System © 2025<br/>
                        Predictive Budgeting & Cash Flow
                    </div>
                </div>
            </div>
        </div>
    </aside>

    <!-- MAIN WRAPPER -->
    <div class="md:pl-72">
        <!-- TOP HEADER -->
        <header class="h-16 bg-white flex items-center justify-between px-4 sm:px-6 relative
                       shadow-[0_2px_8px_rgba(0,0,0,0.06)]">
            
            <!-- BORDER COVER -->
            <div class="hidden md:block absolute left-0 top-0 h-16 w-[2px] bg-white"></div>

            <div class="flex items-center gap-3">
                <button id="mobile-menu-btn"
                    class="md:hidden w-10 h-10 rounded-xl hover:bg-gray-100 active:bg-gray-200 transition flex items-center justify-center">
                    ☰
                </button>
                <div>
                    <h1 class="text-lg font-bold text-gray-800">
                        <?php echo $show_all_transactions ? 'All Transactions' : 'Financial Dashboard'; ?>
                    </h1>
                    <p class="text-xs text-gray-500">
                        <?php echo $show_all_transactions ? 'Complete transaction history' : 'Welcome Back, ' . htmlspecialchars($user['name']) . '!'; ?>
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-3 sm:gap-5">
                <!-- Real-time Clock -->
                <span id="real-time-clock"
                    class="text-xs font-bold text-gray-700 bg-gray-50 px-3 py-2 rounded-lg border border-gray-200">
                    --:--:--
                </span>

                <!-- Visibility Toggle -->
                <button id="visibility-toggle" class="w-10 h-10 rounded-xl hover:bg-gray-100 active:bg-gray-200 transition flex items-center justify-center relative"
                        title="Toggle Amount Visibility">
                    <i class="fa-solid fa-eye-slash text-gray-600"></i>
                </button>

                <!-- NOTIFICATIONS DROPDOWN -->
                <div class="relative">
                    <button id="notifications-btn"
                        class="w-10 h-10 rounded-xl hover:bg-gray-100 active:bg-gray-200 transition flex items-center justify-center relative">
                        <i class='bx bx-bell text-xl'></i>
                        <?php if ($unreadCount > 0): ?>
                            <span class="notification-badge"></span>
                        <?php endif; ?>
                    </button>
                    
                    <div id="notifications-panel"
                        class="dropdown-panel absolute top-full right-0 mt-2 w-80 sm:w-96 bg-white rounded-xl shadow-xl border border-gray-100 z-50">
                        <div class="p-4 border-b border-gray-100">
                            <div class="flex items-center justify-between">
                                <h3 class="font-bold text-gray-800">Notifications (<?php echo $unreadCount; ?>)</h3>
                                <?php if ($unreadCount > 0): ?>
                                    <button id="mark-all-read"
                                        class="text-xs text-brand-primary hover:text-brand-primary-hover font-medium transition">
                                        Mark all as read
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="max-h-[400px] overflow-y-auto custom-scrollbar">
                            <?php if (empty($notifications)): ?>
                                <div class="p-6 text-center text-gray-500">
                                    <i class='bx bx-bell-off text-3xl mb-2 opacity-50'></i>
                                    <div>No notifications yet</div>
                                </div>
                            <?php else: ?>
                                <?php foreach ($notifications as $index => $notif): ?>
                                    <div class="notification-item p-4 border-b border-gray-100 hover:bg-gray-50 transition 
                                                <?php echo !$notif['read'] ? 'bg-emerald-50/50' : ''; ?>"
                                         data-id="<?php echo $notif['db_id'] ?? $index; ?>">
                                        <div class="flex gap-3">
                                            <div class="flex-shrink-0">
                                                <?php if ($notif['type'] === 'success'): ?>
                                                    <div class="w-8 h-8 rounded-lg bg-emerald-100 flex items-center justify-center">
                                                        <i class='bx bx-check text-emerald-600'></i>
                                                    </div>
                                                <?php elseif ($notif['type'] === 'warning'): ?>
                                                    <div class="w-8 h-8 rounded-lg bg-yellow-100 flex items-center justify-center">
                                                        <i class='bx bx-error text-yellow-600'></i>
                                                    </div>
                                                <?php elseif ($notif['type'] === 'info'): ?>
                                                    <div class="w-8 h-8 rounded-lg bg-blue-100 flex items-center justify-center">
                                                        <i class='bx bx-info-circle text-blue-600'></i>
                                                    </div>
                                                <?php else: ?>
                                                    <div class="w-8 h-8 rounded-lg bg-gray-100 flex items-center justify-center">
                                                        <i class='bx bx-bell text-gray-600'></i>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            <div class="flex-1 min-w-0">
                                                <div class="font-medium text-gray-900"><?php echo htmlspecialchars($notif['title']); ?></div>
                                                <p class="text-sm text-gray-600 mt-1"><?php echo htmlspecialchars($notif['message']); ?></p>
                                                <div class="text-xs text-gray-400 mt-2"><?php echo $notif['time']; ?></div>
                                            </div>
                                            <?php if (!$notif['read']): ?>
                                                <span class="w-2 h-2 rounded-full bg-brand-primary flex-shrink-0 mt-2"></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="h-8 w-px bg-gray-200 hidden sm:block"></div>

                <!-- User Profile Dropdown -->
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
                        <a href="#" id="dropdown-logout-btn" class="block px-4 py-3 text-sm text-red-600 hover:bg-red-50 transition">
                            <i class='bx bx-log-out mr-2'></i> Logout
                        </a>
                    </div>
                </div>
            </div>
        </header>

        <main id="main-content" class="p-4 sm:p-6">
            <?php if ($show_all_transactions): ?>
                <!-- All Transactions View -->
                <div class="space-y-6">
                    <!-- Header -->
                    <div class="flex justify-between items-center mb-6">
                        <div>
                            <h2 class="text-2xl font-bold text-gray-800">All Transactions</h2>
                            <p class="text-gray-600 text-sm">Complete transaction history</p>
                        </div>
                        <div class="flex space-x-3">
                            <button onclick="window.location.href='dashboard8.php'" 
                                    class="px-4 py-2 bg-gray-600 text-white rounded-lg hover:bg-gray-700 transition flex items-center gap-2">
                                <i class="fas fa-arrow-left"></i> Back to Dashboard
                            </button>
                            <button id="print-transactions" class="px-4 py-2 bg-brand-primary text-white rounded-lg hover:bg-brand-primary-hover transition flex items-center gap-2">
                                <i class="fas fa-print"></i> Print
                            </button>
                        </div>
                    </div>

                    <!-- Stats Summary -->
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
                        <?php
                        // Calculate stats for all transactions
                        $all_transactions = getRecentTransactions($db, 100);
                        $total_amount = 0;
                        $completed_count = 0;
                        $pending_count = 0;
                        
                        foreach($all_transactions as $trans) {
                            $total_amount += (float)($trans['amount'] ?? 0);
                            if (in_array($trans['status'], ['Completed', 'Approved'])) {
                                $completed_count++;
                            } elseif ($trans['status'] === 'Pending') {
                                $pending_count++;
                            }
                        }
                        ?>
                        <div class="stat-card rounded-xl p-4">
                            <div class="text-sm text-gray-500">Total Transactions</div>
                            <div class="text-2xl font-bold text-brand-primary"><?php echo count($all_transactions); ?></div>
                        </div>
                        <div class="stat-card rounded-xl p-4">
                            <div class="text-sm text-gray-500">Total Amount</div>
                            <div class="text-2xl font-bold text-green-600 amount-value" data-value="₱<?php echo number_format($total_amount, 2); ?>">
                                ••••••••
                            </div>
                        </div>
                        <div class="stat-card rounded-xl p-4">
                            <div class="text-sm text-gray-500">Completed/Approved</div>
                            <div class="text-2xl font-bold text-blue-600"><?php echo $completed_count; ?></div>
                        </div>
                        <div class="stat-card rounded-xl p-4">
                            <div class="text-sm text-gray-500">Pending</div>
                            <div class="text-2xl font-bold text-yellow-600"><?php echo $pending_count; ?></div>
                        </div>
                    </div>

                    <!-- All Transactions Table -->
                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                        <div class="p-6 border-b border-gray-100">
                            <div class="flex justify-between items-center">
                                <div class="flex items-center gap-3">
                                    <h3 class="text-lg font-bold text-gray-800">All Transactions</h3>
                                    <button id="all-transactions-visibility-toggle" class="text-gray-500 hover:text-brand-primary transition">
                                        <i class="fa-solid fa-eye-slash"></i>
                                    </button>
                                </div>
                                <span class="text-sm text-gray-500">
                                    Showing <?php echo count($all_transactions); ?> transactions
                                </span>
                            </div>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="text-left p-4 text-sm font-medium text-gray-500">Transaction</th>
                                        <th class="text-left p-4 text-sm font-medium text-gray-500">Type</th>
                                        <th class="text-left p-4 text-sm font-medium text-gray-500">Reference</th>
                                        <th class="text-left p-4 text-sm font-medium text-gray-500">Date</th>
                                        <th class="text-left p-4 text-sm font-medium text-gray-500">Amount</th>
                                        <th class="text-left p-4 text-sm font-medium text-gray-500">Status</th>
                                        <th class="text-left p-4 text-sm font-medium text-gray-500">Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="all-transactions-table-body">
                                    <?php if (count($all_transactions) > 0): ?>
                                        <?php foreach ($all_transactions as $transaction): ?>
                                            <tr class="transaction-row">
                                                <td class="p-4 font-medium text-gray-800"><?php echo htmlspecialchars($transaction['name'] ?? 'N/A'); ?></td>
                                                <td class="p-4">
                                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium 
                                                        <?php echo $transaction['type'] === 'Disbursement' ? 'bg-purple-50 text-purple-700' : 'bg-blue-50 text-blue-700'; ?>">
                                                        <?php echo htmlspecialchars($transaction['type'] ?? 'Transaction'); ?>
                                                    </span>
                                                </td>
                                                <td class="p-4 text-gray-600"><?php echo htmlspecialchars($transaction['ref'] ?? 'N/A'); ?></td>
                                                <td class="p-4 text-gray-600"><?php echo date('M j, Y', strtotime($transaction['date'])); ?></td>
                                                <td class="p-4 font-medium text-gray-800">
                                                    <span class="transaction-amount amount-value hidden-amount" 
                                                          data-value="₱<?php echo number_format((float)($transaction['amount'] ?? 0), 2); ?>">
                                                        ••••••••
                                                    </span>
                                                </td>
                                                <td class="p-4">
    <span class="status-badge 
        <?php 
        $status = $transaction['status'] ?? 'Pending';
        
        // Specific Logic para sa bawat status
        if (in_array($status, ['Completed', 'Approved', 'Paid'])) {
            echo 'status-approved'; // Magiging GREEN
        } elseif ($status === 'Overdue' || $status === 'Rejected') {
            echo 'status-rejected'; // Magiging RED
        } elseif ($status === 'Pending') {
            echo 'status-pending';  // Mananatiling ORANGE/YELLOW
        } else {
            echo 'status-pending';  // Default fallback
        }
        ?>">
        <?php echo htmlspecialchars($status); ?>
    </span>
</td>
                                                <td class="p-4">
                                                    <button class="text-brand-primary hover:text-brand-primary-hover transition view-transaction-btn"
                                                            data-id="<?php echo $transaction['id']; ?>" 
                                                            data-type="<?php echo $transaction['type']; ?>">
                                                        <i class='bx bx-show'></i>
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="7" class="p-8 text-center text-gray-500">
                                                <i class='bx bx-folder-open text-3xl mb-2 text-gray-300'></i>
                                                <div>No transactions found</div>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <!-- Main Dashboard Content -->
                <div class="space-y-6">
                    <!-- Header with AI Budget Forecast Link -->
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-2">
                        <div>
                            <h2 class="text-2xl font-bold text-gray-800">Financial Overview</h2>
                            <p class="text-gray-500 text-sm">Real-time financial status and projections</p>
                        </div>
                        
                        <a href="budget_forecast.php" 
                           class="flex items-center gap-3 px-5 py-3 bg-gradient-to-r from-purple-600 to-indigo-600 text-white rounded-xl shadow-md hover:shadow-lg hover:scale-105 transition-all duration-200 group border border-purple-400/30 relative overflow-hidden">
                            
                            <div class="absolute inset-0 bg-white/10 opacity-0 group-hover:opacity-100 transition-opacity"></div>

                            <div class="p-1.5 bg-white/20 rounded-lg group-hover:rotate-12 transition-transform backdrop-blur-sm">
                                <i class='bx bx-brain text-xl'></i>
                            </div>
                            <div class="text-left">
                                <div class="text-[10px] uppercase font-bold text-purple-100 tracking-wider">New Feature</div>
                                <div class="font-bold leading-none text-sm">AI Budget Forecast</div>
                            </div>
                            <i class='bx bx-chevron-right text-xl opacity-70 group-hover:translate-x-1 transition-transform'></i>
                        </a>
                    </div>
                    
                    <!-- Stats Overview -->
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                        <?php 
                        $stats = [
                            [
                                'icon' => 'bx-money', 
                                'label' => 'Total Income', 
                                'value' => $dashboard_stats['total_income'], 
                                'color' => 'green', 
                                'stat' => 'income',
                                'url' => 'collection_dashboard.php',
                                'description' => 'View income details and reports'
                            ],
                            [
                                'icon' => 'bx-credit-card', 
                                'label' => 'Total Expenses', 
                                'value' => $dashboard_stats['total_expenses'], 
                                'color' => 'red', 
                                'stat' => 'expenses',
                                'url' => 'disbursement_reports.php',
                                'description' => 'View expense details and reports'
                            ],
                            [
                                'icon' => 'bx-wallet', 
                                'label' => 'Cash Flow', 
                                'value' => $dashboard_stats['cash_flow'], 
                                'color' => 'yellow', 
                                'stat' => 'cashflow',
                                'url' => 'cash_flow_report.php',
                                'description' => 'View cash flow analysis'
                            ],
                            [
                                'icon' => 'bx-calendar', 
                                'label' => 'Upcoming Payments', 
                                'value' => $dashboard_stats['upcoming_payments'], 
                                'color' => 'blue', 
                                'stat' => 'payments',
                                'url' => 'aging_reports.php',
                                'description' => 'View upcoming payments and due dates'
                            ]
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
                        <a href="<?php echo $stat['url']; ?>" 
                           class="stat-card clickable-stat-card rounded-xl p-6 no-underline hover:no-underline"
                           title="<?php echo $stat['description']; ?>">
                            <div class="flex items-center gap-4">
                                <div class="p-3 rounded-lg <?php echo $bgColors[$stat['color']]; ?>">
                                    <i class='bx <?php echo $stat['icon']; ?> <?php echo $textColors[$stat['color']]; ?> text-2xl'></i>
                                </div>
                                <div class="flex-1">
                                    <div class="flex justify-between items-start">
                                        <div>
                                            <p class="text-sm text-gray-500"><?php echo $stat['label']; ?></p>
                                            <p class="text-2xl font-bold text-gray-800 stat-value" 
                                               data-value="₱<?php echo number_format($stat['value'], 2); ?>"
                                               data-stat="<?php echo $stat['stat']; ?>">
                                                ••••••••
                                            </p>
                                        </div>
                                        <button class="stat-toggle text-gray-400 hover:text-brand-primary transition"
                                                data-stat="<?php echo $stat['stat']; ?>"
                                                onclick="event.stopPropagation(); event.preventDefault();">
                                            <i class="fa-solid fa-eye-slash"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </a>
                        <?php endforeach; ?>
                    </div>

                    <!-- Charts Section -->
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                        <!-- Income vs Expenses Chart -->
                        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                            <div class="flex justify-between items-center mb-6">
                                <h3 class="text-lg font-bold text-gray-800">Income vs Expenses</h3>
                                <div class="flex items-center gap-4">
                                    <div class="flex items-center gap-2">
                                        <div class="w-3 h-3 rounded-full bg-brand-primary"></div>
                                        <span class="text-sm text-gray-500">Income</span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <div class="w-3 h-3 rounded-full bg-emerald-400"></div>
                                        <span class="text-sm text-gray-500">Expenses</span>
                                    </div>
                                </div>
                            </div>
                            <div class="chart-container">
                                <canvas id="incomeExpenseChart"></canvas>
                            </div>
                        </div>

                        <!-- Budget Distribution Chart -->
                        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                            <div class="flex justify-between items-center mb-6">
                                <h3 class="text-lg font-bold text-gray-800">Budget Distribution</h3>
                                <button id="refresh-budget-chart" class="text-brand-primary hover:text-brand-primary-hover transition">
                                    <i class='bx bx-refresh text-xl'></i>
                                </button>
                            </div>
                            <div class="chart-container">
                                <canvas id="budgetChart"></canvas>
                            </div>
                        </div>
                    </div>

                    <!-- Recent Transactions & Upcoming Payments -->
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                        <!-- Recent Transactions -->
                        <div class="lg:col-span-2 bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                            <div class="p-6 border-b border-gray-100">
                                <div class="flex justify-between items-center">
                                    <div class="flex items-center gap-3">
                                        <h3 class="text-lg font-bold text-gray-800">Recent Transactions</h3>
                                        <button id="transactions-visibility-toggle" class="text-gray-500 hover:text-brand-primary transition">
                                            <i class="fa-solid fa-eye-slash"></i>
                                        </button>
                                    </div>
                                    <a href="?view=all_transactions" class="text-brand-primary hover:text-brand-primary-hover text-sm font-medium flex items-center gap-1">
                                        View all <i class='bx bx-chevron-right'></i>
                                    </a>
                                </div>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full">
                                    <thead class="bg-gray-50">
                                        <tr>
                                            <th class="text-left p-4 text-sm font-medium text-gray-500">Transaction</th>
                                            <th class="text-left p-4 text-sm font-medium text-gray-500">Type</th>
                                            <th class="text-left p-4 text-sm font-medium text-gray-500">Date</th>
                                            <th class="text-left p-4 text-sm font-medium text-gray-500">Amount</th>
                                            <th class="text-left p-4 text-sm font-medium text-gray-500">Status</th>
                                            <th class="text-left p-4 text-sm font-medium text-gray-500"></th>
                                        </tr>
                                    </thead>
                                    <tbody id="transactions-table-body">
                                        <?php if (count($recent_transactions) > 0): ?>
                                            <?php foreach ($recent_transactions as $transaction): ?>
                                                <tr class="transaction-row">
                                                    <td class="p-4 font-medium text-gray-800"><?php echo htmlspecialchars($transaction['name'] ?? 'N/A'); ?></td>
                                                    <td class="p-4">
                                                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium 
                                                            <?php echo $transaction['type'] === 'Disbursement' ? 'bg-purple-50 text-purple-700' : 'bg-blue-50 text-blue-700'; ?>">
                                                            <?php echo htmlspecialchars($transaction['type'] ?? 'Transaction'); ?>
                                                        </span>
                                                    </td>
                                                    <td class="p-4 text-gray-600"><?php echo date('M j, Y', strtotime($transaction['date'])); ?></td>
                                                    <td class="p-4 font-medium text-gray-800">
                                                        <span class="transaction-amount amount-value hidden-amount" 
                                                              data-value="₱<?php echo number_format((float)($transaction['amount'] ?? 0), 2); ?>">
                                                            ••••••••
                                                        </span>
                                                    </td>
                                                    <td class="p-4">
    <span class="status-badge 
        <?php 
        $status = $transaction['status'] ?? 'Pending';
        
        // Specific Logic para sa bawat status
        if (in_array($status, ['Completed', 'Approved', 'Paid'])) {
            echo 'status-approved'; // Magiging GREEN
        } elseif ($status === 'Overdue' || $status === 'Rejected') {
            echo 'status-rejected'; // Magiging RED
        } elseif ($status === 'Pending') {
            echo 'status-pending';  // Mananatiling ORANGE/YELLOW
        } else {
            echo 'status-pending';  // Default fallback
        }
        ?>">
        <?php echo htmlspecialchars($status); ?>
    </span>
</td>
                                                    <td class="p-4">
                                                        <button class="text-brand-primary hover:text-brand-primary-hover transition view-transaction-btn"
                                                                data-id="<?php echo $transaction['id']; ?>" 
                                                                data-type="<?php echo $transaction['type']; ?>">
                                                            <i class='bx bx-show'></i>
                                                        </button>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="6" class="p-8 text-center text-gray-500">
                                                    <i class='bx bx-folder-open text-3xl mb-2 text-gray-300'></i>
                                                    <div>No recent transactions</div>
                                                </td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Upcoming Payments & Notifications -->
                        <div class="space-y-6">
                            <!-- Upcoming Payments -->
                            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                                <div class="flex justify-between items-center mb-6">
                                    <div class="flex items-center gap-3">
                                        <h3 class="text-lg font-bold text-gray-800">Upcoming Payments</h3>
                                        <button id="due-dates-visibility-toggle" class="text-gray-500 hover:text-brand-primary transition">
                                            <i class="fa-solid fa-eye-slash"></i>
                                        </button>
                                        <?php 
                                        $overdue_count = 0;
                                        foreach($upcoming_due_dates as $item) {
                                            if (isset($item['status']) && $item['status'] === 'Overdue') $overdue_count++;
                                        }
                                        ?>
                                        <?php if ($overdue_count > 0): ?>
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">
                                                <?php echo $overdue_count; ?> Overdue
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <a href="aging_reports.php" class="text-brand-primary hover:text-brand-primary-hover text-sm font-medium">
                                        View all
                                    </a>
                                </div>
                                <div class="space-y-4" id="due-dates-list">
                                    <?php if (count($upcoming_due_dates) > 0): ?>
                                        <?php foreach ($upcoming_due_dates as $item): ?>
                                            <?php 
                                            $date = new DateTime($item['date']);
                                            $dateStr = $date->format('M j, Y');
                                            
                                            $isOverdue = ($item['status'] ?? '') === 'Overdue' || $date < new DateTime();
                                            $isDueSoon = !$isOverdue && $date->diff(new DateTime())->days <= 7;
                                            
                                            $containerClass = 'flex items-center justify-between p-4 bg-gray-50 rounded-lg hover:bg-gray-100 transition';
                                            $iconClass = 'bx bx-calendar';
                                            $iconBgClass = 'bg-blue-50';
                                            $iconColorClass = 'text-blue-500';
                                            
                                            if ($isOverdue) {
                                                $containerClass = 'flex items-center justify-between p-4 bg-red-50 rounded-lg hover:bg-red-100 transition overdue-item';
                                                $iconClass = 'bx bx-error-circle';
                                                $iconBgClass = 'bg-red-100';
                                                $iconColorClass = 'text-red-600';
                                            } else if ($isDueSoon) {
                                                $containerClass = 'flex items-center justify-between p-4 bg-yellow-50 rounded-lg hover:bg-yellow-100 transition due-soon-item';
                                                $iconClass = 'bx bx-time';
                                                $iconBgClass = 'bg-yellow-100';
                                                $iconColorClass = 'text-yellow-600';
                                            }
                                            
                                            $dueText = $isOverdue ? "<span class='overdue-text'>OVERDUE - $dateStr</span>" : "Due $dateStr";
                                            ?>
                                            <div class="<?php echo $containerClass; ?>">
                                                <div class="flex items-center gap-3">
                                                    <div class="w-10 h-10 rounded-lg <?php echo $iconBgClass; ?> flex items-center justify-center">
                                                        <i class='<?php echo $iconClass; ?> <?php echo $iconColorClass; ?>'></i>
                                                    </div>
                                                    <div>
                                                        <div class="font-medium text-gray-800 text-sm"><?php echo htmlspecialchars($item['name']); ?></div>
                                                        <div class="text-xs <?php echo $isOverdue ? 'overdue-text' : ($isDueSoon ? 'text-yellow-600' : 'text-gray-500'); ?>">
                                                            <?php echo $dueText; ?>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="font-bold text-gray-800 amount-value hidden-amount <?php echo $isOverdue ? 'overdue-text' : ''; ?>" 
                                                     data-value="₱<?php echo number_format($item['amount'], 2); ?>">
                                                    ••••••••
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <div class="text-center py-8 text-gray-500">
                                            <i class='bx bx-check-circle text-3xl mb-2 text-green-500'></i>
                                            <div>No pending or overdue payments</div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Recent Notifications -->
                            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                                <div class="flex justify-between items-center mb-6">
                                    <h3 class="text-lg font-bold text-gray-800">Recent Notifications</h3>
                                    <button id="view-all-notifications" class="text-brand-primary hover:text-brand-primary-hover text-sm font-medium">
                                        View all
                                    </button>
                                </div>
                                <div class="space-y-4" id="notifications-list">
                                    <?php if (count($notifications) > 0): ?>
                                        <?php foreach (array_slice($notifications, 0, 3) as $notification): ?>
                                            <div class="flex items-start gap-3 p-4 rounded-lg <?php echo $notification['read'] ? 'bg-gray-50' : 'bg-blue-50'; ?> hover:bg-gray-100 transition notification-item"
                                                 data-id="<?php echo $notification['db_id']; ?>">
                                                <div class="w-10 h-10 rounded-lg <?php echo $notification['read'] ? 'bg-gray-100' : 'bg-blue-100'; ?> flex items-center justify-center flex-shrink-0">
                                                    <?php if ($notification['type'] === 'success'): ?>
                                                        <i class='bx bx-check-circle <?php echo $notification['read'] ? 'text-gray-500' : 'text-green-500'; ?>'></i>
                                                    <?php elseif ($notification['type'] === 'warning'): ?>
                                                        <i class='bx bx-error <?php echo $notification['read'] ? 'text-gray-500' : 'text-yellow-500'; ?>'></i>
                                                    <?php elseif ($notification['type'] === 'info'): ?>
                                                        <i class='bx bx-info-circle <?php echo $notification['read'] ? 'text-gray-500' : 'text-blue-500'; ?>'></i>
                                                    <?php else: ?>
                                                        <i class='bx bx-bell <?php echo $notification['read'] ? 'text-gray-500' : 'text-blue-500'; ?>'></i>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="flex-1">
                                                    <div class="flex justify-between items-start">
                                                        <div class="font-medium text-gray-800 text-sm"><?php echo htmlspecialchars($notification['title']); ?></div>
                                                        <?php if (!$notification['read']): ?>
                                                            <span class="w-2 h-2 rounded-full bg-blue-500 mt-1 flex-shrink-0"></span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="text-xs text-gray-600 mt-1"><?php echo htmlspecialchars($notification['message']); ?></div>
                                                    <div class="text-xs text-gray-400 mt-2"><?php echo $notification['time']; ?></div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <div class="text-center py-8 text-gray-500">
                                            <i class='bx bx-bell-off text-3xl mb-2 text-gray-300'></i>
                                            <div>No notifications</div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </main>
    </div>

    <!-- Notification Modal -->
    <div id="notification-modal" class="modal">
        <div class="modal-content">
            <div class="modal-actions">
                <?php if ($unreadCount > 0): ?>
                    <button id="modal-mark-all-read" 
                            class="px-4 py-2 bg-brand-primary text-white rounded-lg hover:bg-brand-primary-hover transition text-sm font-medium">
                        <i class='bx bx-check-double mr-2'></i>
                        Mark All as Read (<?php echo $unreadCount; ?>)
                    </button>
                <?php endif; ?>
                <button class="close-modal text-gray-400 hover:text-gray-600 text-2xl ml-4">&times;</button>
            </div>
            <div id="notification-modal-list" class="space-y-4 max-h-[60vh] overflow-y-auto custom-scrollbar">
                <?php if (count($notifications) > 0): ?>
                    <?php foreach ($notifications as $notification): ?>
                        <div class="flex items-start gap-3 p-4 rounded-lg <?php echo $notification['read'] ? 'bg-gray-50' : 'bg-blue-50'; ?> hover:bg-gray-100 transition notification-item"
                             data-id="<?php echo $notification['db_id']; ?>">
                            <div class="w-10 h-10 rounded-lg <?php echo $notification['read'] ? 'bg-gray-100' : 'bg-blue-100'; ?> flex items-center justify-center flex-shrink-0">
                                <?php if ($notification['type'] === 'success'): ?>
                                    <i class='bx bx-check-circle <?php echo $notification['read'] ? 'text-gray-500' : 'text-green-500'; ?>'></i>
                                <?php elseif ($notification['type'] === 'warning'): ?>
                                    <i class='bx bx-error <?php echo $notification['read'] ? 'text-gray-500' : 'text-yellow-500'; ?>'></i>
                                <?php elseif ($notification['type'] === 'info'): ?>
                                    <i class='bx bx-info-circle <?php echo $notification['read'] ? 'text-gray-500' : 'text-blue-500'; ?>'></i>
                                <?php else: ?>
                                    <i class='bx bx-bell <?php echo $notification['read'] ? 'text-gray-500' : 'text-blue-500'; ?>'></i>
                                <?php endif; ?>
                            </div>
                            <div class="flex-1">
                                <div class="flex justify-between items-start">
                                    <div class="font-medium text-gray-800"><?php echo htmlspecialchars($notification['title']); ?></div>
                                    <?php if (!$notification['read']): ?>
                                        <span class="w-2 h-2 rounded-full bg-blue-500 mt-1 flex-shrink-0"></span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-sm text-gray-600 mt-1"><?php echo htmlspecialchars($notification['message']); ?></div>
                                <div class="text-xs text-gray-400 mt-2"><?php echo $notification['time']; ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="text-center py-8 text-gray-500">
                        <i class='bx bx-bell-off text-3xl mb-2 text-gray-300'></i>
                        <div>No notifications</div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Real-time Clock
        function updateClock() {
            const now = new Date();
            const hours = now.getHours();
            const minutes = now.getMinutes().toString().padStart(2, '0');
            const seconds = now.getSeconds().toString().padStart(2, '0');
            const ampm = hours >= 12 ? 'PM' : 'AM';
            const displayHours = hours % 12 || 12;
            
            const timeString = `${displayHours}:${minutes}:${seconds} ${ampm}`;
            const clockElement = document.getElementById('real-time-clock');
            if (clockElement) {
                clockElement.textContent = timeString;
            }
        }
        setInterval(updateClock, 1000);
        updateClock();

        // Initialize common features
        initializeCommonFeatures();
        
        // Initialize all amounts as hidden
        const amountSpans = document.querySelectorAll('.amount-value');
        amountSpans.forEach(span => {
            if (!span.classList.contains('hidden-amount')) {
                span.textContent = '••••••••';
                span.classList.add('hidden-amount');
            }
        });

        // Setup notification click handlers
        setupNotificationClickHandlers();
        
        // Initialize charts if on dashboard view
        <?php if (!$show_all_transactions): ?>
        initializeCharts();
        <?php endif; ?>
        
        // Table visibility toggle for all transactions view
        <?php if ($show_all_transactions): ?>
        const allTransactionsToggle = document.getElementById('all-transactions-visibility-toggle');
        if (allTransactionsToggle) {
            allTransactionsToggle.addEventListener('click', function() {
                const icon = this.querySelector('i');
                const amountCells = document.querySelectorAll('#all-transactions-table-body .transaction-amount');
                
                if (amountCells.length > 0) {
                    const isHidden = amountCells[0].classList.contains('hidden-amount');
                    
                    amountCells.forEach(cell => {
                        if (isHidden) {
                            const actualValue = cell.getAttribute('data-value');
                            cell.textContent = actualValue;
                            cell.classList.remove('hidden-amount');
                        } else {
                            cell.textContent = '••••••••';
                            cell.classList.add('hidden-amount');
                        }
                    });
                    
                    if (isHidden) {
                        icon.classList.remove('fa-eye-slash');
                        icon.classList.add('fa-eye');
                        this.title = "Hide Amounts";
                    } else {
                        icon.classList.remove('fa-eye');
                        icon.classList.add('fa-eye-slash');
                        this.title = "Show Amounts";
                    }
                }
            });
        }
        
        // Print button
        const printBtn = document.getElementById('print-transactions');
        if (printBtn) {
            printBtn.addEventListener('click', function() {
                window.print();
            });
        }
        <?php endif; ?>

        // Mark all as read button functionality
        const markAllReadBtn = document.getElementById('mark-all-read');
        if (markAllReadBtn) {
            markAllReadBtn.addEventListener('click', async function(e) {
                e.preventDefault();
                
                // Show loading state
                const originalText = this.innerHTML;
                this.innerHTML = '<i class="bx bx-loader-alt bx-spin"></i> Marking...';
                this.disabled = true;
                
                try {
                    await fetch('', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: 'action=mark_all_read'
                    });
                } catch (error) {
                    console.error('Error marking notifications as read:', error);
                } finally {
                    // Always reload the page
                    location.reload();
                }
            });
        }

        // Modal mark all as read
        const modalMarkAllRead = document.getElementById('modal-mark-all-read');
        if (modalMarkAllRead) {
            modalMarkAllRead.addEventListener('click', async function(e) {
                e.preventDefault();
                
                const originalText = this.innerHTML;
                this.innerHTML = '<i class="bx bx-loader-alt bx-spin"></i> Marking...';
                this.disabled = true;
                
                try {
                    await fetch('', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: 'action=mark_all_read'
                    });
                } catch (error) {
                    console.error('Error marking notifications as read:', error);
                } finally {
                    location.reload();
                }
            });
        }

        // View transaction buttons
        document.querySelectorAll('.view-transaction-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const id = this.getAttribute('data-id');
                const type = this.getAttribute('data-type');
                viewTransactionDetails(id, type);
            });
        });

        // View all notifications button
        const viewAllNotificationsBtn = document.getElementById('view-all-notifications');
        const notificationModal = document.getElementById('notification-modal');
        const closeModalBtns = document.querySelectorAll('.close-modal');
        
        if (viewAllNotificationsBtn && notificationModal) {
            viewAllNotificationsBtn.addEventListener('click', function() {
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
        
        window.addEventListener('click', function(e) {
            if (e.target.classList.contains('modal')) {
                e.target.style.display = 'none';
                document.body.style.overflow = 'auto';
            }
        });

        // Initialize visibility toggles for stat cards
        <?php if (!$show_all_transactions): ?>
        initializeVisibilityToggles();
        <?php endif; ?>
    });

    // Mark individual notification as read
    function setupNotificationClickHandlers() {
        const notificationItems = document.querySelectorAll('.notification-item');
        
        notificationItems.forEach(item => {
            item.addEventListener('click', async function(e) {
                // Don't trigger if clicking on button inside notification
                if (e.target.closest('button')) return;
                
                const notificationId = this.dataset.id;
                const isUnread = this.querySelector('span.w-2.h-2.rounded-full.bg-blue-500');
                
                if (isUnread) {
                    try {
                        await fetch('', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded',
                            },
                            body: 'action=mark_notification_read&notification_id=' + notificationId
                        });
                    } catch (error) {
                        console.error('Error marking notification as read:', error);
                    } finally {
                        // Reload the page
                        location.reload();
                    }
                }
            });
        });
    }

    function toggleAmountVisibility(button) {
        const amountSpan = button.parentElement.querySelector('.amount-value');
        const icon = button.querySelector('i');
        
        if (amountSpan.classList.contains('hidden-amount')) {
            const actualAmount = amountSpan.getAttribute('data-value');
            amountSpan.textContent = actualAmount;
            amountSpan.classList.remove('hidden-amount');
            icon.classList.remove('fa-eye-slash');
            icon.classList.add('fa-eye');
        } else {
            amountSpan.textContent = '••••••••';
            amountSpan.classList.add('hidden-amount');
            icon.classList.remove('fa-eye');
            icon.classList.add('fa-eye-slash');
        }
    }

    function viewTransactionDetails(id, type) {
        let redirectUrl = '';
        
        switch(type) {
            case 'Disbursement':
                redirectUrl = 'disbursement_request.php?id=' + id;
                break;
            case 'Payment':
                redirectUrl = 'invoices.php?id=' + id;
                break;
            default:
                redirectUrl = 'dashboard8.php';
                break;
        }
        
        window.location.href = redirectUrl;
    }

    function initializeCharts() {
        // Income vs Expenses Chart
        const incomeExpenseCtx = document.getElementById('incomeExpenseChart');
        if (incomeExpenseCtx) {
            const chartData = <?php echo json_encode($chart_data); ?>;
            
            new Chart(incomeExpenseCtx, {
                type: 'bar',
                data: {
                    labels: chartData.labels,
                    datasets: [
                        {
                            label: 'Income',
                            data: chartData.income,
                            backgroundColor: '#059669',
                            borderRadius: 6,
                        },
                        {
                            label: 'Expenses',
                            data: chartData.expense,
                            backgroundColor: '#34D399',
                            borderRadius: 6,
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: { 
                                drawBorder: false,
                                color: 'rgba(0,0,0,0.05)'
                            },
                            ticks: { 
                                callback: function(value) { 
                                    return '₱' + (value/1000).toFixed(0) + 'K'; 
                                }
                            }
                        },
                        x: { 
                            grid: { display: false }
                        }
                    },
                    plugins: { 
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: 'white',
                            titleColor: '#1F2937',
                            bodyColor: '#4B5563',
                            borderColor: '#D1FAE5',
                            borderWidth: 1,
                            padding: 12,
                            boxPadding: 6,
                            callbacks: {
                                label: function(context) {
                                    return '₱' + context.parsed.y.toLocaleString();
                                }
                            }
                        }
                    }
                }
            });
        }
        
        // Budget Distribution Chart
        const budgetCtx = document.getElementById('budgetChart');
        if (budgetCtx) {
            const budgetData = <?php echo json_encode($budget_data); ?>;
            
            new Chart(budgetCtx, {
                type: 'doughnut',
                data: {
                    labels: budgetData.labels,
                    datasets: [{
                        data: budgetData.data,
                        backgroundColor: budgetData.colors,
                        borderWidth: 0,
                        hoverOffset: 12
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '75%',
                    plugins: {
                        legend: {
                            position: 'right',
                            labels: {
                                boxWidth: 12,
                                padding: 15,
                                usePointStyle: true,
                                pointStyle: 'circle',
                                font: { size: 12 }
                            }
                        },
                        tooltip: {
                            backgroundColor: 'white',
                            titleColor: '#1F2937',
                            bodyColor: '#4B5563',
                            borderColor: '#D1FAE5',
                            borderWidth: 1,
                            padding: 12,
                            boxPadding: 6,
                            callbacks: {
                                label: function(context) {
                                    let label = context.label || '';
                                    if (label) {
                                        label += ': ';
                                    }
                                    if (context.parsed !== null) {
                                        label += '₱' + context.parsed.toLocaleString();
                                    }
                                    return label;
                                }
                            }
                        }
                    }
                }
            });
        }
        
        // Refresh button
        const refreshBtn = document.getElementById('refresh-budget-chart');
        if (refreshBtn) {
            refreshBtn.addEventListener('click', function() {
                location.reload();
            });
        }
    }

    function initializeVisibilityToggles() {
        // Stat card toggles
        const statToggles = document.querySelectorAll('.stat-toggle');
        statToggles.forEach(toggle => {
            toggle.addEventListener('click', function(e) {
                e.stopPropagation();
                e.preventDefault();
                
                const statType = this.getAttribute('data-stat');
                const statValue = document.querySelector(`.stat-value[data-stat="${statType}"]`);
                
                if (statValue) {
                    if (statValue.classList.contains('hidden-amount')) {
                        const actualValue = statValue.getAttribute('data-value');
                        statValue.textContent = actualValue;
                        statValue.classList.remove('hidden-amount');
                        this.querySelector('i').classList.remove('fa-eye-slash');
                        this.querySelector('i').classList.add('fa-eye');
                    } else {
                        statValue.textContent = '••••••••';
                        statValue.classList.add('hidden-amount');
                        this.querySelector('i').classList.remove('fa-eye');
                        this.querySelector('i').classList.add('fa-eye-slash');
                    }
                }
            });
        });
        
        // Transactions visibility toggle
        const transactionsToggle = document.getElementById('transactions-visibility-toggle');
        if (transactionsToggle) {
            transactionsToggle.addEventListener('click', function() {
                const icon = this.querySelector('i');
                const amountCells = document.querySelectorAll('#transactions-table-body .transaction-amount');
                
                if (amountCells.length > 0) {
                    const isHidden = amountCells[0].classList.contains('hidden-amount');
                    
                    amountCells.forEach(cell => {
                        if (isHidden) {
                            const actualValue = cell.getAttribute('data-value');
                            cell.textContent = actualValue;
                            cell.classList.remove('hidden-amount');
                        } else {
                            cell.textContent = '••••••••';
                            cell.classList.add('hidden-amount');
                        }
                    });
                    
                    if (isHidden) {
                        icon.classList.remove('fa-eye-slash');
                        icon.classList.add('fa-eye');
                        this.title = "Hide Amounts";
                    } else {
                        icon.classList.remove('fa-eye');
                        icon.classList.add('fa-eye-slash');
                        this.title = "Show Amounts";
                    }
                }
            });
        }
        
        // Due dates visibility toggle
        const dueDatesToggle = document.getElementById('due-dates-visibility-toggle');
        if (dueDatesToggle) {
            dueDatesToggle.addEventListener('click', function() {
                const icon = this.querySelector('i');
                const amountElements = document.querySelectorAll('#due-dates-list .amount-value');
                
                if (amountElements.length > 0) {
                    const isHidden = amountElements[0].classList.contains('hidden-amount');
                    
                    amountElements.forEach(element => {
                        if (isHidden) {
                            const actualValue = element.getAttribute('data-value');
                            element.textContent = actualValue;
                            element.classList.remove('hidden-amount');
                        } else {
                            element.textContent = '••••••••';
                            element.classList.add('hidden-amount');
                        }
                    });
                    
                    if (isHidden) {
                        icon.classList.remove('fa-eye-slash');
                        icon.classList.add('fa-eye');
                        this.title = "Hide Amounts";
                    } else {
                        icon.classList.remove('fa-eye');
                        icon.classList.add('fa-eye-slash');
                        this.title = "Show Amounts";
                    }
                }
            });
        }
        
        // Main visibility toggle
        const visibilityToggle = document.getElementById('visibility-toggle');
        if (visibilityToggle) {
            visibilityToggle.addEventListener('click', function() {
                const icon = this.querySelector('i');
                const isHidden = icon.classList.contains('fa-eye-slash');
                
                // Toggle all stat values
                document.querySelectorAll('.stat-value').forEach(el => {
                    if (isHidden) {
                        const actualValue = el.getAttribute('data-value');
                        el.textContent = actualValue;
                        el.classList.remove('hidden-amount');
                    } else {
                        el.textContent = '••••••••';
                        el.classList.add('hidden-amount');
                    }
                });
                
                // Toggle stat toggle icons
                document.querySelectorAll('.stat-toggle i').forEach(statIcon => {
                    if (isHidden) {
                        statIcon.classList.remove('fa-eye-slash');
                        statIcon.classList.add('fa-eye');
                    } else {
                        statIcon.classList.remove('fa-eye');
                        statIcon.classList.add('fa-eye-slash');
                    }
                });
                
                // Toggle transaction amounts
                document.querySelectorAll('#transactions-table-body .transaction-amount').forEach(el => {
                    if (isHidden) {
                        const actualValue = el.getAttribute('data-value');
                        el.textContent = actualValue;
                        el.classList.remove('hidden-amount');
                    } else {
                        el.textContent = '••••••••';
                        el.classList.add('hidden-amount');
                    }
                });
                
                // Toggle due date amounts
                document.querySelectorAll('#due-dates-list .amount-value').forEach(el => {
                    if (isHidden) {
                        const actualValue = el.getAttribute('data-value');
                        el.textContent = actualValue;
                        el.classList.remove('hidden-amount');
                    } else {
                        el.textContent = '••••••••';
                        el.classList.add('hidden-amount');
                    }
                });
                
                // Update main toggle icon
                if (isHidden) {
                    icon.classList.remove('fa-eye-slash');
                    icon.classList.add('fa-eye');
                    this.title = "Hide All Amounts";
                } else {
                    icon.classList.remove('fa-eye');
                    icon.classList.add('fa-eye-slash');
                    this.title = "Show All Amounts";
                }
            });
        }
    }

    function initializeCommonFeatures() {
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
        
        // Notifications dropdown
        const notificationsBtn = document.getElementById('notifications-btn');
        const notificationsPanel = document.getElementById('notifications-panel');
        
        if (notificationsBtn && notificationsPanel) {
            notificationsBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                notificationsPanel.classList.toggle('active');
                
                document.querySelectorAll('.dropdown-panel').forEach(otherPanel => {
                    if (otherPanel !== notificationsPanel && otherPanel.classList.contains('active')) {
                        otherPanel.classList.remove('active');
                    }
                });
            });
            
            document.addEventListener('click', (e) => {
                if (notificationsPanel.classList.contains('active') && 
                    !notificationsPanel.contains(e.target) && 
                    !notificationsBtn.contains(e.target)) {
                    notificationsPanel.classList.remove('active');
                }
            });
        }
        
        // User menu dropdown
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
        
        // Logout functionality
        const logoutBtn = document.getElementById('dropdown-logout-btn');
        if (logoutBtn) {
            logoutBtn.addEventListener('click', function(e) {
                e.preventDefault();
                if (confirm('Are you sure you want to logout?')) {
                    window.location.href = '?logout=true';
                }
            });
        }
    }
    </script>
</body>
</html>