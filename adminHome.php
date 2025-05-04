<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL); // Uncomment during development
// ini_set('display_errors', 1); // Uncomment during development
// ***************************************************************

session_start();

// 1. Check Admin Authentication
if (!isset($_SESSION['admin_id'])) {
    header("Location: signIn.php"); // Redirect to sign-in page if not logged in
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
$newMessages = [];
$adminActivityLog = []; // For admin activity
$numberOfRecentItems = 5; // Number of recent items to show per table

// --- Connect to Database and Fetch Notification Data ---
try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    // Fetch Recent New Orders (Corrected query)
    $newOrderStatus = ['Pending', 'Processing'];
    $inPlaceholdersNew = implode(',', array_fill(0, count($newOrderStatus), '?'));
    $sqlNewOrders = "SELECT o.OrderID, o.OrderDate, o.User_ID, u.Username
                     FROM Orders o
                     JOIN UserTable u ON o.User_ID = u.User_ID
                     WHERE o.OrderStatus IN ($inPlaceholdersNew)
                     ORDER BY o.OrderDate DESC
                     LIMIT ?"; // Use ? for LIMIT
    $stmtNewOrders = $pdo->prepare($sqlNewOrders);
    // Bind User_ID first, then spread the statuses array
    $paramsNewOrders = $newOrderStatus; // Start with statuses
    $paramsNewOrders[] = $numberOfRecentItems; // Add limit value at the end
    $stmtNewOrders->execute($paramsNewOrders);
    $newOrders = $stmtNewOrders->fetchAll();

    // Fetch Low Stock Products (Correct query)
    $lowStockThreshold = 3; // Define your low stock threshold
    $sqlLowStock = "SELECT Product_ID, Product_name, Stock FROM ProductTable WHERE Stock < :threshold AND Stock >= 0 ORDER BY Stock ASC, Product_name ASC LIMIT :limit";
    $stmtLowStock = $pdo->prepare($sqlLowStock);
    $stmtLowStock->bindParam(':threshold', $lowStockThreshold, PDO::PARAM_INT);
    $stmtLowStock->bindParam(':limit', $numberOfRecentItems, PDO::PARAM_INT);
    $stmtLowStock->execute(); // Execute without params as they are bound
    $lowStockItems = $stmtLowStock->fetchAll();

    // Fetch Recent New Messages (Correct query)
    $sqlNewMessages = "SELECT MessageID, UserEmail, Subject, SubmittedAt FROM ContactMessages WHERE Status = 'New' ORDER BY SubmittedAt DESC LIMIT :limit";
    $stmtNewMessages = $pdo->prepare($sqlNewMessages);
    $stmtNewMessages->bindParam(':limit', $numberOfRecentItems, PDO::PARAM_INT);
    $stmtNewMessages->execute(); // Execute without params
    $newMessages = $stmtNewMessages->fetchAll();

    // Fetch Recent Admin Activity (Corrected query)
    // Assumes AdminActivityLog table and AdminTable exist with correct columns
    $sqlActivity = "
        SELECT aa.Timestamp, aa.ActionType, aa.Description, a.Admin_username AS AdminUsername -- Corrected column name
        FROM AdminActivityLog aa
        LEFT JOIN AdminTable a ON aa.AdminID = a.Admin_ID -- Correct JOIN condition based on schema
        ORDER BY aa.Timestamp DESC
        LIMIT :limit";
    $stmtActivity = $pdo->prepare($sqlActivity);
    $stmtActivity->bindParam(':limit', $numberOfRecentItems, PDO::PARAM_INT);
    $stmtActivity->execute(); // Execute without params
    $adminActivityLog = $stmtActivity->fetchAll();


} catch (PDOException $e) {
    $dbError = "Database Connection or Query failed: " . $e->getMessage();
    error_log("Admin Dashboard DB Error: " . $e->getMessage());
     if (stripos($e->getMessage(), 'Stock') !== false) { $dbError .= "<br><b>Note:</b> The 'Stock' column might be missing..."; }
     if (stripos($e->getMessage(), 'AdminActivityLog') !== false) { $dbError .= "<br><b>Note:</b> Cannot load activity log. The 'AdminActivityLog' table might be missing or misnamed."; }
     elseif (stripos($e->getMessage(), 'Admin_username') !== false) { $dbError .= "<br><b>Note:</b> Cannot load activity log. Check 'AdminTable' for 'Admin_username' column."; }

    // Ensure all arrays are empty on error
    $newOrders = []; $lowStockItems = []; $newMessages = []; $adminActivityLog = [];
}

// --- Define Admin Links ---
// *** UPDATED: Added Purchase Orders and Suppliers ***
$admin_links = [
    "Dashboard" => "adminHome.php",
    "Users" => "adminUser.php",
    "Products" => "adminProduct.php",
    "Orders" => "adminOrders.php",
    "Purchasing" => "adminPurchaseOrder.php", // Added
    "Suppliers" => "adminSuppliers.php",         // Added
    "Messages" => "adminMessages.php",
    "Reports" => "adminReports.php"
];
$currentPage = basename($_SERVER['PHP_SELF']); // Should be adminHome.php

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
    <title>Admin Dashboard - ABC|DB</title>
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
        .header-left { font-weight: bold; font-size: 1.2em; } /* Admin title */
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
        .main h1, .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }
        .main > div:first-child > h1 { margin-bottom: 40px; }
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; margin-left: 190px; width: calc(100% - 190px); box-sizing: border-box; transition: margin-left 0.3s ease, width 0.3s ease; }
        /* --- Dashboard Specific Styles --- */
        .dashboard-content { padding: 20px; background-color: #fff; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 2rem; }
        .card { border: none; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 1.5rem; }
        .card-header { font-weight: bold; background-color: #e9ecef; border-bottom: 1px solid #dee2e6;}
        .card-header i { margin-right: 8px; }
        .list-group-item small { font-size: 0.85em; }
        .list-group-item .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; }
        .low-stock-level { color: #dc3545; font-weight: bold; }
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
             .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; } .main h1, .main h2 { font-size: 1.6em; } .row > * { margin-bottom: 1.5rem; }
             footer { margin-left: 0; width: 100%; }
        }
        @media (max-width: 480px) { .main h1, .main h2 { font-size: 1.4em; } }
    </style>
</head>
<body>

<header>
    <div class="header-left">ABC|DB Admin</div>
    <div class="header-right"><span>Logged in as: <?php echo $admin_username; ?></span></div>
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

<div class="main"> <div id="messageArea">
        <?php if (!empty($dbError)): ?><div class='alert alert-danger' role='alert'><strong>Database Error:</strong> <?= nl2br(htmlspecialchars($dbError)) ?></div><?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
    </div>

    <div class="dashboard-content mb-4">
        <div style="text-align: center;"> <h1 class="mb-3">Admin Dashboard</h1></div>
        <p class="lead text-center">Welcome, <?php echo $admin_username; ?>! Overview of recent activity.</p>
    </div>

    <?php if ($pdo): // Only show notification cards if DB connection was successful ?>
        <div class="row">
             <div class="col-lg-4 col-md-6 mb-4">
                <div class="card h-100">
                    <div class="card-header bg-info text-white"><i class="bi bi-inbox-fill"></i> Recent New Orders</div>
                    <div class="card-body p-0 d-flex flex-column">
                        <?php if (!empty($newOrders)): ?>
                            <ul class="list-group list-group-flush flex-grow-1">
                                <?php foreach ($newOrders as $order): ?>
                                    <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap">
                                        <div> Order #<?= htmlspecialchars($order['OrderID']) ?> <small class="d-block text-muted">By <?= htmlspecialchars($order['Username']) ?> on <?= htmlspecialchars(date('M d, Y H:i', strtotime($order['OrderDate']))) ?></small> </div>
                                        <a href="adminOrderDetails.php?order_id=<?= $order['OrderID'] ?>" class="btn btn-sm btn-outline-primary mt-1 mt-md-0">View</a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                             <div class="card-footer text-center bg-light"><a href="adminOrders.php">View All Current Orders...</a></div>
                        <?php else: ?>
                            <p class="text-center text-muted p-3 mb-0 flex-grow-1 d-flex align-items-center justify-content-center">No new orders.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="col-lg-4 col-md-6 mb-4">
                <div class="card h-100">
                    <div class="card-header bg-warning text-dark"><i class="bi bi-exclamation-triangle-fill"></i> Low Stock Items (&lt; <?= $lowStockThreshold ?>)</div>
                     <div class="card-body p-0 d-flex flex-column">
                        <?php if (!empty($lowStockItems)): ?>
                            <ul class="list-group list-group-flush flex-grow-1">
                                <?php foreach ($lowStockItems as $item): ?>
                                    <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap">
                                        <div> <?= htmlspecialchars($item['Product_name']) ?> <small class="d-block low-stock-level">Only <?= htmlspecialchars($item['Stock']) ?> left!</small> </div>
                                        <a href="adminProduct.php?edit_id=<?= htmlspecialchars($item['Product_ID']) ?>" class="btn btn-sm btn-outline-secondary mt-1 mt-md-0">Edit</a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                             <div class="card-footer text-center bg-light"><a href="adminProduct.php">View All Products...</a></div>
                        <?php elseif (stripos($dbError,'Stock') !== false): ?>
                            <p class="text-center text-danger p-3 mb-0 flex-grow-1 d-flex align-items-center justify-content-center">Error loading stock levels.</p>
                        <?php else: ?>
                            <p class="text-center text-muted p-3 mb-0 flex-grow-1 d-flex align-items-center justify-content-center">No low stock items.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="col-lg-4 col-md-6 mb-4">
                <div class="card h-100">
                    <div class="card-header bg-success text-white"><i class="bi bi-envelope-fill"></i> Recent New Messages</div>
                     <div class="card-body p-0 d-flex flex-column">
                        <?php if (!empty($newMessages)): ?>
                            <ul class="list-group list-group-flush flex-grow-1">
                                <?php foreach ($newMessages as $msg): ?>
                                    <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap">
                                        <div> <?= htmlspecialchars($msg['Subject']) ?> <small class="d-block text-muted">From <?= htmlspecialchars($msg['UserEmail']) ?> on <?= htmlspecialchars(date('M d, Y H:i', strtotime($msg['SubmittedAt']))) ?></small> </div>
                                        <a href="adminMessages.php#message-row-<?= $msg['MessageID'] ?>" class="btn btn-sm btn-outline-primary mt-1 mt-md-0">View</a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                             <div class="card-footer text-center bg-light"><a href="adminMessages.php">View All Messages...</a></div>
                        <?php else: ?>
                            <p class="text-center text-muted p-3 mb-0 flex-grow-1 d-flex align-items-center justify-content-center">No new messages.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-12 mb-4">
                 <div class="card h-100">
                    <div class="card-header bg-secondary text-white"><i class="bi bi-list-check"></i> Recent Admin Activity</div>
                    <div class="card-body p-0">
                        <?php if (!empty($adminActivityLog)): ?>
                            <ul class="list-group list-group-flush">
                                <?php foreach ($adminActivityLog as $log): ?>
                                    <li class="list-group-item">
                                        <div>
                                            <?= htmlspecialchars($log['Description']) ?>
                                            <small class="d-block text-muted">By <?= htmlspecialchars($log['AdminUsername'] ?? 'Unknown Admin') ?> on <?= htmlspecialchars(date('M d, Y H:i', strtotime($log['Timestamp']))) ?></small>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php elseif (stripos($dbError,'AdminActivityLog') !== false || stripos($dbError,'Admin_username') !== false): // Check for specific errors ?>
                             <p class="text-center text-danger p-3 mb-0">Could not load activity log. Check AdminActivityLog table/columns or AdminTable/Admin_username column.</p>
                        <?php else: ?>
                            <p class="text-center text-muted p-3 mb-0">No recent admin activity recorded.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

    <?php else: ?>
         <div class='alert alert-danger' role='alert'>Cannot display dashboard content because database connection failed.</div>
    <?php endif; // End $pdo check ?>

</div> <footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved. Admin Panel.</p>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script>
     // Auto-hide flash messages
    (function () {
        'use strict'
        const alertList = document.querySelectorAll('.alert-dismissible');
        alertList.forEach(function (alert) {
            setTimeout(() => {
                const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
                if (bsAlert) {
                    bsAlert.close();
                }
            }, 4000); // 4 seconds
        });
    })();
</script>

</body>
</html>
<?php
// Close connection if opened
if ($pdo) { $pdo = null; }
?>
