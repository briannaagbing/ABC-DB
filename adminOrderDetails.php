<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ***************************************************************

session_start();

// 1. Check Admin Authentication
if (!isset($_SESSION['admin_id'])) {
    header("Location: signIn.php");
    exit();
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
$host = "localhost";
$username = "root";
$password = "";
$database = "ABC_DB";
$pdo = null;
$dbError = '';
$pageTitle = "Order Details"; // Default Title

// --- Define statuses ---
$orderStatuses = ['Pending', 'Processing', 'Shipped', 'Delivered', 'Cancelled'];
$stockDecreaseStatus = 'Shipped'; // Status that triggers stock decrease

// Initialize data arrays
$orderDetails = null;
$orderItems = [];

// --- Get Order ID from URL ---
$order_id_from_url = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT);

// --- Define Admin Links for Sidenav ---
$admin_links = [ "Dashboard" => "adminHome.php", "Users" => "adminUser.php", "Products" => "adminProduct.php", "Orders" => "adminOrders.php", "Reports" => "adminReports.php" ];
$currentPage = basename($_SERVER['PHP_SELF']); // adminOrderDetails.php (or similar)

// --- Connect to Database ---
try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [ PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false ]);
} catch (PDOException $e) {
    $dbError = "Database Connection failed: " . $e->getMessage();
    // Allow page load but show error
}

// ======================================================
// --- PROCESS AJAX **SINGLE ORDER** STATUS UPDATE ---
// ======================================================
if ($pdo && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_single_order_status') {
    // (AJAX Status Update + Stock Logic - Same as adminOrders.php)
    if (!isset($_SESSION['admin_id'])) { send_json_response(false, 'Authentication required.', 401); }
    $orderId = filter_input(INPUT_POST, 'OrderID', FILTER_VALIDATE_INT); $newStatus = $_POST['new_status'] ?? null;
    if (!$orderId) { send_json_response(false, 'Invalid Order ID.', 400); } if (empty($newStatus) || !in_array($newStatus, $orderStatuses)) { send_json_response(false, 'Invalid Order Status selected.', 400); }
    $stmtGetCurrentStatus = $pdo->prepare("SELECT OrderStatus FROM Orders WHERE OrderID = ?"); $stmtGetCurrentStatus->execute([$orderId]); $currentOrder = $stmtGetCurrentStatus->fetch(); $currentStatus = $currentOrder['OrderStatus'] ?? null;
    $shouldDecreaseStock = ($newStatus === $stockDecreaseStatus && $currentStatus !== $stockDecreaseStatus && $currentStatus !== 'Delivered' && $currentStatus !== 'Cancelled');
    $pdo->beginTransaction(); try { if ($shouldDecreaseStock) { $stmtItems = $pdo->prepare("SELECT ProductID, Quantity FROM OrderItems WHERE OrderID = ?"); $stmtItems->execute([$orderId]); $orderItemsForStock = $stmtItems->fetchAll(); if (empty($orderItemsForStock)) { throw new Exception("No items found for Order #$orderId to update stock."); } $stmtUpdateStock = $pdo->prepare("UPDATE ProductTable SET Stock = GREATEST(0, Stock - :quantity) WHERE Product_ID = :productId"); foreach ($orderItemsForStock as $item) { $quantityToDecrease = $item['Quantity'] ?? 0; $productId = $item['ProductID'] ?? null; if ($productId && $quantityToDecrease > 0) { $stmtUpdateStock->execute([':quantity' => $quantityToDecrease, ':productId' => $productId]); if ($stmtUpdateStock->rowCount() == 0) { error_log("Stock update no effect: Prod={$productId} Ord={$orderId}"); } } } } $sqlUpdateStatus = "UPDATE Orders SET OrderStatus = :newStatus WHERE OrderID = :orderId"; $stmtUpdateStatus = $pdo->prepare($sqlUpdateStatus); $stmtUpdateStatus->execute([':newStatus' => $newStatus, ':orderId' => $orderId]); $updatedCount = $stmtUpdateStatus->rowCount(); $pdo->commit(); if ($updatedCount > 0 || $shouldDecreaseStock) { $_SESSION['flash_message'] = "Order #$orderId status updated to '$newStatus'." . ($shouldDecreaseStock ? " Stock levels adjusted." : ""); send_json_response(true, "Order #$orderId status updated." . ($shouldDecreaseStock ? " Stock adjusted." : ""), 200); } else { send_json_response(false, "Order #$orderId status not updated (already '$newStatus'?).", 404); } } catch (Exception $e) { $pdo->rollBack(); error_log("AJAX Status Update Error (OrderID $orderId): " . $e->getMessage()); send_json_response(false, 'Error updating order: ' . $e->getMessage(), 500); }
}


// ==============================================
// --- REGULAR PAGE LOAD DATA FETCHING ---
// ==============================================
if ($pdo && !$dbError) { // Proceed only if DB connected
    if (!$order_id_from_url) {
        $dbError = "No Order ID specified.";
    } else {
        try {
            // --- Fetch Main Order Details (Join UserTable) ---
            $sqlOrder = "
                SELECT o.*, u.Username, u.Email as UserEmail, u.Contact_number as UserContact,
                       CONCAT(u.First_name, ' ', u.Last_name) AS CustomerName
                FROM Orders o
                JOIN UserTable u ON o.User_ID = u.User_ID
                WHERE o.OrderID = :order_id
                LIMIT 1";
            $stmtOrder = $pdo->prepare($sqlOrder);
            $stmtOrder->execute([':order_id' => $order_id_from_url]);
            $orderDetails = $stmtOrder->fetch();

            if ($orderDetails) {
                // Order found, now fetch items
                $pageTitle = "Order Details #" . htmlspecialchars($orderDetails['OrderID']); // Update page title

                $sqlItems = "
                    SELECT oi.Quantity, oi.PricePerItem, pt.Product_name, pt.Product_ID
                    FROM OrderItems oi
                    JOIN ProductTable pt ON oi.ProductID = pt.Product_ID
                    WHERE oi.OrderID = :order_id
                    ORDER BY pt.Product_name ASC";
                $stmtItems = $pdo->prepare($sqlItems);
                $stmtItems->execute([':order_id' => $order_id_from_url]);
                $orderItems = $stmtItems->fetchAll();

            } else {
                // Order not found
                $dbError = "Order with ID #" . htmlspecialchars($order_id_from_url) . " not found.";
                $orderDetails = null;
            }

        } catch (PDOException $e) {
            $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching order details: " . $e->getMessage();
            error_log("Admin Order Details DB Error (Order ID: $order_id_from_url): " . $e->getMessage());
            $orderDetails = null; $orderItems = [];
        }
    }
}

// Prepare admin username for header
$admin_username = htmlspecialchars($_SESSION['admin_username'] ?? 'Admin', ENT_QUOTES, 'UTF-8');
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
// No $flashError needed here as errors are displayed directly via $dbError

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?> - Admin ABC|DB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <style>
        /* --- Base Admin Layout Styles (Consistent) --- */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        html { box-sizing: border-box; }
        *, *:before, *:after { box-sizing: inherit; }
        body { display: flex; flex-direction: column; min-height: 100vh; padding-top: 60px; } /* Body padding */
        header { background-color: #2e2e2e; color: white; padding: 10px 20px; position: fixed; top: 0; left: 0; width: 100%; z-index: 1020; display: flex; justify-content: space-between; align-items: center; box-sizing: border-box; height: 60px; }
        .header-left { font-weight: bold; font-size: 1.2em; }
        .header-right { display: flex; align-items: center; gap: 15px; }
        .sidenav { position: fixed; top: 60px; left: 0; height: calc(100vh - 60px); width: 190px; /* Adjusted width */ background-color: #2e2e2e; display: flex; flex-direction: column; overflow-y: hidden; overflow-x: hidden; z-index: 1000; border-right: 1px solid #444; box-sizing: border-box; }
        .sidenav .logo-container { padding: 15px 15px 15px 15px; text-align: center; border-bottom: 1px solid #444; margin-bottom: 10px; flex-shrink: 0; }
        .sidenav .logo { max-width: 70%; height: auto; }
        .sidenav-links { flex-grow: 1; overflow-y: auto; }
        .sidenav a { padding: 12px 20px; text-decoration: none; font-size: 16px; color: #e0e0e0; display: flex; align-items: flex-start; gap: 10px; transition: background-color 0.2s ease, color 0.2s ease; white-space: normal; word-wrap: break-word; overflow-wrap: break-word; border-left: 3px solid transparent; }
        .sidenav a span{ display: inline-block; line-height: 1.3; }
        .sidenav a i { width: 1.2em; text-align: center; flex-shrink: 0; font-size: 1.1em; margin-top: 0.15em; }
        .sidenav a:hover { background-color: rgba(255, 255, 255, 0.1); color: #fff; border-left-color: #555; }
        .sidenav a.active { background-color: rgba(0, 0, 0, 0.3); color: #fff; font-weight: bold; border-left-color: #4a90e2; }
        .sidenav .logout-section { margin-top: auto; padding-top: 10px; border-top: 1px solid #444; flex-shrink: 0; }
        .sidenav .logout-section a { color: #ffc107; }
        .sidenav .logout-section a:hover { color: #fff; background-color: rgba(255, 193, 7, 0.2); border-left-color: #ffc107; }
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; margin-left: 190px; width: calc(100% - 190px); box-sizing: border-box; }
        .main { margin-left: 190px; padding: 20px 30px; box-sizing: border-box; flex: 1; width: calc(100% - 190px); }
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }
        /* --- Specific Styles --- */
        .order-details-card { background-color: #fff; padding: 25px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .detail-label { font-weight: bold; color: #555; display: inline-block; min-width: 140px; /* Adjust as needed */ }
        .detail-value { display: inline-block; margin-bottom: 0.6rem; }
        .address-block { margin-top: 1rem; padding-top: 1rem; border-top: 1px solid #eee; }
        .items-table th, .items-table td { vertical-align: middle; font-size: 0.95em; }
        .items-table thead th { background-color: #e9ecef; color: #333; }
        .alert { margin-bottom: 20px; }
        .status-select { min-width: 150px; max-width: 180px; display: inline-block; }
        .status-spinner { vertical-align: middle; margin-left: 5px; }
        /* Status text styling */
        .status-pending { color: #ffc107; font-weight: bold; } .status-processing { color: #0dcaf0; font-weight: bold; } .status-shipped { color: #0d6efd; font-weight: bold; } .status-delivered { color: #198754; font-weight: bold; } .status-cancelled { color: #dc3545; font-weight: bold; } .status-unknown { color: #6c757d; font-style: italic; }
        /* --- Responsive Styles --- */
         @media (max-width: 992px) {
             .sidenav { width: 60px; } .sidenav .logo-container { display: none; } .sidenav a span { display: none; } .sidenav .logout-section span { display: none; }
             .sidenav a { padding: 10px 0; justify-content: center; gap: 0; } .sidenav a i { margin-right: 0; font-size: 1.5em; }
             .main { margin-left: 60px; width: calc(100% - 60px); padding: 20px; }
             /* Footer stays full width */
         }
         @media (max-width: 768px) {
             body { padding-top: 0; } header { position: static; height: auto; flex-direction: column; align-items: stretch; } .header-right { margin-top: 10px; width: 100%; justify-content: space-between;}
             .sidenav { display: none; }
             .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; } .main h2 { font-size: 1.6em; }
             /* Footer stays full width */
         }
         @media (max-width: 480px) { .main h2 { font-size: 1.4em; } .table th, .table td { font-size: 0.9em; } }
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
        // Admin Links
        foreach ($admin_links as $name => $link) {
            $isActive = ($link === $currentPage) ? 'active' : ''; // Highlight Orders if on order details
             if ($currentPage === 'adminOrderDetails.php' && $name === 'Orders') { $isActive = 'active'; }
            $icon = '';
            if ($name === 'Dashboard') $icon = '<i class="bi bi-grid-1x2-fill"></i> ';
            if ($name === 'Users') $icon = '<i class="bi bi-people-fill"></i> ';
            if ($name === 'Products') $icon = '<i class="bi bi-box-seam-fill"></i> ';
            if ($name === 'Orders') $icon = '<i class="bi bi-clipboard-check-fill"></i> ';
            if ($name === 'Reports') $icon = '<i class="bi bi-file-earmark-bar-graph-fill"></i> ';
            echo "<a href='$link' class='$isActive' title='$name'>$icon<span>$name</span></a>";
        }
        ?>
    </div>
    <div class="logout-section">
        <a href="adminLogout.php" title="Logout">
             <i class="bi bi-box-arrow-right"></i>
             <span>Logout</span>
        </a>
    </div>
</div><div class="main">
    <div style="text-align: center;"><h2 class="mb-4"><?= $pageTitle ?></h2></div>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?>
            <div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError) ?></div>
        <?php endif; ?>
         <?php if (!empty($flashMessage)): // Display flash message from status update ?>
            <div class='alert alert-success alert-dismissible fade show status-update-alert' role='alert'>
                <?= htmlspecialchars($flashMessage) ?>
                <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($orderDetails): // Only display details if order was found ?>
        <div class="order-details-card">
            <div class="row mb-3">
                <div class="col-md-6">
                    <h5><i class="bi bi-receipt"></i> Order Information</h5>
                    <p><span class="detail-label">Order ID:</span> <span class="detail-value"><?= htmlspecialchars($orderDetails['OrderID']) ?></span></p>
                    <p><span class="detail-label">Date Placed:</span> <span class="detail-value"><?= htmlspecialchars(date('F j, Y, g:i a', strtotime($orderDetails['OrderDate']))) ?></span></p>
                    <p><span class="detail-label">Payment Method:</span> <span class="detail-value"><?= htmlspecialchars($orderDetails['PaymentMethod']) ?></span></p>
                    <p><span class="detail-label">Total Amount:</span> <span class="detail-value fw-bold">₱<?= number_format($orderDetails['TotalAmount'], 2) ?></span></p>
                    <div>
                        <span class="detail-label">Status:</span>
                        <div class="d-inline-block">
                             <select class="form-select form-select-sm status-select d-inline-block" data-order-id="<?= htmlspecialchars($orderDetails['OrderID']) ?>" onchange="updateSingleOrderStatus(this)">
                                 <?php foreach ($orderStatuses as $status): ?>
                                     <option value="<?= htmlspecialchars($status) ?>" <?= ($orderDetails['OrderStatus'] == $status) ? 'selected' : '' ?>>
                                         <?= htmlspecialchars($status) ?>
                                     </option>
                                 <?php endforeach; ?>
                             </select>
                             <span class="spinner-border spinner-border-sm status-spinner" role="status" aria-hidden="true" style="display: none;"></span>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                     <h5><i class="bi bi-person-circle"></i> Customer Information</h5>
                     <p><span class="detail-label">Name:</span> <span class="detail-value"><?= htmlspecialchars($orderDetails['CustomerName']) ?></span></p>
                     <p><span class="detail-label">Username:</span> <span class="detail-value">@<?= htmlspecialchars($orderDetails['CustomerUsername']) ?></span></p>
                     <p><span class="detail-label">User ID:</span> <span class="detail-value"><?= htmlspecialchars($orderDetails['User_ID']) ?></span></p>
                     <p><span class="detail-label">Email:</span> <span class="detail-value"><?= htmlspecialchars($orderDetails['UserEmail']) ?></span></p>
                     <p><span class="detail-label">Contact:</span> <span class="detail-value"><?= htmlspecialchars($orderDetails['UserContact'] ?? 'N/A') ?></span></p>
                </div>
            </div>

            <div class="address-block mb-4">
                <h5 class="mb-3"><i class="bi bi-truck"></i> Shipping Address</h5>
                <p class="mb-1"><strong><?= htmlspecialchars($orderDetails['ShipName']) ?></strong></p>
                <p class="mb-1"><?= htmlspecialchars($orderDetails['ShipAddress']) ?></p>
                <p class="mb-1"><?= htmlspecialchars($orderDetails['ShipCity']) ?>, <?= htmlspecialchars($orderDetails['ShipState']) ?> <?= htmlspecialchars($orderDetails['ShipZip']) ?></p>
                <p class="mb-0"><?= htmlspecialchars($orderDetails['ShipCountry']) ?></p>
            </div>

            <h5 class="mt-4 mb-3"><i class="bi bi-list-check"></i> Order Items</h5>
            <div class="table-responsive">
                <table class="table items-table table-bordered table-striped">
                    <thead class="table-light">
                        <tr>
                            <th>Product ID</th>
                            <th>Product Name</th>
                            <th class="text-center">Quantity</th>
                            <th class="text-end">Price Paid</th>
                            <th class="text-end">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($orderItems)): ?>
                            <?php foreach($orderItems as $item):
                                $subtotal = ($item['Quantity'] ?? 0) * ($item['PricePerItem'] ?? 0);
                            ?>
                            <tr>
                                <td><?= htmlspecialchars($item['Product_ID'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($item['Product_name'] ?? 'N/A') ?></td>
                                <td class="text-center"><?= htmlspecialchars($item['Quantity'] ?? 0) ?></td>
                                <td class="text-end">₱<?= number_format((float)($item['PricePerItem'] ?? 0), 2) ?></td>
                                <td class="text-end">₱<?= number_format($subtotal, 2) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                             <tr><td colspan="5" class="text-center text-muted">No items found for this order.</td></tr>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr class="table-secondary fw-bold">
                            <td colspan="4" class="text-end">Grand Total:</td>
                            <td class="text-end">₱<?= number_format((float)($orderDetails['TotalAmount'] ?? 0), 2) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

             <div class="text-center mt-4">
                <a href="adminOrders.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Back to Orders List</a>
            </div>

        </div> <?php elseif(empty($dbError)): // Show message if order ID was valid but not found ?>
         <div class='alert alert-warning text-center' role='alert'>The requested order (ID: <?= htmlspecialchars($order_id_from_url) ?>) could not be found.</div>
         <div class="text-center"><a href="adminOrders.php" class="btn btn-secondary">Back to Orders List</a></div>
    <?php endif; ?>

</div><footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved. Admin Panel.</p>
</footer>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Function to handle status update via AJAX (same as adminOrders.php)
    function updateSingleOrderStatus(selectElement) {
        const select = $(selectElement);
        const orderId = select.data('order-id');
        const newStatus = select.val();
        // Find the initially selected value (which represents the current status)
        const currentStatus = select.find('option[selected]').attr('value'); // More reliable way
        const spinner = select.siblings('.status-spinner');

        if (!newStatus || newStatus === currentStatus) {
             select.val(currentStatus); // Ensure dropdown shows actual current status if unchanged
            return;
        }

        const confirmation = confirm(`Are you sure you want to update Order #${orderId} status to "${newStatus}"?`);
        if (!confirmation) {
            select.val(currentStatus); // Revert dropdown selection if cancelled
            return;
        }

        select.prop('disabled', true);
        spinner.show();
        $('#messageArea .status-update-alert').remove(); // Clear previous AJAX alerts

        const formData = new FormData();
        formData.append('action', 'update_single_order_status'); // Action handled by this page
        formData.append('OrderID', orderId);
        formData.append('new_status', newStatus);

        fetch('adminOrderDetails.php?order_id='+orderId, { // POST to the same page URL
            method: 'POST',
            body: formData
        })
        .then(response => { // Check for non-JSON errors first
             if (!response.ok) { return response.text().then(text => { throw new Error(text || `Server error ${response.status}`) }); }
             const contentType = response.headers.get("content-type");
             if (contentType && contentType.indexOf("application/json") !== -1) { return response.json().then(data => ({ ok: true, status: response.status, data })); }
             else { return response.text().then(text => { throw new Error("Received non-JSON response: " + text) }); }
        })
        .then(({ ok, status, data }) => { // Destructure directly if JSON parsed
            if (ok && data.success) {
                // Success: Reload the page to show flash message and updated status
                window.location.reload();
            } else {
                // Failure: Show error message
                throw new Error(data.message || `Unknown server issue ${status}`);
            }
        })
        .catch(error => {
            console.error('Single Status Update Error:', error);
            $('#messageArea').prepend(`<div class='alert alert-danger alert-dismissible fade show status-update-alert'>Update failed for Order #${orderId}: ${error.message || 'Unknown error'}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
             select.val(currentStatus); // Revert dropdown on error
        })
        .finally(() => {
            // Re-enable select and hide spinner ONLY if there was an error
             if ($(`#messageArea .status-update-alert:contains('Order #${orderId}')`).hasClass('alert-danger')) {
                 select.prop('disabled', false);
                 spinner.hide();
             }
             // Auto-hide any AJAX status messages after a while
             setTimeout(() => { $('#messageArea .status-update-alert').fadeOut('slow', function(){ $(this).remove(); }); }, 6000);
        });
    }

    // Auto-hide initial flash messages
    $(document).ready(function() {
        setTimeout(function() {
            $('#messageArea .alert').not('.status-update-alert').fadeOut('slow');
        }, 4000);
    });
</script>

</body>
</html>
<?php
// Close connection if opened
if ($pdo) { $pdo = null; }
?>
