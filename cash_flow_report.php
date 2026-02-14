<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/database.php';

try {
    // --- DB connection ---
    $database = new Database();
    $db = $database->getConnection();
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    error_log("Database connection error: " . $e->getMessage());
    http_response_code(500);
    die("Database connection error. Please try again later.");
}

// --- Auth Guard ---
if (empty($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$user_id = (int)$_SESSION['user_id'];
if ($user_id <= 0) {
    header("Location: index.php");
    exit;
}

// --- Logout Logic ---
if (isset($_GET['logout']) && $_GET['logout'] === 'true') {
    $_SESSION = [];
    session_destroy();
    header("Location: index.php");
    exit;
}

// --- Load Current User ---
$u = $db->prepare("SELECT id, name, username, role FROM users WHERE id = ?");
$u->execute([$user_id]);
$user = $u->fetch();
if (!$user) {
    header("Location: index.php");
    exit;
}

// --- Handle Date Filters ---
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-01-01'); 
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-t'); 
$period = isset($_GET['period']) ? $_GET['period'] : 'monthly';

// --- Handle CSV Export (protected by password verification from frontend) ---
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    // Security check is done via frontend modal before redirecting here
    
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="cash_flow_report_' . date('Y-m-d') . '.csv"');
    
    $output = fopen('php://output', 'w');
    
    // CSV headers
    fputcsv($output, ['Cash Flow Report', 'Period: ' . $start_date . ' to ' . $end_date]);
    fputcsv($output, ['']); // Empty line
    fputcsv($output, ['Category', 'Description', 'Amount', 'Date', 'Type']);
    
    // Get data for CSV
    $cash_flow_data = getCashFlowData($db, $start_date, $end_date);
    
    foreach ($cash_flow_data['cash_flow'] as $category => $items) {
        foreach ($items as $item) {
            fputcsv($output, [
                $category,
                $item['description'],
                $item['amount'],
                $item['date'],
                $item['type']
            ]);
        }
    }
    
    fputcsv($output, ['']); // Empty line
    fputcsv($output, ['Total Cash Inflow', '', $cash_flow_data['total_inflow']]);
    fputcsv($output, ['Total Cash Outflow', '', $cash_flow_data['total_outflow']]);
    fputcsv($output, ['Net Cash Flow', '', $cash_flow_data['net_cash_flow']]);
    
    fclose($output);
    exit;
}

// --- FIXED FUNCTION: getCashFlowData ---
function getCashFlowData(PDO $db, string $start_date, string $end_date): array {
    $data = [
        'cash_flow' => [],
        'total_inflow' => 0,
        'total_outflow' => 0,
        'net_cash_flow' => 0,
        'summary_by_category' => []
    ];
    
    try {
        // --- 1. CASH INFLOWS (PERA PASOK) ---
        $inflowSql = "
            SELECT 
                'Collections' as category,
                CONCAT('Payment from ', COALESCE(bc.name, 'Unknown'), ' (Ref: ', p.reference_number, ')') as description,
                p.amount as amount,
                p.payment_date as date,
                'Inflow' as type
            FROM payments p
            LEFT JOIN business_contacts bc ON p.contact_id = bc.id
            WHERE p.type = 'Receive' 
            AND p.status IN ('Completed', 'Paid')
            AND DATE(p.payment_date) BETWEEN ? AND ?
        ";

        // --- 2. CASH OUTFLOWS (PERA LABAS) ---
        $outflowSql1 = "
            SELECT 
                'Disbursements' as category,
                CONCAT(dr.description, ' (', dr.department, ')') as description,
                dr.amount as amount,
                dr.date_requested as date,
                'Outflow' as type
            FROM disbursement_requests dr
            WHERE dr.status IN ('Approved', 'Released', 'Completed')
            AND DATE(dr.date_requested) BETWEEN ? AND ?
        ";

        $outflowSql2 = "
            SELECT 
                'Bill Payments' as category,
                CONCAT('Payment to ', COALESCE(bc.name, 'Vendor')) as description,
                p.amount as amount,
                p.payment_date as date,
                'Outflow' as type
            FROM payments p
            LEFT JOIN business_contacts bc ON p.contact_id = bc.id
            WHERE p.type = 'Pay'
            AND p.status = 'Completed'
            AND DATE(p.payment_date) BETWEEN ? AND ?
        ";
        
        $finalSql = "$inflowSql UNION ALL $outflowSql1 UNION ALL $outflowSql2 ORDER BY date DESC";
        
        $stmt = $db->prepare($finalSql);
        $stmt->execute([
            $start_date, $end_date,
            $start_date, $end_date,
            $start_date, $end_date
        ]);
        
        $transactions = $stmt->fetchAll();
        
        foreach ($transactions as $transaction) {
            $category = $transaction['category'];
            $type = $transaction['type'];
            $amount = (float)$transaction['amount'];
            
            if (!isset($data['cash_flow'][$category])) {
                $data['cash_flow'][$category] = [];
            }
            
            $data['cash_flow'][$category][] = [
                'description' => $transaction['description'],
                'amount' => $amount,
                'date' => $transaction['date'],
                'type' => $type
            ];
            
            if ($type === 'Inflow') {
                $data['total_inflow'] += $amount;
            } else {
                $data['total_outflow'] += $amount;
            }
            
            if (!isset($data['summary_by_category'][$category])) {
                $data['summary_by_category'][$category] = ['inflow' => 0, 'outflow' => 0];
            }
            
            if ($type === 'Inflow') {
                $data['summary_by_category'][$category]['inflow'] += $amount;
            } else {
                $data['summary_by_category'][$category]['outflow'] += $amount;
            }
        }
        
        $data['net_cash_flow'] = $data['total_inflow'] - $data['total_outflow'];
        
    } catch (Exception $e) {
        error_log("Error getting cash flow data: " . $e->getMessage());
    }
    
    return $data;
}

function getCashFlowTrend(PDO $db, string $period = 'monthly'): array {
    $labels = [];
    $inflowData = [];
    $outflowData = [];
    $netData = [];
    
    try {
        if ($period === 'yearly') {
            for ($i = 11; $i >= 0; $i--) {
                $date = date('Y-m', strtotime("-$i months"));
                $labels[] = date('M Y', strtotime($date . '-01'));
                
                $start = date('Y-m-01', strtotime($date . '-01'));
                $end = date('Y-m-t', strtotime($date . '-01'));
                
                $monthData = getMonthlyCashFlow($db, $start, $end);
                $inflowData[] = $monthData['inflow'];
                $outflowData[] = $monthData['outflow'];
                $netData[] = $monthData['net'];
            }
        } elseif ($period === 'quarterly') {
            $currentQuarter = ceil(date('n') / 3);
            $currentYear = date('Y');
            
            for ($i = 3; $i >= 0; $i--) {
                $quarter = $currentQuarter - $i;
                $year = $currentYear;
                
                if ($quarter < 1) {
                    $quarter += 4;
                    $year--;
                }
                
                $labels[] = "Q{$quarter} {$year}";
                
                $startMonth = (($quarter - 1) * 3) + 1;
                $endMonth = $startMonth + 2;
                
                $start = date("{$year}-{$startMonth}-01");
                $end = date("{$year}-{$endMonth}-t");
                
                $quarterData = getMonthlyCashFlow($db, $start, $end);
                $inflowData[] = $quarterData['inflow'];
                $outflowData[] = $quarterData['outflow'];
                $netData[] = $quarterData['net'];
            }
        } else {
            for ($i = 5; $i >= 0; $i--) {
                $date = date('Y-m', strtotime("-$i months"));
                $labels[] = date('M Y', strtotime($date . '-01'));
                
                $start = date('Y-m-01', strtotime($date . '-01'));
                $end = date('Y-m-t', strtotime($date . '-01'));
                
                $monthData = getMonthlyCashFlow($db, $start, $end);
                $inflowData[] = $monthData['inflow'];
                $outflowData[] = $monthData['outflow'];
                $netData[] = $monthData['net'];
            }
        }
    } catch (Exception $e) {
        error_log("Error getting cash flow trend: " . $e->getMessage());
    }
    
    return [
        'labels' => $labels,
        'inflow' => $inflowData,
        'outflow' => $outflowData,
        'net' => $netData
    ];
}

function getMonthlyCashFlow(PDO $db, string $start_date, string $end_date): array {
    $inflow = 0;
    $outflow = 0;
    
    try {
        $inflowSql = "
            SELECT COALESCE(SUM(i.paid_amount), 0) as total
            FROM invoices i
            WHERE i.type = 'Receivable' 
            AND i.status = 'Paid'
            AND DATE(i.created_at) BETWEEN ? AND ?
            
            UNION ALL
            
            SELECT COALESCE(SUM(p.amount), 0) as total
            FROM payments p
            WHERE p.type = 'Receive'
            AND DATE(p.payment_date) BETWEEN ? AND ?
        ";
        
        $stmt = $db->prepare($inflowSql);
        $stmt->execute([$start_date, $end_date, $start_date, $end_date]);
        
        while ($row = $stmt->fetch()) {
            $inflow += (float)$row['total'];
        }
        
        $outflowSql = "
            SELECT COALESCE(SUM(i.paid_amount), 0) as total
            FROM invoices i
            WHERE i.type = 'Payable' 
            AND i.status = 'Paid'
            AND DATE(i.created_at) BETWEEN ? AND ?
            
            UNION ALL
            
            SELECT COALESCE(SUM(dr.amount), 0) as total
            FROM disbursement_requests dr
            WHERE dr.status = 'Approved'
            AND DATE(dr.date_requested) BETWEEN ? AND ?
        ";
        
        $stmt = $db->prepare($outflowSql);
        $stmt->execute([$start_date, $end_date, $start_date, $end_date]);
        
        while ($row = $stmt->fetch()) {
            $outflow += (float)$row['total'];
        }
        
    } catch (Exception $e) {
        error_log("Error getting monthly cash flow: " . $e->getMessage());
    }
    
    return [
        'inflow' => $inflow,
        'outflow' => $outflow,
        'net' => $inflow - $outflow
    ];
}

function getCashFlowForecast(PDO $db): array {
    $forecast = [];
    
    try {
        $inflowAvgSql = "
            SELECT AVG(monthly_total) as avg_inflow FROM (
                SELECT 
                    DATE_FORMAT(i.created_at, '%Y-%m') as month,
                    SUM(i.paid_amount) as monthly_total
                FROM invoices i
                WHERE i.type = 'Receivable' 
                AND i.status = 'Paid'
                AND i.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                GROUP BY DATE_FORMAT(i.created_at, '%Y-%m')
                
                UNION ALL
                
                SELECT 
                    DATE_FORMAT(p.payment_date, '%Y-%m') as month,
                    SUM(p.amount) as monthly_total
                FROM payments p
                WHERE p.type = 'Receive'
                AND p.payment_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                GROUP BY DATE_FORMAT(p.payment_date, '%Y-%m')
            ) as inflow_data
        ";
        
        $stmt = $db->query($inflowAvgSql);
        $avgInflow = $stmt->fetch()['avg_inflow'] ?? 0;
        
        $outflowAvgSql = "
            SELECT AVG(monthly_total) as avg_outflow FROM (
                SELECT 
                    DATE_FORMAT(i.created_at, '%Y-%m') as month,
                    SUM(i.paid_amount) as monthly_total
                FROM invoices i
                WHERE i.type = 'Payable' 
                AND i.status = 'Paid'
                AND i.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                GROUP BY DATE_FORMAT(i.created_at, '%Y-%m')
                
                UNION ALL
                
                SELECT 
                    DATE_FORMAT(dr.date_requested, '%Y-%m') as month,
                    SUM(dr.amount) as monthly_total
                FROM disbursement_requests dr
                WHERE dr.status = 'Approved'
                AND dr.date_requested >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                GROUP BY DATE_FORMAT(dr.date_requested, '%Y-%m')
            ) as outflow_data
        ";
        
        $stmt = $db->query($outflowAvgSql);
        $avgOutflow = $stmt->fetch()['avg_outflow'] ?? 0;
        
        $currentMonth = date('Y-m');
        for ($i = 1; $i <= 3; $i++) {
            $forecastMonth = date('Y-m', strtotime("+$i months"));
            $forecast[] = [
                'month' => date('M Y', strtotime($forecastMonth . '-01')),
                'projected_inflow' => $avgInflow * (1 + (rand(5, 15) / 100)),
                'projected_outflow' => $avgOutflow * (1 + (rand(5, 15) / 100)),
                'projected_net' => ($avgInflow * (1 + (rand(5, 15) / 100))) - ($avgOutflow * (1 + (rand(5, 15) / 100)))
            ];
        }
        
    } catch (Exception $e) {
        error_log("Error getting cash flow forecast: " . $e->getMessage());
    }
    
    return $forecast;
}

// --- Get Data ---
$cash_flow_data = getCashFlowData($db, $start_date, $end_date);
$cash_flow_trend = getCashFlowTrend($db, $period);
$cash_flow_forecast = getCashFlowForecast($db);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.5, user-scalable=yes" />
    <title>Cash Flow Report - Financial Dashboard</title>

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
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        
        html, body {
            font-size: 16px;
            width: 100%;
            height: 100%;
            overflow-x: hidden;
            background-color: #F0FDF4;
        }
        
        body {
            display: flex;
            flex-direction: column;
            min-height: 100vh;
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
        
        .stat-card {
            transition: all 0.3s ease;
            border: 1px solid #D1FAE5;
            background: white;
            width: 100%;
        }
        
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1);
            border-color: #34D399;
        }
        
        .cash-inflow {
            color: #059669;
            background-color: #D1FAE5;
        }
        
        .cash-outflow {
            color: #DC2626;
            background-color: #FEE2E2;
        }
        
        .cash-net {
            color: #2563EB;
            background-color: #DBEAFE;
        }
        
        .chart-container {
            height: 320px;
            position: relative;
            width: 100%;
        }
        
        .modal {
            display: none;
            position: fixed;
            z-index: 2000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            overflow-y: auto;
        }
        
        .modal-content {
            background-color: white;
            margin: 10% auto;
            padding: 2rem;
            border-radius: 1rem;
            width: 90%;
            max-width: 400px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        }
        
        .table-row-hover:hover {
            background-color: #F9FAFB;
        }
        
        .hidden-amount {
            letter-spacing: 3px;
            font-family: monospace;
            user-select: none;
        }
        
        /* Print styles */
        @media print {
            .no-print {
                display: none !important;
            }
            
            body {
                background: white !important;
            }
            
            .stat-card {
                box-shadow: none !important;
                border: 1px solid #ddd !important;
            }
        }
        
        /* Mobile specific fixes */
        @media (max-width: 768px) {
            html {
                font-size: 14px;
            }
            
            .chart-container {
                height: 250px;
            }
            
            .container-padding {
                padding-left: 0.75rem !important;
                padding-right: 0.75rem !important;
            }
            
            .modal-content {
                margin: 20% auto;
                padding: 1.5rem;
            }
        }
        
        /* Container width fixes */
        .main-container {
            max-width: 100%;
            width: 100%;
            margin-left: auto;
            margin-right: auto;
            padding-left: 1.5rem;
            padding-right: 1.5rem;
        }
        
        @media (min-width: 1280px) {
            .main-container {
                padding-left: 2rem;
                padding-right: 2rem;
            }
        }
        
        /* Table fixes */
        .table-responsive {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 800px;
        }
        
        /* Full width layout */
        .full-width {
            width: 100%;
            box-sizing: border-box;
        }
        
        /* Fix for the header alignment */
        .header-container {
            width: 100%;
            padding-left: 1.5rem;
            padding-right: 1.5rem;
        }
        
        @media (min-width: 768px) {
            .header-container {
                padding-left: 2rem;
                padding-right: 2rem;
            }
        }
        
        /* Toggle button styles */
        .section-toggle-btn {
            padding: 0.5rem 0.75rem;
            border-radius: 0.375rem;
            font-size: 0.75rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s ease-in-out;
            border: 1px solid #059669;
            background-color: #F0FDF4;
            color: #059669;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
        }

        .section-toggle-btn:hover {
            background-color: #059669;
            color: white;
        }

        .section-toggle-btn i {
            font-size: 0.75rem;
        }
    </style>
</head>
<body class="bg-brand-background-main">

    <!-- Main Wrapper - Full Width -->
    <div class="w-full">
        <!-- TOP HEADER - Fixed width -->
        <header class="h-16 bg-white flex items-center justify-between px-4 sm:px-6 lg:px-8 relative
                       shadow-[0_2px_8px_rgba(0,0,0,0.06)] w-full">
            
            <div class="flex items-center gap-3 flex-1 min-w-0">
                <button onclick="window.history.back()"
                    class="w-10 h-10 rounded-xl hover:bg-gray-100 active:bg-gray-200 transition flex items-center justify-center flex-shrink-0 no-print">
                    <i class="fas fa-arrow-left text-gray-600"></i>
                </button>
                <div class="min-w-0">
                    <h1 class="text-base sm:text-lg font-bold text-gray-800 truncate">
                        Cash Flow Report
                    </h1>
                    <p class="text-xs text-gray-500 truncate">
                        Period: <?php echo date('F d, Y', strtotime($start_date)) . ' - ' . date('F d, Y', strtotime($end_date)); ?>
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2 sm:gap-3 lg:gap-4 flex-shrink-0 no-print">
                <!-- Visibility Toggle -->
                <button id="visibility-toggle" class="w-10 h-10 rounded-xl hover:bg-gray-100 active:bg-gray-200 transition flex items-center justify-center relative flex-shrink-0"
                        title="Toggle Amount Visibility">
                    <i class="fa-solid fa-eye-slash text-gray-600 text-sm"></i>
                </button>

                <!-- Divider -->
                <div class="h-8 w-px bg-gray-200 hidden sm:block"></div>

                <!-- User Profile -->
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 sm:w-9 sm:h-9 rounded-full bg-white shadow overflow-hidden flex items-center justify-center border border-gray-100 flex-shrink-0">
                        <div class="w-full h-full flex items-center justify-center font-bold text-brand-primary bg-emerald-50 text-sm sm:text-base">
                            <?php echo strtoupper(substr($user['name'], 0, 1)); ?>
                        </div>
                    </div>
                    <div class="hidden md:flex flex-col items-start text-left">
                        <span class="text-xs sm:text-sm font-bold text-gray-700 truncate max-w-[120px]">
                            <?php echo htmlspecialchars($user['name']); ?>
                        </span>
                        <span class="text-[10px] text-gray-500 font-medium uppercase truncate max-w-[120px]">
                            <?php echo ucfirst(htmlspecialchars($user['role'])); ?>
                        </span>
                    </div>
                </div>
            </div>
        </header>

        <!-- Main Content - Full Width with proper padding -->
        <main class="main-container py-6">
            <!-- Filters Section -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 sm:p-6 mb-6 no-print w-full">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
                    <h2 class="text-lg font-bold text-gray-800">Report Filters</h2>
                    <div class="flex flex-wrap gap-3">
                        <a href="dashboard8.php" class="px-4 py-2 bg-gray-600 text-white rounded-lg hover:bg-gray-700 transition flex items-center gap-2 text-sm">
                            <i class="fas fa-arrow-left"></i> Back to Dashboard
                        </a>
                        
                        <button onclick="openSecurityModal('export')" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 transition flex items-center gap-2 text-sm">
                            <i class="fas fa-file-csv"></i> Export CSV
                        </button>
                    </div>
                </div>
                
                <form method="GET" action="" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Start Date</label>
                        <input type="date" name="start_date" value="<?php echo $start_date; ?>" 
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-primary focus:border-transparent">
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">End Date</label>
                        <input type="date" name="end_date" value="<?php echo $end_date; ?>" 
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-primary focus:border-transparent">
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Period View</label>
                        <select name="period" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-brand-primary focus:border-transparent">
                            <option value="monthly" <?php echo $period === 'monthly' ? 'selected' : ''; ?>>Monthly (Last 6 months)</option>
                            <option value="quarterly" <?php echo $period === 'quarterly' ? 'selected' : ''; ?>>Quarterly (Last 4 quarters)</option>
                            <option value="yearly" <?php echo $period === 'yearly' ? 'selected' : ''; ?>>Yearly (Last 12 months)</option>
                        </select>
                    </div>
                    
                    <div class="flex items-end">
                        <button type="submit" class="w-full px-4 py-2 bg-brand-primary text-white rounded-lg hover:bg-brand-primary-hover transition font-medium">
                            Apply Filters
                        </button>
                    </div>
                </form>
                
                <!-- Quick Date Range Buttons -->
                <div class="flex flex-wrap gap-2 mt-4">
                    <button type="button" onclick="setDateRange('today')" class="px-3 py-1.5 text-sm bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition">
                        Today
                    </button>
                    <button type="button" onclick="setDateRange('week')" class="px-3 py-1.5 text-sm bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition">
                        This Week
                    </button>
                    <button type="button" onclick="setDateRange('month')" class="px-3 py-1.5 text-sm bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition">
                        This Month
                    </button>
                    <button type="button" onclick="setDateRange('quarter')" class="px-3 py-1.5 text-sm bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition">
                        This Quarter
                    </button>
                    <button type="button" onclick="setDateRange('year')" class="px-3 py-1.5 text-sm bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition">
                        This Year
                    </button>
                </div>
            </div>

            <!-- Summary Stats - Full width grid -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 sm:gap-6 mb-6 w-full">
                <div class="stat-card rounded-xl p-4 sm:p-6 cash-inflow">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium">Total Cash Inflow</p>
                            <p class="text-xl sm:text-2xl font-bold mt-2 stat-value" data-value="₱<?php echo number_format($cash_flow_data['total_inflow'], 2); ?>">
                                ••••••••
                            </p>
                        </div>
                        <div class="p-3 rounded-full bg-white/50">
                            <i class='bx bx-trending-up text-xl sm:text-2xl'></i>
                        </div>
                    </div>
                    <div class="mt-4 text-xs sm:text-sm">
                        <span class="font-medium">Period:</span> 
                        <?php echo date('M d', strtotime($start_date)) . ' - ' . date('M d, Y', strtotime($end_date)); ?>
                    </div>
                </div>
                
                <div class="stat-card rounded-xl p-4 sm:p-6 cash-outflow">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium">Total Cash Outflow</p>
                            <p class="text-xl sm:text-2xl font-bold mt-2 stat-value" data-value="₱<?php echo number_format($cash_flow_data['total_outflow'], 2); ?>">
                                ••••••••
                            </p>
                        </div>
                        <div class="p-3 rounded-full bg-white/50">
                            <i class='bx bx-trending-down text-xl sm:text-2xl'></i>
                        </div>
                    </div>
                    <div class="mt-4 text-xs sm:text-sm">
                        <span class="font-medium">Period:</span> 
                        <?php echo date('M d', strtotime($start_date)) . ' - ' . date('M d, Y', strtotime($end_date)); ?>
                    </div>
                </div>
                
                <div class="stat-card rounded-xl p-4 sm:p-6 cash-net">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium">Net Cash Flow</p>
                            <p class="text-xl sm:text-2xl font-bold mt-2 stat-value" data-value="₱<?php echo number_format($cash_flow_data['net_cash_flow'], 2); ?>">
                                ••••••••
                            </p>
                        </div>
                        <div class="p-3 rounded-full bg-white/50">
                            <i class='bx bx-line-chart text-xl sm:text-2xl'></i>
                        </div>
                    </div>
                    <div class="mt-4 text-xs sm:text-sm">
                        <span class="font-medium <?php echo $cash_flow_data['net_cash_flow'] >= 0 ? 'text-green-600' : 'text-red-600'; ?>">
                            <?php echo $cash_flow_data['net_cash_flow'] >= 0 ? 'Positive Cash Flow' : 'Negative Cash Flow'; ?>
                        </span>
                    </div>
                </div>
            </div>

            <!-- Charts Section - Full width -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 sm:gap-6 mb-6 w-full">
                <!-- Cash Flow Trend Chart -->
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 sm:p-6">
                    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3 mb-6">
                        <h3 class="text-lg font-bold text-gray-800">Cash Flow Trend</h3>
                        <div class="flex flex-wrap items-center gap-4">
                            <div class="flex items-center gap-2">
                                <div class="w-3 h-3 rounded-full bg-brand-primary"></div>
                                <span class="text-xs sm:text-sm text-gray-500">Inflow</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <div class="w-3 h-3 rounded-full bg-emerald-400"></div>
                                <span class="text-xs sm:text-sm text-gray-500">Outflow</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <div class="w-3 h-3 rounded-full bg-blue-500"></div>
                                <span class="text-xs sm:text-sm text-gray-500">Net</span>
                            </div>
                        </div>
                    </div>
                    <div class="chart-container w-full">
                        <canvas id="cashFlowChart" style="width:100%; height:100%;"></canvas>
                    </div>
                </div>

                <!-- Category Distribution Chart -->
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 sm:p-6">
                    <div class="flex justify-between items-center mb-6">
                        <h3 class="text-lg font-bold text-gray-800">Cash Flow by Category</h3>
                    </div>
                    <div class="chart-container w-full">
                        <canvas id="categoryChart" style="width:100%; height:100%;"></canvas>
                    </div>
                </div>
            </div>

            <!-- Cash Flow Details -->
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden mb-6 w-full">
    <div class="p-4 sm:p-6 border-b border-gray-100">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
            <div class="flex items-center gap-3">
                <h3 class="text-lg font-bold text-gray-800">Cash Flow Details</h3>
                <button id="details-toggle-btn" class="section-toggle-btn no-print" title="Toggle Amounts Visibility">
                    <i class="fa-solid fa-eye-slash"></i>
                    Hide Amounts
                </button>
            </div>
            <span class="text-xs sm:text-sm text-gray-500">
                <?php 
                $totalItems = 0;
                foreach ($cash_flow_data['cash_flow'] as $items) {
                    $totalItems += count($items);
                }
                echo "Total: " . $totalItems . " transactions";
                ?>
            </span>
        </div>
    </div>
    
    <div class="table-responsive">
        <?php if (empty($cash_flow_data['cash_flow'])): ?>
            <div class="p-8 text-center text-gray-500">
                <i class='bx bx-folder-open text-3xl mb-2 text-gray-300'></i>
                <div>No cash flow transactions found for the selected period</div>
            </div>
        <?php else: ?>
            <table class="w-full min-w-[800px]" style="table-layout: fixed;">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="text-left p-3 sm:p-4 text-xs sm:text-sm font-medium text-gray-500" style="width: 15%;">Date</th>
                        <th class="text-left p-3 sm:p-4 text-xs sm:text-sm font-medium text-gray-500" style="width: 15%;">Category</th>
                        <th class="text-left p-3 sm:p-4 text-xs sm:text-sm font-medium text-gray-500" style="width: 40%;">Description</th>
                        <th class="text-left p-3 sm:p-4 text-xs sm:text-sm font-medium text-gray-500" style="width: 15%;">Type</th>
                        <th class="text-right p-3 sm:p-4 text-xs sm:text-sm font-medium text-gray-500" style="width: 15%;">Amount</th>
                    </tr>
                </thead>
                <tbody id="cash-flow-details-body">
                    <?php 
                    $savedDetailsVisibility = isset($_COOKIE['cash_flow_details_visible']) ? $_COOKIE['cash_flow_details_visible'] === 'true' : true;
                    
                    foreach ($cash_flow_data['cash_flow'] as $category => $items): 
                        foreach ($items as $item): 
                            $amountClass = $savedDetailsVisibility ? '' : 'hidden-amount';
                            $displayAmount = $savedDetailsVisibility ? '₱' . number_format($item['amount'], 2) : '••••••••';
                            $typeClass = $item['type'] === 'Inflow' ? 'text-green-600 bg-green-50' : 'text-red-600 bg-red-50';
                            $amountSign = $item['type'] === 'Inflow' ? '' : '-';
                    ?>
                    <tr class="table-row-hover border-b border-gray-100 last:border-0">
                        <td class="p-3 sm:p-4 text-gray-600">
                            <span class="text-xs sm:text-sm"><?php echo date('M d, Y', strtotime($item['date'])); ?></span>
                        </td>
                        <td class="p-3 sm:p-4">
                            <span class="px-2 py-1 bg-gray-100 rounded text-xs font-medium text-gray-700"><?php echo htmlspecialchars($category); ?></span>
                        </td>
                        <td class="p-3 sm:p-4 text-gray-800 max-w-xs truncate" title="<?php echo htmlspecialchars($item['description']); ?>">
                            <span class="text-xs sm:text-sm"><?php echo htmlspecialchars($item['description']); ?></span>
                        </td>
                        <td class="p-3 sm:p-4">
                            <span class="px-2 sm:px-3 py-1 rounded-full text-xs font-medium <?php echo $typeClass; ?>">
                                <?php echo $item['type']; ?>
                            </span>
                        </td>
                        <td class="p-3 sm:p-4 text-right font-medium <?php echo $item['type'] === 'Inflow' ? 'text-green-600' : 'text-red-600'; ?>">
                            <span class="cash-flow-details-amount <?php echo $amountClass; ?> text-xs sm:text-sm block w-full text-right" 
                                  data-original="<?php echo ($item['type'] === 'Outflow' ? '-' : '') . '₱' . number_format($item['amount'], 2); ?>"
                                  style="display: block; width: 100%; text-align: right;">
                                <?php echo $amountSign . $displayAmount; ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

            <!-- Forecast Section -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 sm:p-6 w-full">
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3 mb-6">
                    <div class="flex items-center gap-3">
                        <h3 class="text-lg font-bold text-gray-800">Cash Flow Forecast (Next 3 Months)</h3>
                        <button id="forecast-toggle-btn" class="section-toggle-btn no-print" title="Toggle Amounts Visibility">
                            <i class="fa-solid fa-eye-slash"></i>
                            Hide Amounts
                        </button>
                    </div>
                    <span class="text-xs sm:text-sm text-gray-500">Based on historical data</span>
                </div>
                
                <div class="table-responsive">
                    <table class="w-full min-w-[800px]">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="text-left p-3 sm:p-4 text-xs sm:text-sm font-medium text-gray-500">Month</th>
                                <th class="text-left p-3 sm:p-4 text-xs sm:text-sm font-medium text-gray-500">Projected Inflow</th>
                                <th class="text-left p-3 sm:p-4 text-xs sm:text-sm font-medium text-gray-500">Projected Outflow</th>
                                <th class="text-left p-3 sm:p-4 text-xs sm:text-sm font-medium text-gray-500">Projected Net</th>
                                <th class="text-left p-3 sm:p-4 text-xs sm:text-sm font-medium text-gray-500">Status</th>
                            </tr>
                        </thead>
                        <tbody id="cash-flow-forecast-body">
                            <?php 
                            $savedForecastVisibility = isset($_COOKIE['cash_flow_forecast_visible']) ? $_COOKIE['cash_flow_forecast_visible'] === 'true' : true;
                            
                            foreach ($cash_flow_forecast as $forecast): 
                                $inflowClass = $savedForecastVisibility ? '' : 'hidden-amount';
                                $outflowClass = $savedForecastVisibility ? '' : 'hidden-amount';
                                $netClass = $savedForecastVisibility ? '' : 'hidden-amount';
                                
                                $displayInflow = $savedForecastVisibility ? '₱' . number_format($forecast['projected_inflow'], 2) : '••••••••';
                                $displayOutflow = $savedForecastVisibility ? '₱' . number_format($forecast['projected_outflow'], 2) : '••••••••';
                                $displayNet = $savedForecastVisibility ? '₱' . number_format($forecast['projected_net'], 2) : '••••••••';
                            ?>
                            <tr class="table-row-hover border-b border-gray-100 last:border-0">
                                <td class="p-3 sm:p-4 font-medium text-gray-800">
                                    <span class="text-xs sm:text-sm"><?php echo $forecast['month']; ?></span>
                                </td>
                                <td class="p-3 sm:p-4 text-green-600 forecast-inflow <?php echo $inflowClass; ?>"
                                    data-original="₱<?php echo number_format($forecast['projected_inflow'], 2); ?>">
                                    <span class="text-xs sm:text-sm"><?php echo $displayInflow; ?></span>
                                </td>
                                <td class="p-3 sm:p-4 text-red-600 forecast-outflow <?php echo $outflowClass; ?>"
                                    data-original="₱<?php echo number_format($forecast['projected_outflow'], 2); ?>">
                                    <span class="text-xs sm:text-sm"><?php echo $displayOutflow; ?></span>
                                </td>
                                <td class="p-3 sm:p-4 font-bold forecast-net <?php echo $netClass; ?> <?php echo $forecast['projected_net'] >= 0 ? 'text-green-600' : 'text-red-600'; ?>"
                                    data-original="₱<?php echo number_format($forecast['projected_net'], 2); ?>">
                                    <span class="text-xs sm:text-sm"><?php echo $displayNet; ?></span>
                                </td>
                                <td class="p-3 sm:p-4">
                                    <span class="px-2 sm:px-3 py-1 rounded-full text-xs font-medium 
                                        <?php echo $forecast['projected_net'] >= ($forecast['projected_inflow'] * 0.2) 
                                            ? 'bg-green-50 text-green-600' 
                                            : ($forecast['projected_net'] >= 0 
                                                ? 'bg-yellow-50 text-yellow-600' 
                                                : 'bg-red-50 text-red-600'); ?>">
                                        <?php 
                                        if ($forecast['projected_net'] >= ($forecast['projected_inflow'] * 0.2)) {
                                            echo 'Healthy';
                                        } elseif ($forecast['projected_net'] >= 0) {
                                            echo 'Moderate';
                                        } else {
                                            echo 'At Risk';
                                        }
                                        ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <div class="mt-6 p-4 bg-blue-50 rounded-lg border border-blue-100">
                    <div class="flex items-start gap-3">
                        <i class='bx bx-info-circle text-blue-500 text-xl mt-0.5 flex-shrink-0'></i>
                        <div>
                            <h4 class="font-medium text-blue-800 text-sm sm:text-base">Forecast Analysis</h4>
                            <p class="text-xs sm:text-sm text-blue-600 mt-1">
                                This forecast is based on the average cash flow patterns from the last 6 months. 
                                For more accurate predictions, consider seasonal trends and upcoming business events.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Security Password Modal -->
    <div id="security-modal" class="modal no-print">
        <div class="modal-content">
            <div class="text-center mb-6">
                <div class="mx-auto w-12 h-12 bg-blue-100 rounded-full flex items-center justify-center mb-3">
                    <i class="bx bx-lock-alt text-2xl text-blue-600"></i>
                </div>
                <h3 class="text-lg font-bold text-gray-800">Security Check</h3>
                <p class="text-sm text-gray-500">Enter your password to proceed.</p>
            </div>

            <form id="security-form" onsubmit="verifyPassword(event)">
                <input type="hidden" id="action-type">
                
                <div class="mb-4">
                    <input type="password" id="sec-password" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none" placeholder="Enter Password" required autofocus>
                    <p id="sec-error" class="text-xs text-red-500 mt-2 hidden text-center"></p>
                </div>
                
                <div class="flex gap-3">
                    <button type="button" onclick="closeSecurityModal()" class="flex-1 py-2.5 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition">
                        Cancel
                    </button>
                    <button type="submit" id="sec-btn" class="flex-1 py-2.5 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition">
                        Verify
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // ========== PASSWORD SECURITY MODAL ==========
        let currentAction = '';

        function openSecurityModal(action) {
            currentAction = action;
            const modal = document.getElementById('security-modal');
            const input = document.getElementById('sec-password');
            const error = document.getElementById('sec-error');
            const actionType = document.getElementById('action-type');
            
            actionType.value = action;
            modal.style.display = 'block';
            input.value = '';
            error.classList.add('hidden');
            
            // Focus on input after modal is visible
            setTimeout(() => {
                input.focus();
            }, 100);
        }

        function closeSecurityModal() {
            document.getElementById('security-modal').style.display = 'none';
        }

        function verifyPassword(e) {
            e.preventDefault();
            const password = document.getElementById('sec-password').value;
            const btn = document.getElementById('sec-btn');
            const error = document.getElementById('sec-error');
            
            if (!password) {
                error.innerText = 'Password is required.';
                error.classList.remove('hidden');
                return;
            }
            
            const originalText = btn.innerText;
            btn.innerText = 'Verifying...';
            btn.disabled = true;

            // Create api/verify_password.php file with this endpoint
            fetch('api/verify_password.php', {
                method: 'POST',
                headers: { 
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ password: password })
            })
            .then(res => {
                if (!res.ok) {
                    throw new Error('Network response was not ok');
                }
                return res.json();
            })
            .then(data => {
                if (data.success) {
                    closeSecurityModal();
                    if (currentAction === 'print') {
                        // Allow time for modal to close
                        setTimeout(() => {
                            window.print();
                        }, 200);
                    } else if (currentAction === 'export') {
                        // Redirect to same page with export param
                        const params = new URLSearchParams(window.location.search);
                        params.set('export', 'csv');
                        window.location.href = window.location.pathname + '?' + params.toString();
                    }
                } else {
                    error.innerText = data.message || 'Incorrect password.';
                    error.classList.remove('hidden');
                    document.getElementById('sec-password').value = '';
                    document.getElementById('sec-password').focus();
                }
            })
            .catch(err => {
                console.error('Error:', err);
                error.innerText = 'System error. Please try again.';
                error.classList.remove('hidden');
            })
            .finally(() => {
                btn.innerText = originalText;
                btn.disabled = false;
            });
        }

        // Close modal on outside click
        window.onclick = function(event) {
            const modal = document.getElementById('security-modal');
            if (event.target == modal) {
                closeSecurityModal();
            }
        }

        // Close modal on ESC key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeSecurityModal();
            }
        });

        // ========== CHART INITIALIZATION ==========
        document.addEventListener('DOMContentLoaded', function() {
            // Initialize Charts
            initializeCharts();
            
            // Initialize Visibility Toggle
            initializeVisibility();
            
            // Initialize Section Toggles
            initializeSectionToggles();
            
            // Set up quick date range buttons
            setupDateRangeButtons();
        });
        
        function initializeCharts() {
            // Cash Flow Trend Chart
            const cashFlowCtx = document.getElementById('cashFlowChart');
            if (cashFlowCtx) {
                const trendData = <?php echo json_encode($cash_flow_trend); ?>;
                
                new Chart(cashFlowCtx, {
                    type: 'line',
                    data: {
                        labels: trendData.labels,
                        datasets: [
                            {
                                label: 'Cash Inflow',
                                data: trendData.inflow,
                                borderColor: '#059669',
                                backgroundColor: 'rgba(5, 150, 105, 0.1)',
                                borderWidth: 2,
                                tension: 0.4,
                                fill: true
                            },
                            {
                                label: 'Cash Outflow',
                                data: trendData.outflow,
                                borderColor: '#34D399',
                                backgroundColor: 'rgba(52, 211, 153, 0.1)',
                                borderWidth: 2,
                                tension: 0.4,
                                fill: true
                            },
                            {
                                label: 'Net Cash Flow',
                                data: trendData.net,
                                borderColor: '#3B82F6',
                                backgroundColor: 'rgba(59, 130, 246, 0.1)',
                                borderWidth: 2,
                                tension: 0.4,
                                fill: false,
                                borderDash: [5, 5]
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
                            tooltip: {
                                mode: 'index',
                                intersect: false,
                                callbacks: {
                                    label: function(context) {
                                        return context.dataset.label + ': ₱' + context.parsed.y.toLocaleString();
                                    }
                                }
                            }
                        }
                    }
                });
            }
            
            // Category Distribution Chart
            const categoryCtx = document.getElementById('categoryChart');
            if (categoryCtx) {
                const categoryData = <?php echo json_encode($cash_flow_data['summary_by_category']); ?>;
                
                const categories = Object.keys(categoryData);
                const inflowData = categories.map(cat => categoryData[cat].inflow);
                const outflowData = categories.map(cat => categoryData[cat].outflow);
                
                new Chart(categoryCtx, {
                    type: 'bar',
                    data: {
                        labels: categories,
                        datasets: [
                            {
                                label: 'Inflow',
                                data: inflowData,
                                backgroundColor: '#059669',
                                borderRadius: 6,
                            },
                            {
                                label: 'Outflow',
                                data: outflowData.map(value => -value),
                                backgroundColor: '#EF4444',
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
                                        return '₱' + Math.abs(value/1000).toFixed(0) + 'K'; 
                                    }
                                }
                            },
                            x: { 
                                grid: { display: false }
                            }
                        },
                        plugins: { 
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        const label = context.dataset.label;
                                        const value = Math.abs(context.parsed.y);
                                        return label + ': ₱' + value.toLocaleString();
                                    }
                                }
                            }
                        }
                    }
                });
            }
        }
        
        function initializeSectionToggles() {
            // Cash Flow Details Toggle
            const detailsToggle = document.getElementById('details-toggle-btn');
            if (detailsToggle) {
                const savedDetailsVisibility = getCookie('cash_flow_details_visible') === 'true';
                const isVisible = savedDetailsVisibility !== null ? savedDetailsVisibility : true;
                
                updateDetailsToggleButton(detailsToggle, isVisible);
                
                detailsToggle.addEventListener('click', function() {
                    const currentVisibility = getCookie('cash_flow_details_visible') === 'true';
                    const newVisibility = currentVisibility !== null ? !currentVisibility : false;
                    
                    setCookie('cash_flow_details_visible', newVisibility, 30);
                    updateDetailsVisibility(newVisibility);
                    updateDetailsToggleButton(this, newVisibility);
                });
            }
            
            // Cash Flow Forecast Toggle
            const forecastToggle = document.getElementById('forecast-toggle-btn');
            if (forecastToggle) {
                const savedForecastVisibility = getCookie('cash_flow_forecast_visible') === 'true';
                const isVisible = savedForecastVisibility !== null ? savedForecastVisibility : true;
                
                updateForecastToggleButton(forecastToggle, isVisible);
                
                forecastToggle.addEventListener('click', function() {
                    const currentVisibility = getCookie('cash_flow_forecast_visible') === 'true';
                    const newVisibility = currentVisibility !== null ? !currentVisibility : false;
                    
                    setCookie('cash_flow_forecast_visible', newVisibility, 30);
                    updateForecastVisibility(newVisibility);
                    updateForecastToggleButton(this, newVisibility);
                });
            }
        }
        
        function updateDetailsToggleButton(button, isVisible) {
            const icon = button.querySelector('i');
            if (isVisible) {
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
                button.innerHTML = '<i class="fa-solid fa-eye"></i> Hide Amounts';
                button.title = "Hide Amounts";
            } else {
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
                button.innerHTML = '<i class="fa-solid fa-eye-slash"></i> Show Amounts';
                button.title = "Show Amounts";
            }
        }
        
        function updateForecastToggleButton(button, isVisible) {
            const icon = button.querySelector('i');
            if (isVisible) {
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
                button.innerHTML = '<i class="fa-solid fa-eye"></i> Hide Amounts';
                button.title = "Hide Amounts";
            } else {
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
                button.innerHTML = '<i class="fa-solid fa-eye-slash"></i> Show Amounts';
                button.title = "Show Amounts";
            }
        }
        
        function updateDetailsVisibility(show) {
    const amountElements = document.querySelectorAll('.cash-flow-details-amount');
    amountElements.forEach(element => {
        const original = element.getAttribute('data-original');
        if (show) {
            element.textContent = original;
            element.classList.remove('hidden-amount');
        } else {
            // Remove the sign for hidden display
            let hiddenText = '••••••••';
            if (original && original.startsWith('-')) {
                hiddenText = '-' + hiddenText;
            }
            element.textContent = hiddenText;
            element.classList.add('hidden-amount');
        }
        // Ensure right alignment is maintained
        element.style.textAlign = 'right';
        element.style.display = 'block';
        element.style.width = '100%';
    });
}
        
        function updateForecastVisibility(show) {
            // Update inflow amounts
            const inflowElements = document.querySelectorAll('.forecast-inflow');
            inflowElements.forEach(element => {
                const amountSpan = element.querySelector('span');
                if (!amountSpan) return;
                
                const original = element.getAttribute('data-original');
                if (show) {
                    amountSpan.textContent = original;
                    element.classList.remove('hidden-amount');
                } else {
                    amountSpan.textContent = '••••••••';
                    element.classList.add('hidden-amount');
                }
            });
            
            // Update outflow amounts
            const outflowElements = document.querySelectorAll('.forecast-outflow');
            outflowElements.forEach(element => {
                const amountSpan = element.querySelector('span');
                if (!amountSpan) return;
                
                const original = element.getAttribute('data-original');
                if (show) {
                    amountSpan.textContent = original;
                    element.classList.remove('hidden-amount');
                } else {
                    amountSpan.textContent = '••••••••';
                    element.classList.add('hidden-amount');
                }
            });
            
            // Update net amounts
            const netElements = document.querySelectorAll('.forecast-net');
            netElements.forEach(element => {
                const amountSpan = element.querySelector('span');
                if (!amountSpan) return;
                
                const original = element.getAttribute('data-original');
                if (show) {
                    amountSpan.textContent = original;
                    element.classList.remove('hidden-amount');
                } else {
                    amountSpan.textContent = '••••••••';
                    element.classList.add('hidden-amount');
                }
            });
        }
        
        function initializeVisibility() {
            const visibilityToggle = document.getElementById('visibility-toggle');
            if (!visibilityToggle) return;
            
            // Check saved preference
            const savedVisibility = getCookie('cash_flow_visible') === 'true';
            updateMainVisibility(savedVisibility);
            
            // Set initial icon
            const icon = visibilityToggle.querySelector('i');
            if (savedVisibility) {
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
                visibilityToggle.title = "Hide All Amounts";
            } else {
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
                visibilityToggle.title = "Show All Amounts";
            }
            
            // Toggle visibility
            visibilityToggle.addEventListener('click', function() {
                const currentVisibility = getCookie('cash_flow_visible') === 'true';
                const newVisibility = !currentVisibility;
                
                setCookie('cash_flow_visible', newVisibility, 30);
                updateMainVisibility(newVisibility);
                
                const icon = this.querySelector('i');
                if (newVisibility) {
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
        
        function updateMainVisibility(show) {
            // Update stat values
            const statElements = document.querySelectorAll('.stat-value');
            statElements.forEach(element => {
                const actualValue = element.getAttribute('data-value');
                if (show) {
                    element.textContent = actualValue;
                    element.classList.remove('hidden-amount');
                } else {
                    element.textContent = '••••••••';
                    element.classList.add('hidden-amount');
                }
            });
        }
        
        function setCookie(name, value, days) {
            const date = new Date();
            date.setTime(date.getTime() + (days * 24 * 60 * 60 * 1000));
            const expires = "expires=" + date.toUTCString();
            document.cookie = name + "=" + value + ";" + expires + ";path=/";
        }
        
        function getCookie(name) {
            const nameEQ = name + "=";
            const ca = document.cookie.split(';');
            for(let i = 0; i < ca.length; i++) {
                let c = ca[i];
                while (c.charAt(0) === ' ') c = c.substring(1);
                if (c.indexOf(nameEQ) === 0) return c.substring(nameEQ.length);
            }
            return null;
        }
        
        function setupDateRangeButtons() {
            window.setDateRange = function(range) {
                const today = new Date();
                let startDate, endDate;
                
                switch(range) {
                    case 'today':
                        startDate = today.toISOString().split('T')[0];
                        endDate = startDate;
                        break;
                    case 'week':
                        const firstDay = new Date(today.setDate(today.getDate() - today.getDay()));
                        const lastDay = new Date(today.setDate(today.getDate() - today.getDay() + 6));
                        startDate = firstDay.toISOString().split('T')[0];
                        endDate = lastDay.toISOString().split('T')[0];
                        break;
                    case 'month':
                        startDate = new Date(today.getFullYear(), today.getMonth(), 1).toISOString().split('T')[0];
                        endDate = new Date(today.getFullYear(), today.getMonth() + 1, 0).toISOString().split('T')[0];
                        break;
                    case 'quarter':
                        const quarter = Math.floor(today.getMonth() / 3);
                        startDate = new Date(today.getFullYear(), quarter * 3, 1).toISOString().split('T')[0];
                        endDate = new Date(today.getFullYear(), quarter * 3 + 3, 0).toISOString().split('T')[0];
                        break;
                    case 'year':
                        startDate = new Date(today.getFullYear(), 0, 1).toISOString().split('T')[0];
                        endDate = new Date(today.getFullYear(), 11, 31).toISOString().split('T')[0];
                        break;
                }
                
                document.querySelector('input[name="start_date"]').value = startDate;
                document.querySelector('input[name="end_date"]').value = endDate;
                
                document.querySelector('form').submit();
            };
        }
    </script>
</body>
</html>