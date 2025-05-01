<?php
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
$dailySales = [];
$weeklySales = [];
$monthlySales = [];
$yearlySales = [];
$bestSellingItems = [];

try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    // --- Execute Report Queries ---

    // TOTAL sales per DAY (Delivered Only)
    $dailySalesQuery = "
        SELECT DATE(o.Date) AS period, SUM(o.Quantity * p.Price) AS total_sales
        FROM OrderTable o
        JOIN ProductTable p ON o.Product_ID = p.Product_ID
        WHERE o.order_status = :status -- Added WHERE clause
        GROUP BY DATE(o.Date)
        ORDER BY DATE(o.Date) DESC LIMIT 30";
    $dailySalesStmt = $pdo->prepare($dailySalesQuery);
    $dailySalesStmt->execute([':status' => $completedStatus]); // Bind status
    $dailySales = $dailySalesStmt->fetchAll();

    // TOTAL sales per WEEK (Delivered Only)
    $weeklySalesQuery = "
        SELECT YEARWEEK(o.Date, 1) AS period, SUM(o.Quantity * p.Price) AS total_sales
        FROM OrderTable o
        JOIN ProductTable p ON o.Product_ID = p.Product_ID
        WHERE o.order_status = :status -- Added WHERE clause
        GROUP BY YEARWEEK(o.Date, 1)
        ORDER BY YEARWEEK(o.Date, 1) DESC LIMIT 26";
    $weeklySalesStmt = $pdo->prepare($weeklySalesQuery);
    $weeklySalesStmt->execute([':status' => $completedStatus]); // Bind status
    $weeklySales = $weeklySalesStmt->fetchAll();

    // TOTAL sales per MONTH (Delivered Only)
    $monthlySalesQuery = "
        SELECT DATE_FORMAT(o.Date, '%Y-%m') AS period, SUM(o.Quantity * p.Price) AS total_sales
        FROM OrderTable o
        JOIN ProductTable p ON o.Product_ID = p.Product_ID
        WHERE o.order_status = :status -- Added WHERE clause
        GROUP BY period
        ORDER BY period DESC LIMIT 24";
    $monthlySalesStmt = $pdo->prepare($monthlySalesQuery);
    $monthlySalesStmt->execute([':status' => $completedStatus]); // Bind status
    $monthlySales = $monthlySalesStmt->fetchAll();

    // TOTAL sales per YEAR (Delivered Only)
    $yearlySalesQuery = "
        SELECT YEAR(o.Date) AS period, SUM(o.Quantity * p.Price) AS total_sales
        FROM OrderTable o
        JOIN ProductTable p ON o.Product_ID = p.Product_ID
        WHERE o.order_status = :status -- Added WHERE clause
        GROUP BY period
        ORDER BY period DESC";
    $yearlySalesStmt = $pdo->prepare($yearlySalesQuery);
    $yearlySalesStmt->execute([':status' => $completedStatus]); // Bind status
    $yearlySales = $yearlySalesStmt->fetchAll();

    // Best Selling Items (Based on Delivered Orders Only)
    $bestSellingItemsQuery = "
        SELECT p.Product_name, SUM(o.Quantity) AS total_sold
        FROM OrderTable o
        JOIN ProductTable p ON o.Product_ID = p.Product_ID
        WHERE o.order_status = :status -- Added WHERE clause
        GROUP BY p.Product_ID, p.Product_name
        ORDER BY total_sold DESC
        LIMIT 15";
    $bestSellingItemsStmt = $pdo->prepare($bestSellingItemsQuery);
    $bestSellingItemsStmt->execute([':status' => $completedStatus]); // Bind status
    $bestSellingItems = $bestSellingItemsStmt->fetchAll();


} catch (PDOException $e) {
    $dbError = "Database Connection or Query failed: " . $e->getMessage();
    error_log("Admin Reports DB Error: " . $e->getMessage()); // Log the detailed error
    // Reset arrays on error
    $dailySales = $weeklySales = $monthlySales = $yearlySales = $bestSellingItems = [];
}

// Prepare admin username for header
$admin_username = htmlspecialchars($_SESSION['admin_username'] ?? 'Admin', ENT_QUOTES, 'UTF-8');
// Fetch flash messages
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
        /* Base Admin Layout Styles (Same as before) */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        body { display: flex; flex-direction: column; min-height: 100vh; }
        header { background-color: #2e2e2e; color: white; padding: 15px 20px; position: sticky; top: 0; width: 100%; z-index: 1000; display: flex; justify-content: space-between; align-items: center; box-sizing: border-box; }
        .header-left { font-weight: bold; font-size: 1.2em; }
        .header-right { display: flex; align-items: center; gap: 15px; }
        .sidenav { position: fixed; top: 0; left: 0; height: 100%; width: 180px; background-color: #2e2e2e; padding-top: 20px; overflow-y: auto; overflow-x: hidden; z-index: 1999; border-right: 1px solid #444; }
        .sidenav .logo-container { padding: 10px 15px 20px 15px; text-align: center; }
        .sidenav .logo { max-width: 80%; height: auto; }
        .sidenav a { padding: 12px 15px; text-decoration: none; font-size: 16px; color: white; display: block; transition: background-color 0.2s ease, transform 0.2s ease; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .sidenav a i { margin-right: 8px; }
        .sidenav a:hover { background-color: rgba(255, 255, 255, 0.14); transform: translateX(5px); }
        .sidenav a.active { background-color: rgba(255, 255, 255, 0.2); font-weight: bold; }
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; width: 100%; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; }
        .main { margin-left: 180px; padding: 30px 20px 60px 20px; box-sizing: border-box; flex: 1; margin-top: 60px; }
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; }
        /* Specific Styles */
        .card-header { font-weight: bold; background-color: #e9ecef; }
        .table th, .table td { vertical-align: middle; font-size: 0.95em; }
        .table thead th { background-color: #343a40; color: #fff; }
        .table-sm th, .table-sm td { padding: 0.4rem; }
        .alert { margin-bottom: 20px; }
        /* Responsive Styles */
         @media (max-width: 768px) {
             .sidenav { width: 100%; height: auto; position: static; border-right: none; border-bottom: 1px solid #444; display: flex; overflow-x: auto; padding-top: 0; z-index: 998; }
             .sidenav .logo-container { display: none; }
             .sidenav a { padding: 10px 12px; white-space: nowrap; border-right: 1px solid #444; }
             .sidenav a:last-child { border-right: none; }
             .sidenav a:hover { transform: none; }
             .main { margin-left: 0; padding: 20px 15px 40px 15px; margin-top: 0; }
             header { padding: 10px 15px; position: static; }
             .main h2 { font-size: 1.6em; }
             .row > * { margin-bottom: 1.5rem; } /* Add space between stacked cards */
         }
         @media (max-width: 480px) {
             .main h2 { font-size: 1.4em; }
             .table th, .table td { font-size: 0.85em; }
         }
    </style>
</head>
<body>

<header>
    <div class="header-left">ABC|DB Admin</div>
    <div class="header-right"><span>Logged in as: <?php echo $admin_username; ?></span></div>
</header>

<div class="sidenav">
    <div class="logo-container"><a href="adminHome.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a></div>
    <?php
    $admin_links = [
        "Dashboard" => "adminHome.php", "Users" => "adminUser.php", "Products" => "adminProduct.php",
        "Orders" => "adminOrders.php", "Reports" => "adminReports.php",
        "Logout" => "adminLogout.php"
    ];
    $currentPage = basename($_SERVER['PHP_SELF']);
    foreach ($admin_links as $name => $link) {
        $isActive = ($link === $currentPage) ? 'active' : ''; $icon = '';
        if ($name === 'Dashboard') $icon = '<i class="bi bi-grid-1x2-fill"></i> ';
        if ($name === 'Users') $icon = '<i class="bi bi-people-fill"></i> ';
        if ($name === 'Products') $icon = '<i class="bi bi-box-seam-fill"></i> ';
        if ($name === 'Orders') $icon = '<i class="bi bi-clipboard-check-fill"></i> ';
        if ($name === 'Reports') $icon = '<i class="bi bi-file-earmark-bar-graph-fill"></i> ';
        if ($name === 'Logout') $icon = '<i class="bi bi-box-arrow-right"></i> ';
        echo "<a href='$link' class='$isActive' title='$name'>$icon$name</a>";
    }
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
                <div class="card-header"><i class="bi bi-calendar-day"></i> Total Sales per Day (Last 30 Delivered)</div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-bordered table-hover table-sm">
                            <thead class="table-dark"><tr><th>Date</th><th>Total Sales</th></tr></thead>
                            <tbody>
                                <?php if (!empty($dailySales)): ?>
                                    <?php foreach ($dailySales as $sale): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($sale['period']); ?></td>
                                        <td>₱<?= htmlspecialchars(number_format((float)$sale['total_sales'], 2)); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="2" class="text-center text-muted">No delivered sales data for this period.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

         <div class="col-lg-6 mb-4">
            <div class="card">
                <div class="card-header"><i class="bi bi-calendar-week"></i> Total Sales per Week (Last 26 Delivered)</div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-bordered table-hover table-sm">
                            <thead class="table-dark"><tr><th>Week (YYYYWW)</th><th>Total Sales</th></tr></thead>
                            <tbody>
                                <?php if (!empty($weeklySales)): ?>
                                    <?php foreach ($weeklySales as $sale): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($sale['period']); ?></td>
                                        <td>₱<?= htmlspecialchars(number_format((float)$sale['total_sales'], 2)); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="2" class="text-center text-muted">No delivered sales data for this period.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6 mb-4">
            <div class="card">
                <div class="card-header"><i class="bi bi-calendar-month"></i> Total Sales per Month (Last 24 Delivered)</div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-bordered table-hover table-sm">
                            <thead class="table-dark"><tr><th>Month (YYYY-MM)</th><th>Total Sales</th></tr></thead>
                            <tbody>
                                 <?php if (!empty($monthlySales)): ?>
                                    <?php foreach ($monthlySales as $sale): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($sale['period']); ?></td>
                                        <td>₱<?= htmlspecialchars(number_format((float)$sale['total_sales'], 2)); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                 <?php else: ?>
                                    <tr><td colspan="2" class="text-center text-muted">No delivered sales data for this period.</td></tr>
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
                    <div class="table-responsive">
                        <table class="table table-striped table-bordered table-hover table-sm">
                            <thead class="table-dark"><tr><th>Year</th><th>Total Sales</th></tr></thead>
                            <tbody>
                                <?php if (!empty($yearlySales)): ?>
                                    <?php foreach ($yearlySales as $sale): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($sale['period']); ?></td>
                                        <td>₱<?= htmlspecialchars(number_format((float)$sale['total_sales'], 2)); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="2" class="text-center text-muted">No delivered sales data found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6 mb-4">
            <div class="card">
                <div class="card-header"><i class="bi bi-trophy-fill"></i> Top 15 Best Selling Items (Based on Delivered Quantity)</div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-bordered table-hover table-sm">
                            <thead class="table-dark"><tr><th>Product Name</th><th>Total Delivered</th></tr></thead>
                            <tbody>
                                <?php if (!empty($bestSellingItems)): ?>
                                    <?php foreach ($bestSellingItems as $item): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($item['Product_name']); ?></td>
                                        <td><?= htmlspecialchars($item['total_sold']); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                     <tr><td colspan="2" class="text-center text-muted">No delivered item data found.</td></tr>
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
    // Auto-hide flash messages
    $(document).ready(function() {
        setTimeout(function() {
            $('#messageArea .alert').fadeOut('slow');
        }, 4000);

        // Example: Initialize DataTables IF you uncomment the includes above
        // $('#dailySalesTable').DataTable({ "order": [[ 0, "desc" ]] }); // Add IDs to tables if using DT
    });
</script>

</body>
</html>
<?php
// Close connection
if ($pdo) { $pdo = null; }
?>