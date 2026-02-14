<?php
// seed_forecast.php
// UPDATED: Distributes data across 4 Departments (Core 1, Core 2, HR, Logistics)

require_once 'database.php';

try {
    $database = new Database();
    $db = $database->getConnection();
    
    // Enable errors for debugging
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // FORMAT: [Date, Amount, Description, Department]
    $sample_data = [
        // SEPTEMBER 2025
        ['2025-09-15', 5000,  'Office Supplies & Ink',   'Core 2'],
        ['2025-09-20', 12000, 'Fleet Fuel & Gas',        'Logistics'],
        ['2025-09-30', 7000,  'Internet & Utilities',    'Core 2'],

        // OCTOBER 2025
        ['2025-10-05', 15000, 'Field Operations Budget', 'Core 1'],
        ['2025-10-15', 8500,  'Team Building Event',     'HR Department'],
        ['2025-10-25', 4500,  'Vehicle Oil Change',      'Logistics'],

        // NOVEMBER 2025
        ['2025-11-10', 18000, 'Staff Training Seminar',  'HR Department'],
        ['2025-11-20', 12000, 'Server Maintenance Fee',  'Core 2'],
        ['2025-11-28', 25000, 'Loan System Upgrade',     'Core 1'],

        // DECEMBER 2025 (High Expenses due to Year End)
        ['2025-12-05', 35000, '13th Month Pay Fund',     'HR Department'],
        ['2025-12-15', 20000, 'Christmas Party Budget',  'Core 2'],
        ['2025-12-28', 8000,  'Year End Inventory',      'Logistics'],

        // JANUARY 2026
        ['2026-01-10', 18000, 'Business Permit Renewal', 'Core 2'],
        ['2026-01-20', 22000, 'Recruitment Ads',         'HR Department'],
        ['2026-01-30', 19500, 'Software Subscription',   'Core 2'],

        // FEBRUARY 2026 (Current)
        ['2026-02-02', 25000, 'New Laptops Downpayment', 'Logistics'],
        ['2026-02-05', 14000, 'Field Allowance Batch 1', 'Core 1']
    ];

    // SQL Insert Statement
    $sql = "INSERT INTO disbursement_requests 
            (requested_by, department, amount, status, date_requested, description, payment_method) 
            VALUES (:uid, :dept, :amt, 'Approved', :date, :desc, 'Cash')";
            
    $stmt = $db->prepare($sql);

    $count = 0;
    foreach ($sample_data as $row) {
        $stmt->execute([
            ':uid'  => '0',         // Default User ID (Admin)
            ':date' => $row[0],     // Date
            ':amt'  => $row[1],     // Amount
            ':desc' => $row[2],     // Description
            ':dept' => $row[3]      // Department (Core 1, Core 2, HR, Logistics)
        ]);
        $count++;
    }

    echo "<h1 style='color:green; font-family:sans-serif;'>SUCCESS! ✅</h1>";
    echo "<p>Successfully inserted <strong>$count</strong> records distributed across 4 departments.</p>";
    echo "<ul>";
    echo "<li><strong>Core 1:</strong> Operations & Field Budget</li>";
    echo "<li><strong>Core 2:</strong> Utilities & Permits</li>";
    echo "<li><strong>HR Department:</strong> Training & Bonuses</li>";
    echo "<li><strong>Logistics:</strong> Fuel & Equipment</li>";
    echo "</ul>";
    echo "<p><a href='budget_forecast.php' style='background:blue; color:white; padding:10px; text-decoration:none; border-radius:5px;'>Check Forecast Graph 🚀</a></p>";

} catch (Exception $e) {
    echo "<h1 style='color:red; font-family:sans-serif;'>Error ❌</h1>";
    echo "<pre>" . $e->getMessage() . "</pre>";
}
?>