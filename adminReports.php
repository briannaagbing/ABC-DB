<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL); // Uncomment during development
// ini_set('display_errors', 1); // Uncomment during development
// ***************************************************************

session_start();

// 1. Check Admin Authentication
if (!isset($_SESSION['admin_id'])) {
    header("Location: signIn.php"); // Adjust to your admin login page
    exit();
}

// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root"; // Use a dedicated user in production
$password = "";     // Use a strong password in production
$database = "ABC_DB"; // Make sure this matches your DB name
$pdo = null;          // Initialize PDO variable
$dbError = '';        // Initialize DB Error message

// Status to consider for completed sales/bestsellers
$completedStatus = 'Delivered'; // Use the status that signifies a completed sale

// Initialize report data arrays
$dailySales = []; $weeklySales = [];
$monthlySalesLabels = []; $monthlySalesData = [];
$yearlySalesLabels = []; $yearlySalesData = [];
$bestSellingLabels = []; $bestSellingData = [];

// --- Connect to Database and Fetch Report Data ---
try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    // --- Execute Report Queries ---

    // Monthly Sales (Last 24 Months)
    $monthlySalesQuery = "
        SELECT DATE_FORMAT(o.OrderDate, '%Y-%m') AS period, SUM(o.TotalAmount) AS total_sales
        FROM Orders o
        WHERE o.OrderStatus = :status AND o.OrderDate >= DATE_SUB(CURDATE(), INTERVAL 24 MONTH)
        GROUP BY period
        ORDER BY period ASC";
    $monthlySalesStmt = $pdo->prepare($monthlySalesQuery);
    $monthlySalesStmt->execute([':status' => $completedStatus]);
    $monthlySalesRaw = $monthlySalesStmt->fetchAll();
    foreach ($monthlySalesRaw as $sale) {
        $monthlySalesLabels[] = $sale['period'];
        $monthlySalesData[] = $sale['total_sales'];
    }

    // Yearly Sales
    $yearlySalesQuery = "
        SELECT YEAR(o.OrderDate) AS period, SUM(o.TotalAmount) AS total_sales
        FROM Orders o
        WHERE o.OrderStatus = :status
        GROUP BY period
        ORDER BY period ASC";
    $yearlySalesStmt = $pdo->prepare($yearlySalesQuery);
    $yearlySalesStmt->execute([':status' => $completedStatus]);
    $yearlySalesRaw = $yearlySalesStmt->fetchAll();
    foreach ($yearlySalesRaw as $sale) {
        $yearlySalesLabels[] = $sale['period'];
        $yearlySalesData[] = $sale['total_sales'];
    }

    // Best Selling Items (Top 10 by Quantity)
    $bestSellingItemsQuery = "
        SELECT pt.Product_name, SUM(oi.Quantity) AS total_sold
        FROM OrderItems oi
        JOIN Orders o ON oi.OrderID = o.OrderID
        JOIN ProductTable pt ON oi.ProductID = pt.Product_ID
        WHERE o.OrderStatus = :status
        GROUP BY pt.Product_ID, pt.Product_name
        ORDER BY total_sold DESC
        LIMIT 10";
    $bestSellingItemsStmt = $pdo->prepare($bestSellingItemsQuery);
    $bestSellingItemsStmt->execute([':status' => $completedStatus]);
    $bestSellingItemsRaw = $bestSellingItemsStmt->fetchAll();
    foreach ($bestSellingItemsRaw as $item) {
        $bestSellingLabels[] = $item['Product_name'];
        $bestSellingData[] = $item['total_sold'];
    }

    // Daily Sales (Last 30 Days)
    $dailySalesQuery = "
        SELECT DATE(o.OrderDate) AS period, SUM(o.TotalAmount) AS total_sales
        FROM Orders o
        WHERE o.OrderStatus = :status AND o.OrderDate >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        GROUP BY DATE(o.OrderDate)
        ORDER BY DATE(o.OrderDate) DESC";
    $dailySalesStmt = $pdo->prepare($dailySalesQuery);
    $dailySalesStmt->execute([':status' => $completedStatus]);
    $dailySales = $dailySalesStmt->fetchAll();

    // Weekly Sales (Last 26 Weeks)
    $weeklySalesQuery = "
        SELECT YEARWEEK(o.OrderDate, 1) AS period, -- Mode 1: Monday is first day, week 1 has >3 days
               SUM(o.TotalAmount) AS total_sales
        FROM Orders o
        WHERE o.OrderStatus = :status AND o.OrderDate >= DATE_SUB(CURDATE(), INTERVAL 26 WEEK)
        GROUP BY YEARWEEK(o.OrderDate, 1)
        ORDER BY YEARWEEK(o.OrderDate, 1) DESC";
    $weeklySalesStmt = $pdo->prepare($weeklySalesQuery);
    $weeklySalesStmt->execute([':status' => $completedStatus]);
    $weeklySales = $weeklySalesStmt->fetchAll();

} catch (PDOException $e) {
    $dbError = "Database Connection or Query failed: " . $e->getMessage();
    error_log("Admin Reports DB Error: " . $e->getMessage());
    // Ensure all arrays are empty on error
    $dailySales = []; $weeklySales = [];
    $monthlySalesLabels = []; $monthlySalesData = [];
    $yearlySalesLabels = []; $yearlySalesData = [];
    $bestSellingLabels = []; $bestSellingData = [];
}

// --- Define Admin Links ---
// *** UPDATED: Consistent links including PO and Suppliers ***
$admin_links = [
    "Dashboard" => "adminHome.php",
    "Users" => "adminUser.php",
    "Products" => "adminProduct.php",
    "Orders" => "adminOrders.php",
    "Purchasing" => "adminPurchaseOrder.php", // Added
    "Suppliers" => "adminSuppliers.php",         // Added
    "Messages" => "adminMessages.php",
    "Reports" => "adminReports.php"             // This page
];
$currentPage = basename($_SERVER['PHP_SELF']); // Should be adminReports.php

// Prepare admin username for header
$admin_username = htmlspecialchars($_SESSION['admin_username'] ?? 'Admin', ENT_QUOTES, 'UTF-8');
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Reports - ABC|DB</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        /* --- Base Admin Layout Styles (Consistent) --- */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        html { box-sizing: border-box; }
        *, *:before, *:after { box-sizing: inherit; }
        body { display: flex; flex-direction: column; min-height: 100vh; padding-top: 60px; } /* Body padding */
        header { background-color: #2e2e2e; color: white; padding: 10px 20px; position: fixed; top: 0; left: 0; width: 100%; z-index: 1030; display: flex; justify-content: space-between; align-items: center; box-sizing: border-box; height: 60px; }
        .header-left { font-weight: bold; font-size: 1.2em; }
        .header-right { display: flex; align-items: center; gap: 15px; }
        .sidenav { position: fixed; top: 60px; left: 0; height: calc(100vh - 60px); width: 190px; background-color: #2e2e2e; display: flex; flex-direction: column; overflow-y: hidden; overflow-x: hidden; z-index: 1000; border-right: 1px solid #444; box-sizing: border-box; transition: width 0.3s ease; }
        .sidenav:hover { overflow-y: auto; }
        .sidenav .logo-container { padding: 15px; text-align: center; border-bottom: 1px solid #444; margin-bottom: 10px; flex-shrink: 0; }
        .sidenav .logo { max-width: 70%; height: auto; }
        .sidenav-links { flex-grow: 1; overflow-y: auto; overflow-x: hidden; }
        .sidenav a { padding: 12px 20px; text-decoration: none; font-size: 16px; color: #e0e0e0; display: flex; align-items: flex-start; gap: 10px; transition: background-color 0.2s ease, color 0.2s ease, border-left-color 0.2s ease; white-space: normal; word-wrap: break-word; overflow-wrap: break-word; border-left: 3px solid transparent; }
        .sidenav a span{ display: inline-block; line-height: 1.3; }
        .sidenav a i { width: 1.2em; text-align: center; flex-shrink: 0; font-size: 1.1em; margin-top: 0.15em; }
        .sidenav a:hover { background-color: rgba(255, 255, 255, 0.1); color: #fff; border-left-color: #555; }
        .sidenav a.active { background-color: rgba(0, 0, 0, 0.3); color: #fff; font-weight: bold; border-left-color: #4a90e2; }
        .sidenav .logout-section { margin-top: auto; padding-top: 10px; border-top: 1px solid #444; flex-shrink: 0; }
        .sidenav .logout-section a { color: #ffc107; border-left-color: transparent !important; }
        .sidenav .logout-section a:hover { color: #fff; background-color: rgba(255, 193, 7, 0.2); border-left-color: #ffc107 !important; }
        .main { margin-left: 190px; padding: 20px 30px; box-sizing: border-box; flex: 1; width: calc(100% - 190px); transition: margin-left 0.3s ease, width 0.3s ease; }
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; margin-left: 190px; width: calc(100% - 190px); box-sizing: border-box; transition: margin-left 0.3s ease, width 0.3s ease; }
        /* --- Report Specific Styles --- */
        .card { border: none; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 1.5rem; }
        .card-header { font-weight: bold; background-color: #e9ecef; border-bottom: 1px solid #dee2e6;}
        .card-header i { margin-right: 8px; }
        .chart-container { position: relative; height: 280px; width: 100%; margin-bottom: 1rem; }
        .table th, .table td { vertical-align: middle; font-size: 0.9em; }
        .table thead th { background-color: #343a40; color: #fff; }
        .table-sm th, .table-sm td { padding: 0.4rem; }
        .table-hover tbody tr:hover { background-color: #f1f1f1; }
        .alert { margin-bottom: 20px; }
        /* --- Responsive Styles --- */
        @media (max-width: 992px) {
             .sidenav { width: 60px; } .sidenav .logo-container { display: none; } .sidenav a span { display: none; } .sidenav .logout-section span { display: none; }
             .sidenav a { padding: 10px 0; justify-content: center; gap: 0; border-left-width: 0; border-right: 3px solid transparent; transition: background-color 0.2s ease, color 0.2s ease, border-right-color 0.2s ease; }
             .sidenav a:hover { border-left-color: transparent; border-right-color: #555; }
             .sidenav a.active { border-left-color: transparent; border-right-color: #4a90e2; }
             .sidenav .logout-section a { border-right-color: transparent !important; }
             .sidenav .logout-section a:hover { border-right-color: #ffc107 !important; }
             .sidenav a i { margin-right: 0; font-size: 1.5em; }
             .main { margin-left: 60px; width: calc(100% - 60px); padding: 20px; }
             footer { margin-left: 60px; width: calc(100% - 60px); }
        }
        @media (max-width: 768px) {
             body { padding-top: 0; } header { position: static; height: auto; flex-direction: column; align-items: stretch; } .header-right { margin-top: 10px; width: 100%; justify-content: space-between;}
             .sidenav { display: none; }
             .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; } .main h2 { font-size: 1.6em; } .row > * { margin-bottom: 1.5rem; }
             footer { margin-left: 0; width: 100%; }
        }
        @media (max-width: 480px) { .main h2 { font-size: 1.4em; } .table th, .table td { font-size: 0.85em; } }
    </style>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>
</head>
<body>

<header>
    <div class="header-left">ABC|DB Admin - Reports</div> <div class="header-right"><span>Logged in as: <?php echo $admin_username; ?></span></div>
</header>

<div class="sidenav">
    <div class="logo-container"><a href="adminHome.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a></div>
    <div class="sidenav-links">
        <?php
        // --- UPDATED Sidenav Loop ---
        if (isset($admin_links) && is_array($admin_links)) {
            foreach ($admin_links as $name => $link) {
                $linkFile = basename($link); // Get the filename part of the link
                $isActive = ($linkFile === $currentPage) ? 'active' : '';

                $icon = ''; // Determine icon based on name
                if ($name === 'Dashboard') $icon = '<i class="bi bi-grid-1x2-fill"></i> ';
                if ($name === 'Users') $icon = '<i class="bi bi-people-fill"></i> ';
                if ($name === 'Products') $icon = '<i class="bi bi-box-seam-fill"></i> ';
                if ($name === 'Purchasing') $icon = '<i class="bi bi-receipt"></i> '; // Added
                if ($name === 'Suppliers') $icon = '<i class="bi bi-truck"></i> ';         // Added
                if ($name === 'Orders') $icon = '<i class="bi bi-clipboard-check-fill"></i> ';
                if ($name === 'Messages') $icon = '<i class="bi bi-envelope-fill"></i> ';
                if ($name === 'Reports') $icon = '<i class="bi bi-file-earmark-bar-graph-fill"></i> ';
                echo "<a href='$link' class='$isActive' title='$name'>$icon<span>$name</span></a>";
            }
        } else {
             echo "<p style='color: #ffc107; padding: 10px;'>Error: Admin links not defined.</p>";
        }
        ?>
    </div>
    <div class="logout-section">
        <a href="adminLogout.php" title="Logout">
             <i class="bi bi-box-arrow-right"></i>
             <span>Logout</span>
        </a>
    </div>
</div>

<div class="main"> <div style="text-align: center;"><h2>Sales & Product Reports</h2></div>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?><div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError) ?></div><?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
    </div>

    <?php if (!$pdo && empty($dbError)) exit; // Exit if no DB connection ?>

    <div class="row">
         <div class="col-lg-6 mb-4">
             <div class="card">
                 <div class="card-header"><i class="bi bi-graph-up"></i> Monthly Sales Trend (Last 24 Months)</div>
                 <div class="card-body">
                     <div class="chart-container">
                         <canvas id="monthlySalesChart"></canvas>
                     </div>
                 </div>
             </div>
         </div>

        <div class="col-lg-6 mb-4">
            <div class="card">
                <div class="card-header"><i class="bi bi-bar-chart-line-fill"></i> Yearly Sales Comparison</div>
                <div class="card-body">
                    <div class="chart-container">
                        <canvas id="yearlySalesChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6 mb-4">
            <div class="card">
                <div class="card-header"><i class="bi bi-trophy-fill"></i> Top 10 Best Selling Items (by Quantity)</div>
                <div class="card-body">
                    <div class="chart-container" style="height: 300px;"> <canvas id="bestSellingChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6 mb-4">
            <div class="card">
                <div class="card-header"><i class="bi bi-table"></i> Sales Data Tables</div>
                <div class="card-body">
                    <h6 class="text-muted">Daily Sales (Last 30 Days)</h6>
                    <div class="table-responsive mb-3" style="max-height: 200px; overflow-y: auto;">
                        <table class="table table-striped table-bordered table-hover table-sm">
                            <thead class="table-dark sticky-top"><tr><th>Date</th><th class="text-end">Total Sales</th></tr></thead>
                            <tbody>
                                <?php if (!empty($dailySales)): ?>
                                    <?php foreach ($dailySales as $sale): ?>
                                        <tr><td><?= htmlspecialchars($sale['period']); ?></td><td class="text-end">₱<?= htmlspecialchars(number_format((float)($sale['total_sales'] ?? 0), 2)); ?></td></tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="2" class="text-center text-muted" style="font-style: italic;">No daily sales data.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <h6 class="text-muted mt-3">Weekly Sales (Last 26 Weeks)</h6>
                    <div class="table-responsive" style="max-height: 200px; overflow-y: auto;">
                        <table class="table table-striped table-bordered table-hover table-sm">
                            <thead class="table-dark sticky-top"><tr><th>Week (Year-Week#)</th><th class="text-end">Total Sales</th></tr></thead>
                            <tbody>
                                <?php if (!empty($weeklySales)): ?>
                                    <?php foreach ($weeklySales as $sale): ?>
                                        <tr><td><?= htmlspecialchars($sale['period']); ?></td><td class="text-end">₱<?= htmlspecialchars(number_format((float)($sale['total_sales'] ?? 0), 2)); ?></td></tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="2" class="text-center text-muted" style="font-style: italic;">No weekly sales data.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div></div></div></div> </div> <footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved. Admin Panel.</p>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>

<script>
    // Helper to format currency
    const currencyFormatter = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', minimumFractionDigits: 2, maximumFractionDigits: 2 });

    document.addEventListener('DOMContentLoaded', function() {
        // Monthly Sales Chart
        const monthlyCtx = document.getElementById('monthlySalesChart');
        if (monthlyCtx) {
            const monthlyLabels = <?php echo json_encode($monthlySalesLabels, JSON_NUMERIC_CHECK); ?>;
            const monthlyData = <?php echo json_encode($monthlySalesData, JSON_NUMERIC_CHECK); ?>;
            if (monthlyLabels.length > 0 && monthlyData.length > 0) {
                new Chart(monthlyCtx.getContext('2d'), {
                    type: 'line',
                    data: { labels: monthlyLabels, datasets: [{ label: 'Monthly Sales (Delivered)', data: monthlyData, borderColor: 'rgb(75, 192, 192)', backgroundColor: 'rgba(75, 192, 192, 0.2)', fill: true, tension: 0.1 }] },
                    options: { responsive: true, maintainAspectRatio: false, plugins: { title: { display: false }, tooltip: { callbacks: { label: function(context) { return currencyFormatter.format(context.parsed.y); } } } }, scales: { y: { beginAtZero: true, ticks: { callback: function(value) { return '₱' + value / 1000 + 'k'; } } }, x: { title: { display: true, text: 'Month' } } } }
                });
            } else { monthlyCtx.parentElement.innerHTML = '<p class="text-center text-muted p-3">No monthly sales data available.</p>'; }
        }

        // Yearly Sales Chart
        const yearlyCtx = document.getElementById('yearlySalesChart');
        if (yearlyCtx) {
            const yearlyLabels = <?php echo json_encode($yearlySalesLabels, JSON_NUMERIC_CHECK); ?>;
            const yearlyData = <?php echo json_encode($yearlySalesData, JSON_NUMERIC_CHECK); ?>;
            if (yearlyLabels.length > 0 && yearlyData.length > 0) {
                new Chart(yearlyCtx.getContext('2d'), {
                    type: 'bar',
                    data: { labels: yearlyLabels, datasets: [{ label: 'Yearly Sales (Delivered)', data: yearlyData, backgroundColor: 'rgba(54, 162, 235, 0.6)', borderColor: 'rgb(54, 162, 235)', borderWidth: 1 }] },
                    options: { responsive: true, maintainAspectRatio: false, plugins: { title: { display: false }, legend: { display: false }, tooltip: { callbacks: { label: function(context) { return currencyFormatter.format(context.parsed.y); } } } }, scales: { y: { beginAtZero: true, ticks: { callback: function(value) { return '₱' + value / 1000 + 'k'; } } }, x: { title: { display: true, text: 'Year' } } } }
                });
            } else { yearlyCtx.parentElement.innerHTML = '<p class="text-center text-muted p-3">No yearly sales data available.</p>'; }
        }

        // Best Selling Items Chart
        const bestSellingCtx = document.getElementById('bestSellingChart');
        if (bestSellingCtx) {
            const bestSellingLabels = <?php echo json_encode($bestSellingLabels); ?>;
            const bestSellingData = <?php echo json_encode($bestSellingData, JSON_NUMERIC_CHECK); ?>;
            if (bestSellingLabels.length > 0 && bestSellingData.length > 0) {
                new Chart(bestSellingCtx.getContext('2d'), {
                    type: 'bar', // Changed to bar for better readability with potentially long labels
                    data: { labels: bestSellingLabels, datasets: [{ label: 'Quantity Sold (Delivered)', data: bestSellingData, backgroundColor: [ 'rgba(255, 99, 132, 0.6)', 'rgba(54, 162, 235, 0.6)', 'rgba(255, 206, 86, 0.6)', 'rgba(75, 192, 192, 0.6)', 'rgba(153, 102, 255, 0.6)', 'rgba(255, 159, 64, 0.6)', 'rgba(199, 199, 199, 0.6)', 'rgba(83, 102, 255, 0.6)', 'rgba(40, 159, 64, 0.6)', 'rgba(210, 99, 132, 0.6)' ], borderColor: [ 'rgb(255, 99, 132)', 'rgb(54, 162, 235)', 'rgb(255, 206, 86)', 'rgb(75, 192, 192)', 'rgb(153, 102, 255)', 'rgb(255, 159, 64)', 'rgb(199, 199, 199)', 'rgb(83, 102, 255)', 'rgb(40, 159, 64)', 'rgb(210, 99, 132)' ], borderWidth: 1 }] },
                    options: {
                        indexAxis: 'y', // Horizontal bar chart
                        responsive: true, maintainAspectRatio: false,
                        plugins: { title: { display: false }, legend: { display: false } },
                        scales: { x: { beginAtZero: true, title: { display: true, text: 'Quantity Sold' }, ticks: { stepSize: 1, precision: 0 } }, y: { ticks: { autoSkip: false } } } // Ensure y-axis labels don't skip
                    }
                });
            } else { bestSellingCtx.parentElement.innerHTML = '<p class="text-center text-muted p-3">No best-selling item data available.</p>'; }
        }

        // Auto-hide flash messages
        const alertList = document.querySelectorAll('.alert-dismissible');
        alertList.forEach(function (alert) {
            setTimeout(() => {
                const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
                if (bsAlert) {
                    bsAlert.close();
                }
            }, 5000); // 5 seconds
        });
    });
</script>

</body>
</html>
<?php
// Close connection if opened
if ($pdo) { $pdo = null; }
?>
