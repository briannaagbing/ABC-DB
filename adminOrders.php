<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL); // Keep commented out for production
// ini_set('display_errors', 1); // Keep commented out for production
// ***************************************************************

session_start();

// 1. Check Admin Authentication & Authorization
// =============================================
$isAdmin = false;
$adminTypeId = 1; // Define the Admin UserTypeID (matches INSERT statements)

if (isset($_SESSION['user_id']) && isset($_SESSION['user_type_id'])) {
    if ($_SESSION['user_type_id'] == $adminTypeId) {
        $isAdmin = true;
    }
}

if (!$isAdmin) {
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        http_response_code(403);
        header('Content-Type: application/json');
        $message = isset($_SESSION['user_id']) ? 'Access denied. Admin privileges required.' : 'Authentication required.';
        echo json_encode(['success' => false, 'message' => $message]);
        exit;
    } else {
        if (isset($_SESSION['user_id'])) {
            die("<!DOCTYPE html><html><head><title>Access Denied</title><link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' rel='stylesheet'></head><body class='p-5'><div class='alert alert-danger'><h2>Access Denied</h2><p>You do not have permission to access this administrative page.</p><a href='page1.php' class='btn btn-primary'>Go to Homepage</a></div></body></html>");
        } else {
            header("Location: signIn.php");
            exit();
        }
    }
}
// --- If execution continues, the user IS an authenticated Admin ---
// =============================================


// --- Helper Function for JSON responses ---
function send_json_response($success, $message, $httpCode = 200, $data = []) {
    http_response_code($httpCode);
    if (PHP_SAPI !== 'cli' && !headers_sent()) { header('Content-Type: application/json'); }
    $response = ['success' => (bool)$success, 'message' => $message];
    if (!empty($data)) { $response = array_merge($response, $data); }
    echo json_encode($response); exit();
}

// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root";
$password = "";
$database = "ABC_DB"; // Ensure this matches your DB name
$pdo = null;
$dbError = '';

// --- Define statuses ---
$currentStatuses = ['Pending', 'Processing', 'Shipped'];
$completedStatuses = ['Delivered', 'Cancelled'];
$orderStatuses = ['Pending', 'Processing', 'Shipped', 'Delivered', 'Cancelled'];
$stockDecreaseStatus = 'Shipped';

// Initialize data arrays
$currentOrders = [];
$completedOrders = [];

// --- Connect to Database ---
try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ]);
} catch (PDOException $e) {
    $dbError = "Database Connection failed: " . $e->getMessage();
    error_log("Admin Orders Page DB Error: " . $e->getMessage());
    $pdo = null;
}

// ======================================================
// --- PROCESS AJAX **SINGLE ORDER** STATUS UPDATE ---
// ======================================================
if ($pdo && !$dbError && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_single_order_status') {
    header('Content-Type: application/json');
    $response = ['success' => false, 'message' => 'An unknown error occurred.'];

     if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type_id']) || $_SESSION['user_type_id'] != $adminTypeId) {
         send_json_response(false, 'Admin privileges required.', 403);
     }
     $currentAdminUserId = $_SESSION['user_id'];

    $orderId = filter_input(INPUT_POST, 'OrderID', FILTER_VALIDATE_INT);
    $newStatus = $_POST['new_status'] ?? null;

    if (!$orderId) { send_json_response(false, 'Invalid Order ID.', 400); }
    if (empty($newStatus) || !in_array($newStatus, $orderStatuses)) { send_json_response(false, 'Invalid Order Status selected.', 400); }

    try {
        $stmtGetCurrentStatus = $pdo->prepare("SELECT OrderStatus FROM Orders WHERE OrderID = ?");
        $stmtGetCurrentStatus->execute([$orderId]);
        $currentOrder = $stmtGetCurrentStatus->fetch();

        if (!$currentOrder) { send_json_response(false, "Order #{$orderId} not found.", 404); }
        $currentStatus = $currentOrder['OrderStatus'];

        if ($currentStatus === $newStatus) { send_json_response(true, "Order #{$orderId} status already set to '$newStatus'.", 200); }

        $shouldDecreaseStock = ($newStatus === $stockDecreaseStatus && $currentStatus !== $stockDecreaseStatus && $currentStatus !== 'Delivered' && $currentStatus !== 'Cancelled');

        $pdo->beginTransaction();

        if ($shouldDecreaseStock) {
            $stmtItems = $pdo->prepare("SELECT ProductID, Quantity FROM OrderItems WHERE OrderID = ?");
            $stmtItems->execute([$orderId]);
            $orderItemsForStock = $stmtItems->fetchAll();

            if (empty($orderItemsForStock)) {
                error_log("Warning: Order #$orderId has no items to decrease stock for during status update.");
            }

            // *** UPDATED: Use distinct placeholder names ***
            $stmtUpdateStock = $pdo->prepare(
                "UPDATE ProductTable
                 SET StockQuantity = GREATEST(0, StockQuantity - :qty_to_decrease)
                 WHERE Product_ID = :productId AND StockQuantity >= :qty_needed"
            );

            foreach ($orderItemsForStock as $item) {
                $quantityToDecrease = $item['Quantity'] ?? 0;
                $productId = $item['ProductID'] ?? null;

                if ($productId && $quantityToDecrease > 0) {
                    // *** UPDATED: Provide values for all distinct placeholders ***
                    $updateSuccess = $stmtUpdateStock->execute([
                        ':qty_to_decrease' => $quantityToDecrease,
                        ':productId'       => $productId,
                        ':qty_needed'      => $quantityToDecrease
                    ]);

                    if (!$updateSuccess || $stmtUpdateStock->rowCount() == 0) {
                        throw new Exception("Could not decrease stock sufficiently for Product ID {$productId} (Needed: {$quantityToDecrease}). Order status not updated.");
                    }
                }
            }
        } // End stock decrease logic

        // Log admin activity
        $logDesc = "Admin (ID: {$currentAdminUserId}) updated status for Order #{$orderId} from '{$currentStatus}' to '" . htmlspecialchars($newStatus) . "'";
        if ($shouldDecreaseStock) { $logDesc .= " (Stock Decreased)"; }
        $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'Order Status Update', ?, 'Order', ?)");
        $logStmt->execute([$currentAdminUserId, $orderId, $logDesc]);

        // Update the Order status
        $sqlUpdateStatus = "UPDATE Orders SET OrderStatus = :newStatus WHERE OrderID = :orderId";
        $stmtUpdateStatus = $pdo->prepare($sqlUpdateStatus);
        $stmtUpdateStatus->execute([':newStatus' => $newStatus, ':orderId' => $orderId]);
        $updatedCount = $stmtUpdateStatus->rowCount();

        $pdo->commit();

        $successMsg = "Order #$orderId status updated to '$newStatus'.";
        if ($shouldDecreaseStock) { $successMsg .= " Stock levels adjusted."; }

        if ($updatedCount > 0 || $shouldDecreaseStock) {
            $_SESSION['flash_message'] = $successMsg;
            send_json_response(true, $successMsg, 200);
        } else {
             send_json_response(true, "Order #$orderId status update resulted in no change (possibly already '$newStatus'?).", 200);
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $errorMessage = $e->getMessage();
        error_log("AJAX Single Status Update/Stock Error (OrderID $orderId): " . $errorMessage);
        send_json_response(false, 'Error updating order: ' . $errorMessage, 500);
    }
    // exit; // Exit handled by send_json_response
}

// ==============================================
// --- REGULAR PAGE LOAD DATA FETCHING ---
// ==============================================
if ($pdo && !$dbError) {
    try {
        // Fetch Current Orders
        $baseSql = "
            SELECT
                o.OrderID, o.OrderDate, o.TotalAmount, o.ShipName,
                o.ShipStreetAddress, o.ShipBarangay, o.ShipCity, o.ShipProvince, o.ShipZipCode,
                o.OrderStatus, o.PaymentMethod,
                o.UserID,
                CONCAT(u.First_name, ' ', u.Last_name) AS CustomerName,
                u.Username AS CustomerUsername
            FROM Orders o
            LEFT JOIN Users u ON o.UserID = u.UserID
        ";

        $inPlaceholdersCurrent = implode(',', array_fill(0, count($currentStatuses), '?'));
        $sqlCurrent = $baseSql . " WHERE o.OrderStatus IN ($inPlaceholdersCurrent) ORDER BY o.OrderDate DESC";
        $stmtCurrent = $pdo->prepare($sqlCurrent);
        $stmtCurrent->execute($currentStatuses);
        $currentOrders = $stmtCurrent->fetchAll();

        // Fetch Completed/Cancelled Orders
        $inPlaceholdersCompleted = implode(',', array_fill(0, count($completedStatuses), '?'));
        $sqlCompleted = $baseSql . " WHERE o.OrderStatus IN ($inPlaceholdersCompleted) ORDER BY o.OrderDate DESC";
        $stmtCompleted = $pdo->prepare($sqlCompleted);
        $stmtCompleted->execute($completedStatuses);
        $completedOrders = $stmtCompleted->fetchAll();

    } catch (PDOException $e) {
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching order data: " . $e->getMessage();
        error_log("Admin Orders DB Fetch Error: " . $e->getMessage());
        $currentOrders = []; $completedOrders = [];
    }
} else {
     $currentOrders = []; $completedOrders = [];
}

// --- Define Admin Links ---
$admin_links = [
    "Dashboard" => "adminHome.php",
    "Users" => "adminUser.php",
    "Products" => "adminProduct.php",
    "Orders" => "adminOrders.php",
    "Purchasing" => "adminPurchaseOrder.php",
    "Suppliers" => "adminSuppliers.php",
    "Messages" => "adminMessages.php",
    "Reports" => "adminReports.php"
];
$currentPage = basename($_SERVER['PHP_SELF']);

// Prepare admin username, flash messages
$admin_username = htmlspecialchars($_SESSION['username'] ?? 'Admin', ENT_QUOTES, 'UTF-8');
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Orders - Admin ABC|DB</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png"> <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link href="https://cdn.datatables.net/2.0.7/css/dataTables.bootstrap5.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        /* Styles remain the same */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        html { box-sizing: border-box; }
        *, *:before, *:after { box-sizing: inherit; }
        body { display: flex; flex-direction: column; min-height: 100vh; padding-top: 60px; }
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
        .main h3 { margin-top: 2rem; margin-bottom: 1rem; text-align: center; color: #444; }
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; margin-left: 190px; width: calc(100% - 190px); box-sizing: border-box; transition: margin-left 0.3s ease, width 0.3s ease; }
        .status-select { min-width: 130px; max-width: 150px; display: inline-block; height: calc(1.5em + 0.5rem + 2px); padding: .25rem .5rem; font-size: .875rem; }
        .status-spinner { vertical-align: middle; margin-left: 5px; width: 1rem; height: 1rem; }
        .status-pending { color: #ffc107; font-weight: bold; } .status-processing { color: #0dcaf0; font-weight: bold; } .status-shipped { color: #0d6efd; font-weight: bold; } .status-delivered { color: #198754; font-weight: bold; } .status-cancelled { color: #dc3545; font-weight: bold; } .status-unknown { color: #6c757d; font-style: italic; }
        .table-container { background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-top: 1.5rem; overflow-x: auto; }
        .table thead th { background-color: #343a40; color: #fff; }
        .table th, .table td { vertical-align: middle; font-size: 0.95em; }
        .table .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; margin-right: 5px; }
        .address-details { font-size: 0.9em; color: #555; max-width: 300px; white-space: normal; display: inline-block; }
        .alert { margin-bottom: 20px; }
        .fst-italic { font-style: italic !important; }
        @media (max-width: 992px) { .sidenav { width: 60px; } .sidenav .logo-container { display: none; } .sidenav a span { display: none; } .sidenav .logout-section span { display: none; } .sidenav a { padding: 10px 0; justify-content: center; gap: 0; border-left-width: 0; border-right: 3px solid transparent; transition: background-color 0.2s ease, color 0.2s ease, border-right-color 0.2s ease; } .sidenav a:hover { border-left-color: transparent; border-right-color: #555; } .sidenav a.active { border-left-color: transparent; border-right-color: #4a90e2; } .sidenav .logout-section a { border-right-color: transparent !important; } .sidenav .logout-section a:hover { border-right-color: #ffc107 !important; } .sidenav a i { margin-right: 0; font-size: 1.5em; } .main { margin-left: 60px; width: calc(100% - 60px); padding: 20px; } footer { margin-left: 60px; width: calc(100% - 60px); } }
        @media (max-width: 768px) { body { padding-top: 0; } header { position: static; height: auto; flex-direction: column; align-items: stretch; } .header-right { margin-top: 10px; width: 100%; justify-content: space-between;} .sidenav { display: none; } .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; } .main h2 { font-size: 1.6em; } footer { margin-left: 0; width: 100%; } .table th, .table td { white-space: normal; } .address-details { max-width: 200px; } }
        @media (max-width: 480px) { .main h2 { font-size: 1.4em; } .table th, .table td { font-size: 0.85em; } }
    </style>
</head>
<body>

<header>
    <div class="header-left">ABC|DB Admin - Orders</div>
    <div class="header-right"><span>Logged in as: <?php echo $admin_username; ?></span></div>
</header>

<div class="sidenav">
    <div class="logo-container"><a href="adminHome.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a></div>
    <div class="sidenav-links">
        <?php
        if (isset($admin_links) && is_array($admin_links)) {
            foreach ($admin_links as $name => $link) {
                $linkFile = basename($link);
                $isActive = ($linkFile === $currentPage) ? 'active' : '';
                $icon = '';
                if ($name === 'Dashboard') $icon = '<i class="bi bi-grid-1x2-fill"></i> ';
                if ($name === 'Users') $icon = '<i class="bi bi-people-fill"></i> ';
                if ($name === 'Products') $icon = '<i class="bi bi-box-seam-fill"></i> ';
                if ($name === 'Purchasing') $icon = '<i class="bi bi-receipt"></i> ';
                if ($name === 'Suppliers') $icon = '<i class="bi bi-truck"></i> ';
                if ($name === 'Orders') $icon = '<i class="bi bi-clipboard-check-fill"></i> ';
                if ($name === 'Messages') $icon = '<i class="bi bi-envelope-fill"></i> ';
                if ($name === 'Reports') $icon = '<i class="bi bi-file-earmark-bar-graph-fill"></i> ';
                echo "<a href='$link' class='$isActive' title='$name'>$icon<span>$name</span></a>";
            }
        } else { echo "<p style='color: #ffc107; padding: 10px;'>Error: Admin links not defined.</p>"; }
        ?>
    </div>
    <div class="logout-section"><a href="adminLogout.php" title="Logout"><i class="bi bi-box-arrow-right"></i><span>Logout</span></a></div>
</div>

<div class="main"> <div style="text-align: center;"><h2>Manage Customer Orders</h2></div>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?><div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError) ?></div><?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show status-update-alert' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show status-update-alert' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
    </div>

    <?php if ($pdo && !$dbError): ?>
        <h3><i class="bi bi-clock-history"></i> Current Orders (Pending / Processing / Shipped)</h3>
        <div class="table-container">
            <div class="table-responsive">
                <table id="currentOrdersTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                    <thead class="table-dark">
                        <tr>
                            <th>Order ID</th><th>Customer</th><th>Order Date</th><th class="text-end">Total</th>
                            <th>Shipping To</th><th>Payment</th><th>Status</th><th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($currentOrders)): ?>
                            <?php foreach ($currentOrders as $order):
                                $addressParts = array_filter([ $order['ShipStreetAddress'], $order['ShipBarangay'], $order['ShipCity'], $order['ShipProvince'], $order['ShipZipCode'] ]);
                                $fullAddress = !empty($addressParts) ? implode(", ", $addressParts) : 'N/A';
                                $statusClass = 'status-unknown'; $statusText = strtolower($order['OrderStatus'] ?? 'unknown');
                                if ($statusText === 'pending') $statusClass = 'status-pending'; elseif ($statusText === 'processing') $statusClass = 'status-processing'; elseif ($statusText === 'shipped') $statusClass = 'status-shipped';
                             ?>
                                <tr id="order-row-<?= htmlspecialchars($order['OrderID']) ?>">
                                    <td><?= htmlspecialchars($order['OrderID']) ?></td>
                                    <td><?= htmlspecialchars($order['CustomerName'] ?? 'N/A') ?><br><small class="text-muted">@<?= htmlspecialchars($order['CustomerUsername'] ?? 'N/A') ?> (ID: <?= htmlspecialchars($order['UserID']) ?>)</small></td>
                                    <td><?= htmlspecialchars(date("Y-m-d H:i", strtotime($order['OrderDate']))) ?></td>
                                    <td class="text-end">₱<?= number_format($order['TotalAmount'], 2) ?></td>
                                    <td><?= htmlspecialchars($order['ShipName']) ?><br><small class="address-details" title="<?= htmlspecialchars($fullAddress) ?>"><?= htmlspecialchars($fullAddress) ?></small></td>
                                    <td><?= htmlspecialchars($order['PaymentMethod']) ?></td>
                                    <td>
                                        <div class="d-flex align-items-center"> <select class="form-select form-select-sm status-select" data-order-id="<?= htmlspecialchars($order['OrderID']) ?>" onchange="updateSingleOrderStatus(this)">
                                                 <?php foreach ($orderStatuses as $status): ?>
                                                     <option value="<?= htmlspecialchars($status) ?>" <?= ($order['OrderStatus'] == $status) ? 'selected' : '' ?>><?= htmlspecialchars($status) ?></option>
                                                 <?php endforeach; ?>
                                             </select>
                                             <span class="spinner-border spinner-border-sm status-spinner ms-2" role="status" aria-hidden="true" style="display: none;"></span>
                                         </div>
                                    </td>
                                    <td><a href="adminOrderDetails.php?order_id=<?= htmlspecialchars($order['OrderID']) ?>" class="btn btn-outline-info btn-sm" title="View Order Details"><i class="bi bi-eye-fill"></i> View</a></td>
                                </tr>
                            <?php endforeach; ?>
                         <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <hr class="my-5">

        <h3><i class="bi bi-check-circle-fill"></i> Completed Orders (Delivered / Cancelled)</h3>
         <div class="table-container">
            <div class="table-responsive">
                <table id="completedOrdersTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                    <thead class="table-dark">
                        <tr>
                            <th>Order ID</th><th>Customer</th><th>Order Date</th><th class="text-end">Total</th>
                            <th>Shipping To</th><th>Payment</th><th>Final Status</th><th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($completedOrders)): ?>
                            <?php foreach ($completedOrders as $order):
                                $addressParts = array_filter([ $order['ShipStreetAddress'], $order['ShipBarangay'], $order['ShipCity'], $order['ShipProvince'], $order['ShipZipCode'] ]);
                                $fullAddress = !empty($addressParts) ? implode(", ", $addressParts) : 'N/A';
                                $statusClass = 'status-unknown'; $statusText = strtolower($order['OrderStatus'] ?? 'unknown');
                                if ($statusText === 'delivered') $statusClass = 'status-delivered'; elseif ($statusText === 'cancelled') $statusClass = 'status-cancelled';
                            ?>
                                <tr>
                                    <td><?= htmlspecialchars($order['OrderID']) ?></td>
                                     <td><?= htmlspecialchars($order['CustomerName'] ?? 'N/A') ?><br><small class="text-muted">@<?= htmlspecialchars($order['CustomerUsername'] ?? 'N/A') ?> (ID: <?= htmlspecialchars($order['UserID']) ?>)</small></td>
                                    <td><?= htmlspecialchars(date("Y-m-d H:i", strtotime($order['OrderDate']))) ?></td>
                                    <td class="text-end">₱<?= number_format($order['TotalAmount'], 2) ?></td>
                                    <td><?= htmlspecialchars($order['ShipName']) ?><br><small class="address-details" title="<?= htmlspecialchars($fullAddress) ?>"><?= htmlspecialchars($fullAddress) ?></small></td>
                                    <td><?= htmlspecialchars($order['PaymentMethod']) ?></td>
                                    <td><span class="<?= $statusClass ?>"><?= htmlspecialchars($order['OrderStatus']) ?></span></td>
                                    <td><a href="adminOrderDetails.php?order_id=<?= htmlspecialchars($order['OrderID']) ?>" class="btn btn-outline-info btn-sm" title="View Order Details"><i class="bi bi-eye-fill"></i> View</a></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <?php elseif ($dbError): ?>
         <div class='alert alert-danger' role='alert'>Cannot display orders: <?= htmlspecialchars($dbError) ?></div>
    <?php else: ?>
         <div class='alert alert-warning' role='alert'>Orders cannot be displayed at this time.</div>
    <?php endif; ?>

</div><footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved. Admin Panel.</p>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.bootstrap5.js"></script>

<script>
    // Function to handle status update via AJAX
    function updateSingleOrderStatus(selectElement) {
        const select = $(selectElement);
        const orderId = select.data('order-id');
        const newStatus = select.val();
        const originalOption = select.find('option').filter(function() { return this.defaultSelected; });
        const originalStatus = originalOption.val();
        const spinner = select.siblings('.status-spinner');

        if (!newStatus || newStatus === originalStatus) { return; }

        const stockDecreaseStatusJS = '<?= $stockDecreaseStatus ?>';
        const confirmationMsg = `Are you sure you want to update Order #${orderId} status to "${newStatus}"? ${newStatus === stockDecreaseStatusJS ? ' This may adjust stock levels.' : ''}`;
        if (!confirm(confirmationMsg)) {
             select.val(originalStatus); return;
        }

        select.prop('disabled', true);
        spinner.show();
        $('#messageArea .status-update-alert').remove();

        const formData = new FormData();
        formData.append('action', 'update_single_order_status');
        formData.append('OrderID', orderId);
        formData.append('new_status', newStatus);

        fetch('adminOrders.php', {
            method: 'POST',
            body: formData,
             headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(response => {
             if (response.status === 401 || response.status === 403) {
                 return response.json().then(data => { throw new Error(data.message || `Server error ${response.status}`); });
             }
             if (!response.ok) {
                return response.text().then(text => {
                     try { const data = JSON.parse(text); throw new Error(data.message || `Server error ${response.status}`); }
                     catch (e) { throw new Error(text || `Server error ${response.status}`); }
                 });
             }
            const contentType = response.headers.get("content-type");
             if (contentType && contentType.indexOf("application/json") !== -1) { return response.json(); }
             else {
                return response.text().then(text => {
                    console.error("Received non-JSON response:", text);
                    throw new Error("Received an unexpected response format from the server.");
                });
            }
        })
        .then(data => {
            if (data.success) {
                window.location.reload();
            } else {
                throw new Error(data.message || 'Update failed on server.');
            }
        })
        .catch(error => {
            console.error('Single Status Update Error:', error);
            $('#messageArea').prepend(`<div class='alert alert-danger alert-dismissible fade show status-update-alert' role='alert'>Update failed for Order #${orderId}: ${error.message || 'Unknown error'}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
            select.val(originalStatus);
        })
        .finally(() => {
             if ($(`#messageArea .status-update-alert:contains('Order #${orderId}')`).hasClass('alert-danger')) {
                 select.prop('disabled', false);
             }
            spinner.hide();
            setTimeout(() => {
                $('#messageArea .status-update-alert').fadeOut('slow', function(){ $(this).remove(); });
            }, 7000);
        });
    }

    // Initialize DataTables and handle initial flash messages
    $(document).ready(function() {
        setTimeout(function() {
            $('#messageArea .alert:not(.status-update-alert)').fadeOut('slow');
        }, 5000);

        try {
             const commonDtOptions = { "pageLength": 10, "order": [[ 2, 'desc' ]] };

             if ($.fn.dataTable && document.getElementById('currentOrdersTable')) {
                 new DataTable('#currentOrdersTable', { ...commonDtOptions, "columnDefs": [ { "orderable": false, "targets": [6, 7] } ], "language": { "search": "Filter current orders:", "emptyTable": "No current orders are available." } });
             }
             if ($.fn.dataTable && document.getElementById('completedOrdersTable')) {
                  new DataTable('#completedOrdersTable', { ...commonDtOptions, "columnDefs": [ { "orderable": false, "targets": 7 } ], "language": { "search": "Filter completed orders:", "emptyTable": "No completed or cancelled orders found." } });
              }
        } catch(e) {
            console.error("Error initializing DataTables:", e);
            $('#messageArea').prepend("<div class='alert alert-warning alert-dismissible fade show' role='alert'>Could not initialize table sorting/filtering features.<button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>");
        }
    });
</script>

</body>
</html>
<?php
if ($pdo) { $pdo = null; }
?>