<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
error_reporting(E_ALL);
ini_set('display_errors', 1);
// ***************************************************************

session_start();

// 1. Check Admin Authentication
if (!isset($_SESSION['admin_id'])) {
    header("Location: signIn.php");
    exit();
}

// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root";
$password = "";
$database = "ABC_DB";
$pdo = null;
$dbError = '';

// Status to consider for completed sales/bestsellers
$completedStatus = 'Delivered';

// Initialize report data arrays
$dailySales = []; $weeklySales = []; $monthlySales = []; $yearlySales = []; $bestSellingItems = [];
// Initialize arrays for charts
$monthlySalesLabels = []; $monthlySalesData = [];
$yearlySalesLabels = []; $yearlySalesData = [];
$bestSellingLabels = []; $bestSellingData = [];


try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [ PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false ]);

    // --- Execute Report Queries ---

    // Monthly Sales (Fetch for chart - oldest first for correct display order)
    $monthlySalesQuery = " SELECT DATE_FORMAT(o.OrderDate, '%Y-%m') AS period, SUM(o.TotalAmount) AS total_sales FROM Orders o WHERE o.OrderStatus = :status GROUP BY period ORDER BY period ASC LIMIT 24"; // Changed order to ASC
    $monthlySalesStmt = $pdo->prepare($monthlySalesQuery); $monthlySalesStmt->execute([':status' => $completedStatus]);
    $monthlySalesRaw = $monthlySalesStmt->fetchAll(); // Fetch raw data
    foreach ($monthlySalesRaw as $sale) {
        $monthlySalesLabels[] = $sale['period'];
        $monthlySalesData[] = $sale['total_sales'];
    }

    // Yearly Sales (Fetch for chart)
    $yearlySalesQuery = " SELECT YEAR(o.OrderDate) AS period, SUM(o.TotalAmount) AS total_sales FROM Orders o WHERE o.OrderStatus = :status GROUP BY period ORDER BY period ASC"; // Changed order to ASC
    $yearlySalesStmt = $pdo->prepare($yearlySalesQuery); $yearlySalesStmt->execute([':status' => $completedStatus]);
    $yearlySalesRaw = $yearlySalesStmt->fetchAll(); // Fetch raw data
     foreach ($yearlySalesRaw as $sale) {
        $yearlySalesLabels[] = $sale['period'];
        $yearlySalesData[] = $sale['total_sales'];
    }

    // Best Selling Items (Fetch for chart)
    $bestSellingItemsQuery = " SELECT pt.Product_name, SUM(oi.Quantity) AS total_sold FROM OrderItems oi JOIN Orders o ON oi.OrderID = o.OrderID JOIN ProductTable pt ON oi.ProductID = pt.Product_ID WHERE o.OrderStatus = :status GROUP BY pt.Product_ID, pt.Product_name ORDER BY total_sold DESC LIMIT 10"; // Limit to 10 for chart clarity
    $bestSellingItemsStmt = $pdo->prepare($bestSellingItemsQuery); $bestSellingItemsStmt->execute([':status' => $completedStatus]);
    $bestSellingItemsRaw = $bestSellingItemsStmt->fetchAll(); // Fetch raw data
    // Reverse for horizontal bar chart (optional, depends on desired look)
    // $bestSellingItemsRaw = array_reverse($bestSellingItemsRaw);
     foreach ($bestSellingItemsRaw as $item) {
        $bestSellingLabels[] = $item['Product_name'];
        $bestSellingData[] = $item['total_sold'];
    }

    // Fetch data again for tables if needed (or reuse raw data)
    // For simplicity, we'll reuse the raw data in the tables below.
    // Re-fetch daily/weekly if you want those tables separate from charts
     $dailySalesQuery = " SELECT DATE(o.OrderDate) AS period, SUM(o.TotalAmount) AS total_sales FROM Orders o WHERE o.OrderStatus = :status GROUP BY DATE(o.OrderDate) ORDER BY DATE(o.OrderDate) DESC LIMIT 30";
     $dailySalesStmt = $pdo->prepare($dailySalesQuery); $dailySalesStmt->execute([':status' => $completedStatus]); $dailySales = $dailySalesStmt->fetchAll();
     $weeklySalesQuery = " SELECT YEARWEEK(o.OrderDate, 1) AS period, SUM(o.TotalAmount) AS total_sales FROM Orders o WHERE o.OrderStatus = :status GROUP BY YEARWEEK(o.OrderDate, 1) ORDER BY YEARWEEK(o.OrderDate, 1) DESC LIMIT 26";
     $weeklySalesStmt = $pdo->prepare($weeklySalesQuery); $weeklySalesStmt->execute([':status' => $completedStatus]); $weeklySales = $weeklySalesStmt->fetchAll();


} catch (PDOException $e) {
    $dbError = "Database Connection or Query failed: " . $e->getMessage();
    error_log("Admin Reports DB Error: " . $e->getMessage());
    // Reset all arrays
    $dailySales = $weeklySales = $monthlySalesRaw = $yearlySalesRaw = $bestSellingItemsRaw = [];
    $monthlySalesLabels = $monthlySalesData = [];
    $yearlySalesLabels = $yearlySalesData = [];
    $bestSellingLabels = $bestSellingData = [];
}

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
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <style>
        /* --- Base Admin Layout Styles (Consistent) --- */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        html { box-sizing: border-box; }
        *, *:before, *:after { box-sizing: inherit; }
        body { display: flex; flex-direction: column; min-height: 100vh; padding-top: 60px; }
        header { background-color: #2e2e2e; color: white; padding: 10px 20px; position: fixed; top: 0; left: 0; width: 100%; z-index: 1020; display: flex; justify-content: space-between; align-items: center; box-sizing: border-box; height: 60px; }
        .header-left { font-weight: bold; font-size: 1.2em; }
        .header-right { display: flex; align-items: center; gap: 15px; }
        .sidenav { position: fixed; top: 60px; left: 0; height: calc(100vh - 60px); width: 180px; background-color: #2e2e2e; overflow-y: auto; overflow-x: hidden; z-index: 1000; border-right: 1px solid #444; box-sizing: border-box; }
        .sidenav .logo-container { padding: 15px 15px 15px 15px; text-align: center; border-bottom: 1px solid #444; margin-bottom: 10px; }
        .sidenav .logo { max-width: 70%; height: auto; }
        .sidenav a { padding: 12px 20px; text-decoration: none; font-size: 16px; color: #e0e0e0; display: flex; align-items: center; gap: 10px; transition: background-color 0.2s ease, color 0.2s ease; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; border-left: 3px solid transparent; }
        .sidenav a i { margin-right: 0; width: 1.2em; text-align: center; flex-shrink: 0; font-size: 1.1em; }
        .sidenav a:hover { background-color: rgba(255, 255, 255, 0.1); color: #fff; border-left-color: #555; }
        .sidenav a.active { background-color: rgba(0, 0, 0, 0.3); color: #fff; font-weight: bold; border-left-color: #4a90e2; }
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; width: 100%; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; }
        .main { margin-left: 180px; padding: 20px 30px; box-sizing: border-box; flex: 1; width: calc(100% - 180px); }
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; }
        /* --- Report Styles --- */
        .card { border: none; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 1.5rem; }
        .card-header { font-weight: bold; background-color: #e9ecef; border-bottom: 1px solid #dee2e6;}
        .chart-container { position: relative; height: 250px; /* Give canvas container a height */ width: 100%; margin-bottom: 1rem; }
        .table th, .table td { vertical-align: middle; font-size: 0.95em; }
        .table thead th { background-color: #343a40; color: #fff; }
        .table-sm th, .table-sm td { padding: 0.4rem; }
        .table-hover tbody tr:hover { background-color: #f1f1f1; }
        .alert { margin-bottom: 20px; }
        /* --- Responsive Styles --- */
         @media (max-width: 992px) { /* Make charts stack earlier */
             .row > .col-lg-6 { width: 100%; }
         }
         @media (max-width: 768px) {
             body { padding-top: 0; } header { position: static; height: auto; flex-direction: column; align-items: stretch; } .header-right { margin-top: 10px; width: 100%; justify-content: space-between;}
             .sidenav { width: 100%; height: auto; position: static; border-right: none; border-bottom: 1px solid #444; display: flex; overflow-x: auto; padding-top: 0; z-index: 998; box-sizing: border-box; } .sidenav .logo-container { display: none; } .sidenav a { padding: 10px 15px; white-space: nowrap; border-left: none; border-right: 1px solid #444; flex-shrink: 0; } .sidenav a:last-child { border-right: none; } .sidenav a:hover { transform: none; border-left-color: transparent; } .sidenav a.active { border-left-color: transparent; border-bottom: 3px solid #4a90e2; background-color: rgba(0, 0, 0, 0.1); }
             .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; } .main h2 { font-size: 1.6em; } .row > * { margin-bottom: 1.5rem; }
         }
         @media (max-width: 480px) { .main h2 { font-size: 1.4em; } .table th, .table td { font-size: 0.85em; } }
    </style>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>
    </head>
<body>

<header>
    <div class="header-left">ABC|DB Admin</div>
    <div class="header-right"><span>Logged in as: <?php echo $admin_username; ?></span></div>
</header>

<div class="sidenav">
    <div class="logo-container"><a href="adminHome.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a></div>
    <?php
    // (Sidenav link generation logic remains the same)
    $admin_links = [ "Dashboard" => "adminHome.php", "Users" => "adminUser.php", "Products" => "adminProduct.php", "Orders" => "adminOrders.php", "Reports" => "adminReports.php", "Logout" => "adminLogout.php" ]; $currentPage = basename($_SERVER['PHP_SELF']); foreach ($admin_links as $name => $link) { $isActive = ($link === $currentPage) ? 'active' : ''; $icon = ''; if ($name === 'Dashboard') $icon = '<i class="bi bi-grid-1x2-fill"></i> '; if ($name === 'Users') $icon = '<i class="bi bi-people-fill"></i> '; if ($name === 'Products') $icon = '<i class="bi bi-box-seam-fill"></i> '; if ($name === 'Orders') $icon = '<i class="bi bi-clipboard-check-fill"></i> '; if ($name === 'Reports') $icon = '<i class="bi bi-file-earmark-bar-graph-fill"></i> '; if ($name === 'Logout') $icon = '<i class="bi bi-box-arrow-right"></i> '; echo "<a href='$link' class='$isActive' title='$name'>$icon<span>$name</span></a>"; }
    ?>
</div>

<div class="main">
    <div style="text-align: center;"><h2>Sales & Product Reports</h2></div>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?><div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError) ?></div><?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
    </div>

    <?php if (!$pdo && empty($dbError)) exit; // Stop if DB connection failed silently ?>

    <div class="row">

        <div class="col-lg-6 mb-4">
            <div class="card">
                <div class="card-header"><i class="bi bi-calendar-month"></i> Total Sales per Month (Last 24 Delivered)</div>
                <div class="card-body">
                    <div class="chart-container">
                        <canvas id="monthlySalesChart"></canvas>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-striped table-bordered table-hover table-sm">
                            <thead class="table-dark"><tr><th>Month (YYYY-MM)</th><th class="text-end">Total Sales</th></tr></thead>
                            <tbody>
                                 <?php if (!empty($monthlySalesRaw)): // Use Raw data before potential reverse ?>
                                    <?php // Display latest first in table
                                    foreach (array_reverse($monthlySalesRaw) as $sale): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($sale['period']); ?></td>
                                        <td class="text-end">₱<?= htmlspecialchars(number_format((float)($sale['total_sales'] ?? 0), 2)); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                 <?php else: ?>
                                    <tr><td colspan="2" class="text-center text-muted" style="font-style: italic;">No delivered sales data for this period.</td></tr>
                                 <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6 mb-4">
            <div class="card">
                <div class="card-header"><i class="bi bi-calendar"></i> Total Sales per Year (Delivered)</div>
                <div class="card-body">
                     <div class="chart-container">
                        <canvas id="yearlySalesChart"></canvas>
                    </div>
                     <div class="table-responsive">
                        <table class="table table-striped table-bordered table-hover table-sm">
                            <thead class="table-dark"><tr><th>Year</th><th class="text-end">Total Sales</th></tr></thead>
                            <tbody>
                                <?php if (!empty($yearlySalesRaw)): ?>
                                     <?php // Display latest first in table
                                     foreach (array_reverse($yearlySalesRaw) as $sale): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($sale['period']); ?></td>
                                        <td class="text-end">₱<?= htmlspecialchars(number_format((float)($sale['total_sales'] ?? 0), 2)); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="2" class="text-center text-muted" style="font-style: italic;">No delivered sales data found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6 mb-4">
            <div class="card">
                <div class="card-header"><i class="bi bi-trophy-fill"></i> Top 10 Best Selling Items (Delivered Qty)</div>
                <div class="card-body">
                    <div class="chart-container" style="height: 300px;"> <canvas id="bestSellingChart"></canvas>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-striped table-bordered table-hover table-sm">
                            <thead class="table-dark"><tr><th>Product Name</th><th class="text-end">Total Delivered</th></tr></thead>
                            <tbody>
                                <?php if (!empty($bestSellingItemsRaw)): ?>
                                    <?php foreach ($bestSellingItemsRaw as $item): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($item['Product_name']); ?></td>
                                        <td class="text-end"><?= htmlspecialchars($item['total_sold']); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                     <tr><td colspan="2" class="text-center text-muted" style="font-style: italic;">No delivered item data found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6 mb-4">
            <div class="card">
                <div class="card-header"><i class="bi bi-calendar-day"></i> Daily Sales Table (Last 30 Delivered)</div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-bordered table-hover table-sm">
                            <thead class="table-dark"><tr><th>Date</th><th class="text-end">Total Sales</th></tr></thead>
                            <tbody>
                                <?php if (!empty($dailySales)): ?>
                                    <?php foreach ($dailySales as $sale): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($sale['period']); ?></td>
                                        <td class="text-end">₱<?= htmlspecialchars(number_format((float)($sale['total_sales'] ?? 0), 2)); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="2" class="text-center text-muted" style="font-style: italic;">No delivered sales data for this period.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

         <div class="col-lg-6 mb-4">
            <div class="card">
                <div class="card-header"><i class="bi bi-calendar-week"></i> Weekly Sales Table (Last 26 Delivered)</div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-bordered table-hover table-sm">
                            <thead class="table-dark"><tr><th>Week (YYYYWW)</th><th class="text-end">Total Sales</th></tr></thead>
                            <tbody>
                                <?php if (!empty($weeklySales)): ?>
                                    <?php foreach ($weeklySales as $sale): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($sale['period']); ?></td>
                                        <td class="text-end">₱<?= htmlspecialchars(number_format((float)($sale['total_sales'] ?? 0), 2)); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="2" class="text-center text-muted" style="font-style: italic;">No delivered sales data for this period.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>


    </div> </div> <footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved. Admin Panel.</p>
</footer>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Helper function to format currency for Chart.js tooltips/axes
    const currencyFormatter = new Intl.NumberFormat('en-PH', {
      style: 'currency',
      currency: 'PHP',
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
    });

    // Wait for DOM to be ready
    document.addEventListener('DOMContentLoaded', function() {

        // --- Monthly Sales Chart ---
        const monthlyCtx = document.getElementById('monthlySalesChart');
        if (monthlyCtx) {
            // Get data from PHP - Use JSON_NUMERIC_CHECK to keep numbers as numbers
            const monthlyLabels = <?php echo json_encode($monthlySalesLabels, JSON_NUMERIC_CHECK); ?>;
            const monthlyData = <?php echo json_encode($monthlySalesData, JSON_NUMERIC_CHECK); ?>;

            if (monthlyLabels.length > 0 && monthlyData.length > 0) {
                new Chart(monthlyCtx.getContext('2d'), {
                    type: 'line',
                    data: {
                        labels: monthlyLabels,
                        datasets: [{
                            label: 'Monthly Sales (Delivered)',
                            data: monthlyData,
                            borderColor: 'rgb(75, 192, 192)',
                            backgroundColor: 'rgba(75, 192, 192, 0.2)',
                            fill: true,
                            tension: 0.1 // Slight curve
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                             title: { display: true, text: 'Monthly Sales Trend' },
                             tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        let label = context.dataset.label || '';
                                        if (label) { label += ': '; }
                                        if (context.parsed.y !== null) {
                                            label += currencyFormatter.format(context.parsed.y);
                                        }
                                        return label;
                                    }
                                }
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                title: { display: true, text: 'Total Sales (PHP)' },
                                ticks: {
                                    callback: function(value, index, values) {
                                        return currencyFormatter.format(value);
                                    }
                                }
                            },
                            x: {
                                title: { display: true, text: 'Month' }
                            }
                        }
                    }
                });
            } else {
                 monthlyCtx.parentElement.innerHTML = '<p class="text-center text-muted p-3">No monthly sales data available for chart.</p>';
            }
        } else { console.error("Canvas element #monthlySalesChart not found"); }


        // --- Yearly Sales Chart ---
        const yearlyCtx = document.getElementById('yearlySalesChart');
        if (yearlyCtx) {
            const yearlyLabels = <?php echo json_encode($yearlySalesLabels, JSON_NUMERIC_CHECK); ?>;
            const yearlyData = <?php echo json_encode($yearlySalesData, JSON_NUMERIC_CHECK); ?>;

             if (yearlyLabels.length > 0 && yearlyData.length > 0) {
                new Chart(yearlyCtx.getContext('2d'), {
                    type: 'bar',
                    data: {
                        labels: yearlyLabels,
                        datasets: [{
                            label: 'Yearly Sales (Delivered)',
                            data: yearlyData,
                            backgroundColor: 'rgba(54, 162, 235, 0.6)',
                            borderColor: 'rgb(54, 162, 235)',
                            borderWidth: 1
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                         plugins: {
                             title: { display: true, text: 'Yearly Sales Comparison' },
                             legend: { display: false }, // Hide legend if only one dataset
                             tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        let label = context.dataset.label || '';
                                        if (label) { label += ': '; }
                                        if (context.parsed.y !== null) {
                                            label += currencyFormatter.format(context.parsed.y);
                                        }
                                        return label;
                                    }
                                }
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                title: { display: true, text: 'Total Sales (PHP)' },
                                ticks: {
                                    callback: function(value, index, values) {
                                        return currencyFormatter.format(value);
                                    }
                                }
                            },
                             x: {
                                title: { display: true, text: 'Year' }
                            }
                        }
                    }
                });
             } else {
                  yearlyCtx.parentElement.innerHTML = '<p class="text-center text-muted p-3">No yearly sales data available for chart.</p>';
             }
        } else { console.error("Canvas element #yearlySalesChart not found"); }


        // --- Best Selling Items Chart ---
        const bestSellingCtx = document.getElementById('bestSellingChart');
        if (bestSellingCtx) {
            const bestSellingLabels = <?php echo json_encode($bestSellingLabels); ?>; // Labels are strings
            const bestSellingData = <?php echo json_encode($bestSellingData, JSON_NUMERIC_CHECK); ?>;

            if (bestSellingLabels.length > 0 && bestSellingData.length > 0) {
                new Chart(bestSellingCtx.getContext('2d'), {
                    type: 'bar', // Use horizontal bar chart
                    data: {
                        labels: bestSellingLabels,
                        datasets: [{
                            label: 'Quantity Sold (Delivered)',
                            data: bestSellingData,
                             backgroundColor: [ // Example: provide array of colors
                                'rgba(255, 99, 132, 0.6)',
                                'rgba(54, 162, 235, 0.6)',
                                'rgba(255, 206, 86, 0.6)',
                                'rgba(75, 192, 192, 0.6)',
                                'rgba(153, 102, 255, 0.6)',
                                'rgba(255, 159, 64, 0.6)',
                                'rgba(199, 199, 199, 0.6)',
                                'rgba(83, 102, 255, 0.6)',
                                'rgba(40, 159, 64, 0.6)',
                                'rgba(210, 99, 132, 0.6)'
                             ],
                             borderColor: [ // Example border colors
                                'rgb(255, 99, 132)',
                                'rgb(54, 162, 235)',
                                'rgb(255, 206, 86)',
                                'rgb(75, 192, 192)',
                                'rgb(153, 102, 255)',
                                'rgb(255, 159, 64)',
                                'rgb(199, 199, 199)',
                                'rgb(83, 102, 255)',
                                'rgb(40, 159, 64)',
                                'rgb(210, 99, 132)'
                             ],
                            borderWidth: 1
                        }]
                    },
                    options: {
                        indexAxis: 'y', // Makes it horizontal bar chart
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            title: { display: true, text: 'Top 10 Best Selling Products (by Quantity)' },
                            legend: { display: false } // Hide legend as label is clear
                        },
                        scales: {
                            x: { // Now the x-axis represents quantity
                                beginAtZero: true,
                                title: { display: true, text: 'Quantity Sold' },
                                ticks: { // Ensure ticks are integers
                                    stepSize: 1,
                                    precision: 0
                                }
                            },
                            y: { // Y-axis represents product names
                                ticks: {
                                    autoSkip: false // Try to show all labels
                                }
                            }
                        }
                    }
                });
            } else {
                 bestSellingCtx.parentElement.innerHTML = '<p class="text-center text-muted p-3">No best-selling item data available for chart.</p>';
            }
        } else { console.error("Canvas element #bestSellingChart not found"); }


        // Auto-hide flash messages
        setTimeout(function() {
            $('#messageArea .alert').fadeOut('slow');
        }, 4000);
    });
</script>
</body>
</html>
<?php
// Close connection
if ($pdo) { $pdo = null; }
?>