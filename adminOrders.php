<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
error_reporting(E_ALL);
ini_set('display_errors', 1);
// ***************************************************************

session_start();
// 1. Check Admin Authentication
if (!isset($_SESSION['admin_id'])) {
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') { send_json_response(false, 'Authentication required.', 401); }
    else { header("Location: signIn.php"); exit(); }
}

// --- Helper Function for JSON responses ---
function send_json_response($success, $message, $httpCode = 200, $data = []) {
    http_response_code($httpCode);
    if (PHP_SAPI !== 'cli' && !headers_sent()) { header('Content-Type: application/json'); }
    $response = ['success' => (bool)$success, 'message' => $message];
    if (!empty($data)) { $response = array_merge($response, $data); }
    echo json_encode($response); exit();
}

// --- Configuration & DB Connection ---
$host = "localhost"; $username = "root"; $password = ""; $database = "ABC_DB";
$pdo = null; $dbError = '';

// --- Define statuses ---
$currentStatuses = ['Pending', 'Processing', 'Shipped'];
$deliveredStatus = 'Delivered'; $cancelledStatus = 'Cancelled';
$orderStatuses = ['Pending', 'Processing', 'Shipped', 'Delivered', 'Cancelled'];
$stockDecreaseStatus = 'Shipped';

// Initialize data arrays
$currentOrders = []; $completedOrders = [];

// --- Connect to Database ---
try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [ PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false ]);
} catch (PDOException $e) {
    $dbError = "Database Connection failed: " . $e->getMessage();
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') { send_json_response(false, 'Database connection error.', 500); }
}


// ======================================================
// --- PROCESS AJAX **SINGLE ORDER** STATUS UPDATE ---
// ======================================================
if ($pdo && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_single_order_status') {
    // (AJAX Status Update + Stock Logic - Remains the same as previous version)
    if (!isset($_SESSION['admin_id'])) { send_json_response(false, 'Authentication required.', 401); }
    $orderId = filter_input(INPUT_POST, 'OrderID', FILTER_VALIDATE_INT); $newStatus = $_POST['new_status'] ?? null;
    if (!$orderId) { send_json_response(false, 'Invalid Order ID.', 400); } if (empty($newStatus) || !in_array($newStatus, $orderStatuses)) { send_json_response(false, 'Invalid Order Status selected.', 400); }
    $stmtGetCurrentStatus = $pdo->prepare("SELECT OrderStatus FROM Orders WHERE OrderID = ?"); $stmtGetCurrentStatus->execute([$orderId]); $currentOrder = $stmtGetCurrentStatus->fetch(); $currentStatus = $currentOrder['OrderStatus'] ?? null;
    $shouldDecreaseStock = ($newStatus === $stockDecreaseStatus && $currentStatus !== $stockDecreaseStatus && $currentStatus !== 'Delivered' && $currentStatus !== 'Cancelled');
    $pdo->beginTransaction();
    try {
        if ($shouldDecreaseStock) {
            $stmtItems = $pdo->prepare("SELECT ProductID, Quantity FROM OrderItems WHERE OrderID = ?"); $stmtItems->execute([$orderId]); $orderItems = $stmtItems->fetchAll();
            if (empty($orderItems)) { throw new Exception("No items found for Order #$orderId to update stock."); }
            $stmtUpdateStock = $pdo->prepare("UPDATE ProductTable SET Stock = GREATEST(0, Stock - :quantity) WHERE Product_ID = :productId");
            foreach ($orderItems as $item) { $quantityToDecrease = $item['Quantity'] ?? 0; $productId = $item['ProductID'] ?? null; if ($productId && $quantityToDecrease > 0) { $stmtUpdateStock->execute([':quantity' => $quantityToDecrease, ':productId' => $productId]); if ($stmtUpdateStock->rowCount() == 0) { error_log("Stock update had no effect for Product ID {$productId} in Order #{$orderId}. Product might not exist."); } } }
        }
        $sqlUpdateStatus = "UPDATE Orders SET OrderStatus = :newStatus WHERE OrderID = :orderId"; $stmtUpdateStatus = $pdo->prepare($sqlUpdateStatus); $stmtUpdateStatus->execute([':newStatus' => $newStatus, ':orderId' => $orderId]); $updatedCount = $stmtUpdateStatus->rowCount();
        $pdo->commit();
        if ($updatedCount > 0 || $shouldDecreaseStock) { $_SESSION['flash_message'] = "Order #$orderId status updated to '$newStatus'." . ($shouldDecreaseStock ? " Stock levels adjusted." : ""); send_json_response(true, "Order #$orderId status updated." . ($shouldDecreaseStock ? " Stock adjusted." : ""), 200); }
        else { send_json_response(false, "Order #$orderId status was not updated (it might already be '$newStatus').", 404); }
    } catch (Exception $e) { $pdo->rollBack(); error_log("AJAX Single Status Update/Stock Error (OrderID $orderId): " . $e->getMessage()); send_json_response(false, 'Error updating order: ' . $e->getMessage(), 500); }
}


// ==============================================
// --- REGULAR PAGE LOAD DATA FETCHING ---
// ==============================================
if ($pdo) {
    try {
        // (Fetch queries remain the same)
        $baseSql = " SELECT o.OrderID, o.OrderDate, o.TotalAmount, o.ShipName, o.ShipAddress, o.ShipCity, o.ShipState, o.ShipZip, o.ShipCountry, o.OrderStatus, o.PaymentMethod, o.User_ID, CONCAT(u.First_name, ' ', u.Last_name) AS CustomerName, u.Username AS CustomerUsername FROM Orders o JOIN UserTable u ON o.User_ID = u.User_ID ";
        $inPlaceholdersCurrent = implode(',', array_fill(0, count($currentStatuses), '?')); $sqlCurrent = $baseSql . " WHERE o.OrderStatus IN ($inPlaceholdersCurrent) ORDER BY o.OrderDate DESC"; $stmtCurrent = $pdo->prepare($sqlCurrent); $stmtCurrent->execute($currentStatuses); $currentOrders = $stmtCurrent->fetchAll();
        $completedStatuses = [$deliveredStatus, $cancelledStatus]; $inPlaceholdersCompleted = implode(',', array_fill(0, count($completedStatuses), '?')); $sqlCompleted = $baseSql . " WHERE o.OrderStatus IN ($inPlaceholdersCompleted) ORDER BY o.OrderDate DESC"; $stmtCompleted = $pdo->prepare($sqlCompleted); $stmtCompleted->execute($completedStatuses); $completedOrders = $stmtCompleted->fetchAll();
    } catch (PDOException $e) {
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching order data: " . $e->getMessage(); error_log("Admin Orders DB Fetch Error: " . $e->getMessage()); $currentOrders = []; $completedOrders = [];
    }
}

// (Prepare admin username, flash messages remain same)
$admin_username = htmlspecialchars($_SESSION['admin_username'] ?? 'Admin', ENT_QUOTES, 'UTF-8');
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Orders - Admin ABC|DB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <style>
        /* --- Base Admin Layout Styles (Copied from adminUser/adminProduct) --- */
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
            position: fixed; /* Using fixed for guaranteed position */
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
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; }
        .main h3 { margin-top: 2rem; margin-bottom: 1rem; text-align: center; color: #444; }
        /* --- Specific Styles (Keep existing order specific styles) --- */
        .status-select { min-width: 130px; max-width: 150px; display: inline-block; }
        .status-spinner { vertical-align: middle; margin-left: 5px; }
        .status-pending { color: #ffc107; font-weight: bold; }
        .status-processing { color: #0dcaf0; font-weight: bold; }
        .status-shipped { color: #0d6efd; font-weight: bold; }
        .status-delivered { color: #198754; font-weight: bold; }
        .status-cancelled { color: #dc3545; font-weight: bold; }
        .status-unknown { color: #6c757d; font-style: italic; }
        .dataTables_wrapper .dataTables_filter input { margin-left: 0.5em; border-radius: 4px; padding: 0.3rem 0.5rem; border: 1px solid #ccc; }
        .table-container { background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-top: 2rem; }
        .table thead th { background-color: #343a40; color: #fff; }
        .table th, .table td { vertical-align: middle; font-size: 0.95em; } /* Consistent table font */
        .table .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; margin-right: 5px; }
        .address-details { font-size: 0.9em; color: #555; max-width: 300px; white-space: normal; }
        .alert { margin-bottom: 20px; }
        /* --- Responsive Styles (Copied from adminUser) --- */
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
             .main h2 { font-size: 1.6em; }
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
    // (Sidenav link generation logic remains the same)
    $admin_links = [ "Dashboard" => "adminHome.php", "Users" => "adminUser.php", "Products" => "adminProduct.php", "Orders" => "adminOrders.php", "Reports" => "adminReports.php", "Logout" => "adminLogout.php" ]; $currentPage = basename($_SERVER['PHP_SELF']); foreach ($admin_links as $name => $link) { $isActive = ($link === $currentPage) ? 'active' : ''; $icon = ''; if ($name === 'Dashboard') $icon = '<i class="bi bi-grid-1x2-fill"></i> '; if ($name === 'Users') $icon = '<i class="bi bi-people-fill"></i> '; if ($name === 'Products') $icon = '<i class="bi bi-box-seam-fill"></i> '; if ($name === 'Orders') $icon = '<i class="bi bi-clipboard-check-fill"></i> '; if ($name === 'Reports') $icon = '<i class="bi bi-file-earmark-bar-graph-fill"></i> '; if ($name === 'Logout') $icon = '<i class="bi bi-box-arrow-right"></i> '; echo "<a href='$link' class='$isActive' title='$name'>$icon$name</a>"; }
    ?>
</div>

<div class="main">
    <div style="text-align: center;"><h2>Manage Orders</h2></div>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?><div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError) ?></div><?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
    </div>

    <?php if (!$pdo && empty($dbError)): ?>
        <div class='alert alert-danger' role='alert'>Database connection could not be established. Cannot load orders.</div>
    <?php else: ?>

        <h3><i class="bi bi-clock-history"></i> Current Orders (Pending / Processing / Shipped)</h3>
        <div class="table-container">
            <div class="table-responsive">
                <table id="currentOrdersTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                    <thead class="table-dark">
                        <tr>
                            <th>Order ID</th>         <th>Customer</th>         <th>Order Date</th>       <th class="text-end">Total</th> <th>Shipping To</th>      <th>Payment</th>          <th>Status</th>           <th>Actions</th>          </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($currentOrders)): ?>
                            <?php foreach ($currentOrders as $order):
                                // (PHP Logic for display remains the same)
                                $addressParts = array_filter([ $order['ShipAddress'], $order['ShipCity'], $order['ShipState'], $order['ShipZip'], $order['ShipCountry'] ]); $fullAddress = !empty($addressParts) ? implode(", ", $addressParts) : 'N/A'; $statusClass = 'status-unknown'; $statusText = strtolower($order['OrderStatus'] ?? 'unknown'); if ($statusText === 'pending') $statusClass = 'status-pending'; elseif ($statusText === 'processing') $statusClass = 'status-processing'; elseif ($statusText === 'shipped') $statusClass = 'status-shipped';
                             ?>
                                <tr id="order-row-<?= $order['OrderID'] ?>">
                                    <td><?= htmlspecialchars($order['OrderID']) ?></td>
                                    <td><?= htmlspecialchars($order['CustomerName']) ?><br><small class="text-muted">@<?= htmlspecialchars($order['CustomerUsername']) ?> (ID: <?= htmlspecialchars($order['User_ID']) ?>)</small></td>
                                    <td><?= htmlspecialchars(date("Y-m-d H:i", strtotime($order['OrderDate']))) ?></td>
                                    <td class="text-end">₱<?= number_format($order['TotalAmount'], 2) ?></td>
                                    <td><?= htmlspecialchars($order['ShipName']) ?><br><small class="address-details" title="<?= htmlspecialchars($fullAddress) ?>"><?= htmlspecialchars($fullAddress) ?></small></td>
                                    <td><?= htmlspecialchars($order['PaymentMethod']) ?></td>
                                    <td>
                                        <select class="form-select form-select-sm status-select" data-order-id="<?= htmlspecialchars($order['OrderID']) ?>" onchange="updateSingleOrderStatus(this)">
                                             <?php foreach ($orderStatuses as $status): ?>
                                                 <option value="<?= htmlspecialchars($status) ?>" <?= ($order['OrderStatus'] == $status) ? 'selected' : '' ?>>
                                                     <?= htmlspecialchars($status) ?>
                                                 </option>
                                             <?php endforeach; ?>
                                         </select>
                                         <span class="spinner-border spinner-border-sm status-spinner" role="status" aria-hidden="true" style="display: none;"></span>
                                    </td>
                                    <td><a href="adminOrderDetails.php?order_id=<?= htmlspecialchars($order['OrderID']) ?>" class="btn btn-outline-info btn-sm" title="View Order Details"><i class="bi bi-eye-fill"></i> View</a></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php elseif (empty($dbError)): ?>
                            <tr><td class="text-center text-muted" style="font-style: italic;">No current orders found.</td><td></td><td></td><td></td><td></td><td></td><td></td><td></td></tr>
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
                            <th>Order ID</th>         <th>Customer</th>         <th>Order Date</th>       <th class="text-end">Total</th> <th>Shipping To</th>      <th>Payment</th>          <th>Final Status</th>     <th>Actions</th>          </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($completedOrders)): ?>
                            <?php foreach ($completedOrders as $order):
                                // (PHP Logic for display remains the same)
                                $addressParts = array_filter([ $order['ShipAddress'], $order['ShipCity'], $order['ShipState'], $order['ShipZip'], $order['ShipCountry'] ]); $fullAddress = !empty($addressParts) ? implode(", ", $addressParts) : 'N/A'; $statusClass = 'status-unknown'; $statusText = strtolower($order['OrderStatus'] ?? 'unknown'); if ($statusText === 'delivered') $statusClass = 'status-delivered'; elseif ($statusText === 'cancelled') $statusClass = 'status-cancelled';
                            ?>
                                <tr>
                                    <td><?= htmlspecialchars($order['OrderID']) ?></td>
                                    <td><?= htmlspecialchars($order['CustomerName']) ?><br><small class="text-muted">@<?= htmlspecialchars($order['CustomerUsername']) ?> (ID: <?= htmlspecialchars($order['User_ID']) ?>)</small></td>
                                    <td><?= htmlspecialchars(date("Y-m-d H:i", strtotime($order['OrderDate']))) ?></td>
                                    <td class="text-end">₱<?= number_format($order['TotalAmount'], 2) ?></td>
                                     <td><?= htmlspecialchars($order['ShipName']) ?><br><small class="address-details" title="<?= htmlspecialchars($fullAddress) ?>"><?= htmlspecialchars($fullAddress) ?></small></td>
                                    <td><?= htmlspecialchars($order['PaymentMethod']) ?></td>
                                    <td><span class="<?= $statusClass ?>"><?= htmlspecialchars($order['OrderStatus']) ?></span></td>
                                    <td>
                                         <a href="adminOrderDetails.php?order_id=<?= htmlspecialchars($order['OrderID']) ?>" class="btn btn-outline-info btn-sm" title="View Order Details"><i class="bi bi-eye-fill"></i> View</a>
                                         <a href="?delete_order_id=<?= htmlspecialchars($order['OrderID']) ?>" class="btn btn-outline-danger btn-sm" onclick="return confirm('Delete Completed Order #<?= htmlspecialchars($order['OrderID']) ?>? This cannot be undone.')" title="Delete Order"><i class="bi bi-trash-fill"></i> Delete</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php elseif (empty($dbError)): ?>
                             <tr><td class="text-center text-muted" style="font-style: italic;">No completed or cancelled orders found.</td><td></td><td></td><td></td><td></td><td></td><td></td><td></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <?php endif; // End outer if($pdo) check ?>

</div><footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved. Admin Panel.</p>
</footer>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script>
    function updateSingleOrderStatus(selectElement) { /* ... JS code remains the same ... */
        const select = $(selectElement); const orderId = select.data('order-id'); const newStatus = select.val(); const currentStatus = select.find('option[selected]').attr('value'); const spinner = select.siblings('.status-spinner'); if (!newStatus || newStatus === currentStatus) { select.val(currentStatus); return; } const confirmation = confirm(`Are you sure you want to update Order #${orderId} status to "${newStatus}"?`); if (!confirmation) { select.val(currentStatus); return; } select.prop('disabled', true); spinner.show(); $('#messageArea .status-update-alert').remove(); const formData = new FormData(); formData.append('action', 'update_single_order_status'); formData.append('OrderID', orderId); formData.append('new_status', newStatus); fetch('adminOrders.php', { method: 'POST', body: formData }).then(response => { if (!response.ok) { return response.text().then(text => { throw new Error(text || `Server error ${response.status}`) }); } const contentType = response.headers.get("content-type"); if (contentType && contentType.indexOf("application/json") !== -1) { return response.json().then(data => ({ ok: true, status: response.status, data })); } else { return response.text().then(text => { throw new Error("Received non-JSON response: " + text) }); } }).then(({ ok, status, data }) => { if (ok && data.success) { window.location.reload(); } else { throw new Error(data.message || `Unknown server issue ${status}`); } }).catch(error => { console.error('Single Status Update Error:', error); $('#messageArea').prepend(`<div class='alert alert-danger alert-dismissible fade show status-update-alert'>Update failed for Order #${orderId}: ${error.message || 'Unknown error'}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`); select.val(currentStatus); }).finally(() => { if ($(`#messageArea .status-update-alert:contains('Order #${orderId}')`).hasClass('alert-danger')) { select.prop('disabled', false); spinner.hide(); } setTimeout(() => { $('#messageArea .status-update-alert').fadeOut('slow', function(){ $(this).remove(); }); }, 6000); }); }
    $(document).ready(function() { setTimeout(function() { $('#messageArea .alert').not('.status-update-alert').fadeOut('slow'); }, 4000); $('#currentOrdersTable').DataTable({ "pageLength": 10, "order": [[ 2, 'desc' ]], "columnDefs": [ { "orderable": false, "targets": [6, 7] } ], "language": { "search": "Filter current orders:" } }); $('#completedOrdersTable').DataTable({ "pageLength": 10, "order": [[ 2, 'desc' ]], "columnDefs": [ { "orderable": false, "targets": 7 } ], "language": { "search": "Filter completed orders:" } }); });
</script>

</body>
</html>
<?php
if ($pdo) { $pdo = null; }
?>