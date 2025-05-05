<?php
// adminReports.php
// Displays sales and product reports for administrators.

// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// Uncomment the next two lines ONLY when debugging issues
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ***************************************************************

session_start();

// 1. Check Admin Authentication & Authorization
// =============================================
$isAdmin = false;
$adminTypeId = 1; // Define the Admin UserTypeID

// Check if user is logged in and is an admin
if (isset($_SESSION['user_id']) && isset($_SESSION['user_type_id']) && $_SESSION['user_type_id'] == $adminTypeId) {
    $isAdmin = true;
}

// Handle non-admin access
if (!$isAdmin) {
    // For AJAX requests (none expected here, but good practice)
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        http_response_code(403); header('Content-Type: application/json');
        $message = isset($_SESSION['user_id']) ? 'Access denied. Admin privileges required.' : 'Authentication required.';
        echo json_encode(['success' => false, 'message' => $message]); exit;
    } else {
        // Standard browser request
        if (isset($_SESSION['user_id'])) { // Logged in, but not admin
            die("<!DOCTYPE html><html><head><title>Access Denied</title><link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' rel='stylesheet'></head><body class='p-5'><div class='alert alert-danger'><h2>Access Denied</h2><p>You do not have permission to access this administrative page.</p><a href='page1.php' class='btn btn-primary'>Go to Homepage</a></div></body></html>");
        } else { // Not logged in
            header("Location: signIn.php"); exit();
        }
    }
}
// =============================================


// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root"; // Use secure credentials in production
$password = "";     // Use secure credentials in production
$database = "ABC_DB"; // Ensure this matches your DB name
$pdo = null;
$dbError = '';

// --- !!! ACTION REQUIRED: Verify this status string !!! ---
// Check the EXACT value (case-sensitive) in your `Orders`.`OrderStatus` column
// for orders that should be considered "completed" for these reports.
$completedStatus = 'Delivered'; // Example: Change if yours is 'Completed', 'Shipped', etc.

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

    // --- Execute Report Queries (Filtered by $completedStatus) ---

    // Monthly Sales (Last 24 Months)
    $monthlySalesQuery = "SELECT DATE_FORMAT(o.OrderDate, '%Y-%m') AS period, SUM(o.TotalAmount) AS total_sales FROM Orders o WHERE o.OrderStatus = :status AND o.OrderDate >= DATE_SUB(CURDATE(), INTERVAL 24 MONTH) GROUP BY period ORDER BY period ASC";
    $monthlySalesStmt = $pdo->prepare($monthlySalesQuery);
    $monthlySalesStmt->execute([':status' => $completedStatus]);
    $monthlySalesRaw = $monthlySalesStmt->fetchAll();
    foreach ($monthlySalesRaw as $sale) { $monthlySalesLabels[] = $sale['period']; $monthlySalesData[] = $sale['total_sales']; }

    // Yearly Sales
    $yearlySalesQuery = "SELECT YEAR(o.OrderDate) AS period, SUM(o.TotalAmount) AS total_sales FROM Orders o WHERE o.OrderStatus = :status GROUP BY period ORDER BY period ASC";
    $yearlySalesStmt = $pdo->prepare($yearlySalesQuery);
    $yearlySalesStmt->execute([':status' => $completedStatus]);
    $yearlySalesRaw = $yearlySalesStmt->fetchAll();
    foreach ($yearlySalesRaw as $sale) { $yearlySalesLabels[] = $sale['period']; $yearlySalesData[] = $sale['total_sales']; }

    // Best Selling Items (Top 10 by Quantity - based on completed orders)
    $bestSellingItemsQuery = "SELECT pt.Product_name, SUM(oi.Quantity) AS total_sold FROM OrderItems oi JOIN Orders o ON oi.OrderID = o.OrderID JOIN ProductTable pt ON oi.ProductID = pt.Product_ID WHERE o.OrderStatus = :status GROUP BY pt.Product_ID, pt.Product_name ORDER BY total_sold DESC LIMIT 10";
    $bestSellingItemsStmt = $pdo->prepare($bestSellingItemsQuery);
    $bestSellingItemsStmt->execute([':status' => $completedStatus]);
    $bestSellingItemsRaw = $bestSellingItemsStmt->fetchAll();
    foreach ($bestSellingItemsRaw as $item) { $bestSellingLabels[] = $item['Product_name']; $bestSellingData[] = $item['total_sold']; }

    // Daily Sales (Last 30 Days - filtered by status)
    $dailySalesQuery = "SELECT DATE(o.OrderDate) AS period, SUM(o.TotalAmount) AS total_sales FROM Orders o WHERE o.OrderStatus = :status AND o.OrderDate >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) GROUP BY DATE(o.OrderDate) ORDER BY DATE(o.OrderDate) DESC";
    $dailySalesStmt = $pdo->prepare($dailySalesQuery);
    $dailySalesStmt->execute([':status' => $completedStatus]);
    $dailySales = $dailySalesStmt->fetchAll();
    // To debug, uncomment: echo '<pre>DEBUG Daily Sales: '; var_dump($dailySales); echo '</pre>';

    // Weekly Sales (Last 26 Weeks - filtered by status)
    $weeklySalesQuery = "SELECT YEARWEEK(o.OrderDate, 1) AS period, SUM(o.TotalAmount) AS total_sales FROM Orders o WHERE o.OrderStatus = :status AND o.OrderDate >= DATE_SUB(CURDATE(), INTERVAL 26 WEEK) GROUP BY YEARWEEK(o.OrderDate, 1) ORDER BY YEARWEEK(o.OrderDate, 1) DESC";
    $weeklySalesStmt = $pdo->prepare($weeklySalesQuery);
    $weeklySalesStmt->execute([':status' => $completedStatus]);
    $weeklySales = $weeklySalesStmt->fetchAll();
    // To debug, uncomment: echo '<pre>DEBUG Weekly Sales: '; var_dump($weeklySales); echo '</pre>';

} catch (PDOException $e) {
    $dbError = "Database Connection or Query failed: " . $e->getMessage();
    error_log("Admin Reports DB Error: " . $e->getMessage());
    // Ensure all arrays are empty on error
    $dailySales = []; $weeklySales = []; $monthlySalesLabels = []; $monthlySalesData = []; $yearlySalesLabels = []; $yearlySalesData = []; $bestSellingLabels = []; $bestSellingData = [];
    $pdo = null; // Ensure PDO is null
}

// --- Prepare variables for the view ---
$currentPage = basename($_SERVER['PHP_SELF']);
$admin_username = htmlspecialchars($_SESSION['username'] ?? 'Admin', ENT_QUOTES, 'UTF-8');
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);

// --- Include Navigation ---
// Assumes adminNav.php correctly sets up HTML head, body, header, sidenav
// It also needs $pageTitle, $currentPage defined before include
$pageTitle = "Admin Reports - ABC|DB"; // Set page title for Nav
require 'adminNav.php';

?>
    <style>
        /* --- Layout Styles (Assuming adminNav.php/adminLayout.css handles basic layout) --- */
        body { background-color: #f8f9fa; color: #333; }
        .main { /* Ensure padding if not handled by adminLayout.css */ padding: 20px 30px; }
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }

        /* --- Report Specific Styles --- */
        .card { border: 1px solid #dee2e6; box-shadow: 0 1px 3px rgba(0,0,0,0.04); margin-bottom: 1.5rem; }
        .card-header { font-weight: bold; background-color: #e9ecef; border-bottom: 1px solid #dee2e6;}
        .card-header i { margin-right: 8px; }
        .chart-container { position: relative; height: 280px; width: 100%; margin-bottom: 1rem; }
        .table th, .table td { vertical-align: middle; font-size: 0.9em; }
        .table thead th { background-color: #343a40; color: #fff; white-space: nowrap;}
        .table-sm th, .table-sm td { padding: 0.4rem; }
        .table-hover tbody tr:hover { background-color: #f1f1f1; }
        .alert { margin-bottom: 20px; }
        .sticky-top { top: 60px; /* Adjust based on fixed header height */ }
        .table-responsive { max-height: 250px; /* Scrollable height for tables */ overflow-y: auto;}
        .fst-italic { font-style: italic !important; }

        /* --- Responsive Adjustments --- */
        @media (max-width: 992px) { .main { padding: 20px; } .chart-container { height: 300px; } }
        @media (max-width: 768px) { .main h2 { font-size: 1.6em; } .row > * { margin-bottom: 1.5rem; } .chart-container { height: 280px; } .table th, .table td { white-space: normal; } }
        @media (max-width: 480px) { .main h2 { font-size: 1.4em; } .table th, .table td { font-size: 0.85em; } .chart-container { height: 250px; } }
    </style>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>
<div class="main">
    <div style="text-align: center;"><h2>Sales & Product Reports</h2></div>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?><div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError) ?></div><?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
    </div>

    <?php if ($pdo === null && !empty($dbError)): // Specific message if connection failed ?>
        <div class='alert alert-danger text-center'>Could not connect to the database to generate reports.</div>
    <?php elseif ($pdo !== null): // Proceed only if connection is okay ?>
        <div class="row">
            <div class="col-lg-6 mb-4"> <div class="card h-100"> <div class="card-header"><i class="bi bi-calendar-month"></i> Monthly Sales Trend</div> <div class="card-body d-flex justify-content-center align-items-center"> <div class="chart-container"> <canvas id="monthlySalesChart"></canvas> </div> </div> </div> </div>
            <div class="col-lg-6 mb-4"> <div class="card h-100"> <div class="card-header"><i class="bi bi-calendar-event"></i> Yearly Sales Comparison</div> <div class="card-body d-flex justify-content-center align-items-center"> <div class="chart-container"> <canvas id="yearlySalesChart"></canvas> </div> </div> </div> </div>
            <div class="col-lg-6 mb-4"> <div class="card h-100"> <div class="card-header"><i class="bi bi-trophy-fill"></i> Top 10 Best Selling Items</div> <div class="card-body d-flex justify-content-center align-items-center"> <div class="chart-container" style="height: 320px;"> <canvas id="bestSellingChart"></canvas> </div> </div> </div> </div>

             <div class="col-lg-6 mb-4">
                <div class="card h-100">
                    <div class="card-header"><i class="bi bi-table"></i> Recent Sales Data (Status: <?= htmlspecialchars($completedStatus) ?>)</div> <div class="card-body">
                        <h6 class="text-muted">Daily Sales (Last 30 Days)</h6>
                        <div class="table-responsive mb-3" style="max-height: 250px;">
                            <table class="table table-striped table-bordered table-hover table-sm">
                                <thead class="table-dark sticky-top"> <tr><th>Date</th><th class="text-end">Total Sales</th></tr> </thead>
                                <tbody>
                                    <?php if (!empty($dailySales)): ?>
                                        <?php foreach ($dailySales as $sale): ?>
                                            <tr><td><?= htmlspecialchars($sale['period']); ?></td><td class="text-end">₱<?= htmlspecialchars(number_format((float)($sale['total_sales'] ?? 0), 2)); ?></td></tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr><td colspan="2" class="text-center text-muted fst-italic">No sales data with status '<?= htmlspecialchars($completedStatus) ?>' found for the last 30 days.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <h6 class="text-muted mt-3">Weekly Sales (Last 26 Weeks)</h6>
                        <div class="table-responsive" style="max-height: 250px;">
                            <table class="table table-striped table-bordered table-hover table-sm">
                                <thead class="table-dark sticky-top"> <tr><th>Week (Year-Week#)</th><th class="text-end">Total Sales</th></tr> </thead>
                                <tbody>
                                    <?php if (!empty($weeklySales)): ?>
                                        <?php foreach ($weeklySales as $sale): ?>
                                            <tr><td><?= htmlspecialchars($sale['period']); ?></td><td class="text-end">₱<?= htmlspecialchars(number_format((float)($sale['total_sales'] ?? 0), 2)); ?></td></tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr><td colspan="2" class="text-center text-muted fst-italic">No sales data with status '<?= htmlspecialchars($completedStatus) ?>' found for the last 26 weeks.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div></div></div></div> <?php endif; // End check if $pdo is valid ?>
</div> <footer> <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved. Admin Panel.</p>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script>
    const currencyFormatter = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', minimumFractionDigits: 2, maximumFractionDigits: 2 });
    document.addEventListener('DOMContentLoaded', function() {
        const completedStatusLabel = <?php echo json_encode(htmlspecialchars($completedStatus ?? 'Completed', ENT_QUOTES, 'UTF-8')); ?>; // For chart labels

        // --- Monthly Sales Chart ---
        const monthlyCtx = document.getElementById('monthlySalesChart');
        if (monthlyCtx) {
            const monthlyLabels = <?php echo json_encode($monthlySalesLabels ?? [], JSON_UNESCAPED_UNICODE | JSON_NUMERIC_CHECK); ?>;
            const monthlyData = <?php echo json_encode($monthlySalesData ?? [], JSON_NUMERIC_CHECK); ?>;
            const monthlyMsgContainer = monthlyCtx.parentElement; // Get container div
            if (monthlyLabels.length > 0 && monthlyData.length > 0) {
                try { new Chart(monthlyCtx.getContext('2d'), { type: 'line', data: { labels: monthlyLabels, datasets: [{ label: `Monthly Sales (${completedStatusLabel})`, data: monthlyData, borderColor: 'rgb(75, 192, 192)', backgroundColor: 'rgba(75, 192, 192, 0.2)', fill: true, tension: 0.1 }] }, options: { responsive: true, maintainAspectRatio: false, plugins: { title: { display: false }, tooltip: { callbacks: { label: function(context) { return currencyFormatter.format(context.parsed.y); } } } }, scales: { y: { beginAtZero: true, ticks: { callback: function(value) { return '₱' + (value / 1000).toFixed(0) + 'k'; } } }, x: { title: { display: true, text: 'Month' } } } } }); }
                catch (e) { console.error("Error creating Monthly Sales chart:", e); monthlyMsgContainer.innerHTML = '<p class="text-center text-danger p-3">Error rendering chart.</p>'; }
            } else { monthlyMsgContainer.innerHTML = '<p class="text-center text-muted p-3 fst-italic">No ' + completedStatusLabel + ' sales data for last 24 months.</p>'; }
        } else { console.warn("Canvas element 'monthlySalesChart' not found."); }

        // --- Yearly Sales Chart ---
        const yearlyCtx = document.getElementById('yearlySalesChart');
        if (yearlyCtx) {
            const yearlyLabels = <?php echo json_encode($yearlySalesLabels ?? [], JSON_UNESCAPED_UNICODE | JSON_NUMERIC_CHECK); ?>;
            const yearlyData = <?php echo json_encode($yearlySalesData ?? [], JSON_NUMERIC_CHECK); ?>;
            const yearlyMsgContainer = yearlyCtx.parentElement;
            if (yearlyLabels.length > 0 && yearlyData.length > 0) {
                try { new Chart(yearlyCtx.getContext('2d'), { type: 'bar', data: { labels: yearlyLabels, datasets: [{ label: `Yearly Sales (${completedStatusLabel})`, data: yearlyData, backgroundColor: 'rgba(54, 162, 235, 0.6)', borderColor: 'rgb(54, 162, 235)', borderWidth: 1 }] }, options: { responsive: true, maintainAspectRatio: false, plugins: { title: { display: false }, legend: { display: false }, tooltip: { callbacks: { label: function(context) { return currencyFormatter.format(context.parsed.y); } } } }, scales: { y: { beginAtZero: true, ticks: { callback: function(value) { return '₱' + (value / 1000).toFixed(0) + 'k'; } } }, x: { title: { display: true, text: 'Year' } } } } }); }
                catch (e) { console.error("Error creating Yearly Sales chart:", e); yearlyMsgContainer.innerHTML = '<p class="text-center text-danger p-3">Error rendering chart.</p>'; }
            } else { yearlyMsgContainer.innerHTML = '<p class="text-center text-muted p-3 fst-italic">No yearly ' + completedStatusLabel + ' sales data found.</p>'; }
        } else { console.warn("Canvas element 'yearlySalesChart' not found."); }

        // --- Best Selling Items Chart ---
        const bestSellingCtx = document.getElementById('bestSellingChart');
        if (bestSellingCtx) {
            const bestSellingLabels = <?php echo json_encode($bestSellingLabels ?? [], JSON_UNESCAPED_UNICODE); ?>;
            const bestSellingData = <?php echo json_encode($bestSellingData ?? [], JSON_NUMERIC_CHECK); ?>;
            const bestSellingMsgContainer = bestSellingCtx.parentElement;
            if (bestSellingLabels.length > 0 && bestSellingData.length > 0) {
                try { const maxUnits = Math.max(...bestSellingData); const step = Math.max(1, Math.ceil(maxUnits / 10)); new Chart(bestSellingCtx.getContext('2d'), { type: 'bar', data: { labels: bestSellingLabels, datasets: [{ label: `Quantity Sold (${completedStatusLabel})`, data: bestSellingData, backgroundColor: [ 'rgba(255, 99, 132, 0.6)', 'rgba(54, 162, 235, 0.6)', 'rgba(255, 206, 86, 0.6)', 'rgba(75, 192, 192, 0.6)', 'rgba(153, 102, 255, 0.6)', 'rgba(255, 159, 64, 0.6)', 'rgba(199, 199, 199, 0.6)', 'rgba(83, 102, 255, 0.6)', 'rgba(40, 159, 64, 0.6)', 'rgba(210, 99, 132, 0.6)' ], borderColor: [ 'rgb(255, 99, 132)', 'rgb(54, 162, 235)', 'rgb(255, 206, 86)', 'rgb(75, 192, 192)', 'rgb(153, 102, 255)', 'rgb(255, 159, 64)', 'rgb(199, 199, 199)', 'rgb(83, 102, 255)', 'rgb(40, 159, 64)', 'rgb(210, 99, 132)' ], borderWidth: 1 }] }, options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, plugins: { title: { display: false }, legend: { display: false }, tooltip: { callbacks: { label: function(context) { return context.parsed.x + ' units'; } } } }, scales: { x: { beginAtZero: true, title: { display: true, text: 'Quantity Sold' }, ticks: { stepSize: step, precision: 0 } }, y: { ticks: { autoSkip: false } } } } }); }
                catch (e) { console.error("Error creating Best Selling chart:", e); bestSellingMsgContainer.innerHTML = '<p class="text-center text-danger p-3">Error rendering chart.</p>'; }
            } else { bestSellingMsgContainer.innerHTML = '<p class="text-center text-muted p-3 fst-italic">No best-selling data based on ' + completedStatusLabel + ' orders.</p>'; }
        } else { console.warn("Canvas element 'bestSellingChart' not found."); }

        // Auto-hide flash messages
        const alertList = document.querySelectorAll('#messageArea .alert-dismissible');
        alertList.forEach(function (alert) {
            setTimeout(() => {
                 if (document.body.contains(alert)) { // Check if alert still exists
                    const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
                    if (bsAlert) { bsAlert.close(); }
                 }
            }, 5000); // 5 seconds
        });
    });
</script>

</body>
</html>
<?php if ($pdo) { $pdo = null; } ?>