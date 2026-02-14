<?php
declare(strict_types=1);
require_once 'security_guard.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/ap_ar_functions.php';

// Initialize session notifications if not set
if (!isset($_SESSION['ap_ar_notifications'])) {
    $_SESSION['ap_ar_notifications'] = [];
}

// Handle mark as read notifications request
if (isset($_GET['mark_notifications_read'])) {
    // LINISIN ANG BUFFER: Ito ang magtatanggal ng unwanted scripts/html
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json');

    markAllNotificationsAsRead();
    echo json_encode(['success' => true]);
    exit;
}

// Add session variable to track number visibility
if (!isset($_SESSION['show_numbers'])) {
    $_SESSION['show_numbers'] = false;
}

// Add session variable to track individual visibility states
if (!isset($_SESSION['individual_visibility'])) {
    $_SESSION['individual_visibility'] = [];
}

// Toggle number visibility
if (isset($_GET['toggle_numbers'])) {
    $_SESSION['show_numbers'] = !$_SESSION['show_numbers'];
    header("Location: " . str_replace("?toggle_numbers=1", "", $_SERVER['REQUEST_URI']));
    exit;
}

// Set individual visibility toggle
if (isset($_GET['toggle_payment_visibility'])) {
    $payment_id = $_GET['toggle_payment_visibility'] ?? '';
    if ($payment_id) {
        if (!isset($_SESSION['individual_visibility'][$payment_id])) {
            $_SESSION['individual_visibility'][$payment_id] = $_SESSION['show_numbers'];
        }
        $_SESSION['individual_visibility'][$payment_id] = !$_SESSION['individual_visibility'][$payment_id];
        header('Content-Type: application/json');
        echo json_encode(['success' => true]);
        exit;
    }
}

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

try {
    $database = new Database();
    $db = $database->getConnection();
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log("Database connection error: " . $e->getMessage());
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
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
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

/**
 * PAYMENT SPECIFIC FUNCTIONS
 */

// Get payments data with filters
function getPayments(PDO $db, ?string $type = null, ?string $status = null, ?string $start_date = null, ?string $end_date = null): array {
    $sql = "SELECT p.*, bc.name as contact_name, bc.contact_person, bc.contact_id as display_contact_id,
                   i.invoice_number, i.amount as invoice_amount,
                   i.type as invoice_type
            FROM payments p
            LEFT JOIN business_contacts bc ON p.contact_id = bc.id
            LEFT JOIN invoices i ON p.invoice_id = i.id
            WHERE 1=1";
    
    $params = [];
    
    if ($type) {
        $sql .= " AND p.type = ?";
        $params[] = $type;
    }
    
    if ($status) {
        $sql .= " AND p.status = ?";
        $params[] = $status;
    }
    
    if ($start_date) {
        $sql .= " AND p.payment_date >= ?";
        $params[] = $start_date;
    }
    
    if ($end_date) {
        $sql .= " AND p.payment_date <= ?";
        $params[] = $end_date;
    }
    
    $sql .= " ORDER BY p.payment_date DESC, p.id DESC";
    
    try {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Error fetching payments: " . $e->getMessage());
        return [];
    }
}

// Get outstanding invoices for payment
function getOutstandingInvoices(PDO $db, ?string $type = null): array {
    $sql = "SELECT i.*, bc.name as contact_name, bc.contact_person,
                   (i.amount - COALESCE(SUM(p.amount), 0)) as outstanding_balance
            FROM invoices i
            LEFT JOIN business_contacts bc ON i.contact_id = bc.id
            LEFT JOIN payments p ON i.id = p.invoice_id AND p.status = 'Completed'
            WHERE i.status != 'Paid' AND i.status != 'Cancelled'";
    
    $params = [];
    
    if ($type) {
        $sql .= " AND i.type = ?";
        $params[] = $type;
    }
    
    $sql .= " GROUP BY i.id, bc.name, bc.contact_person
              HAVING outstanding_balance > 0
              ORDER BY i.due_date ASC";
    
    try {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Error fetching outstanding invoices: " . $e->getMessage());
        return [];
    }
}

// Get business contacts specifically for payments
function getPaymentContacts(PDO $db, ?string $type = null): array {
    $sql = "SELECT id, name, contact_person, contact_id, type 
            FROM business_contacts 
            WHERE status = 'Active'";
    
    $params = [];
    if ($type) {
        $sql .= " AND type = ?";
        $params[] = $type;
    }
    
    $sql .= " ORDER BY name ASC";
    
    try {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Error fetching payment contacts: " . $e->getMessage());
        return [];
    }
}

// Generate unique payment ID
function generatePaymentId(PDO $db, string $type): string {
    $prefix = $type === 'Receive' ? 'PMT' : 'V-PMT';
    $year = date('Y');
    
    try {
        $sql = "SELECT payment_id FROM payments WHERE payment_id LIKE ? ORDER BY id DESC LIMIT 1";
        $stmt = $db->prepare($sql);
        $stmt->execute([$prefix . '-' . $year . '-%']);
        $lastPayment = $stmt->fetch();
        
        if ($lastPayment) {
            $lastNumber = intval(substr($lastPayment['payment_id'], -3));
            $newNumber = str_pad($lastNumber + 1, 3, '0', STR_PAD_LEFT);
        } else {
            $newNumber = '001';
        }
        
        return $prefix . '-' . $year . '-' . $newNumber;
    } catch (PDOException $e) {
        error_log("Error generating payment ID: " . $e->getMessage());
        $timestamp = time();
        return $prefix . '-' . $year . '-' . substr($timestamp, -6);
    }
}

// Generate automatic OR Number
function generateOrNumber(PDO $db): string {
    $year = date('Y');
    
    try {
        $sql = "SELECT reference_number FROM payments 
                WHERE reference_number LIKE ? 
                ORDER BY id DESC 
                LIMIT 1";
        $stmt = $db->prepare($sql);
        $stmt->execute(['OR-' . $year . '-%']);
        $lastOr = $stmt->fetch();
        
        if ($lastOr) {
            $parts = explode('-', $lastOr['reference_number']);
            $lastNumber = isset($parts[2]) ? intval($parts[2]) : 0;
            $newNumber = $lastNumber + 1;
        } else {
            $newNumber = 1;
        }
        
        return 'OR-' . $year . '-' . str_pad((string)$newNumber, 5, '0', STR_PAD_LEFT);
    } catch (PDOException $e) {
        error_log("Error generating OR number: " . $e->getMessage());
        $timestamp = time();
        return 'OR-' . $year . '-' . substr((string)$timestamp, -5);
    }
}

// Get invoice details for payment
function getInvoiceDetails(PDO $db, int $invoice_id): array {
    try {
        $sql = "SELECT i.*, bc.name as contact_name, bc.contact_person, bc.id as contact_id,
                       (i.amount - COALESCE(SUM(p.amount), 0)) as outstanding_balance
                FROM invoices i
                LEFT JOIN business_contacts bc ON i.contact_id = bc.id
                LEFT JOIN payments p ON i.id = p.invoice_id AND p.status = 'Completed'
                WHERE i.id = ?
                GROUP BY i.id, bc.name, bc.contact_person, bc.id";
        $stmt = $db->prepare($sql);
        $stmt->execute([$invoice_id]);
        $result = $stmt->fetch();
        return $result ?: [];
    } catch (PDOException $e) {
        error_log("Error fetching invoice details: " . $e->getMessage());
        return [];
    }
}

// Get outstanding invoices for a specific contact
function getOutstandingInvoicesByContact(PDO $db, int $contact_id, ?string $type = null): array {
    $sql = "SELECT i.*, bc.name as contact_name, bc.contact_person,
                   (i.amount - COALESCE(SUM(p.amount), 0)) as outstanding_balance
            FROM invoices i
            LEFT JOIN business_contacts bc ON i.contact_id = bc.id
            LEFT JOIN payments p ON i.id = p.invoice_id AND p.status = 'Completed'
            WHERE i.contact_id = ? AND i.status != 'Paid' AND i.status != 'Cancelled'";
    
    $params = [$contact_id];
    
    if ($type) {
        $sql .= " AND i.type = ?";
        $params[] = $type;
    }
    
    $sql .= " GROUP BY i.id, bc.name, bc.contact_person
              HAVING outstanding_balance > 0
              ORDER BY i.due_date ASC";
    
    try {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Error fetching outstanding invoices by contact: " . $e->getMessage());
        return [];
    }
}

// Check if notes column exists
function hasNotesColumn(PDO $db): bool {
    try {
        $stmt = $db->query("SHOW COLUMNS FROM payments LIKE 'notes'");
        return (bool)$stmt->fetch();
    } catch (PDOException $e) {
        return false;
    }
}

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ================ AJAX HANDLERS ================

// Clear any output buffering
while (ob_get_level()) {
    ob_end_clean();
}

// Handle AJAX request for generating OR number
if (isset($_GET['generate_or_number'])) {
    header('Content-Type: application/json');
    header('X-Content-Type-Options: nosniff');
    
    try {
        if (!isset($db) || !($db instanceof PDO)) {
            throw new Exception("Database connection not available");
        }
        
        $or_number = generateOrNumber($db);
        
        if (ob_get_length()) ob_clean();
        
        echo json_encode(['or_number' => $or_number]);
    } catch (Exception $e) {
        error_log("AJAX generate_or_number error: " . $e->getMessage());
        $year = date('Y');
        $timestamp = time();
        $or_number = 'OR-' . $year . '-' . substr((string)$timestamp, -5);
        
        if (ob_get_length()) ob_clean();
        
        echo json_encode(['or_number' => $or_number]);
    }
    exit;
}

// Handle AJAX request for invoice details
if (isset($_GET['get_invoice_details']) && isset($_GET['invoice_id'])) {
    header('Content-Type: application/json');
    header('X-Content-Type-Options: nosniff');
    
    try {
        if (ob_get_length()) ob_clean();
        
        $invoice_id = (int)$_GET['invoice_id'];
        $invoice_details = getInvoiceDetails($db, $invoice_id);
        echo json_encode($invoice_details);
    } catch (Exception $e) {
        error_log("AJAX get_invoice_details error: " . $e->getMessage());
        if (ob_get_length()) ob_clean();
        echo json_encode(['error' => 'Failed to load invoice details']);
    }
    exit;
}

// Handle AJAX request for contact invoices
if (isset($_GET['get_contact_invoices']) && isset($_GET['contact_id'])) {
    header('Content-Type: application/json');
    header('X-Content-Type-Options: nosniff');
    
    try {
        if (ob_get_length()) ob_clean();
        
        $contact_id = (int)$_GET['contact_id'];
        $type = $_GET['type'] ?? null;
        $invoices = getOutstandingInvoicesByContact($db, $contact_id, $type);
        echo json_encode($invoices);
    } catch (Exception $e) {
        error_log("AJAX get_contact_invoices error: " . $e->getMessage());
        if (ob_get_length()) ob_clean();
        echo json_encode([]);
    }
    exit;
}

// ================ END AJAX HANDLERS ================

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // CSRF protection
    if (empty($_SESSION['csrf_token']) || empty($_POST['csrf_token']) || 
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $_SESSION['error'] = "Security validation failed";
        header("Location: payment_entry.php");
        exit;
    }
    
    // ONLY ADD PAYMENT - REMOVED DELETE PAYMENT HANDLER
    if ($action === 'add_payment') {
        $payment_id = $_POST['payment_id'] ?? '';
        $contact_id = (int)($_POST['contact_id'] ?? 0);
        $invoice_id = !empty($_POST['invoice_id']) ? (int)$_POST['invoice_id'] : null;
        $payment_date = $_POST['payment_date'] ?? '';
        $amount = (float)($_POST['amount'] ?? 0);
        $payment_method = $_POST['payment_method'] ?? '';
        $type = $_POST['type'] ?? '';
        $reference_number = $_POST['reference_number'] ?? '';
        $notes = $_POST['notes'] ?? '';
        
        // Validate required fields
        $errors = [];
        if (empty($payment_id)) $errors[] = "Payment ID is required";
        if (empty($contact_id)) $errors[] = "Contact is required";
        if (empty($payment_date)) $errors[] = "Payment date is required";
        if (empty($amount) || $amount <= 0) $errors[] = "Valid amount is required";
        if (empty($payment_method)) $errors[] = "Payment method is required";
        if (empty($type)) $errors[] = "Payment type is required";
        
        if (!empty($errors)) {
            $_SESSION['error'] = implode("<br>", $errors);
            header("Location: payment_entry.php");
            exit;
        }
        
        // Generate OR Number if not provided
        if (empty($reference_number)) {
            $reference_number = generateOrNumber($db);
        }
        
        try {
            $db->beginTransaction();
            
            // Check if payment ID already exists
            $checkSql = "SELECT id FROM payments WHERE payment_id = ?";
            $checkStmt = $db->prepare($checkSql);
            $checkStmt->execute([$payment_id]);
            
            if ($checkStmt->fetch()) {
                throw new Exception("Payment ID already exists. Please try again.");
            }
            
            // Get contact details for notification
            $contactStmt = $db->prepare("SELECT name, type FROM business_contacts WHERE id = ?");
            $contactStmt->execute([$contact_id]);
            $contact = $contactStmt->fetch();
            
            // Determine if this is a collection payment (Receive type)
            $isCollectionPayment = ($type === 'Receive');
            
            // Insert payment - with or without notes column
            $hasNotes = hasNotesColumn($db);
            
            if ($hasNotes) {
                $sql = "INSERT INTO payments (payment_id, contact_id, invoice_id, payment_date, amount, 
                        payment_method, type, reference_number, notes, status) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Completed')";
                $stmt = $db->prepare($sql);
                $stmt->execute([
                    $payment_id, 
                    $contact_id, 
                    $invoice_id, 
                    $payment_date, 
                    $amount, 
                    $payment_method, 
                    $type, 
                    trim($reference_number),
                    $notes
                ]);
            } else {
                $sql = "INSERT INTO payments (payment_id, contact_id, invoice_id, payment_date, amount, 
                        payment_method, type, reference_number, status) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Completed')";
                $stmt = $db->prepare($sql);
                $stmt->execute([
                    $payment_id, 
                    $contact_id, 
                    $invoice_id, 
                    $payment_date, 
                    $amount, 
                    $payment_method, 
                    $type, 
                    trim($reference_number)
                ]);
            }
            
            // Create notification for payments
            if ($contact) {
                if ($type === 'Receive') {
                    addPaymentNotification($payment_id, $contact['name'] ?? 'customer', $amount);
                } else {
                    addPaymentMadeNotification($payment_id, $contact['name'] ?? 'vendor', $amount);
                }
            }
            
            // Update invoice paid_amount and status if fully paid
            if (!empty($invoice_id)) {
                // Update paid_amount in invoices table
                $update_amt_sql = "UPDATE invoices SET paid_amount = COALESCE(paid_amount, 0) + ? WHERE id = ?";
                $update_amt_stmt = $db->prepare($update_amt_sql);
                $update_amt_stmt->execute([$amount, $invoice_id]);

                // Check status for Paid/Pending
                $invoice_sql = "SELECT amount, paid_amount FROM invoices WHERE id = ?";
                $invoice_stmt = $db->prepare($invoice_sql);
                $invoice_stmt->execute([$invoice_id]);
                $invoice_data = $invoice_stmt->fetch();
                
                if ($invoice_data) {
                    if (round((float)$invoice_data['paid_amount'], 2) >= round((float)$invoice_data['amount'], 2)) {
                        $update_status_sql = "UPDATE invoices SET status = 'Paid' WHERE id = ?";
                        $db->prepare($update_status_sql)->execute([$invoice_id]);
                    }
                }
            }
            
            $db->commit();
            
            $_SESSION['success'] = "Payment recorded successfully! OR Number: " . $reference_number;
            if ($isCollectionPayment) {
                $_SESSION['success'] .= " The payment has been added to collections.";
            }
            
            header("Location: payment_entry.php");
            exit;
            
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Payment recording error: " . $e->getMessage());
            $_SESSION['error'] = "Error recording payment: " . $e->getMessage();
            header("Location: payment_entry.php");
            exit;
        }
    }
}

// Get filter values from request
$payment_type = $_GET['type'] ?? null;
$payment_status = $_GET['status'] ?? null;
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-t');

$payments = getPayments($db, $payment_type, $payment_status, $start_date, $end_date);
$outstanding_invoices = getOutstandingInvoices($db);
$vendors = getPaymentContacts($db, 'Vendor');
$customers = getPaymentContacts($db, 'Customer');

// Get notifications
$notification_count = getUnreadNotificationCount();
$notifications = getNotifications();

// Check for success/error messages
$success_message = $_SESSION['success'] ?? '';
$error_message = $_SESSION['error'] ?? '';
unset($_SESSION['success'], $_SESSION['error']);

// Handle invoice-based payment redirect
if (isset($_GET['invoice_id']) && isset($_GET['from_invoice'])) {
    $invoice_id = (int)$_GET['invoice_id'];
    $invoice_details = getInvoiceDetails($db, $invoice_id);
    
    if ($invoice_details && !empty($invoice_details)) {
        $_SESSION['prefill_payment'] = [
            'contact_id' => $invoice_details['contact_id'],
            'invoice_id' => $invoice_id,
            'amount' => $invoice_details['outstanding_balance'],
            'type' => $invoice_details['type'] === 'Receivable' ? 'Receive' : 'Make'
        ];
    }
}

$dashboard_notifications = loadNotificationsFromDatabase($db, $user_id);
$unreadCount = 0;
foreach($dashboard_notifications as $n) { if(!$n['read']) $unreadCount++; }

$show_numbers = $_SESSION['show_numbers'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Payment Entry - Financial Dashboard</title>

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
        
        .status-completed {
            background-color: #D1FAE5;
            color: #059669;
        }
        
        .status-processing {
            background-color: #FEF3C7;
            color: #D97706;
        }
        
        .status-pending {
            background-color: #FEF3C7;
            color: #D97706;
        }
        
        .status-cancelled {
            background-color: #FEE2E2;
            color: #DC2626;
        }
        
        .spinner {
            border: 3px solid #f3f3f4;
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
        
        .payment-method-badge {
            display: inline-flex;
            align-items: center;
            padding: 0.25rem 0.5rem;
            border-radius: 0.375rem;
            font-size: 0.75rem;
            font-weight: 500;
        }
        
        .method-cash { background-color: #dcfce7; color: #166534; }
        .method-check { background-color: #fef3c7; color: #92400e; }
        .method-transfer { background-color: #dbeafe; color: #1e40af; }
        .method-card { background-color: #f3e8ff; color: #7c3aed; }
        
        .visibility-toggle {
    background-color: #F3F4F6;
    color: #374151;
    border: 1px solid #D1D5DB;
    padding: 0.5rem 1rem;
    border-radius: 0.5rem;
    font-size: 0.875rem;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 80px;
}

.visibility-toggle:hover {
    background-color: #E5E7EB;
    border-color: #9CA3AF;
}

.visibility-toggle.showing {
    background-color: #059669;
    color: white;
    border-color: #047857;
}

.visibility-toggle.showing:hover {
    background-color: #047857;
}

.visibility-toggle i {
    font-size: 0.875rem;
}
    </style>
</head>
<body class="bg-brand-background-main min-h-screen">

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

                <!-- DISBURSEMENT DROPDOWN -->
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

                <!-- GENERAL LEDGER DROPDOWN -->
                <div>
                    <div class="text-xs font-bold text-gray-400 tracking-wider px-2">GENERAL LEDGER</div>
                    <button id="ledger-menu-btn"
                        class="mt-1 w-full flex items-center justify-between px-3 py-2 rounded-xl
                               text-gray-700 hover:bg-green-50 hover:text-brand-primary
                               transition-all duration-200 hover:translate-x-1 active:translate-x-0 active:scale-[0.99] font-semibold text-sm">
                        <span class="flex items-center gap-3">
                            <span class="inline-flex w-7 h-7 rounded-lg bg-emerald-50 items-center justify-center">
                                <i class='bx bx-book text-brand-primary text-xs'></i>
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

                <!-- AP/AR DROPDOWN -->
                <div>
                    <div class="text-xs font-bold text-gray-400 tracking-wider px-2">AP/AR</div>
                    <button id="ap-ar-menu-btn"
                        class="mt-1 w-full flex items-center justify-between px-3 py-2 rounded-xl
                               bg-emerald-50 text-brand-primary border border-emerald-100
                               transition-all duration-200 hover:translate-x-1 active:translate-x-0 active:scale-[0.99] font-semibold text-sm">
                        <span class="flex items-center gap-3">
                            <span class="inline-flex w-7 h-7 rounded-lg bg-emerald-100 items-center justify-center">
                                <i class='bx bx-receipt text-emerald-600 text-xs'></i>
                            </span>
                            AP/AR
                        </span>
                        <svg id="ap-ar-arrow" class="w-3.5 h-3.5 text-emerald-400 transition-transform duration-300 rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                    </button>
                    <div id="ap-ar-submenu" class="submenu mt-1 active">
                        <div class="pl-3 pr-2 py-1.5 space-y-1 border-l-2 border-emerald-200 ml-5">
                            <a href="vendors_customers.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">
                                Payable/Receivable
                            </a>
                            <a href="invoices.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">
                                Invoices
                            </a>
                            <a href="payment_entry.php" class="block px-3 py-1.5 rounded-lg text-xs bg-emerald-50 text-brand-primary font-medium border border-emerald-100 hover:bg-emerald-100 hover:border-emerald-200 transition-all duration-200 hover:translate-x-1">
                                <span class="flex items-center justify-between">
                                    Payment Entry
                                    <span class="inline-flex w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                                </span>
                            </a>
                            <a href="aging_reports.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">
                                Aging Reports
                            </a>
                        </div>
                    </div>
                </div>

                <!-- COLLECTION DROPDOWN -->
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

                <!-- BUDGET DROPDOWN -->
                <div>
                    <div class="text-xs font-bold text-gray-400 tracking-wider px-2">BUDGET MANAGEMENT</div>
                    <button id="budget-menu-btn"
                        class="mt-1 w-full flex items-center justify-between px-3 py-2 rounded-xl
                               text-gray-700 hover:bg-green-50 hover:text-brand-primary
                               transition-all duration-200 hover:translate-x-1 active:translate-x-0 active:scale-[0.99] font-semibold text-sm">
                        <span class="flex items-center gap-3">
                            <span class="inline-flex w-7 h-7 rounded-lg bg-emerald-50 items-center justify-center">
                                <i class='bx bx-pie-chart-alt text-brand-primary text-xs'></i>
                            </span>
                            Budget Management
                        </span>
                        <svg id="budget-arrow" class="w-3.5 h-3.5 text-emerald-400 transition-transform duration-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                        </svg>
                    </button>
                    <div id="budget-submenu" class="submenu mt-1">
                        <div class="pl-3 pr-2 py-1.5 space-y-1 border-l-2 border-gray-100 ml-5">
                            <a href="budget_proposal.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Budget Proposal</a>
                            <a href="approval_workflow.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Approval Workflow</a>
                            <a href="budget_vs_actual.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Budget vs Actual</a>
                            <a href="budget_reports.php" class="block px-3 py-1.5 rounded-lg text-xs text-gray-600 hover:bg-green-50 hover:text-brand-primary transition-all duration-200 hover:translate-x-1">Budget Reports</a>
                        </div>
                    </div>
                </div>

                <!-- Footer section -->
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

    <!-- MAIN WRAPPER -->
    <div class="md:pl-72">
        <!-- TOP HEADER -->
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
                        Payment Entry
                    </h1>
                    <p class="text-xs text-gray-500">
                        Record and manage customer/vendor payments
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-3 sm:gap-5">
                <!-- Real-time Clock -->
                <span id="real-time-clock"
                    class="text-xs font-bold text-gray-700 bg-gray-50 px-3 py-2 rounded-lg border border-gray-200">
                    --:--:--
                </span>

                <!-- Global Visibility Toggle -->
                <button id="global-visibility-toggle" class="w-10 h-10 rounded-xl hover:bg-gray-100 active:bg-gray-200 transition flex items-center justify-center relative"
                        title="Toggle All Amounts Visibility">
                    <i class="fa-solid fa-eye-slash text-gray-600"></i>
                </button>

                <!-- AP/AR Notifications -->
                <button id="notification-btn" class="w-10 h-10 rounded-xl hover:bg-gray-100 active:bg-gray-200 transition flex items-center justify-center relative">
                    <i class="fa-solid fa-bell text-gray-600"></i>
                    <?php if($notification_count > 0): ?>
                        <span class="notification-badge"></span>
                    <?php endif; ?>
                </button>

                <div class="h-8 w-px bg-gray-200 hidden sm:block"></div>

                <!-- User Profile Dropdown -->
                <div class="relative">
                    <button id="user-menu-button"
                        class="flex items-center gap-3 focus:outline-none group rounded-xl px-2 py-2
                               hover:bg-gray-100 active:bg-gray-200 transition">
                        <div class="w-10 h-10 rounded-full bg-white shadow group-hover:shadow-md transition-shadow overflow-hidden flex items-center justify-center border border-gray-100">
                            <div class="w-full h-full flex items-center justify-center font-bold text-brand-primary bg-emerald-50">
                                <?php echo strtoupper(substr($user['name'] ?? 'U', 0, 1)); ?>
                            </div>
                        </div>
                        <div class="hidden md:flex flex-col items-start text-left">
                            <span class="text-sm font-bold text-gray-700 group-hover:text-brand-primary transition-colors">
                                <?php echo htmlspecialchars($user['name'] ?? 'User'); ?>
                            </span>
                            <span class="text-[10px] text-gray-500 font-medium uppercase group-hover:text-brand-primary transition-colors">
                                <?php echo ucfirst(htmlspecialchars($user['role'] ?? 'User')); ?>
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
                $total_amount = 0;
                $receive_total = 0;
                $make_total = 0;
                $this_month = 0;
                
                foreach ($payments as $payment) {
                    $total_amount += (float)$payment['amount'];
                    if ($payment['type'] === 'Receive') {
                        $receive_total += (float)$payment['amount'];
                    } else {
                        $make_total += (float)$payment['amount'];
                    }
                    if (date('Y-m', strtotime($payment['payment_date'])) === date('Y-m')) {
                        $this_month += (float)$payment['amount'];
                    }
                }
                
                $stats = [
                    ['icon' => 'bx-credit-card', 'label' => 'Total Payments', 'value' => count($payments), 'color' => 'blue', 'is_count' => true],
                    ['icon' => 'bx-money', 'label' => 'Total Amount', 'value' => $total_amount, 'color' => 'green', 'is_count' => false],
                    ['icon' => 'bx-time', 'label' => 'Outstanding Invoices', 'value' => count($outstanding_invoices), 'color' => 'yellow', 'is_count' => true],
                    ['icon' => 'bx-calendar', 'label' => 'This Month', 'value' => $this_month, 'color' => 'purple', 'is_count' => false]
                ];
                
                foreach($stats as $stat): 
                    $bgColors = [
                        'green' => 'bg-green-100',
                        'red' => 'bg-red-100',
                        'yellow' => 'bg-yellow-100',
                        'blue' => 'bg-blue-100',
                        'purple' => 'bg-purple-100'
                    ];
                    $textColors = [
                        'green' => 'text-green-600',
                        'red' => 'text-red-600',
                        'yellow' => 'text-yellow-600',
                        'blue' => 'text-blue-600',
                        'purple' => 'text-purple-600'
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
                                    <p class="text-2xl font-bold text-gray-800 stat-value" 
                                       data-value="<?php echo $stat['is_count'] ? $stat['value'] : '₱' . number_format((float)$stat['value'], 2); ?>"
                                       data-stat="<?php echo strtolower(str_replace(' ', '_', $stat['label'])); ?>">
                                        <?php 
                                            if ($stat['is_count']) {
                                                echo $stat['value'];
                                            } else {
                                                echo formatNumber($stat['value'], $show_numbers);
                                            }
                                        ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Filter Section -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 mb-6">
                <h3 class="text-lg font-bold text-gray-800 mb-4">Filter Payments</h3>
                
                <form method="GET" action="payment_entry.php" class="grid grid-cols-1 md:grid-cols-5 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Type</label>
                        <select name="type" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-brand-primary focus:border-transparent">
                            <option value="" <?php echo empty($payment_type) ? 'selected' : ''; ?>>All Types</option>
                            <option value="Receive" <?php echo $payment_type === 'Receive' ? 'selected' : ''; ?>>Receive Payment</option>
                            <option value="Make" <?php echo $payment_type === 'Make' ? 'selected' : ''; ?>>Make Payment</option>
                        </select>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                        <select name="status" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-brand-primary focus:border-transparent">
                            <option value="" <?php echo empty($payment_status) ? 'selected' : ''; ?>>All Status</option>
                            <option value="Completed" <?php echo $payment_status === 'Completed' ? 'selected' : ''; ?>>Completed</option>
                            <option value="Processing" <?php echo $payment_status === 'Processing' ? 'selected' : ''; ?>>Processing</option>
                            <option value="Scheduled" <?php echo $payment_status === 'Scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                            <option value="Cancelled" <?php echo $payment_status === 'Cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                        </select>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Start Date</label>
                        <input type="date" name="start_date" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-brand-primary focus:border-transparent" 
                               value="<?php echo htmlspecialchars($start_date); ?>">
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">End Date</label>
                        <input type="date" name="end_date" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-brand-primary focus:border-transparent" 
                               value="<?php echo htmlspecialchars($end_date); ?>">
                    </div>
                    
                    <div class="flex items-end gap-2">
                        <button type="submit" class="px-6 py-2 bg-brand-primary text-white rounded-lg hover:bg-brand-primary-hover transition flex items-center justify-center gap-2">
                            <i class='bx bx-filter-alt'></i> Apply
                        </button>
                        <a href="payment_entry.php" class="px-4 py-2 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 transition flex items-center justify-center gap-2">
                            <i class='bx bx-reset'></i> Reset
                        </a>
                    </div>
                </form>
            </div>

            <!-- Payments Table - WITH BIGGER SHOW/HIDE BUTTON -->
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden mb-6">
    <div class="p-6 border-b border-gray-100">
        <div class="flex justify-between items-center">
            <div class="flex items-center gap-3">
                <h3 class="text-lg font-bold text-gray-800">Payment Management</h3>
            </div>
            <button class="px-4 py-2 bg-brand-primary text-white rounded-lg hover:bg-brand-primary-hover transition flex items-center gap-2" onclick="openPaymentModal()">
                <i class='bx bx-plus'></i> Record Payment
            </button>
        </div>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="text-left p-4 text-sm font-medium text-gray-500">Payment ID</th>
                    <th class="text-left p-4 text-sm font-medium text-gray-500">Contact</th>
                    <th class="text-left p-4 text-sm font-medium text-gray-500">Invoice</th>
                    <th class="text-left p-4 text-sm font-medium text-gray-500">Type</th>
                    <th class="text-left p-4 text-sm font-medium text-gray-500">Date</th>
                    <th class="text-left p-4 text-sm font-medium text-gray-500">Amount</th>
                    <th class="text-left p-4 text-sm font-medium text-gray-500">Method</th>
                    <th class="text-left p-4 text-sm font-medium text-gray-500">OR No</th>
                    <th class="text-left p-4 text-sm font-medium text-gray-500">Status</th>
                    <th class="text-left p-4 text-sm font-medium text-gray-500">Actions</th>
                </tr>
            </thead>
            <tbody id="payments-table-body">
                <?php if (count($payments) > 0): ?>
                    <?php 
                    $counter = 0;
                    foreach ($payments as $payment): 
                        $counter++;
                        $payment_id = $payment['payment_id'] ?? 'payment_' . $counter;
                        $individual_visible = isset($_SESSION['individual_visibility'][$payment_id]) 
                            ? $_SESSION['individual_visibility'][$payment_id] 
                            : $show_numbers;
                    ?>
                    <tr class="transaction-row" data-payment-id="<?php echo htmlspecialchars($payment_id); ?>">
                        <td class="p-4 font-mono font-medium"><?php echo htmlspecialchars($payment_id); ?></td>
                        <td class="p-4">
                            <div class="font-medium"><?php echo htmlspecialchars($payment['contact_name'] ?? 'N/A'); ?></div>
                            <div class="text-sm text-gray-500"><?php echo htmlspecialchars($payment['contact_person'] ?? ''); ?></div>
                        </td>
                        <td class="p-4">
                            <?php if (!empty($payment['invoice_number'])): ?>
                                <span class="font-mono text-sm"><?php echo htmlspecialchars($payment['invoice_number']); ?></span>
                            <?php else: ?>
                                <span class="text-gray-400 text-sm">No invoice</span>
                            <?php endif; ?>
                        </td>
                        <td class="p-4">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium 
                                <?php echo ($payment['type'] ?? '') === 'Receive' ? 'bg-green-100 text-green-800' : 'bg-blue-100 text-blue-800'; ?>">
                                <?php echo ($payment['type'] ?? '') === 'Receive' ? 'Receive' : 'Make'; ?>
                            </span>
                        </td>
                        <td class="p-4 text-gray-600"><?php echo htmlspecialchars($payment['payment_date'] ?? ''); ?></td>
                        <td class="p-4 font-medium text-gray-800 amount-value" 
                            data-value="₱<?php echo number_format((float)($payment['amount'] ?? 0), 2); ?>"
                            id="amount-<?php echo $counter; ?>"
                            data-row-index="<?php echo $counter; ?>">
                            <?php 
                                if ($individual_visible) {
                                    echo '₱' . number_format((float)($payment['amount'] ?? 0), 2);
                                } else {
                                    echo '₱ ••••••••';
                                }
                            ?>
                        </td>
                        <td class="p-4">
                            <?php
                            $method = $payment['payment_method'] ?? 'Cash';
                            $method_class = match($method) {
                                'Cash' => 'method-cash',
                                'Check' => 'method-check',
                                'Bank Transfer' => 'method-transfer',
                                'Credit Card' => 'method-card',
                                default => 'method-cash'
                            };
                            ?>
                            <span class="payment-method-badge <?php echo $method_class; ?>">
                                <?php echo htmlspecialchars($method); ?>
                            </span>
                        </td>
                        <td class="p-4 font-mono text-sm"><?php echo htmlspecialchars($payment['reference_number'] ?? '-'); ?></td>
                        <td class="p-4">
                            <?php
                            $status = $payment['status'] ?? 'Pending';
                            $status_class = match($status) {
                                'Completed' => 'status-completed',
                                'Processing' => 'status-processing',
                                'Scheduled' => 'status-pending',
                                'Cancelled' => 'status-cancelled',
                                default => 'status-pending'
                            };
                            ?>
                            <span class="status-badge <?php echo $status_class; ?>">
                                <?php echo htmlspecialchars($status); ?>
                            </span>
                        </td>
                        <td class="p-4">
                            <button class="visibility-toggle px-4 py-2 text-sm font-medium" 
                                    onclick="togglePaymentVisibility(<?php echo $counter; ?>)" 
                                    id="toggle-<?php echo $counter; ?>" 
                                    data-showing="<?php echo $individual_visible ? 'true' : 'false'; ?>">
                                <i class="fas <?php echo $individual_visible ? 'fa-eye' : 'fa-eye-slash'; ?> mr-2"></i>
                                <?php echo $individual_visible ? 'Hide' : 'Show'; ?>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="10" class="p-8 text-center text-gray-500">
                            <i class='bx bx-folder-open text-3xl mb-2 text-gray-300'></i>
                            <div>No payments found.</div>
                            <button class="text-brand-primary hover:underline mt-2" onclick="openPaymentModal()">Record your first payment</button>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

            

    <!-- AP/AR Notification Modal -->
    <div id="notification-modal" class="modal">
        <div class="modal-content">
            <div class="flex justify-between items-center mb-6">
                <h2 class="text-xl font-bold text-gray-800">AP/AR Notifications</h2>
                <button class="close-modal text-gray-400 hover:text-gray-600 text-2xl">&times;</button>
            </div>
            <div id="notification-modal-list" class="space-y-4">
                <?php if (count($notifications) > 0): ?>
                    <?php if ($notification_count > 0): ?>
                        <div class="flex justify-end mb-4">
                            <button id="mark-all-read-btn" 
                                    class="px-4 py-2 bg-brand-primary text-white rounded-lg hover:bg-brand-primary-hover transition text-sm font-medium">
                                <i class='bx bx-check-double mr-2'></i>
                                Mark All as Read (<?php echo $notification_count; ?>)
                            </button>
                        </div>
                    <?php endif; ?>
                    
                    <?php foreach ($notifications as $notification): ?>
                    <div class="flex items-start gap-3 p-4 rounded-lg <?php echo (!isset($notification['read']) || !$notification['read']) ? 'bg-blue-50' : 'bg-gray-50'; ?> hover:bg-gray-100 transition" onclick="window.location.href='<?php echo htmlspecialchars($notification['link'] ?? 'payment_entry.php'); ?>'">
                        <div class="w-10 h-10 rounded-lg <?php echo (!isset($notification['read']) || !$notification['read']) ? 'bg-blue-100' : 'bg-gray-100'; ?> flex items-center justify-center flex-shrink-0">
                            <i class='bx <?php echo (!isset($notification['read']) || !$notification['read']) ? 'bx-bell-ring' : 'bx-bell'; ?> <?php echo (!isset($notification['read']) || !$notification['read']) ? 'text-blue-500' : 'text-gray-500'; ?>'></i>
                        </div>
                        <div class="flex-1">
                            <div class="flex justify-between items-start">
                                <div class="font-medium text-gray-800 text-sm">Payment Notification</div>
                                <?php if (!isset($notification['read']) || !$notification['read']): ?>
                                    <span class="w-2 h-2 rounded-full bg-blue-500 mt-1 flex-shrink-0"></span>
                                <?php endif; ?>
                            </div>
                            <div class="text-sm text-gray-600 mt-1"><?php echo htmlspecialchars($notification['message'] ?? ''); ?></div>
                            <div class="text-xs text-gray-400 mt-2"><?php echo isset($notification['timestamp']) ? date('M j, Y g:i A', $notification['timestamp']) : ''; ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="text-center py-8 text-gray-500">
                        <i class='bx bx-bell text-3xl mb-2 text-gray-300'></i>
                        <div>No AP/AR notifications</div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Add Payment Modal -->
    <div id="payment-modal" class="modal">
        <div class="modal-content">
            <div class="flex justify-between items-center mb-6">
                <h2 class="text-xl font-bold text-gray-800">Record Payment</h2>
                <button class="close-modal text-gray-400 hover:text-gray-600 text-2xl">&times;</button>
            </div>
            
            <form id="payment-form" method="POST">
                <input type="hidden" name="action" id="payment-action" value="add_payment">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Payment ID *</label>
                        <input type="text" name="payment_id" id="payment-number" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-brand-primary focus:border-transparent" required readonly>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Payment Type *</label>
                        <select name="type" id="payment-type" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-brand-primary focus:border-transparent" required onchange="updatePaymentNumber(); updateContactOptions(this.value);">
                            <option value="">Select Type</option>
                            <option value="Receive">Receive Payment (AR)</option>
                            <option value="Make">Make Payment (AP)</option>
                        </select>
                    </div>
                </div>
                
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Contact *</label>
                    <select name="contact_id" id="contact-id" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-brand-primary focus:border-transparent" required onchange="loadContactInvoices()">
                        <option value="">Select Contact</option>
                    </select>
                </div>
                
                <div id="invoice-selection" class="bg-gray-50 border border-gray-200 rounded-lg p-4 mb-4" style="display: none;">
                    <h4 class="font-medium mb-3 text-gray-800">Select Invoice to Pay</h4>
                    <div id="invoice-options">
                    </div>
                    <div class="mt-3">
                        <label class="flex items-center">
                            <input type="checkbox" id="no-invoice" class="mr-2">
                            <span class="text-sm text-gray-600">Record payment without invoice</span>
                        </label>
                    </div>
                </div>
                
                <input type="hidden" name="invoice_id" id="selected-invoice-id">
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Payment Date *</label>
                        <input type="date" name="payment_date" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-brand-primary focus:border-transparent" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Amount *</label>
                        <input type="number" name="amount" id="payment-amount" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-brand-primary focus:border-transparent" step="0.01" min="0.01" required>
                    </div>
                </div>
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Payment Method *</label>
                        <select name="payment_method" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-brand-primary focus:border-transparent" required>
                            <option value="">Select Method</option>
                            <option value="Cash">Cash</option>
                            <option value="Check">Check</option>
                            <option value="Bank Transfer">Bank Transfer</option>
                            <option value="Credit Card">Credit Card</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">OR Number *</label>
                        <input type="text" name="reference_number" id="or-number" 
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-brand-primary focus:border-transparent bg-gray-100 text-gray-600 cursor-not-allowed" 
                               required readonly>
                        <p class="text-xs text-gray-500 mt-1"></p>
                    </div>
                </div>
                
                <div class="mb-6">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Notes</label>
                    <textarea name="notes" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-brand-primary focus:border-transparent" rows="3" placeholder="Additional payment notes"></textarea>
                </div>
                
                <div class="flex space-x-4">
                    <button type="button" class="flex-1 px-4 py-2 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 transition close-modal">Cancel</button>
                    <button type="submit" class="flex-1 px-4 py-2 bg-brand-primary text-white rounded-lg hover:bg-brand-primary-hover transition">Record Payment</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    // GLOBAL VISIBILITY STATE
    let allAmountsVisible = <?php echo $show_numbers ? 'true' : 'false'; ?>;
    let individualVisibility = {};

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

        initializeCommonFeatures();
        
        // Initialize global toggle button
        const globalToggle = document.getElementById('global-visibility-toggle');
        if (globalToggle) {
            const icon = globalToggle.querySelector('i');
            if (allAmountsVisible) {
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
                globalToggle.setAttribute('title', 'Hide All Amounts');
            } else {
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
                globalToggle.setAttribute('title', 'Show All Amounts');
            }
        }

        // Initialize payment form
        updateContactOptions('Receive');
        generateOrNumber();
        
        <?php if (isset($_SESSION['prefill_payment'])): ?>
        setTimeout(() => {
            openPaymentModal();
            setTimeout(() => {
                document.getElementById('payment-type').value = '<?php echo $_SESSION['prefill_payment']['type']; ?>';
                updatePaymentNumber();
                updateContactOptions('<?php echo $_SESSION['prefill_payment']['type']; ?>');
                setTimeout(() => {
                    document.getElementById('contact-id').value = '<?php echo $_SESSION['prefill_payment']['contact_id']; ?>';
                    loadContactInvoices();
                    setTimeout(() => {
                        document.getElementById('selected-invoice-id').value = '<?php echo $_SESSION['prefill_payment']['invoice_id']; ?>';
                        document.getElementById('payment-amount').value = '<?php echo $_SESSION['prefill_payment']['amount']; ?>';
                        document.getElementById('invoice-selection').style.display = 'block';
                    }, 500);
                }, 500);
            }, 500);
        }, 1000);
        <?php unset($_SESSION['prefill_payment']); ?>
        <?php endif; ?>
    });

    // GLOBAL VISIBILITY TOGGLE
    const globalVisibilityToggle = document.getElementById('global-visibility-toggle');

    function toggleAllAmounts() {
        allAmountsVisible = !allAmountsVisible;
        
        const allAmountElements = document.querySelectorAll('.amount-value, .stat-value[data-value*="₱"]');
        allAmountElements.forEach(element => {
            if (allAmountsVisible) {
                const actualAmount = element.getAttribute('data-value');
                if (actualAmount) {
                    element.textContent = actualAmount;
                    element.classList.remove('hidden-amount');
                }
            } else {
                element.textContent = '₱ ••••••••';
                element.classList.add('hidden-amount');
            }
        });
        
        const toggleButtons = document.querySelectorAll('[id^="toggle-"]');
        toggleButtons.forEach(button => {
            const id = button.id.replace('toggle-', '');
            individualVisibility[id] = allAmountsVisible;
            updateToggleButton(button, allAmountsVisible);
        });
        
        const icon = globalVisibilityToggle.querySelector('i');
        if (allAmountsVisible) {
            icon.classList.remove('fa-eye-slash');
            icon.classList.add('fa-eye');
            globalVisibilityToggle.setAttribute('title', 'Hide All Amounts');
        } else {
            icon.classList.remove('fa-eye');
            icon.classList.add('fa-eye-slash');
            globalVisibilityToggle.setAttribute('title', 'Show All Amounts');
        }
        
        fetch('?toggle_numbers=1', { method: 'GET' })
            .catch(error => console.error('Error toggling visibility:', error));
    }

    if (globalVisibilityToggle) {
        globalVisibilityToggle.addEventListener('click', toggleAllAmounts);
    }

    function togglePaymentVisibility(paymentNumber) {
    const amountElement = document.getElementById(`amount-${paymentNumber}`);
    const toggleButton = document.getElementById(`toggle-${paymentNumber}`);
    
    individualVisibility[paymentNumber] = !individualVisibility[paymentNumber];
    const isVisible = individualVisibility[paymentNumber];
    
    if (amountElement) {
        if (isVisible) {
            const actualAmount = amountElement.getAttribute('data-value');
            amountElement.textContent = actualAmount;
            amountElement.classList.remove('hidden-amount');
        } else {
            amountElement.textContent = '₱ ••••••••';
            amountElement.classList.add('hidden-amount');
        }
    }
    
    updateToggleButton(toggleButton, isVisible);
    
    fetch(`?toggle_payment_visibility=1&payment_id=payment_${paymentNumber}`, { method: 'GET' })
        .catch(error => console.error('Error toggling payment visibility:', error));
}

function updateToggleButton(button, isVisible) {
    if (!button) return;
    
    if (isVisible) {
        button.innerHTML = '<i class="fas fa-eye mr-2"></i> Hide';
        button.classList.add('showing');
        button.setAttribute('title', 'Hide Amount');
    } else {
        button.innerHTML = '<i class="fas fa-eye-slash mr-2"></i> Show';
        button.classList.remove('showing');
        button.setAttribute('title', 'Show Amount');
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

        // Notification modal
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
        
        window.addEventListener('click', function(e) {
            if (e.target.classList.contains('modal')) {
                e.target.style.display = 'none';
                document.body.style.overflow = 'auto';
            }
        });
        
        // Mark all as read
        const markAllReadBtn = document.getElementById('mark-all-read-btn');
        if (markAllReadBtn) {
            markAllReadBtn.addEventListener('click', function(e) {
                e.stopPropagation();
                
                fetch('?mark_notifications_read=1')
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            const unreadItems = document.querySelectorAll('.bg-blue-50');
                            unreadItems.forEach(item => {
                                item.classList.remove('bg-blue-50');
                                item.classList.add('bg-gray-50');
                                const icon = item.querySelector('i');
                                if (icon) {
                                    icon.classList.remove('bx-bell-ring', 'text-blue-500');
                                    icon.classList.add('bx-bell', 'text-gray-500');
                                }
                            });
                            
                            document.querySelectorAll('.bg-blue-500').forEach(dot => dot.remove());
                            
                            const badge = document.querySelector('.notification-badge');
                            if (badge) {
                                badge.remove();
                            }
                            
                            markAllReadBtn.style.display = 'none';
                        }
                    })
                    .catch(error => {
                        console.error('Error marking notifications as read:', error);
                    });
            });
        }
    }

    // ============= PAYMENT FUNCTIONS =============

    function openPaymentModal() {
        const modal = document.getElementById('payment-modal');
        
        if (modal) {
            const form = document.getElementById('payment-form');
            if (form) form.reset();
            
            updatePaymentNumber();
            generateOrNumber();
            
            document.getElementById('invoice-selection').style.display = 'none';
            document.getElementById('selected-invoice-id').value = '';
            document.getElementById('payment-amount').value = '';
            
            const noInvoiceCheckbox = document.getElementById('no-invoice');
            if (noInvoiceCheckbox) noInvoiceCheckbox.checked = false;
            
            const paymentType = document.getElementById('payment-type');
            if (!paymentType.value) {
                paymentType.value = 'Receive';
                updateContactOptions('Receive');
            }
            
            const today = new Date().toISOString().split('T')[0];
            const dateInputs = document.querySelectorAll('input[name="payment_date"]');
            dateInputs.forEach(input => {
                if (input) input.value = today;
            });
            
            modal.style.display = 'block';
            document.body.style.overflow = 'hidden';
        }
    }

    function updatePaymentNumber() {
        const type = document.getElementById('payment-type').value;
        const numberField = document.getElementById('payment-number');
        
        if (type) {
            const prefix = type === 'Receive' ? 'PMT' : 'V-PMT';
            const year = new Date().getFullYear();
            const timestamp = Date.now().toString().slice(-6);
            numberField.value = `${prefix}-${year}-${timestamp}`;
        } else {
            numberField.value = '';
        }
    }

    // FIXED: generateOrNumber function
    function generateOrNumber() {
        const orNumberField = document.getElementById('or-number');
        if (!orNumberField) return;
        
        // Show loading state
        orNumberField.value = 'Generating...';
        orNumberField.classList.add('bg-gray-100');
        orNumberField.disabled = true;
        
        // Use XMLHttpRequest
        const xhr = new XMLHttpRequest();
        xhr.open('GET', '?generate_or_number=1&t=' + Date.now(), true);
        xhr.setRequestHeader('Accept', 'application/json');
        
        xhr.onload = function() {
            orNumberField.classList.remove('bg-gray-100');
            orNumberField.disabled = false;
            
            if (xhr.status === 200) {
                try {
                    const data = JSON.parse(xhr.responseText);
                    if (data && data.or_number) {
                        orNumberField.value = data.or_number;
                    } else {
                        throw new Error('Invalid response format');
                    }
                } catch (e) {
                    console.error('Error parsing JSON:', e);
                    // Fallback
                    const year = new Date().getFullYear();
                    const timestamp = Date.now().toString().slice(-5);
                    orNumberField.value = `OR-${year}-${timestamp}`;
                }
            } else {
                console.error('HTTP Error:', xhr.status);
                // Fallback
                const year = new Date().getFullYear();
                const timestamp = Date.now().toString().slice(-5);
                orNumberField.value = `OR-${year}-${timestamp}`;
            }
        };
        
        xhr.onerror = function() {
            console.error('Network error');
            orNumberField.classList.remove('bg-gray-100');
            orNumberField.disabled = false;
            // Fallback
            const year = new Date().getFullYear();
            const timestamp = Date.now().toString().slice(-5);
            orNumberField.value = `OR-${year}-${timestamp}`;
        };
        
        xhr.send();
    }

    function updateContactOptions(type) {
        const contactSelect = document.getElementById('contact-id');
        if (!contactSelect) return;
        
        document.getElementById('invoice-selection').style.display = 'none';
        document.getElementById('selected-invoice-id').value = '';
        document.getElementById('payment-amount').value = '';
        
        const noInvoiceCheckbox = document.getElementById('no-invoice');
        if(noInvoiceCheckbox) noInvoiceCheckbox.checked = false;

        contactSelect.innerHTML = '<option value="">Select Contact</option>';
        
        <?php if (isset($customers) && count($customers) > 0): ?>
        if (type === 'Receive') {
            <?php foreach ($customers as $customer): ?>
            contactSelect.innerHTML += `<option value="<?php echo $customer['id']; ?>">
                <?php echo htmlspecialchars(addslashes($customer['name'])); ?> 
                (<?php echo htmlspecialchars($customer['contact_id'] ?? ''); ?>)
            </option>`;
            <?php endforeach; ?>
        }
        <?php endif; ?>
        
        <?php if (isset($vendors) && count($vendors) > 0): ?>
        if (type === 'Make') {
            <?php foreach ($vendors as $vendor): ?>
            contactSelect.innerHTML += `<option value="<?php echo $vendor['id']; ?>">
                <?php echo htmlspecialchars(addslashes($vendor['name'])); ?>
                (<?php echo htmlspecialchars($vendor['contact_id'] ?? ''); ?>)
            </option>`;
            <?php endforeach; ?>
        }
        <?php endif; ?>
    }

    function loadContactInvoices() {
        const contactId = document.getElementById('contact-id').value;
        const paymentType = document.getElementById('payment-type').value;
        const invoiceSelection = document.getElementById('invoice-selection');
        const invoiceOptions = document.getElementById('invoice-options');
        
        if (contactId && paymentType) {
            invoiceSelection.style.display = 'block';
            invoiceOptions.innerHTML = '<div class="text-center py-4"><div class="spinner"></div>Loading invoices...</div>';
            
            fetch(`?get_contact_invoices=1&contact_id=${contactId}&type=${paymentType === 'Receive' ? 'Receivable' : 'Payable'}`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.json();
                })
                .then(invoices => {
                    renderInvoiceOptions(invoices);
                })
                .catch(error => {
                    console.error('Error loading invoices:', error);
                    invoiceOptions.innerHTML = '<div class="text-center py-4 text-gray-500">Error loading invoices</div>';
                });
        } else {
            invoiceSelection.style.display = 'none';
        }
        
        const noInvoiceCheckbox = document.getElementById('no-invoice');
        if (noInvoiceCheckbox) {
            const newCheckbox = noInvoiceCheckbox.cloneNode(true);
            noInvoiceCheckbox.parentNode.replaceChild(newCheckbox, noInvoiceCheckbox);
            
            newCheckbox.addEventListener('change', function() {
                if (this.checked) {
                    document.getElementById('selected-invoice-id').value = '';
                    if (invoiceOptions) {
                        invoiceOptions.style.opacity = '0.5';
                        document.querySelectorAll('.invoice-option').forEach(option => {
                            option.style.pointerEvents = 'none';
                        });
                    }
                } else {
                    if (invoiceOptions) {
                        invoiceOptions.style.opacity = '1';
                        document.querySelectorAll('.invoice-option').forEach(option => {
                            option.style.pointerEvents = 'auto';
                        });
                    }
                }
            });
        }
    }

    function renderInvoiceOptions(invoices) {
        const invoiceOptions = document.getElementById('invoice-options');
        
        if (!invoices || invoices.length === 0) {
            invoiceOptions.innerHTML = '<div class="text-center py-4 text-gray-500">No outstanding invoices found for this contact.</div>';
            return;
        }
        
        let html = '';
        invoices.forEach(invoice => {
            html += `
                <div class="flex justify-between items-center p-3 border border-gray-200 rounded-lg mb-2 hover:bg-gray-50 cursor-pointer invoice-option" 
                      data-invoice-id="${invoice.id}" 
                      onclick="selectInvoice(this, '${invoice.id}', '${invoice.outstanding_balance}')">
                    <div class="flex-1">
                        <div class="font-medium text-gray-800">${invoice.invoice_number || 'No invoice number'}</div>
                        <div class="text-sm text-gray-600">
                            Amount: ${formatNumber(invoice.amount)} | 
                            Outstanding: ${formatNumber(invoice.outstanding_balance)} | 
                            Due: ${invoice.due_date || 'N/A'}
                        </div>
                    </div>
                    <div class="flex items-center">
                        <input type="radio" name="invoice_radio" class="mr-2" id="invoice_${invoice.id}">
                    </div>
                </div>
            `;
        });
        
        invoiceOptions.innerHTML = html;
    }

    function selectInvoice(element, invoiceId, outstandingBalance) {
        document.getElementById('selected-invoice-id').value = invoiceId;
        document.getElementById('payment-amount').value = outstandingBalance;
        
        document.querySelectorAll('.invoice-option').forEach(option => {
            option.classList.remove('border-brand-primary', 'bg-blue-50');
        });
        element.classList.add('border-brand-primary', 'bg-blue-50');
        const radio = element.querySelector('input[type="radio"]');
        if (radio) radio.checked = true;
    }

    function formatNumber(number) {
        if (allAmountsVisible) {
            return '₱' + parseFloat(number).toFixed(2).replace(/\d(?=(\d{3})+\.)/g, '$&,');
        } else {
            return '₱ ••••••••';
        }
    }
    </script>
</body>
</html>