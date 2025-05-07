<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ***************************************************************

session_start();

// Define Admin UserTypeID (assuming 1 is Admin)
define('ADMIN_USER_TYPE_ID', 1);

// 1. Check Admin Authentication (using unified session variables)
// =============================================
$isAdmin = false;
// $adminTypeId = 1; // ADMIN_USER_TYPE_ID is already defined as 1
// Using ADMIN_USER_TYPE_ID constant for consistency
if (isset($_SESSION['user_id']) && isset($_SESSION['user_type_id'])) {
    if ((int)$_SESSION['user_type_id'] === ADMIN_USER_TYPE_ID) { // Ensure integer comparison
        $isAdmin = true;
    }
}

if (!$isAdmin) {
    // For AJAX requests (none expected here, but good practice)
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        http_response_code(403); // Forbidden
        header('Content-Type: application/json');
        $message = isset($_SESSION['user_id']) ? 'Access denied. Admin privileges required.' : 'Authentication required.';
        echo json_encode(['success' => false, 'message' => $message]);
        exit;
    } else {
        // Standard browser request
        if (isset($_SESSION['user_id'])) { // User is logged in but not an admin
            // It's better to redirect to a generic home page or login than die() with raw HTML here
            // Or, if you have a user-specific dashboard they should go to if they are not admin:
            // header("Location: page1.php"); // Example: redirect to a general user page
            // exit();
            // For now, keeping your die() message but with a note
            $_SESSION['redirect_message'] = "Access denied. You do not have permission to access this administrative page.";
            $_SESSION['redirect_message_type'] = 'danger';
            header("Location: signIn.php"); // Redirect to sign-in, which can show the message
            exit();
            // Original die() message commented out for better practice:
            // die("<!DOCTYPE html><html><head><title>Access Denied</title><link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' rel='stylesheet'></head><body class='p-5'><div class='alert alert-danger'><h2>Access Denied</h2><p>You do not have permission to access this administrative page.</p><a href='page1.php' class='btn btn-primary'>Go to Homepage</a></div></body></html>");
        } else { // User is not logged in at all
            $_SESSION['redirect_message'] = "Please log in as an administrator to access this page.";
            $_SESSION['redirect_message_type'] = 'warning';
            header("Location: signIn.php");
            exit();
        }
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
$numberOfRecentItems = 5;

// --- Connect to Database and Fetch Notification Data ---
try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, $db_username, $db_password, $options);

    // Admin's name for display in adminNav.php is usually handled by adminNav.php itself from $_SESSION

    // --- Fetch Recent New Orders ---
    $newOrderStatus = ['Pending', 'Processing']; // Array of statuses to fetch
    if (!empty($newOrderStatus)) { // Proceed only if there are statuses to check
        $inPlaceholdersNew = implode(',', array_fill(0, count($newOrderStatus), '?'));
        $sqlNewOrders = "SELECT o.OrderID, o.OrderDate, o.UserID, u.Username
                         FROM Orders o
                         JOIN Users u ON o.UserID = u.UserID
                         WHERE o.OrderStatus IN ($inPlaceholdersNew)
                         ORDER BY o.OrderDate DESC
                         LIMIT ?"; // Use a single placeholder for limit
        $stmtNewOrders = $pdo->prepare($sqlNewOrders);
        // Parameters: UserID is not needed in WHERE for this query, statuses come first, then limit
        $paramsNewOrders = array_merge($newOrderStatus, [$numberOfRecentItems]);
        $stmtNewOrders->execute($paramsNewOrders);
        $newOrders = $stmtNewOrders->fetchAll();
    }


    // --- Fetch Low Stock Products ---
    $lowStockThreshold = 3;
    $sqlLowStock = "SELECT Product_ID, Product_name, StockQuantity
                    FROM ProductTable
                    WHERE StockQuantity <= :threshold AND StockQuantity >= 0 AND IsActive = TRUE 
                    ORDER BY StockQuantity ASC, Product_name ASC
                    LIMIT :limit"; // Changed < to <= to include items AT threshold
    $stmtLowStock = $pdo->prepare($sqlLowStock);
    $stmtLowStock->bindParam(':threshold', $lowStockThreshold, PDO::PARAM_INT);
    $stmtLowStock->bindParam(':limit', $numberOfRecentItems, PDO::PARAM_INT);
    $stmtLowStock->execute();
    $lowStockItems = $stmtLowStock->fetchAll();

    // --- Fetch Recent New Messages ---
    $sqlNewMessages = "SELECT MessageID, SenderEmail, Subject, SubmittedAt
                       FROM ContactMessages
                       WHERE Status = 'New'
                       ORDER BY SubmittedAt DESC LIMIT :limit";
    $stmtNewMessages = $pdo->prepare($sqlNewMessages);
    $stmtNewMessages->bindParam(':limit', $numberOfRecentItems, PDO::PARAM_INT);
    $stmtNewMessages->execute();
    $newMessages = $stmtNewMessages->fetchAll();

    // --- Fetch Recent Admin Activity ---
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
    // Update error checks to be more generic or ensure they match expected error substrings
    if (preg_match('/Unknown column|table.*?doesn\'t exist/i', $e->getMessage())) {
         $dbError .= "<br><b>Note:</b> Possible schema mismatch. Please verify database tables and column names match the application's expectations (e.g., Users, Orders, ProductTable(StockQuantity), AdminActivityLog(UserID), ContactMessages(SenderEmail)).";
    }

    $newOrders = []; $lowStockItems = []; $newMessages = []; $adminActivityLog = [];
    $pdo = null; // Set PDO to null so the page knows connection failed
}

// --- Flash messages from session ---
// To be displayed by adminNav.php or directly in the body if adminNav.php doesn't handle it
if (isset($_SESSION['flash_message'])) {
    $flashMessage = $_SESSION['flash_message'];
    unset($_SESSION['flash_message']);
}
if (isset($_SESSION['flash_error'])) {
    $flashError = $_SESSION['flash_error'];
    unset($_SESSION['flash_error']);
}

// --- Include Navigation ---
// $pageTitle, $currentPage are defined.
// adminNav.php should handle fetching $admin_username from $_SESSION['username'] or similar.
require 'adminNav.php'; // Assumes adminNav.php exists and starts HTML/HEAD/BODY/HEADER/SIDENAV
?>

<style>
    .dashboard-content { padding: 20px; background-color: #fff; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 2rem; }
    .card { border: none; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 1.5rem; }
    .card-header { font-weight: bold; background-color: #e9ecef; border-bottom: 1px solid #dee2e6;}
    .card-header i { margin-right: 8px; }
    .list-group-item small { font-size: 0.85em; }
    .list-group-item .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; }
    .low-stock-level { color: #dc3545; font-weight: bold; }
    .alert { margin-bottom: 20px; }
    .card-footer a { text-decoration: none; }
    .card-footer a:hover { text-decoration: underline; }
</style>


<div class="main"> <?php // This class should be defined in your base_design.css or adminNav's CSS ?>
    <div id="messageArea" class="container-fluid" style="padding: 0 15px;"> <?php if (!empty($dbError) && !$pdo): // Show only if PDO is null (critical connection error) ?>
            <div class='alert alert-danger fw-bold' role='alert'><strong><i class="bi bi-exclamation-octagon-fill"></i> Database Error:</strong> <?= nl2br(htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8')) ?><br>Dashboard data cannot be loaded.</div>
        <?php elseif (!empty($dbError)): // Other query errors, but connection was made ?>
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
                                        <a href="adminProduct.php?product_id=<?= htmlspecialchars($item['Product_ID']) ?>#edit" class="btn btn-sm btn-outline-secondary mt-1 mt-md-0">Edit</a>
                                        <?php // Link to edit product page, e.g., adminEditProduct.php?id=... ?>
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
                                        <a href="adminMessages.php#message-<?= $msg['MessageID'] // Example anchor ?>" class="btn btn-sm btn-outline-primary mt-1 mt-md-0">View</a>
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
                                    <thead class="visually-hidden"><tr><th>Activity</th></tr></thead>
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
                    <?php if (!empty($adminActivityLog)): // Only show if there's log data ?>
                        <div class="card-footer text-center bg-light"><a href="adminActivityLogView.php">View Full Activity Log...</a></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php elseif (!$pdo && empty($dbError)): // $pdo is null but no $dbError was set by the catch block (e.g. logic error before try) ?>
         <div class='alert alert-danger text-center' role='alert'>Cannot display dashboard content because database connection could not be established.</div>
    <?php endif; // End $pdo check ?>

</div> <?php // Closing .main div ?>

<?php
// Footer assumption (from your original code)
?>
<footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved. Admin Panel.</p>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<?php /* jQuery is not used in this specific version of the page, but often present in admin panels
<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
*/ ?>
<script>
    (function () {
        'use strict'
        const alertList = document.querySelectorAll('#messageArea .alert-dismissible');
        alertList.forEach(function (alert) {
            setTimeout(() => {
                const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
                if (bsAlert) {
                    bsAlert.close();
                }
            }, 5000); // Auto-hide after 5 seconds
        });
    })();
</script>

</body>
</html>
<?php
// Close connection if opened
if ($pdo) { $pdo = null; }
?>