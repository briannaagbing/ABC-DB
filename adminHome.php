<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ***************************************************************

session_start();

// Define Admin UserTypeID (assuming 1 is Admin)
define('ADMIN_USER_TYPE_ID', 1);

// 1. Check Admin Authentication (using unified session variables)
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type_id']) || $_SESSION['user_type_id'] != ADMIN_USER_TYPE_ID) {
    // Redirect non-admins or non-logged-in users to sign-in
    $_SESSION['redirect_message'] = "Access denied. Please log in as an administrator.";
    $_SESSION['redirect_message_type'] = 'danger';
    header("Location: signIn.php");
    exit();
}

// --- Page Specific Configuration ---
$pageTitle = "Admin Dashboard - ABC|DB"; // Title for this page
$currentPage = basename($_SERVER['PHP_SELF']); // adminHome.php

// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root"; // !!! REPLACE with your DB username !!!
$password = "";     // !!! REPLACE with your DB password !!!
$database = "ABC_DB"; // Your DB name
$pdo = null;
$dbError = '';

// Initialize data arrays for notifications
$newOrders = [];
$lowStockItems = [];
$newMessages = [];
$adminActivityLog = [];
$numberOfRecentItems = 5; // Number of recent items to show per table

// --- Connect to Database and Fetch Notification Data ---
try {
    // Establish PDO Connection
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, $username, $password, $options);

    // No need to fetch admin name here, it's handled in adminNav.php via session

    // --- Fetch Recent New Orders (Using CORRECT Schema) ---
    $newOrderStatus = ['Pending', 'Processing'];
    $inPlaceholdersNew = implode(',', array_fill(0, count($newOrderStatus), '?'));
    $sqlNewOrders = "SELECT o.OrderID, o.OrderDate, o.UserID, u.Username -- Select UserID from Orders, Username from Users
                     FROM Orders o
                     JOIN Users u ON o.UserID = u.UserID -- Join on Users table using UserID
                     WHERE o.OrderStatus IN ($inPlaceholdersNew)
                     ORDER BY o.OrderDate DESC
                     LIMIT ?";
    $stmtNewOrders = $pdo->prepare($sqlNewOrders);
    $paramsNewOrders = array_merge($newOrderStatus, [$numberOfRecentItems]); // Parameters for IN() and LIMIT
    $stmtNewOrders->execute($paramsNewOrders);
    $newOrders = $stmtNewOrders->fetchAll();

    // --- Fetch Low Stock Products (Using CORRECT Schema) ---
    $lowStockThreshold = 3; // Define low stock threshold
    // Select and Filter by StockQuantity
    $sqlLowStock = "SELECT Product_ID, Product_name, StockQuantity
                    FROM ProductTable
                    WHERE StockQuantity < :threshold AND StockQuantity >= 0 AND IsActive = TRUE
                    ORDER BY StockQuantity ASC, Product_name ASC
                    LIMIT :limit";
    $stmtLowStock = $pdo->prepare($sqlLowStock);
    $stmtLowStock->bindParam(':threshold', $lowStockThreshold, PDO::PARAM_INT);
    $stmtLowStock->bindParam(':limit', $numberOfRecentItems, PDO::PARAM_INT);
    $stmtLowStock->execute();
    $lowStockItems = $stmtLowStock->fetchAll();

    // --- Fetch Recent New Messages (Using CORRECT Schema) ---
    // FIXED: Select SenderEmail instead of UserEmail
    $sqlNewMessages = "SELECT MessageID, SenderEmail, Subject, SubmittedAt
                       FROM ContactMessages
                       WHERE Status = 'New'
                       ORDER BY SubmittedAt DESC LIMIT :limit";
    $stmtNewMessages = $pdo->prepare($sqlNewMessages);
    $stmtNewMessages->bindParam(':limit', $numberOfRecentItems, PDO::PARAM_INT);
    $stmtNewMessages->execute();
    $newMessages = $stmtNewMessages->fetchAll();

    // --- Fetch Recent Admin Activity (Using CORRECT Schema) ---
    // Assumes AdminActivityLog uses UserID FK to Users table
    $sqlActivity = "
        SELECT aa.Timestamp, aa.ActionType, aa.Description, u.Username AS AdminUsername -- Select Username from Users
        FROM AdminActivityLog aa
        LEFT JOIN Users u ON aa.UserID = u.UserID -- Join Users table ON UserID
        ORDER BY aa.Timestamp DESC
        LIMIT :limit";
    $stmtActivity = $pdo->prepare($sqlActivity);
    $stmtActivity->bindParam(':limit', $numberOfRecentItems, PDO::PARAM_INT);
    $stmtActivity->execute();
    $adminActivityLog = $stmtActivity->fetchAll();


} catch (PDOException $e) {
    $dbError = "Database Connection or Query failed: " . $e->getMessage();
    error_log("Admin Dashboard DB Error: " . $e->getMessage());
     // Update error checks
     if (preg_match('/Unknown column.*?StockQuantity|Unknown column.*?UserID|table.*?AdminActivityLog.*?doesn\'t exist/i', $e->getMessage()) || stripos($e->getMessage(), 'table.*?doesn\'t exist') !== false) {
         $dbError .= "<br><b>Note:</b> Possible schema mismatch. Check tables/columns: Users, Orders, ProductTable(StockQuantity), AdminActivityLog(UserID), ContactMessages(SenderEmail).";
     } elseif (stripos($e->getMessage(), 'SenderEmail') !== false) {
         $dbError .= "<br><b>Note:</b> Schema mismatch. Check 'ContactMessages' table for 'SenderEmail' column (instead of UserEmail).";
     }

    $newOrders = []; $lowStockItems = []; $newMessages = []; $adminActivityLog = [];
    $pdo = null;
}

// --- Flash messages from session ---
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);

// --- Include Navigation ---
// $pageTitle, $currentPage defined above. $admin_links, $adminUsernameForDisplay handled in adminNav.php
require 'adminNav.php'; // Includes Doctype, Head, Body, Header, Sidenav

?>
<link rel="stylesheet" href="css/admin_dashboard.css">
<style>
    /* OR keep dashboard specific styles inline if preferred */
    .dashboard-content { padding: 20px; background-color: #fff; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 2rem; }
    .card { border: none; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 1.5rem; }
    .card-header { font-weight: bold; background-color: #e9ecef; border-bottom: 1px solid #dee2e6;}
    .card-header i { margin-right: 8px; }
    .list-group-item small { font-size: 0.85em; }
    .list-group-item .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; }
    .low-stock-level { color: #dc3545; font-weight: bold; }
    .alert { margin-bottom: 20px; }
</style>


<div class="main">
    <div id="messageArea">
        <?php if (!empty($dbError)): ?>
            <div class='alert alert-danger' role='alert'><strong>Database Error:</strong> <?= nl2br(htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8')) ?></div>
        <?php endif; ?>
        <?php if (!empty($flashMessage)): ?>
            <div class='alert alert-success alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashMessage, ENT_QUOTES, 'UTF-8') ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>
        <?php endif; ?>
        <?php if (!empty($flashError)): ?>
            <div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>
        <?php endif; ?>
    </div>

    <div class="dashboard-content mb-4">
        <div style="text-align: center;"> <h1 class="mb-3">Admin Dashboard</h1></div>
        <p class="lead text-center">Overview of recent activity and important notifications.</p>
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
                                        <div> Order #<?= htmlspecialchars($order['OrderID']) ?> <small class="d-block text-muted">By <?= htmlspecialchars($order['Username']) // Use Username from Users ?> on <?= htmlspecialchars(date('M d, Y H:i', strtotime($order['OrderDate']))) ?></small> </div>
                                        <a href="adminOrderDetails.php?order_id=<?= $order['OrderID'] ?>" class="btn btn-sm btn-outline-primary mt-1 mt-md-0">View</a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                             <div class="card-footer text-center bg-light"><a href="adminOrders.php">View All Current Orders...</a></div>
                        <?php else: ?>
                            <p class="text-center text-muted p-3 mb-0 flex-grow-1 d-flex align-items-center justify-content-center">No new orders requiring attention.</p>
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
                                        <div> <?= htmlspecialchars($item['Product_name']) ?> <small class="d-block low-stock-level">Only <?= htmlspecialchars($item['StockQuantity']) // Use StockQuantity ?> left!</small> </div>
                                        <a href="adminProduct.php?edit_id=<?= htmlspecialchars($item['Product_ID']) ?>" class="btn btn-sm btn-outline-secondary mt-1 mt-md-0">Edit</a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                             <div class="card-footer text-center bg-light"><a href="adminProduct.php">View All Products...</a></div>
                        <?php elseif (stripos($dbError,'StockQuantity') !== false): ?>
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
                                        <div> <?= htmlspecialchars($msg['Subject']) ?>
                                            <small class="d-block text-muted">From <?= htmlspecialchars($msg['SenderEmail']) ?> on <?= htmlspecialchars(date('M d, Y H:i', strtotime($msg['SubmittedAt']))) ?></small>
                                        </div>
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
        </div><div class="row">
            <div class="col-12 mb-4">
                 <div class="card h-100">
                    <div class="card-header bg-secondary text-white"><i class="bi bi-list-check"></i> Recent Admin Activity</div>
                    <div class="card-body p-0">
                        <?php if (!empty($adminActivityLog)): ?>
                            <ul class="list-group list-group-flush">
                                <?php foreach ($adminActivityLog as $log): ?>
                                    <li class="list-group-item">
                                        <div>
                                            <?= htmlspecialchars(!empty($log['Description']) ? $log['Description'] : $log['ActionType']) ?>
                                            <small class="d-block text-muted">By <?= htmlspecialchars($log['AdminUsername'] ?? 'System/Unknown') // Username from Users ?> on <?= htmlspecialchars(date('M d, Y H:i', strtotime($log['Timestamp']))) ?></small>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php elseif (preg_match('/AdminActivityLog|Users|UserID|Username/i', $dbError)): // Check for specific errors ?>
                             <p class="text-center text-danger p-3 mb-0">Could not load activity log due to a database error.</p>
                        <?php else: ?>
                            <p class="text-center text-muted p-3 mb-0">No recent admin activity recorded.</p>
                        <?php endif; ?>
                    </div>
                     </div>
            </div>
        </div><?php else: // $pdo is null ?>
         <div class='alert alert-danger text-center' role='alert'>Cannot display dashboard content because database connection failed.</div>
    <?php endif; // End $pdo check ?>

</div> <?php
// Footer should be included via adminNav.php if it exists, otherwise add here
// Assuming adminNav.php does NOT include footer:
?>
<footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved. Admin Panel.</p>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script>
     // Auto-hide flash messages
    (function () {
        'use strict'
        // Use Bootstrap 5 methods
        const alertList = document.querySelectorAll('#messageArea .alert-dismissible'); // Target only dismissible alerts in messageArea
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