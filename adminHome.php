<?php
// adminHome.php - Admin Dashboard

// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ***************************************************************

session_start();

// Define Admin UserTypeID (assuming 1 is Admin)
define('ADMIN_USER_TYPE_ID', 1);

// 1. Check Admin Authentication & Authorization
// =============================================
$isAdmin = false;
if (isset($_SESSION['user_id']) && isset($_SESSION['user_type_id'])) {
    if ((int)$_SESSION['user_type_id'] === ADMIN_USER_TYPE_ID) { // Strict integer comparison
        $isAdmin = true;
    }
}

if (!$isAdmin) {
    // For AJAX requests
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        http_response_code(403); // Forbidden
        header('Content-Type: application/json');
        $ajaxMessage = isset($_SESSION['user_id']) ? 'Access denied. Admin privileges required.' : 'Authentication required.';
        echo json_encode(['success' => false, 'message' => $ajaxMessage]);
        exit;
    } else {
        // Standard browser request - set flash message and redirect
        if (isset($_SESSION['user_id'])) { // User is logged in but not an admin
            $_SESSION['redirect_message'] = "Access denied. You do not have permission to access this administrative page.";
            $_SESSION['redirect_message_type'] = 'danger';
        } else { // User is not logged in at all
            $_SESSION['redirect_message'] = "Please log in as an administrator to access this page.";
            $_SESSION['redirect_message_type'] = 'warning';
        }
        header("Location: signIn.php"); // Redirect to sign-in page
        exit();
    }
}
// --- If execution continues, the user IS an authenticated Admin ---
// =============================================


// --- Page Specific Configuration ---
$pageTitle = "Admin Dashboard - ABC|DB";
$currentPage = basename($_SERVER['PHP_SELF']); // adminHome.php

// --- Configuration & DB Connection ---
$host = "localhost";
$db_username = "root"; // Use a dedicated user in production
$db_password = "";     // Use a strong password in production
$database = "ABC_DB";
$pdo = null;
$dbError = '';

// Initialize data arrays for notifications
$newOrders = [];
$lowStockItems = [];
$newMessages = [];
$adminActivityLog = [];
$numberOfRecentItems = 5; // Number of recent items to show per card

// --- Connect to Database and Fetch Notification Data ---
try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, $db_username, $db_password, $options);

    // Fetch Recent New Orders
    $newOrderStatus = ['Pending', 'Processing'];
    if (!empty($newOrderStatus)) {
        $inPlaceholdersNew = implode(',', array_fill(0, count($newOrderStatus), '?'));
        $sqlNewOrders = "SELECT o.OrderID, o.OrderDate, o.UserID, u.Username
                         FROM Orders o
                         JOIN Users u ON o.UserID = u.UserID
                         WHERE o.OrderStatus IN ($inPlaceholdersNew)
                         ORDER BY o.OrderDate DESC
                         LIMIT ?";
        $stmtNewOrders = $pdo->prepare($sqlNewOrders);
        $paramsNewOrders = array_merge($newOrderStatus, [$numberOfRecentItems]);
        $stmtNewOrders->execute($paramsNewOrders);
        $newOrders = $stmtNewOrders->fetchAll();
    }

    // Fetch Low Stock Products
    $lowStockThreshold = 3; // Define what constitutes "low stock"
    $sqlLowStock = "SELECT Product_ID, Product_name, StockQuantity
                    FROM ProductTable
                    WHERE StockQuantity <= :threshold AND StockQuantity >= 0 AND IsActive = TRUE 
                    ORDER BY StockQuantity ASC, Product_name ASC
                    LIMIT :limit";
    $stmtLowStock = $pdo->prepare($sqlLowStock);
    $stmtLowStock->bindParam(':threshold', $lowStockThreshold, PDO::PARAM_INT);
    $stmtLowStock->bindParam(':limit', $numberOfRecentItems, PDO::PARAM_INT);
    $stmtLowStock->execute();
    $lowStockItems = $stmtLowStock->fetchAll();

    // Fetch Recent New Messages
    $sqlNewMessages = "SELECT MessageID, SenderName, SenderEmail, Subject, SubmittedAt
                       FROM ContactMessages
                       WHERE Status = 'New'
                       ORDER BY SubmittedAt DESC LIMIT :limit";
    $stmtNewMessages = $pdo->prepare($sqlNewMessages);
    $stmtNewMessages->bindParam(':limit', $numberOfRecentItems, PDO::PARAM_INT);
    $stmtNewMessages->execute();
    $newMessages = $stmtNewMessages->fetchAll();

    // Fetch Recent Admin Activity
    $sqlActivity = "
        SELECT aa.LogID, aa.Timestamp, aa.ActionType, aa.Description, u.Username AS AdminUsername
        FROM AdminActivityLog aa
        LEFT JOIN Users u ON aa.UserID = u.UserID
        ORDER BY aa.Timestamp DESC
        LIMIT :limit";
    $stmtActivity = $pdo->prepare($sqlActivity);
    $stmtActivity->bindParam(':limit', $numberOfRecentItems, PDO::PARAM_INT);
    $stmtActivity->execute();
    $adminActivityLog = $stmtActivity->fetchAll();

} catch (PDOException $e) {
    $dbError = "Database Connection or Query failed: " . $e->getMessage();
    error_log("Admin Dashboard DB Error: " . $e->getMessage());
    if (preg_match('/Unknown column|table.*?doesn\'t exist/i', $e->getMessage())) {
         $dbError .= "<br><b>Note:</b> Possible schema mismatch. Please verify database tables and column names.";
    }
    $newOrders = []; $lowStockItems = []; $newMessages = []; $adminActivityLog = [];
    $pdo = null;
}

// --- Flash messages from session ---
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);

// --- Include Navigation ---
// $pageTitle and $currentPage are defined. adminNav.php handles admin's name from session.
require 'adminNav.php'; // Assumes adminNav.php starts HTML structure
?>

<style>
    /* Styles for Admin Dashboard */
    body { padding-top: 60px; background-color: #f8f9fa; } /* Consistent body padding */
    .main { margin-left: 190px; padding: 20px 30px; width: calc(100% - 190px); flex-grow: 1; transition: margin-left 0.3s ease, width 0.3s ease; }
    .dashboard-content { padding: 20px; background-color: #fff; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 2rem; }
    .dashboard-content h1 { text-align: center; margin-bottom: 1rem; color: #333; }
    .dashboard-content .lead { text-align: center; margin-bottom: 2rem; }
    .card { border: none; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 1.5rem; }
    .card-header { font-weight: bold; background-color: #e9ecef; border-bottom: 1px solid #dee2e6;}
    .card-header i { margin-right: 8px; }
    .list-group-item small { font-size: 0.85em; }
    .list-group-item .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; }
    .low-stock-level { color: #dc3545; font-weight: bold; }
    .alert { margin-bottom: 20px; }
    .card-footer a { text-decoration: none; color: #0d6efd; }
    .card-footer a:hover { text-decoration: underline; }
    .table-responsive { max-height: 300px; overflow-y: auto; } /* For activity log if it gets long */

    /* Responsive Adjustments */
    @media (max-width: 992px) { .main { margin-left: 60px; width: calc(100% - 60px); } }
    @media (max-width: 768px) { .main { margin-left: 0; padding: 20px 15px; width: 100%; } }
</style>
<div class="main">
    <div id="messageArea" class="container-fluid" style="padding: 0 15px;">
        <?php if (!empty($dbError) && !$pdo): ?>
            <div class='alert alert-danger fw-bold' role='alert'><strong><i class="bi bi-exclamation-octagon-fill"></i> Database Error:</strong> <?= nl2br(htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8')) ?><br>Dashboard data cannot be loaded.</div>
        <?php elseif (!empty($dbError)): ?>
             <div class='alert alert-warning' role='alert'><strong>Warning:</strong> <?= nl2br(htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8')) ?></div>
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

    <?php if ($pdo && empty($dbError)): ?>
        <div class="row">
            <div class="col-lg-4 col-md-6 mb-4">
                <div class="card h-100">
                    <div class="card-header bg-info text-white"><i class="bi bi-inbox-fill"></i> Recent New Orders</div>
                    <div class="card-body p-0 d-flex flex-column">
                        <?php if (!empty($newOrders)): ?>
                            <ul class="list-group list-group-flush flex-grow-1">
                                <?php foreach ($newOrders as $order): ?>
                                    <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap">
                                        <div> Order #<?= htmlspecialchars($order['OrderID']) ?>
                                            <small class="d-block text-muted">By <?= htmlspecialchars($order['Username']) ?> on <?= htmlspecialchars(date('M d, Y H:i', strtotime($order['OrderDate']))) ?></small>
                                        </div>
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
                    <div class="card-header bg-warning text-dark"><i class="bi bi-exclamation-triangle-fill"></i> Low Stock Items (&lt;= <?= $lowStockThreshold ?>)</div>
                    <div class="card-body p-0 d-flex flex-column">
                        <?php if (!empty($lowStockItems)): ?>
                            <ul class="list-group list-group-flush flex-grow-1">
                                <?php foreach ($lowStockItems as $item): ?>
                                    <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap">
                                        <div> <?= htmlspecialchars($item['Product_name']) ?>
                                            <small class="d-block low-stock-level">Only <?= htmlspecialchars($item['StockQuantity']) ?> left!</small>
                                        </div>
                                         
                                        <a href="adminProduct.php?edit_id=<?= htmlspecialchars($item['Product_ID']) ?>#addEditProductForm" class="btn btn-sm btn-outline-secondary mt-1 mt-md-0">Edit</a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <div class="card-footer text-center bg-light"><a href="adminProduct.php">Manage All Products...</a></div>
                        <?php else: ?>
                            <p class="text-center text-muted p-3 mb-0 flex-grow-1 d-flex align-items-center justify-content-center">No items currently low on stock.</p>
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
                                        <a href="adminMessages.php#message-<?= htmlspecialchars($msg['MessageID']) ?>" class="btn btn-sm btn-outline-primary mt-1 mt-md-0">View</a>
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
                            <div class="table-responsive">
                                <table class="table table-sm table-striped table-hover mb-0">
                                    <thead class="visually-hidden"><tr><th>Activity Details</th></tr></thead>
                                    <tbody>
                                    <?php foreach ($adminActivityLog as $log): ?>
                                        <tr><td>
                                            <?= htmlspecialchars(!empty($log['Description']) ? $log['Description'] : $log['ActionType']) ?>
                                            <small class="d-block text-muted">By <?= htmlspecialchars($log['AdminUsername'] ?? 'System/Unknown') ?> on <?= htmlspecialchars(date('M d, Y H:i', strtotime($log['Timestamp']))) ?></small>
                                        </td></tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p class="text-center text-muted p-3 mb-0">No recent admin activity recorded.</p>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($adminActivityLog)): ?>
                        <div class="card-footer text-center bg-light"><a href="adminActivity.php">View Full Activity Log...</a></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php elseif (!$pdo && empty($dbError)): ?>
         <div class='alert alert-danger text-center' role='alert'>Cannot display dashboard content because database connection could not be established.</div>
    <?php endif; ?>

</div> <?php // Closing .main div ?>

<?php
// Footer assumption (from your original code)
?>
<footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved. Admin Panel.</p>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    (function () {
        'use strict'
        // Auto-hide flash messages
        const alertList = document.querySelectorAll('#messageArea .alert-dismissible');
        alertList.forEach(function (alert) {
            setTimeout(() => {
                const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
                if (bsAlert && document.body.contains(alert)) { // Check if alert still in DOM
                    bsAlert.close();
                }
            }, 5000);
        });
    })();
</script>

</body>
</html>
<?php
if ($pdo) { $pdo = null; }
?>