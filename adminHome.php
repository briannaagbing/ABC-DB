<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// ***** REMOVE or disable these lines for production! *****
error_reporting(E_ALL);
ini_set('display_errors', 1);
// ***************************************************************

session_start();

// 1. Check Admin Authentication
if (!isset($_SESSION['admin_id'])) {
    header("Location: signIn.php"); // Redirect to sign-in page if not logged in
    exit();
}

// --- Helper Function for JSON responses (Optional - can be removed if not used by AJAX on this page) ---
function send_json_response($success, $message, $httpCode = 200, $data = []) {
    http_response_code($httpCode);
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
         header('Content-Type: application/json');
    }
    $response = ['success' => (bool)$success, 'message' => $message];
    if (!empty($data)) {
        $response = array_merge($response, $data);
    }
    echo json_encode($response);
    exit();
}

// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root"; // Use a dedicated user in production
$password = "";     // Use a strong password in production
$database = "ABC_DB"; // Make sure this matches your DB name
$pdo = null;          // Initialize PDO variable
$dbError = '';        // Initialize DB Error message

// Initialize data arrays for notifications
$newOrders = [];
$lowStockItems = [];

// --- Connect to Database and Fetch Notification Data ---
try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    // Fetch Recent New Orders (e.g., Pending/Processing)
    $newOrderStatus = ['Pending', 'Processing']; // Statuses to consider as 'new'
    $inPlaceholdersNew = implode(',', array_fill(0, count($newOrderStatus), '?'));
    $sqlNewOrders = "
        SELECT o.OrderID, o.OrderDate, o.User_ID, u.Username
        FROM Orders o
        JOIN UserTable u ON o.User_ID = u.User_ID
        WHERE o.OrderStatus IN ($inPlaceholdersNew)
        ORDER BY o.OrderDate DESC
        LIMIT 5"; // Show latest 5 new orders
    $stmtNewOrders = $pdo->prepare($sqlNewOrders);
    $stmtNewOrders->execute($newOrderStatus);
    $newOrders = $stmtNewOrders->fetchAll();

    // Fetch Low Stock Products (Stock < 3)
    $lowStockThreshold = 3;
    // Ensure 'Stock' column exists in ProductTable
    $sqlLowStock = "
        SELECT Product_ID, Product_name, Stock
        FROM ProductTable
        WHERE Stock < :threshold AND Stock >= 0 -- Check less than threshold but not negative
        ORDER BY Stock ASC, Product_name ASC
        LIMIT 10"; // Show top 10 lowest stock items
    $stmtLowStock = $pdo->prepare($sqlLowStock);
    $stmtLowStock->execute([':threshold' => $lowStockThreshold]);
    $lowStockItems = $stmtLowStock->fetchAll();

} catch (PDOException $e) {
    $dbError = "Database Connection or Query failed: " . $e->getMessage();
    error_log("Admin Dashboard DB Error: " . $e->getMessage());
     // Check specifically for Stock column error during fetch attempt
     if (stripos($e->getMessage(), 'Stock') !== false) {
          $dbError .= "<br><b>Note:</b> The 'Stock' column might be missing from 'ProductTable'. Low Stock report may fail.";
     }
    // Ensure arrays are empty on error so page doesn't break trying to loop null
    $newOrders = [];
    $lowStockItems = [];
}

// --- Define Page Categories for Sidenav (Should be consistent) ---
$categories = [
    "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php",
    "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php"
];
// --- Define Admin Links ---
$admin_links = [
    "Dashboard" => "adminHome.php", "Users" => "adminUser.php", "Products" => "adminProduct.php",
    "Orders" => "adminOrders.php", "Reports" => "adminReports.php", "Logout" => "adminLogout.php"
];
$currentPage = basename($_SERVER['PHP_SELF']);

// Prepare admin username for header
$admin_username = htmlspecialchars($_SESSION['admin_username'] ?? 'Admin', ENT_QUOTES, 'UTF-8');
// Fetch flash messages (not typically used on dashboard, but keep for consistency if needed)
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - ABC|DB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <style>
        /* --- Base Admin Layout Styles (Consistent) --- */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        html { box-sizing: border-box; }
        *, *:before, *:after { box-sizing: inherit; }
        body {
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            padding-top: 60px; /* Body padding for fixed header */
        }
        header {
            background-color: #2e2e2e; color: white; padding: 10px 20px;
            position: fixed; /* Use fixed for consistency */
            top: 0; left: 0; width: 100%;
            z-index: 1020; /* Ensure above sidenav */
            display: flex; justify-content: space-between; align-items: center; box-sizing: border-box;
            height: 60px; /* Consistent height */
        }
        .header-left { font-weight: bold; font-size: 1.2em; }
        .header-right { display: flex; align-items: center; gap: 15px; }
        .sidenav {
            position: fixed;
            top: 60px; /* Position below header */
            left: 0;
            height: calc(100vh - 60px); /* Full height minus header */
            width: 180px; background-color: #2e2e2e;
            overflow-y: auto; overflow-x: hidden;
            z-index: 1000; /* Below header */
            border-right: 1px solid #444;
            box-sizing: border-box;
        }
        .sidenav .logo-container { padding: 15px 15px 15px 15px; text-align: center; border-bottom: 1px solid #444; margin-bottom: 10px; }
        .sidenav .logo { max-width: 70%; height: auto; }
        .sidenav a { padding: 12px 20px; text-decoration: none; font-size: 16px; color: #e0e0e0; display: flex; align-items: center; gap: 10px; transition: background-color 0.2s ease, color 0.2s ease; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; border-left: 3px solid transparent; }
        .sidenav a i { margin-right: 0; width: 1.2em; text-align: center; flex-shrink: 0; font-size: 1.1em; }
        .sidenav a:hover { background-color: rgba(255, 255, 255, 0.1); color: #fff; border-left-color: #555; }
        .sidenav a.active { background-color: rgba(0, 0, 0, 0.3); color: #fff; font-weight: bold; border-left-color: #4a90e2; }
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; width: 100%; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; }
        .main {
             margin-left: 180px; /* Match sidenav width */
             padding: 20px 30px; /* Consistent padding */
             box-sizing: border-box; flex: 1;
             width: calc(100% - 180px); /* Ensure it uses remaining width */
        }
        .main h1, .main h2 { /* Consistent heading styles */
            text-align: center;
            margin-bottom: 30px;
            color: #333;
            border-bottom: 2px solid #eee;
            padding-bottom: 10px;
            display: inline-block;
            font-size: 1.8em;
            margin-top: 0; /* Reset top margin */
        }
        .main > div:first-child > h1 { /* More spacing for main page title */
            margin-bottom: 40px;
        }

        /* --- Dashboard Specific Styles --- */
        .dashboard-content {
             padding: 20px;
             background-color: #fff;
             border-radius: 8px;
             box-shadow: 0 2px 10px rgba(0,0,0,0.05);
             margin-bottom: 2rem; /* Space below welcome area */
        }
        .card { border: none; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 1.5rem; }
        .card-header { font-weight: bold; background-color: #e9ecef; border-bottom: 1px solid #dee2e6;}
        .card-header i { margin-right: 8px; }
        .list-group-item small { font-size: 0.85em; }
        .list-group-item .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; }
        .low-stock-level { color: #dc3545; font-weight: bold; } /* Style for low stock number */
        .alert { margin-bottom: 20px; }

        /* --- Responsive Styles (Consistent) --- */
         @media (max-width: 768px) {
             body { padding-top: 0; }
             header { position: static; height: auto; flex-direction: column; align-items: stretch; }
             .header-right { margin-top: 10px; width: 100%; justify-content: space-between;}
             .sidenav { width: 100%; height: auto; position: static; border-right: none; border-bottom: 1px solid #444; display: flex; overflow-x: auto; padding-top: 0; z-index: 998; box-sizing: border-box; }
             .sidenav .logo-container { display: none; }
             .sidenav a { padding: 10px 15px; white-space: nowrap; border-left: none; border-right: 1px solid #444; flex-shrink: 0; }
             .sidenav a:last-child { border-right: none; }
             .sidenav a:hover { transform: none; border-left-color: transparent; }
             .sidenav a.active { border-left-color: transparent; border-bottom: 3px solid #4a90e2; background-color: rgba(0, 0, 0, 0.1); }
             .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; }
             .main h1, .main h2 { font-size: 1.6em; }
             .row > * { margin-bottom: 1.5rem; }
         }
         @media (max-width: 480px) {
             .main h1, .main h2 { font-size: 1.4em; }
         }
    </style>
</head>
<body>

<header>
    <div class="header-left">ABC|DB Admin</div>
    <div class="header-right">
        <span>Logged in as: <?php echo $admin_username; ?></span>
    </div>
</header>

<div class="sidenav">
    <div class="logo-container"><a href="adminHome.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a></div>
    <?php
    // Sidenav Links
    foreach ($admin_links as $name => $link) {
        $isActive = ($link === $currentPage) ? 'active' : '';
        $icon = '';
        if ($name === 'Dashboard') $icon = '<i class="bi bi-grid-1x2-fill"></i> ';
        if ($name === 'Users') $icon = '<i class="bi bi-people-fill"></i> ';
        if ($name === 'Products') $icon = '<i class="bi bi-box-seam-fill"></i> ';
        if ($name === 'Orders') $icon = '<i class="bi bi-clipboard-check-fill"></i> ';
        if ($name === 'Reports') $icon = '<i class="bi bi-file-earmark-bar-graph-fill"></i> ';
        if ($name === 'Logout') $icon = '<i class="bi bi-box-arrow-right"></i> ';
        echo "<a href='$link' class='$isActive' title='$name'>$icon<span>$name</span></a>";
    }
    ?>
</div>

<div class="main">

    <div id="messageArea">
        <?php if (!empty($dbError)): ?><div class='alert alert-danger' role='alert'><strong>Database Error:</strong> <?= htmlspecialchars($dbError) ?></div><?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
    </div>

    <div class="dashboard-content mb-4"> <h1 class="mb-3">Welcome, <?php echo $admin_username; ?>!</h1>
        
       

    <?php if ($pdo): // Only show notification cards if DB connection was successful ?>
        <div class="row">

            <div class="col-lg-6 mb-4">
                <div class="card">
                    <div class="card-header bg-info text-white"><i class="bi bi-inbox-fill"></i> Recent New Orders (Pending/Processing)</div>
                    <div class="card-body p-0"> <?php if (!empty($newOrders)): ?>
                            <ul class="list-group list-group-flush">
                                <?php foreach ($newOrders as $order): ?>
                                    <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap">
                                        <div>
                                            Order #<?= htmlspecialchars($order['OrderID']) ?>
                                            <small class="d-block text-muted">By <?= htmlspecialchars($order['Username']) ?> on <?= htmlspecialchars(date('M d, Y H:i', strtotime($order['OrderDate']))) ?></small>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                                 <li class="list-group-item text-center bg-light"> <a href="adminOrders.php">View All Current Orders...</a>
                                 </li>
                            </ul>
                        <?php else: ?>
                            <p class="text-center text-muted p-3 mb-0">No new orders requiring attention.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="col-lg-6 mb-4">
                <div class="card">
                    <div class="card-header bg-warning text-dark"><i class="bi bi-exclamation-triangle-fill"></i> Low Stock Items (&lt; <?= $lowStockThreshold ?>)</div>
                    <div class="card-body p-0"> <?php if (!empty($lowStockItems)): ?>
                            <ul class="list-group list-group-flush">
                                <?php foreach ($lowStockItems as $item): ?>
                                    <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap">
                                        <div>
                                            <?= htmlspecialchars($item['Product_name']) ?>
                                            <small class="d-block low-stock-level">Only <?= htmlspecialchars($item['Stock']) ?> left!</small>
                                        </div>
                                        <a href="adminProduct.php?edit_id=<?= htmlspecialchars($item['Product_ID']) ?>" class="btn btn-sm btn-outline-secondary mt-1 mt-md-0">Edit</a>
                                    </li>
                                <?php endforeach; ?>
                                <li class="list-group-item text-center bg-light"> <a href="adminProduct.php">View All Products...</a>
                                 </li>
                            </ul>
                        <?php elseif (stripos($dbError,'Stock') !== false): ?>
                            <p class="text-center text-danger p-3 mb-0">Could not load stock levels. Check database schema.</p>
                        <?php else: ?>
                            <p class="text-center text-muted p-3 mb-0">No products currently low on stock.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

        </div> <?php endif; ?>

</div> </div><footer>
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
    });
</script>

</body>
</html>
<?php
// Close connection if opened
if ($pdo) { $pdo = null; }
?>