<?php
declare(strict_types=1);
require_once 'security_guard.php';
require_once __DIR__ . '/database.php';

// Enable error reporting
ini_set('display_errors', "1");
ini_set('display_startup_errors', "1");
error_reporting(E_ALL);

// Check if user is logged in
if (empty($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$user_id = (int)$_SESSION['user_id'];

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

// Initialize empty arrays for data
$receipts = [];
$payments = [];
$customers = [];

// Function to get notifications
function getNotifications(PDO $db, int $user_id): array {
    try {
        $stmt = $db->prepare("
            SELECT * FROM notifications 
            WHERE (user_id = ? OR user_id IS NULL) 
            AND (is_read = 0 OR is_read IS NULL)
            ORDER BY created_at DESC 
            LIMIT 10
        ");
        $stmt->execute([$user_id]);
        return $stmt->fetchAll();
    } catch (Exception $e) {
        error_log("Notifications error: " . $e->getMessage());
        return [];
    }
}

// Fetch notifications
$notifications = getNotifications($db, $user_id);
$unread_notifications = array_filter($notifications, fn($n) => empty($n['is_read']));

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        if ($_POST['action'] === 'generate_receipt') {
            // Validate required fields
            $required = ['payment_id'];
            foreach ($required as $field) {
                if (empty($_POST[$field])) {
                    throw new Exception("Missing required field: $field");
                }
            }
            
            // Get payment details
            $payment_stmt = $db->prepare("
                SELECT p.*, c.name as contact_name, c.email, c.phone
                FROM payments p 
                LEFT JOIN business_contacts c ON p.contact_id = c.id 
                WHERE p.id = ?
            ");
            $payment_stmt->execute([$_POST['payment_id']]);
            $payment = $payment_stmt->fetch();
            
            if (!$payment) {
                throw new Exception("Payment not found");
            }
            
            // Generate receipt number
            $receipt_number = "RCP-" . date('Ymd') . "-" . str_pad((string)$payment['id'], 4, '0', STR_PAD_LEFT);
            
            // Check if receipts table exists, if not create it
            try {
                $check_table = $db->query("SELECT 1 FROM receipts LIMIT 1");
            } catch (Exception $e) {
                // Create receipts table if it doesn't exist
                $create_table = $db->exec("
                    CREATE TABLE receipts (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        receipt_number VARCHAR(50) NOT NULL UNIQUE,
                        payment_id INT NOT NULL,
                        contact_id INT NOT NULL,
                        receipt_date DATE NOT NULL,
                        amount DECIMAL(10,2) NOT NULL,
                        payment_method VARCHAR(50) NOT NULL,
                        reference_number VARCHAR(100),
                        notes TEXT,
                        created_by INT NOT NULL,
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                    )
                ");
            }
            
            // Insert receipt into database
            $stmt = $db->prepare("
                INSERT INTO receipts (receipt_number, payment_id, contact_id, receipt_date, amount, 
                                     payment_method, reference_number, notes, created_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            $receipt_date = $_POST['receipt_date'] ?? date('Y-m-d');
            $notes = $_POST['notes'] ?? '';
            
            $stmt->execute([
                $receipt_number,
                $_POST['payment_id'],
                $payment['contact_id'],
                $receipt_date,
                $payment['amount'],
                $payment['payment_method'],
                $payment['reference_number'] ?? null,
                $notes,
                $user_id
            ]);
            
            $receipt_id = $db->lastInsertId();
            
            // Create notification for receipt generation
            $notification = $db->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
            $notification->execute([
                $user_id,
                "Receipt generated for " . ($payment['contact_name'] ?? 'customer') . " - ₱" . number_format((float)$payment['amount'], 2) . " (Receipt: " . $receipt_number . ")"
            ]);
            
            $_SESSION['success_message'] = "Receipt generated successfully!";
            $_SESSION['generated_receipt_id'] = $receipt_id;
            
        } elseif ($_POST['action'] === 'delete_receipt') {
            // Delete receipt logic
            $receipt_id = $_POST['receipt_id'];
            
            // Get receipt details for confirmation message
            $getReceipt = $db->prepare("
                SELECT r.receipt_number, c.name as contact_name, r.amount
                FROM receipts r 
                JOIN business_contacts c ON r.contact_id = c.id 
                WHERE r.id = ?
            ");
            $getReceipt->execute([$receipt_id]);
            $receipt = $getReceipt->fetch();
            
            if ($receipt) {
                // Delete the receipt
                $delete_stmt = $db->prepare("DELETE FROM receipts WHERE id = ?");
                $delete_stmt->execute([$receipt_id]);
                
                // Create notification for receipt deletion
                $notification = $db->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
                $notification->execute([
                    $user_id,
                    "Receipt " . $receipt['receipt_number'] . " for " . $receipt['contact_name'] . " has been deleted"
                ]);
                
                $_SESSION['success_message'] = "Receipt " . $receipt['receipt_number'] . " has been deleted successfully!";
            } else {
                $_SESSION['error_message'] = "Receipt not found";
            }
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = "Error: " . $e->getMessage();
    }
    
    header("Location: receipt_generation.php");
    exit;
}

// Handle receipt print
if (isset($_GET['print']) && is_numeric($_GET['print'])) {
    $receipt_id = (int)$_GET['print'];
    
    try {
        // Get receipt details
        $receipt_stmt = $db->prepare("
            SELECT r.*, c.name as contact_name, c.email, c.phone, 
                   p.payment_date
            FROM receipts r 
            JOIN payments p ON r.payment_id = p.id 
            JOIN business_contacts c ON r.contact_id = c.id 
            WHERE r.id = ?
        ");
        $receipt_stmt->execute([$receipt_id]);
        $receipt = $receipt_stmt->fetch();
        
        if ($receipt) {
            // HTML receipt for printing
            echo '<!DOCTYPE html>
            <html>
            <head>
                <title>Receipt ' . $receipt['receipt_number'] . '</title>
                <style>
                    body { font-family: Arial, sans-serif; margin: 40px; }
                    .header { text-align: center; margin-bottom: 30px; border-bottom: 2px solid #333; padding-bottom: 20px; }
                    .section { margin-bottom: 20px; }
                    .label { font-weight: bold; }
                    table { width: 100%; border-collapse: collapse; margin: 20px 0; }
                    th, td { border: 1px solid #ddd; padding: 12px; text-align: left; }
                    th { background-color: #f5f5f5; }
                    .total { font-weight: bold; font-size: 18px; margin-top: 20px; }
                    .footer { margin-top: 40px; text-align: center; color: #666; }
                    @media print {
                        body { margin: 20px; }
                        .no-print { display: none; }
                    }
                </style>
            </head>
            <body>
                <div class="header">
                    <h1>PAYMENT RECEIPT</h1>
                    <div style="font-size: 18px; font-weight: bold;">Receipt No: ' . $receipt['receipt_number'] . '</div>
                </div>

                <div class="section">
                    <div><span class="label">Date:</span> ' . date('F j, Y', strtotime($receipt['receipt_date'])) . '</div>
                </div>

                <div class="section">
                    <div class="label">Received From:</div>
                    <div>' . htmlspecialchars($receipt['contact_name']) . '</div>
                    <div>' . htmlspecialchars($receipt['email'] ?? '') . '</div>
                    <div>' . htmlspecialchars($receipt['phone'] ?? '') . '</div>
                </div>
                            
                <table>
                    <thead>
                        <tr>
                            <th>Description</th>
                            <th>Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Payment Receipt</td>
                            <td>₱' . number_format((float)$receipt['amount'], 2) . '</td>
                        </tr>
                    </tbody>
                </table>
                
                <div class="section">
                    <div class="total">Total Amount: ₱' . number_format((float)$receipt['amount'], 2) . '</div>
                    <div><span class="label">Payment Method:</span> ' . $receipt['payment_method'] . '</div>
                    <div><span class="label">OR No:</span> ' . ($receipt['reference_number'] ?? 'N/A') . '</div>
                </div>';
            
            if (!empty($receipt['notes'])) {
                echo '<div class="section">
                    <div class="label">Notes:</div>
                    <div>' . htmlspecialchars($receipt['notes']) . '</div>
                </div>';
            }
            
            echo '
                <div class="footer">
                    <p>Thank you for your payment!</p>
                    <p>Generated on ' . date('F j, Y g:i A') . '</p>
                </div>
                <div class="no-print" style="text-align: center; margin-top: 20px;">
                    <button onclick="window.print()" style="padding: 10px 20px; background: #2f855A; color: white; border: none; border-radius: 5px; cursor: pointer;">Print Receipt</button>
                    <button onclick="window.close()" style="padding: 10px 20px; background: #6b7280; color: white; border: none; border-radius: 5px; cursor: pointer; margin-left: 10px;">Close</button>
                </div>
                <script>
                    window.onload = function() {
                        window.print();
                    };
                </script>
            </body>
            </html>';
            exit;
        } else {
            $_SESSION['error_message'] = "Receipt not found";
            header("Location: receipt_generation.php");
            exit;
        }
    } catch (Exception $e) {
        error_log("Receipt print error: " . $e->getMessage());
        $_SESSION['error_message'] = "Error generating receipt: " . $e->getMessage();
        header("Location: receipt_generation.php");
        exit;
    }
}

// Handle GET actions
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action'])) {
    try {
        if ($_GET['action'] === 'mark_notification_read' && isset($_GET['notification_id'])) {
            $notification_id = (int)$_GET['notification_id'];
            $updateNotification = $db->prepare("UPDATE notifications SET is_read = 1 WHERE id = ?");
            $updateNotification->execute([$notification_id]);
            header("Location: receipt_generation.php");
            exit;
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = "Error: " . $e->getMessage();
        header("Location: receipt_generation.php");
        exit;
    }
}

// Get messages
$success_message = $_SESSION['success_message'] ?? '';
$error_message = $_SESSION['error_message'] ?? '';
$generated_receipt_id = $_SESSION['generated_receipt_id'] ?? null;
unset($_SESSION['success_message'], $_SESSION['error_message'], $_SESSION['generated_receipt_id']);

// Fetch data from database
try {
    // Check if receipts table exists
    try {
        $receipts_stmt = $db->query("
            SELECT r.*, c.name as contact_name, p.payment_date
            FROM receipts r 
            JOIN payments p ON r.payment_id = p.id 
            JOIN business_contacts c ON r.contact_id = c.id 
            ORDER BY r.receipt_date DESC, r.id DESC
        ");
        $receipts = $receipts_stmt->fetchAll();
    } catch (Exception $e) {
        // If receipts table doesn't exist, use empty array
        $receipts = [];
    }
    
    // Fetch completed payments without receipts
    try {
        // First check if receipts table exists
        $check_receipts = $db->query("SHOW TABLES LIKE 'receipts'");
        $receipts_table_exists = $check_receipts->rowCount() > 0;
        
        if ($receipts_table_exists) {
            $payments_stmt = $db->query("
                SELECT p.*, c.name as contact_name
                FROM payments p 
                LEFT JOIN business_contacts c ON p.contact_id = c.id 
                WHERE p.status = 'Completed' 
                AND NOT EXISTS (
                    SELECT 1 FROM receipts r WHERE r.payment_id = p.id
                )
                ORDER BY p.payment_date DESC
            ");
        } else {
            // If receipts table doesn't exist, get all completed payments
            $payments_stmt = $db->query("
                SELECT p.*, c.name as contact_name
                FROM payments p 
                LEFT JOIN business_contacts c ON p.contact_id = c.id 
                WHERE p.status = 'Completed'
                ORDER BY p.payment_date DESC
            ");
        }
        $payments = $payments_stmt->fetchAll();
    } catch (Exception $e) {
        error_log("Payments fetch error: " . $e->getMessage());
        $payments = [];
    }
    
    // Fetch customers
    try {
        $customers_stmt = $db->query("SELECT id, name FROM business_contacts WHERE type = 'Customer' AND status = 'Active' ORDER BY name");
        $customers = $customers_stmt->fetchAll();
    } catch (Exception $e) {
        error_log("Customers fetch error: " . $e->getMessage());
        $customers = [];
    }
    
} catch (Exception $e) {
    error_log("Data fetch error: " . $e->getMessage());
    // Use empty arrays if database fetch fails
    $receipts = [];
    $payments = [];
    $customers = [];
}

// Handle logout
if (isset($_GET['logout']) && $_GET['logout'] === 'true') {
    $_SESSION = [];
    session_destroy();
    header("Location: index.php");
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no" />
    <title>Receipt Generation - Financial Dashboard</title>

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
    
    <style>
        * {
            box-sizing: border-box;
        }
        
        html, body {
            font-size: 16px;
            overflow-x: hidden;
        }
        
        /* Fix for iOS zoom */
        input, select, textarea {
            font-size: 16px !important;
        }
        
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
        
        /* --- UPDATED HIDDEN AMOUNT STYLE (No Gray Background) --- */
        .hidden-amount, .hidden-stat {
            letter-spacing: 2px;
            font-family: monospace;
            user-select: none;
            color: #9CA3AF; /* Gray text color for dots */
            font-weight: bold;
        }
        /* -------------------------------------------------------- */
        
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
        
        .status-completed { background-color: #D1FAE5; color: #059669; }
        .status-processing { background-color: #FEF3C7; color: #D97706; }
        .status-pending { background-color: #FEF3C7; color: #D97706; }
        .status-cancelled { background-color: #FEE2E2; color: #DC2626; }
        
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
        
        /* Better scaling for laptop screens */
        @media (min-width: 768px) and (max-width: 1440px) {
            .dashboard-container {
                zoom: 0.95;
            }
            .stat-card {
                zoom: 1;
            }
        }
        
        /* Mobile specific fixes */
        @media (max-width: 768px) {
            html {
                font-size: 14px;
            }
            .modal-content {
                width: 95%;
                margin: 10% auto;
                padding: 1rem;
            }
        }
    </style>
</head>
<body class="bg-brand-background-main min-h-screen dashboard-container">

    <!-- Overlay (mobile) -->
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

        <!-- Sidebar content - Optimized for laptop screens -->
        <div class="px-4 py-4 overflow-y-auto h-[calc(100vh-4rem)] max-h-[calc(100vh-4rem)] custom-scrollbar">
            <!-- Added wrapper div for better control -->
            <div class="space-y-4">
                <div class="text-xs font-bold text-gray-400 tracking-wider px-2">MAIN MENU</div>

                <a href="dashboard8.php"
                    class="flex items-center justify-between px-4 py-3 rounded-xl text-gray-700 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1 active:translate-x-0 active:scale-[0.99] font-semibold">
                    <span class="flex items-center gap-3">
                        <span class="inline-flex w-8 h-8 rounded-lg bg-emerald-50 items-center justify-center">
                            <i class='bx bx-home text-brand-primary text-sm'></i>
                        </span>
                        Financial Dashboard
                    </span>
                </a>

                <!-- All dropdown sections with optimized spacing -->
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
                                   bg-emerald-50 text-brand-primary border border-emerald-100
                                   transition-all duration-200 hover:translate-x-1 active:translate-x-0 active:scale-[0.99] font-semibold text-sm">
                            <span class="flex items-center gap-3">
                                <span class="inline-flex w-8 h-8 rounded-lg bg-emerald-100 items-center justify-center">
                                    <i class='bx bx-collection text-emerald-600 text-sm'></i>
                                </span>
                                Collection
                            </span>
                            <svg id="collection-arrow" class="w-4 h-4 text-emerald-400 transition-transform duration-300 rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                            </svg>
                        </button>
                        <div id="collection-submenu" class="submenu mt-1 active">
                            <div class="pl-4 pr-2 py-1.5 space-y-1 border-l-2 border-emerald-200 ml-5">
                                <a href="payment_entry_collection.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Payment Entry</a>
                                <a href="receipt_generation.php" class="block px-3 py-1.5 rounded-lg text-xs bg-emerald-50 text-brand-primary font-medium border border-emerald-100 hover:bg-emerald-100 hover:border-emerald-200 transition-all duration-200 hover:translate-x-1">
                                    <span class="flex items-center justify-between">
                                        Receipt Generation
                                        <span class="inline-flex w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                                    </span>
                                </a>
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

                <!-- Footer - Moved to bottom but within container -->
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

            <div class="flex items-center gap-3 flex-1 min-w-0">
                <button id="mobile-menu-btn"
                    class="md:hidden w-10 h-10 rounded-xl hover:bg-gray-100 active:bg-gray-200 transition flex items-center justify-center flex-shrink-0">
                    ☰
                </button>
                <div class="min-w-0">
                    <h1 class="text-base sm:text-lg font-bold text-gray-800 truncate">
                        Receipt Generation
                    </h1>
                    <p class="text-xs text-gray-500 truncate">
                        Generate and manage payment receipts
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2 sm:gap-3 lg:gap-4 flex-shrink-0">
                <!-- Real-time Clock - Hide on mobile, show on tablet+ -->
                <span id="real-time-clock"
                    class="hidden sm:inline-flex text-xs font-bold text-gray-700 bg-gray-50 px-3 py-2 rounded-lg border border-gray-200 whitespace-nowrap">
                    --:--:--
                </span>

                <!-- Visibility Toggle -->
                <button id="visibility-toggle" class="w-10 h-10 rounded-xl hover:bg-gray-100 active:bg-gray-200 transition flex items-center justify-center relative flex-shrink-0"
                        title="Toggle Amount Visibility">
                    <i class="fa-solid fa-eye-slash text-gray-600 text-sm"></i>
                </button>

                <!-- Notification Button (ADDED) -->
                <button id="notification-btn" class="w-10 h-10 rounded-xl hover:bg-gray-100 active:bg-gray-200 transition flex items-center justify-center relative flex-shrink-0">
                    <i class="fa-solid fa-bell text-gray-600 text-sm"></i>
                    <?php if(count($unread_notifications) > 0): ?>
                        <span class="notification-badge"></span>
                    <?php endif; ?>
                </button>

                <div class="h-8 w-px bg-gray-200 hidden sm:block"></div>

                <!-- User Profile Dropdown -->
                <div class="relative">
                    <button id="user-menu-button"
                        class="flex items-center gap-2 focus:outline-none group rounded-xl px-2 py-2
                               hover:bg-gray-100 active:bg-gray-200 transition">
                        <div class="w-8 h-8 sm:w-9 sm:h-9 md:w-10 md:h-10 rounded-full bg-white shadow group-hover:shadow-md transition-shadow overflow-hidden flex items-center justify-center border border-gray-100 flex-shrink-0">
                            <div class="w-full h-full flex items-center justify-center font-bold text-brand-primary bg-emerald-50 text-sm sm:text-base">
                                <?php echo strtoupper(substr($user['name'], 0, 1)); ?>
                            </div>
                        </div>
                        <div class="hidden md:flex flex-col items-start text-left">
                            <span class="text-xs sm:text-sm font-bold text-gray-700 group-hover:text-brand-primary transition-colors truncate max-w-[120px]">
                                <?php echo htmlspecialchars($user['name']); ?>
                            </span>
                            <span class="text-[10px] text-gray-500 font-medium uppercase group-hover:text-brand-primary transition-colors truncate max-w-[120px]">
                                <?php echo ucfirst(htmlspecialchars($user['role'])); ?>
                            </span>
                        </div>
                        <svg class="hidden md:block w-4 h-4 text-gray-400 group-hover:text-brand-primary transition-colors flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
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
            <!-- Notification Modal (ADDED) -->
            <div id="notification-modal" class="modal">
                <div class="modal-content">
                    <div class="flex justify-between items-center mb-6">
                        <h2 class="text-xl font-bold text-gray-800">Notifications</h2>
                        <button class="close-modal text-gray-400 hover:text-gray-600 text-2xl">&times;</button>
                    </div>
                    <div id="notification-list" class="space-y-4 max-h-[60vh] overflow-y-auto">
                        <?php if (empty($notifications)): ?>
                            <div class="text-center text-gray-500 py-4">
                                <i class='bx bx-bell-off text-3xl mb-2 text-gray-300'></i>
                                <div>No new notifications</div>
                            </div>
                        <?php else: ?>
                            <?php foreach ($notifications as $notification): ?>
                                <div class="p-4 rounded-lg <?php echo empty($notification['is_read']) ? 'bg-green-50 border-l-4 border-brand-primary' : 'bg-gray-50'; ?> hover:bg-gray-100 transition">
                                    <div class="font-medium text-gray-800"><?= htmlspecialchars($notification['message'] ?? 'Notification') ?></div>
                                    <div class="flex justify-between items-center mt-2">
                                        <div class="text-sm text-gray-500"><?= date('M j, Y g:i A', strtotime($notification['created_at'])) ?></div>
                                        <?php if (empty($notification['is_read'])): ?>
                                            <a href="?action=mark_notification_read&notification_id=<?= (int)$notification['id'] ?>" class="text-xs text-blue-500 hover:text-blue-700">Mark as read</a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <div class="mt-4 text-center">
                        <button class="close-modal text-sm text-gray-500 hover:text-gray-700"></button>
                    </div>
                </div>
            </div>

            <!-- Success Messages -->
            <?php if (!empty($success_message)): ?>
                <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-6">
                    <?php echo htmlspecialchars($success_message); ?>
                </div>
            <?php endif; ?>

            <!-- Error Messages -->
            <?php if (!empty($error_message)): ?>
                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-6">
                    <?php echo htmlspecialchars($error_message); ?>
                </div>
            <?php endif; ?>

            <!-- Summary Cards -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
                <?php 
                // Calculate stats
                $total_receipts = count($receipts);
                $total_receipt_amount = array_sum(array_column($receipts, 'amount'));
                $total_payments = count($payments);
                $total_payment_amount = array_sum(array_column($payments, 'amount'));
                
                $stats = [
                    ['icon' => 'bx-receipt', 'label' => 'Total Receipts', 'value' => $total_receipts, 'color' => 'green', 'stat' => 'receipts', 'is_amount' => false],
                    ['icon' => 'bx-money', 'label' => 'Receipts Amount', 'value' => $total_receipt_amount, 'color' => 'blue', 'stat' => 'receipts_amount', 'is_amount' => true],
                    ['icon' => 'bx-credit-card', 'label' => 'Pending Receipts', 'value' => $total_payments, 'color' => 'yellow', 'stat' => 'pending', 'is_amount' => false],
                    ['icon' => 'bx-wallet', 'label' => 'Pending Amount', 'value' => $total_payment_amount, 'color' => 'purple', 'stat' => 'pending_amount', 'is_amount' => true]
                ];
                
                foreach($stats as $stat): 
                    $bgColors = [
                        'green' => 'bg-green-100',
                        'blue' => 'bg-blue-100',
                        'yellow' => 'bg-yellow-100',
                        'purple' => 'bg-purple-100'
                    ];
                    $textColors = [
                        'green' => 'text-green-600',
                        'blue' => 'text-blue-600',
                        'yellow' => 'text-yellow-600',
                        'purple' => 'text-purple-600'
                    ];
                    
                    $displayValue = $stat['is_amount'] ? '₱' . number_format($stat['value'], 2) : $stat['value'];
                    $hiddenValue = $stat['is_amount'] ? '••••••••' : '••••';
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
                                    <p class="text-2xl font-bold text-gray-800 stat-value" 
                                       data-value="<?php echo $displayValue; ?>"
                                       data-stat="<?php echo $stat['stat']; ?>"
                                       data-is-amount="<?php echo $stat['is_amount'] ? 'true' : 'false'; ?>">
                                        <?php echo $stat['is_amount'] ? $hiddenValue : $stat['value']; ?>
                                    </p>
                                </div>
                                <?php if ($stat['is_amount']): ?>
                                <button class="stat-toggle text-gray-400 hover:text-brand-primary transition"
                                        data-stat="<?php echo $stat['stat']; ?>">
                                    <i class="fa-solid fa-eye-slash"></i>
                                </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Combined View: Receipts and Available Payments -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                <!-- Recent Receipts Section -->
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="p-6 border-b border-gray-100">
                        <div class="flex justify-between items-center">
                            <div class="flex items-center gap-3">
                                <h3 class="text-lg font-bold text-gray-800">Recent Receipts</h3>
                                <span class="bg-gray-100 text-gray-600 text-xs font-medium px-2.5 py-0.5 rounded-full">
                                    <?php echo count($receipts); ?> receipts
                                </span>
                            </div>
                            <button onclick="openPrintModal(<?php echo !empty($receipts) ? $receipts[0]['id'] : 0; ?>)" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition flex items-center gap-2" <?php echo empty($receipts) ? 'disabled style="opacity:0.5; cursor:not-allowed;"' : ''; ?>>
                                <i class="fas fa-print"></i> Print Latest
                            </button>
                        </div>
                        <p class="text-sm text-gray-500 mt-1">Generated payment receipts</p>
                    </div>
                    <div class="overflow-x-auto max-h-[500px]">
                        <?php if (empty($receipts)): ?>
                            <div class="p-8 text-center text-gray-500">
                                <i class='bx bx-receipt text-3xl mb-2 text-gray-300'></i>
                                <div>No receipts found</div>
                                <div class="text-sm mt-1">Generate receipts from available payments</div>
                            </div>
                        <?php else: ?>
                            <table class="w-full">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="text-left p-4 text-sm font-medium text-gray-500">Receipt No</th>
                                        <th class="text-left p-4 text-sm font-medium text-gray-500">Date</th>
                                        <th class="text-left p-4 text-sm font-medium text-gray-500">Customer</th>
                                        <th class="text-left p-4 text-sm font-medium text-gray-500">Amount</th>
                                        <th class="text-left p-4 text-sm font-medium text-gray-500">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($receipts as $receipt): ?>
                                    <tr class="transaction-row">
                                        <td class="p-4 font-mono font-medium"><?php echo htmlspecialchars($receipt['receipt_number']); ?></td>
                                        <td class="p-4 text-gray-600"><?php echo date('M j, Y', strtotime($receipt['receipt_date'])); ?></td>
                                        <td class="p-4">
                                            <div class="font-medium"><?php echo htmlspecialchars($receipt['contact_name']); ?></div>
                                        </td>
                                        <td class="p-4 font-medium text-gray-800 receipt-amount">
                                            <span class="amount-value">₱<?php echo number_format((float)$receipt['amount'], 2); ?></span>
                                        </td>
                                        <td class="p-4">
                                            <div class="flex flex-wrap gap-2">
                                                <button onclick="openPrintModal(<?php echo $receipt['id']; ?>)" class="px-3 py-1 text-sm bg-blue-100 text-blue-700 rounded-lg hover:bg-blue-200 transition flex items-center gap-1">
                                                    <i class='bx bx-printer'></i> Print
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
                
                <!-- Available Payments Section -->
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="p-6 border-b border-gray-100">
                        <div class="flex justify-between items-center">
                            <div class="flex items-center gap-3">
                                <h3 class="text-lg font-bold text-gray-800">Available Payments</h3>
                                <span class="bg-gray-100 text-gray-600 text-xs font-medium px-2.5 py-0.5 rounded-full">
                                    <?php echo count($payments); ?> payments
                                </span>
                            </div>
                            <button id="generate-receipt-btn" class="px-4 py-2 bg-brand-primary text-white rounded-lg hover:bg-brand-primary-hover transition flex items-center gap-2">
                                <i class='bx bx-plus'></i> Generate Receipt
                            </button>
                        </div>
                        <p class="text-sm text-gray-500 mt-1">Payments ready for receipt generation</p>
                    </div>
                    <div class="overflow-x-auto max-h-[500px]">
                        <?php if (empty($payments)): ?>
                            <div class="p-8 text-center text-gray-500">
                                <i class='bx bx-check-circle text-3xl mb-2 text-gray-300'></i>
                                <div>No payments available for receipt generation</div>
                                <div class="text-sm mt-1">All completed payments already have receipts</div>
                            </div>
                        <?php else: ?>
                            <table class="w-full">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="text-left p-4 text-sm font-medium text-gray-500">Payment</th>
                                        <th class="text-left p-4 text-sm font-medium text-gray-500">Date</th>
                                        <th class="text-left p-4 text-sm font-medium text-gray-500">Customer</th>
                                        <th class="text-left p-4 text-sm font-medium text-gray-500">Amount</th>
                                        <th class="text-left p-4 text-sm font-medium text-gray-500">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($payments as $payment): ?>
                                    <tr class="transaction-row">
                                        <td class="p-4 font-medium">#<?php echo $payment['id']; ?></td>
                                        <td class="p-4 text-gray-600"><?php echo date('M j, Y', strtotime($payment['payment_date'])); ?></td>
                                        <td class="p-4">
                                            <div class="font-medium"><?php echo htmlspecialchars($payment['contact_name']); ?></div>
                                        </td>
                                        <td class="p-4 font-medium text-gray-800 payment-amount">
                                            <span class="amount-value">₱<?php echo number_format((float)$payment['amount'], 2); ?></span>
                                        </td>
                                        <td class="p-4">
                                            <button class="px-3 py-1 text-sm bg-green-100 text-green-700 rounded-lg hover:bg-green-200 transition flex items-center gap-1 generate-payment-btn"
                                                    data-payment-id="<?php echo $payment['id']; ?>"
        data-contact="<?php echo htmlspecialchars($payment['contact_name']); ?>"
        data-amount="<?php echo $payment['amount']; ?>"
        data-method="<?php echo htmlspecialchars($payment['payment_method']); ?>"
        data-reference="<?php echo htmlspecialchars($payment['reference_number'] ?? ''); ?>"
        data-date="<?php echo date('Y-m-d', strtotime($payment['payment_date'])); ?>"> <i class='bx bx-receipt'></i> Generate
</button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Success Message Section (if receipt was just generated) -->
            <?php if ($generated_receipt_id): ?>
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 mb-6 border-l-4 border-l-green-500">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-full bg-green-100 flex items-center justify-center">
                                <i class='bx bx-check text-green-600 text-xl'></i>
                            </div>
                            <div>
                                <h3 class="text-lg font-semibold text-gray-800">Receipt Generated Successfully!</h3>
                                <p class="text-gray-600">Your receipt has been generated. You can download or send it to the customer.</p>
                            </div>
                        </div>
                        <div class="flex space-x-2">
                            <button onclick="openPrintModal(<?php echo $generated_receipt_id; ?>)" class="px-4 py-2 bg-brand-primary text-white rounded-lg hover:bg-brand-primary-hover transition flex items-center gap-2">
                                <i class='bx bx-printer'></i> Print Receipt
                            </button>
                            <a href="receipt_generation.php" class="px-4 py-2 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 transition flex items-center gap-2">
                                <i class='bx bx-list-ul'></i> View All
                            </a>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </main>
    </div>

    <!-- Generate Receipt Modal -->
    <div id="generate-receipt-modal" class="modal">
        <div class="modal-content">
            <div class="flex justify-between items-center mb-6">
                <div>
                    <h2 class="text-xl font-bold text-gray-800">Generate Receipt</h2>
                    <p class="text-sm text-gray-500">Create a secure receipt for this payment</p>
                </div>
                <button class="close-modal text-gray-400 hover:text-gray-600 text-2xl">&times;</button>
            </div>
            
            <form id="generate-receipt-form" method="POST">
                <input type="hidden" name="action" value="generate_receipt">
                <input type="hidden" name="payment_id" id="selected-payment-id">
                
                <div class="mb-5">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Select Payment</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <i class='bx bx-credit-card text-gray-400'></i>
                        </div>
                        <select id="payment-select" class="w-full pl-10 pr-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-brand-primary focus:border-transparent bg-white shadow-sm" required>
                            <option value="">-- Choose a Payment --</option>
                            <?php foreach ($payments as $payment): ?>
                                <option value="<?php echo $payment['id']; ?>" 
        data-contact="<?php echo htmlspecialchars($payment['contact_name']); ?>"
        data-amount="<?php echo floatval($payment['amount']); ?>"
        data-method="<?php echo htmlspecialchars($payment['payment_method']); ?>"
        data-reference="<?php echo htmlspecialchars($payment['reference_number'] ?? ''); ?>"
        data-date="<?php echo date('Y-m-d', strtotime($payment['payment_date'])); ?>"> #<?php echo $payment['id']; ?> - <?php echo htmlspecialchars($payment['contact_name']); ?>
</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5 mb-5">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Receipt Date</label>
                        <input type="date" name="receipt_date" class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-brand-primary focus:border-transparent" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Amount (PHP)</label>
                        <div class="relative">
                             <input type="text" id="preview-amount-input" class="w-full px-4 py-2.5 border border-gray-300 rounded-lg bg-gray-100 text-gray-700 font-bold" readonly placeholder="0.00">
                             <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                                <i class='bx bx-lock-alt text-gray-400 text-xs'></i>
                             </div>
                        </div>
                        <p class="text-xs text-gray-500 mt-1">Amount is locked from payment record.</p>
                    </div>
                </div>
                
                <div class="mb-8">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Notes / Remarks</label>
                    <textarea name="notes" class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-brand-primary focus:border-transparent transition" rows="3" placeholder="Optional notes (e.g. Received by, Check No, etc.)"></textarea>
                </div>
                
                <div class="flex gap-4 pt-2 border-t border-gray-100">
                    <button type="button" class="flex-1 px-4 py-3 bg-gray-100 text-gray-700 font-medium rounded-lg hover:bg-gray-200 transition close-modal">
                        Cancel
                    </button>
                    <button type="submit" class="flex-1 px-4 py-3 bg-brand-primary text-white font-bold rounded-lg hover:bg-brand-primary-hover shadow-md hover:shadow-lg transition transform active:scale-[0.99] flex items-center justify-center gap-2">
                        <i class='bx bx-check-circle'></i> Generate Receipt
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- PRINT SECURITY MODAL -->
    <div id="print-auth-modal" class="modal" style="display: none; position: fixed; z-index: 2000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.6);">
        <div class="bg-white rounded-xl shadow-2xl mx-auto mt-40 p-6 w-96 border border-gray-100">
            <div class="text-center mb-6">
                <div class="mx-auto w-12 h-12 bg-blue-100 rounded-full flex items-center justify-center mb-3">
                    <i class="bx bx-lock-alt text-2xl text-blue-600"></i>
                </div>
                <h3 class="text-lg font-bold text-gray-800">Security Check</h3>
                <p class="text-sm text-gray-500">Enter your password to print this receipt.</p>
            </div>

            <form id="print-auth-form" onsubmit="verifyPrintPassword(event)">
                <div class="mb-4">
                    <input type="password" id="print-password" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition" placeholder="Enter Password" required autofocus>
                    <p id="print-error-msg" class="text-xs text-red-500 mt-2 hidden text-center"></p>
                </div>
                
                <div class="flex gap-3">
                    <button type="button" onclick="closePrintModal()" class="flex-1 py-2.5 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 font-medium transition">
                        Cancel
                    </button>
                    <button type="submit" id="confirm-print-btn" class="flex-1 py-2.5 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium transition flex items-center justify-center gap-2">
                        <i class="bx bx-printer"></i> Verify & Print
                    </button>
                </div>
            </form>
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

        // Initialize Features
        initializeVisibilityToggles();
        initializeCommonFeatures();
        initializeReceiptGeneration();
        initializeNotificationModal(); // ADDED
    });

    // ADD THIS FUNCTION
    function initializeNotificationModal() {
        const notificationBtn = document.getElementById('notification-btn');
        const notificationModal = document.getElementById('notification-modal');
        const closeButtons = document.querySelectorAll('.close-modal');
        
        function openModal(modal) {
            if (modal) {
                modal.style.display = 'block';
                document.body.style.overflow = 'hidden';
            }
        }
        
        function closeModal(modal) {
            if (modal) {
                modal.style.display = 'none';
                document.body.style.overflow = 'auto';
            }
        }
        
        if (notificationBtn && notificationModal) {
            notificationBtn.addEventListener('click', function(e) {
                e.preventDefault();
                openModal(notificationModal);
            });
        }
        
        closeButtons.forEach(button => {
            button.addEventListener('click', function() {
                const modal = this.closest('.modal');
                if (modal) {
                    closeModal(modal);
                }
            });
        });
        
        window.addEventListener('click', function(event) {
            if (event.target.classList.contains('modal')) {
                closeModal(event.target);
            }
        });
    }

    // --- PRINT SECURITY LOGIC ---

    let receiptIdToPrint = null; // Global variable para sa ID

    // 1. Buksan ang Modal
    window.openPrintModal = function(receiptId) {
        if (!receiptId) {
            alert("Error: No receipt ID provided. Please check the button.");
            return;
        }

        receiptIdToPrint = receiptId; // I-save ang ID na pinindot
        
        const modal = document.getElementById('print-auth-modal');
        const input = document.getElementById('print-password');
        const errorMsg = document.getElementById('print-error-msg');
        
        modal.style.display = 'block';
        input.value = ''; 
        errorMsg.classList.add('hidden'); 
        input.focus(); 
    };

    // 2. Isara ang Modal
    window.closePrintModal = function() {
        document.getElementById('print-auth-modal').style.display = 'none';
    };

    // 3. I-verify ang Password at I-Print ang SAVED ID
    window.verifyPrintPassword = function(e) {
        e.preventDefault(); 
        
        const password = document.getElementById('print-password').value;
        const btn = document.getElementById('confirm-print-btn');
        const errorMsg = document.getElementById('print-error-msg');
        
        const originalText = btn.innerHTML;
        btn.innerHTML = '<i class="bx bx-loader-alt bx-spin"></i> Verifying...';
        btn.disabled = true;
        
        fetch('api/verify_password.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ password: password })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // TAMA: Isara ang modal
                closePrintModal();
                
                // I-save pansamantala ang ID bago natin i-reset
                const finalIdToPrint = receiptIdToPrint;
                receiptIdToPrint = null; // Linisin na natin para sa susunod na transaction
                
                // I-print na (gamit ang na-save na ID)
                setTimeout(() => {
                    if (finalIdToPrint) {
                        window.open('receipt_generation.php?print=' + finalIdToPrint, '_blank');
                    } else {
                        alert("Error: Receipt ID missing upon printing.");
                    }
                }, 300); 
            } else {
                // MALI
                errorMsg.textContent = data.message || 'Incorrect password.';
                errorMsg.classList.remove('hidden');
                document.getElementById('print-password').value = ''; 
                document.getElementById('print-password').focus();
            }
        })
        .catch(error => {
            console.error('Error:', error);
            errorMsg.textContent = 'System error. Please try again.';
            errorMsg.classList.remove('hidden');
        })
        .finally(() => {
            btn.innerHTML = originalText;
            btn.disabled = false;
        });
    };

    // Close modal on outside click
    window.addEventListener('click', function(e) {
        const modal = document.getElementById('print-auth-modal');
        if (e.target === modal) {
            closePrintModal();
            receiptIdToPrint = null; // Reset if cinancel via clicking outside
        }
    });

    function initializeVisibilityToggles() {
        const visibilityToggle = document.getElementById('visibility-toggle');
        
        // 1. Initial State Check
        // Default to TRUE (Visible) if not set
        let isVisible = localStorage.getItem('amountsVisible') !== 'false';
        
        // Update UI based on initial state
        updateAllAmountDisplays(isVisible);
        updateMainToggleIcon(isVisible);

        // 2. Main Toggle Click Handler
        if (visibilityToggle) {
            visibilityToggle.addEventListener('click', function() {
                // Get current state again to be safe
                let currentVisibility = localStorage.getItem('amountsVisible') !== 'false';
                let newVisibility = !currentVisibility; // Toggle it
                
                // Apply new state
                updateAllAmountDisplays(newVisibility);
                updateMainToggleIcon(newVisibility);
                
                // Save state
                localStorage.setItem('amountsVisible', newVisibility);
            });
        }
        
        // 3. Individual Stat Toggles (Eye icons on cards)
        document.querySelectorAll('.stat-toggle').forEach(toggle => {
            toggle.addEventListener('click', function() {
                const statType = this.getAttribute('data-stat');
                const statElement = document.querySelector(`.stat-value[data-stat="${statType}"]`);
                
                if (statElement) {
                    const isHidden = statElement.classList.contains('hidden-stat');
                    // Toggle this specific stat
                    toggleStat(statType, isHidden); // if hidden is true, we want to show (true)
                    
                    // Save individual preference
                    localStorage.setItem(`stat_${statType}_visible`, isHidden);
                }
            });
            
            // Initialize individual stats from storage
            const statType = toggle.getAttribute('data-stat');
            const savedState = localStorage.getItem(`stat_${statType}_visible`);
            // Only apply if explicitly set, otherwise follow main toggle
            if (savedState === 'true') {
                 toggleStat(statType, true);
            } else if (savedState === 'false') {
                 toggleStat(statType, false);
            }
        });
    }

    function updateMainToggleIcon(isVisible) {
        const visibilityToggle = document.getElementById('visibility-toggle');
        if (!visibilityToggle) return;
        
        const icon = visibilityToggle.querySelector('i');
        if (isVisible) {
            icon.classList.remove('fa-eye-slash');
            icon.classList.add('fa-eye');
            visibilityToggle.title = "Hide Amounts";
        } else {
            icon.classList.remove('fa-eye');
            icon.classList.add('fa-eye-slash');
            visibilityToggle.title = "Show Amounts";
        }
    }
    
    function updateAllAmountDisplays(show) {
        // A. Update Stat Cards (Top Boxes)
        document.querySelectorAll('.stat-value').forEach(element => {
            const isAmount = element.getAttribute('data-is-amount') === 'true';
            if (isAmount) {
                if (show) {
                    element.textContent = element.getAttribute('data-value');
                    element.classList.remove('hidden-stat');
                } else {
                    element.textContent = '••••••••';
                    element.classList.add('hidden-stat');
                }
                
                // Update specific icons for these stats
                const statType = element.getAttribute('data-stat');
                const toggleBtn = document.querySelector(`.stat-toggle[data-stat="${statType}"]`);
                if(toggleBtn) {
                    const icon = toggleBtn.querySelector('i');
                    if(show) {
                        icon.classList.remove('fa-eye-slash'); icon.classList.add('fa-eye');
                    } else {
                        icon.classList.remove('fa-eye'); icon.classList.add('fa-eye-slash');
                    }
                }
            }
        });
        
        // B. Update Tables (Receipts & Available Payments)
        // Select all elements with class 'amount-value' inside 'receipt-amount' or 'payment-amount'
        const amountValues = document.querySelectorAll('.receipt-amount .amount-value, .payment-amount .amount-value');
        
        amountValues.forEach(element => {
            const parent = element.parentElement; // The td with class .payment-amount
            
            // Store original text if not already stored
            if (!parent.hasAttribute('data-original')) {
                // If it's currently showing dots, don't save dots as original!
                if (!element.textContent.includes('•••')) {
                     parent.setAttribute('data-original', element.textContent);
                }
            }
            
            const originalText = parent.getAttribute('data-original');
            
            if (originalText) {
                if (show) {
                    element.textContent = originalText;
                    element.classList.remove('hidden-amount');
                } else {
                    element.textContent = '••••••••';
                    element.classList.add('hidden-amount');
                }
            }
        });
    }
    
    function toggleStat(statType, show) {
        const element = document.querySelector(`.stat-value[data-stat="${statType}"]`);
        if (element) {
            const isAmount = element.getAttribute('data-is-amount') === 'true';
            if (isAmount) {
                if (show) {
                    element.textContent = element.getAttribute('data-value');
                    element.classList.remove('hidden-stat');
                } else {
                    element.textContent = '••••••••';
                    element.classList.add('hidden-stat');
                }
            }
        }
    }

    // --- OTHER EXISTING FUNCTIONS (Kept same) ---

    function initializeCommonFeatures() {
        // Sidebar functionality
        const mobileMenuBtn = document.getElementById('mobile-menu-btn');
        const sidebar = document.getElementById('sidebar');
        const sidebarOverlay = document.getElementById('sidebar-overlay');
        
        if (mobileMenuBtn && sidebar && sidebarOverlay) {
            mobileMenuBtn.addEventListener('click', function() {
                sidebar.classList.toggle('-translate-x-full');
                sidebarOverlay.classList.toggle('hidden');
                setTimeout(() => { sidebarOverlay.classList.toggle('opacity-0'); },  10);
            });
            
            sidebarOverlay.addEventListener('click', function() {
                sidebar.classList.add('-translate-x-full');
                sidebarOverlay.classList.add('hidden');
                sidebarOverlay.classList.add('opacity-0');
            });
        }
        
        // Submenus
        document.querySelectorAll('[id$="menu-btn"]').forEach(button => {
            button.addEventListener('click', function() {
                const menuId = this.id.replace('menu-btn', 'submenu');
                const arrowId = this.id.replace('menu-btn', 'arrow');
                const submenu = document.getElementById(menuId);
                const arrow = document.getElementById(arrowId);
                
                if (submenu) submenu.classList.toggle('active');
                if (arrow) arrow.classList.toggle('rotate-180');
                
                // Close others
                document.querySelectorAll('[id$="menu-btn"]').forEach(other => {
                    if (other !== this) {
                        const oMenu = document.getElementById(other.id.replace('menu-btn', 'submenu'));
                        const oArrow = document.getElementById(other.id.replace('menu-btn', 'arrow'));
                        if (oMenu) oMenu.classList.remove('active');
                        if (oArrow) oArrow.classList.remove('rotate-180');
                    }
                });
            });
        });
        
        // User Dropdown
        const userBtn = document.getElementById('user-menu-button');
        const userDrop = document.getElementById('user-menu-dropdown');
        if (userBtn && userDrop) {
            userBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                userDrop.classList.toggle('hidden');
                userDrop.classList.toggle('active');
            });
            document.addEventListener('click', (e) => {
                if (!userBtn.contains(e.target) && !userDrop.contains(e.target)) {
                    userDrop.classList.add('hidden');
                    userDrop.classList.remove('active');
                }
            });
        }
        
        // Logout
        const logoutBtn = document.getElementById('dropdown-logout-btn');
        if (logoutBtn) {
            logoutBtn.addEventListener('click', (e) => {
                e.preventDefault();
                if (confirm('Are you sure you want to logout?')) window.location.href = '?logout=true';
            });
        }

        // Modal Logic
        const genBtn = document.getElementById('generate-receipt-btn');
        const genModal = document.getElementById('generate-receipt-modal');
        const closeBtns = document.querySelectorAll('.close-modal');
        
        if (genBtn && genModal) {
            genBtn.addEventListener('click', () => {
                genModal.style.display = 'block';
                document.body.style.overflow = 'hidden';
            });
        }
        
        closeBtns.forEach(btn => {
            btn.addEventListener('click', function() {
                const modal = this.closest('.modal');
                if (modal) {
                    modal.style.display = 'none';
                    document.body.style.overflow = 'auto';
                }
            });
        });
        
        window.addEventListener('click', (e) => {
            if (e.target.classList.contains('modal')) {
                e.target.style.display = 'none';
                document.body.style.overflow = 'auto';
            }
        });
    }

    function initializeReceiptGeneration() {
        
        // A. Logic para sa "Generate" button sa table row
        document.querySelectorAll('.generate-payment-btn').forEach(button => {
            button.addEventListener('click', function() {
                // 1. Kunin ang data attributes
                const pid = this.getAttribute('data-payment-id');
                const amount = this.getAttribute('data-amount');
                const pDate = this.getAttribute('data-date'); // Kunin ang date
                
                // 2. I-set ang value sa Dropdown at Hidden Input
                const select = document.getElementById('payment-select');
                if (select) {
                    select.value = pid;
                    document.getElementById('selected-payment-id').value = pid;
                    
                    // 3. I-display ang Amount (Formatted)
                    const fmtAmount = '₱' + parseFloat(amount).toFixed(2);
                    document.getElementById('preview-amount-input').value = fmtAmount;

                    // 4. I-set ang Date Input (AUTO-FILL ORIGINAL DATE)
                    if (pDate) {
                        document.querySelector('input[name="receipt_date"]').value = pDate;
                    }
                    
                    // 5. Buksan ang Modal
                    const modal = document.getElementById('generate-receipt-modal');
                    modal.style.display = 'block';
                    document.body.style.overflow = 'hidden';
                }
            });
        });

        // B. Logic kapag nagbago ang Dropdown selection (Manual select)
        const pSelect = document.getElementById('payment-select');
        if (pSelect) {
            pSelect.addEventListener('change', function() {
                const opt = this.options[this.selectedIndex];
                
                if (this.value && opt) {
                    // Update Hidden ID
                    document.getElementById('selected-payment-id').value = this.value;
                    
                    // Update Amount Display
                    const amt = parseFloat(opt.getAttribute('data-amount') || 0);
                    const fmt = '₱' + amt.toFixed(2);
                    document.getElementById('preview-amount-input').value = fmt;

                    // Update Date Input (AUTO-FILL)
                    const pDate = opt.getAttribute('data-date');
                    if (pDate) {
                        document.querySelector('input[name="receipt_date"]').value = pDate;
                    }
                    
                } else {
                    // Reset kung walang pinili
                    document.getElementById('selected-payment-id').value = '';
                    document.getElementById('preview-amount-input').value = '';
                    // Reset date to today (optional)
                    document.querySelector('input[name="receipt_date"]').value = new Date().toISOString().split('T')[0];
                }
            });
        }

        // C. Form Submit Loading State
        const form = document.getElementById('generate-receipt-form');
        if (form) {
            form.addEventListener('submit', function() {
                const btn = this.querySelector('button[type="submit"]');
                if (btn) {
                    btn.disabled = true;
                    btn.innerHTML = '<div class="spinner inline-block mr-2"></div> Saving...';
                    btn.classList.add('opacity-75', 'cursor-not-allowed');
                }
            });
        }
    }

    function printAllReceipts() {
        if (confirm('This will open each receipt in a new tab for printing. Continue?')) {
            document.querySelectorAll('a[href*="print="]').forEach(link => {
                const id = link.href.split('print=')[1];
                window.open(`receipt_generation.php?print=${id}`, '_blank');
            });
        }
    }
    </script>
</body>
</html>