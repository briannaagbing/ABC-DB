<?php
// adminOrders.php - Manage Customer Orders

// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ***************************************************************

session_start();

// 1. Check Admin Authentication & Authorization
// =============================================
$isAdmin = false;
$adminTypeId = 1; // Define the Admin UserTypeID

if (isset($_SESSION['user_id']) && isset($_SESSION['user_type_id'])) {
    if ((int)$_SESSION['user_type_id'] === $adminTypeId) { // Strict integer comparison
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
        header("Location: signIn.php"); // Redirect to sign-in, which can display the message
        exit();
    }
}
// --- If execution continues, the user IS an authenticated Admin ---
// =============================================


// --- Helper Function for JSON responses ---
function send_json_response($success, $message, $httpCode = 200, $data = []) {
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        http_response_code($httpCode);
        header('Content-Type: application/json');
    } elseif (PHP_SAPI !== 'cli' && headers_sent()) {
        error_log("send_json_response: Headers already sent, cannot set HTTP code {$httpCode} or Content-Type for message: {$message}");
    }
    $response = ['success' => (bool)$success, 'message' => $message];
    if (!empty($data)) { $response = array_merge($response, $data); }
    echo json_encode($response);
    exit();
}

// --- Configuration & DB Connection ---
$host = "localhost";
$db_username = "root"; 
$db_password = "";     
$database = "ABC_DB";
$pdo = null;
$dbError = '';

// --- Define statuses ---
$currentStatuses = ['Pending', 'Processing', 'Shipped'];
$completedStatuses = ['Delivered', 'Cancelled'];
$orderStatuses = ['Pending', 'Processing', 'Shipped', 'Delivered', 'Cancelled']; // All possible for dropdown
$stockDecreaseStatus = 'Shipped'; 

// Define the hierarchy of statuses for progression logic
$statusHierarchy = [
    'Pending'    => 1,
    'Processing' => 2,
    'Shipped'    => 3,
    'Delivered'  => 4, // Terminal (forward progression)
    'Cancelled'  => 5  // Also considered a terminal state by rank, with special transition rules
];
$jsStatusHierarchy = json_encode($statusHierarchy); // For use in JavaScript

// Initialize data arrays
$currentOrders = [];
$completedOrders = [];

// --- Connect to Database ---
try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $db_username, $db_password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ]);
} catch (PDOException $e) {
    $dbError = "Database Connection failed: " . $e->getMessage();
    error_log("Admin Orders Page DB Connection Error: " . $e->getMessage());
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
         send_json_response(false, 'Database connection error.', 500);
    }
    $pdo = null; // Ensure PDO is null so page logic handles it
}

// ======================================================
// --- PROCESS AJAX SINGLE ORDER STATUS UPDATE ---
// ======================================================
if ($pdo && empty($dbError) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_single_order_status') {
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type_id']) || (int)$_SESSION['user_type_id'] !== $adminTypeId) {
         send_json_response(false, 'Admin privileges required for this action.', 403);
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

        if ($currentStatus === $newStatus) {
            send_json_response(true, "Order #{$orderId} status is already '$newStatus'. No change made.", 200);
        }

        // --- BEGIN STATUS TRANSITION VALIDATION (using global $statusHierarchy) ---
        global $statusHierarchy; // Make sure it's accessible here
        $currentRank = $statusHierarchy[$currentStatus] ?? 0; 
        $newRank     = $statusHierarchy[$newStatus] ?? 0;

        // Rule 1: Cannot change status if it's already 'Delivered' or 'Cancelled'
        if (in_array($currentStatus, ['Delivered', 'Cancelled'])) {
            send_json_response(false, "Order #{$orderId} is already '{$currentStatus}' and its status cannot be changed.", 400);
        }

        // Rule 2: Handle transitions to 'Cancelled'
        if ($newStatus === 'Cancelled') {
            if (!in_array($currentStatus, ['Pending', 'Processing'])) {
                send_json_response(false, "Order #{$orderId} cannot be 'Cancelled' from '{$currentStatus}'. Only 'Pending' or 'Processing' orders can be cancelled by an admin this way.", 400);
            }
        }
        // Rule 3: For other non-terminal, non-cancellation transitions, enforce forward movement.
        else if (isset($statusHierarchy[$newStatus]) && $statusHierarchy[$newStatus] < $statusHierarchy['Cancelled']) { 
            if ($newRank <= $currentRank) { 
                 send_json_response(false, "Cannot change order status from '{$currentStatus}' back to '{$newStatus}'. Status changes must follow a forward progression (e.g., Pending -> Processing -> Shipped -> Delivered).", 400);
            }
        }
        // --- END STATUS TRANSITION VALIDATION ---

        $shouldDecreaseStock = ($newStatus === $stockDecreaseStatus && $currentStatus !== $stockDecreaseStatus && !in_array($currentStatus, ['Delivered', 'Cancelled']));

        $pdo->beginTransaction();

        if ($shouldDecreaseStock) {
            $stmtItems = $pdo->prepare("SELECT ProductID, Quantity FROM OrderItems WHERE OrderID = ?");
            $stmtItems->execute([$orderId]);
            $orderItemsForStock = $stmtItems->fetchAll();

            if (empty($orderItemsForStock)) {
                error_log("Warning: Order #$orderId has no items to decrease stock for during status update to '$newStatus'.");
            }

            $stmtUpdateStock = $pdo->prepare(
                "UPDATE ProductTable
                 SET StockQuantity = GREATEST(0, StockQuantity - :qty_to_decrease)
                 WHERE Product_ID = :productId AND StockQuantity >= :qty_needed" 
            );

            foreach ($orderItemsForStock as $item) {
                $quantityToDecrease = $item['Quantity'] ?? 0;
                $productId = $item['ProductID'] ?? null;

                if ($productId && $quantityToDecrease > 0) {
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
        }

        $logDesc = "Admin (ID: {$currentAdminUserId}) updated status for Order #{$orderId} from '{$currentStatus}' to '" . htmlspecialchars($newStatus) . "'";
        if ($shouldDecreaseStock && !empty($orderItemsForStock)) { $logDesc .= " (Stock Levels Adjusted)"; } 
        $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'Order Status Update', ?, 'Order', ?)");
        $logStmt->execute([$currentAdminUserId, $orderId, $logDesc]);

        $sqlUpdateStatus = "UPDATE Orders SET OrderStatus = :newStatus WHERE OrderID = :orderId";
        $stmtUpdateStatus = $pdo->prepare($sqlUpdateStatus);
        $stmtUpdateStatus->execute([':newStatus' => $newStatus, ':orderId' => $orderId]);
        $updatedCount = $stmtUpdateStatus->rowCount();

        $pdo->commit();

        $successMsg = "Order #$orderId status updated to '$newStatus'.";
        if ($shouldDecreaseStock && !empty($orderItemsForStock) && $updatedCount > 0) { $successMsg .= " Stock levels adjusted."; }

        if ($updatedCount > 0 || ($shouldDecreaseStock && !empty($orderItemsForStock))) { 
            $_SESSION['flash_message'] = $successMsg; 
            send_json_response(true, $successMsg, 200);
        } else {
             send_json_response(true, "Order #$orderId status update resulted in no change (possibly already '$newStatus' or no stock operation needed).", 200);
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $errorMessage = $e->getMessage(); 
        error_log("AJAX Single Order Status Update/Stock Error (OrderID $orderId): " . $errorMessage);
        send_json_response(false, 'Error updating order status: ' . htmlspecialchars($errorMessage), 500); 
    }
}


// ==============================================
// --- REGULAR PAGE LOAD DATA FETCHING ---
// ==============================================
if ($pdo && empty($dbError)) {
    try {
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

        if (!empty($currentStatuses)) {
            $inPlaceholdersCurrent = implode(',', array_fill(0, count($currentStatuses), '?'));
            $sqlCurrent = $baseSql . " WHERE o.OrderStatus IN ($inPlaceholdersCurrent) ORDER BY o.OrderDate DESC";
            $stmtCurrent = $pdo->prepare($sqlCurrent);
            $stmtCurrent->execute($currentStatuses);
            $currentOrders = $stmtCurrent->fetchAll();
        }

        if (!empty($completedStatuses)) {
            $inPlaceholdersCompleted = implode(',', array_fill(0, count($completedStatuses), '?'));
            $sqlCompleted = $baseSql . " WHERE o.OrderStatus IN ($inPlaceholdersCompleted) ORDER BY o.OrderDate DESC";
            $stmtCompleted = $pdo->prepare($sqlCompleted);
            $stmtCompleted->execute($completedStatuses);
            $completedOrders = $stmtCompleted->fetchAll();
        }

    } catch (PDOException $e) {
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching order data: " . $e->getMessage();
        error_log("Admin Orders DB Fetch Error: " . $e->getMessage());
        $currentOrders = []; $completedOrders = []; 
    }
} else if (!$pdo && empty($dbError)) { 
     $dbError = "Database connection is not available. Cannot load orders.";
}

$pageTitle = "Manage Customer Orders";
$currentPage = basename($_SERVER['PHP_SELF']); 

$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);

require 'adminNav.php'; 
?>
    <style>
        /* Styles from adminHome, can be moved to a shared admin.css */
        body { padding-top: 60px; background-color: #f8f9fa; }
        .main { margin-left: 190px; padding: 20px 30px; width: calc(100% - 190px); flex-grow: 1; transition: margin-left 0.3s ease, width 0.3s ease; }
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }
        .main h3 { margin-top: 2rem; margin-bottom: 1rem; text-align: center; color: #444; font-size: 1.5em; }
        .table-container { background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-top: 1.5rem; overflow-x: auto; }
        .table thead th { background-color: #343a40; color: #fff; white-space: nowrap; }
        .table th, .table td { vertical-align: middle; font-size: 0.9em; } 
        .table .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; }
        .address-details { font-size: 0.85em; color: #555; max-width: 250px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; display: inline-block; }
        .status-select { min-width: 130px; max-width: 160px; display: inline-block; height: auto; padding: .3rem .6rem; font-size: .85rem; }
        .status-select option:disabled { color: #999 !important; background-color: #f0f0f0 !important; } /* Style for disabled options */
        .status-spinner { vertical-align: text-bottom; margin-left: 5px; width: 1rem; height: 1rem; }
        .status-pending { color: #ffc107 !important; font-weight: bold; }
        .status-processing { color: #0dcaf0 !important; font-weight: bold; }
        .status-shipped { color: #0d6efd !important; font-weight: bold; }
        .status-delivered { color: #198754 !important; font-weight: bold; }
        .status-cancelled { color: #dc3545 !important; font-weight: bold; }
        .status-unknown { color: #6c757d !important; font-style: italic; }
        .alert { margin-bottom: 20px; }
        @media (max-width: 992px) { .main { margin-left: 60px; width: calc(100% - 60px); padding: 20px; } }
        @media (max-width: 768px) { .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; } .main h2 { font-size: 1.6em; } .table th, .table td { white-space: normal; } .address-details { max-width: 180px; } }
    </style>
</head> <body> <div class="main">
    <div style="text-align: center;"><h2><i class="bi bi-cart-check-fill"></i> Manage Customer Orders</h2></div>

    <div id="messageArea" class="container-fluid" style="max-width: 1320px; margin: 0 auto 20px auto;">
        <?php if (!empty($dbError) && !$pdo): ?>
            <div class='alert alert-danger fw-bold' role='alert'><i class="bi bi-exclamation-octagon-fill"></i> Database Connection Error: <?= nl2br(htmlspecialchars($dbError)) ?><br>Order data cannot be displayed.</div>
        <?php elseif (!empty($dbError)): ?>
             <div class='alert alert-warning' role='alert'><?= nl2br(htmlspecialchars($dbError)) ?></div>
        <?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show status-update-alert' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show status-update-alert' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
    </div>

    <?php if ($pdo && empty($dbError)): ?>
        <h3><i class="bi bi-clock-history"></i> Current Orders <small class="text-muted fs-6">(Pending, Processing, Shipped)</small></h3>
        <div class="table-container">
            <div class="table-responsive">
                <table id="currentOrdersTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th><th>Customer</th><th>Order Date</th><th class="text-end">Total</th>
                            <th>Shipping To</th><th>Payment</th><th style="min-width:180px;">Status</th> <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($currentOrders)): ?>
                            <?php foreach ($currentOrders as $order):
                                $addressParts = array_filter([ $order['ShipStreetAddress'], $order['ShipBarangay'], $order['ShipCity'], $order['ShipProvince'], $order['ShipZipCode'] ]);
                                $fullAddress = !empty($addressParts) ? implode(", ", $addressParts) : 'N/A';
                             ?>
                                <tr id="order-row-current-<?= htmlspecialchars($order['OrderID']) ?>">
                                    <td><?= htmlspecialchars($order['OrderID']) ?></td>
                                    <td><?= htmlspecialchars($order['CustomerName'] ?? 'N/A') ?><br><small class="text-muted"><?= htmlspecialchars($order['CustomerUsername'] ? '@'.$order['CustomerUsername'] : '(User ID: '.$order['UserID'].')') ?></small></td>
                                    <td data-sort="<?= strtotime($order['OrderDate']) ?>"><?= htmlspecialchars(date("Y-m-d H:i", strtotime($order['OrderDate']))) ?></td>
                                    <td class="text-end">₱<?= number_format($order['TotalAmount'], 2) ?></td>
                                    <td><?= htmlspecialchars($order['ShipName']) ?><br><small class="address-details" title="<?= htmlspecialchars($fullAddress) ?>"><?= htmlspecialchars($fullAddress) ?></small></td>
                                    <td><?= htmlspecialchars($order['PaymentMethod']) ?></td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <select class="form-select form-select-sm status-select" 
                                                    data-order-id="<?= htmlspecialchars($order['OrderID']) ?>" 
                                                    data-original-status="<?= htmlspecialchars($order['OrderStatus']) ?>" 
                                                    onchange="updateSingleOrderStatus(this)">
                                                 <?php foreach ($orderStatuses as $status): ?>
                                                     <option value="<?= htmlspecialchars($status) ?>" <?= ($order['OrderStatus'] == $status) ? 'selected' : '' ?>><?= htmlspecialchars($status) ?></option>
                                                 <?php endforeach; ?>
                                             </select>
                                             <span class="spinner-border spinner-border-sm status-spinner ms-2" role="status" aria-hidden="true" style="display: none;"></span>
                                         </div>
                                    </td>
                                    <td class="text-center">
                                        <a href="adminOrderDetails.php?order_id=<?= htmlspecialchars($order['OrderID']) ?>" class="btn btn-outline-info btn-sm" title="View Order Details">
                                            <i class="bi bi-eye-fill"></i> View
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                         <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <hr class="my-5">

        <h3><i class="bi bi-check-circle-fill"></i> Completed & Cancelled Orders</h3>
         <div class="table-container">
            <div class="table-responsive">
                <table id="completedOrdersTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                    <thead class="table-dark">
                        <tr>
                            <th>Order ID</th><th>Customer</th><th>Order Date</th><th class="text-end">Total</th>
                            <th>Shipping To</th><th>Payment</th><th>Final Status</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($completedOrders)): ?>
                            <?php foreach ($completedOrders as $order):
                                $addressParts = array_filter([ $order['ShipStreetAddress'], $order['ShipBarangay'], $order['ShipCity'], $order['ShipProvince'], $order['ShipZipCode'] ]);
                                $fullAddress = !empty($addressParts) ? implode(", ", $addressParts) : 'N/A';
                                $statusClass = 'status-unknown';
                                $statusTextLower = strtolower($order['OrderStatus'] ?? 'unknown');
                                if ($statusTextLower === 'delivered') $statusClass = 'status-delivered';
                                elseif ($statusTextLower === 'cancelled') $statusClass = 'status-cancelled';
                            ?>
                                <tr id="order-row-completed-<?= htmlspecialchars($order['OrderID']) ?>">
                                    <td><?= htmlspecialchars($order['OrderID']) ?></td>
                                    <td><?= htmlspecialchars($order['CustomerName'] ?? 'N/A') ?><br><small class="text-muted"><?= htmlspecialchars($order['CustomerUsername'] ? '@'.$order['CustomerUsername'] : '(User ID: '.$order['UserID'].')') ?></small></td>
                                    <td data-sort="<?= strtotime($order['OrderDate']) ?>"><?= htmlspecialchars(date("Y-m-d H:i", strtotime($order['OrderDate']))) ?></td>
                                    <td class="text-end">₱<?= number_format($order['TotalAmount'], 2) ?></td>
                                    <td><?= htmlspecialchars($order['ShipName']) ?><br><small class="address-details" title="<?= htmlspecialchars($fullAddress) ?>"><?= htmlspecialchars($fullAddress) ?></small></td>
                                    <td><?= htmlspecialchars($order['PaymentMethod']) ?></td>
                                    <td><span class="<?= $statusClass ?>"><?= htmlspecialchars($order['OrderStatus']) ?></span></td>
                                    <td class="text-center">
                                        <a href="adminOrderDetails.php?order_id=<?= htmlspecialchars($order['OrderID']) ?>" class="btn btn-outline-info btn-sm" title="View Order Details">
                                            <i class="bi bi-eye-fill"></i> View
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <?php elseif (!$pdo && empty($dbError)): ?>
         <div class='alert alert-danger text-center' role='alert'>Database connection is unavailable. Orders cannot be displayed.</div>
    <?php endif; ?>

</div> <?php require 'adminFooter.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.bootstrap5.js"></script>

<script>
    const statusHierarchy = JSON.parse('<?= $jsStatusHierarchy ?>'); // Make PHP array available to JS

    function initializeStatusDropdowns() {
        document.querySelectorAll('.status-select').forEach(select => {
            const currentOrderStatus = select.value; // The order's current status from the selected option
            const currentRank = statusHierarchy[currentOrderStatus] || 0;

            // Ensure 'data-original-status' is set to the current DB status for revert logic
            // This is important because select.value is the *currently selected* one by the user if they changed it
            // but initializeStatusDropdowns should work based on the order's actual current state.
            // The select element has `data-original-status` set by PHP when the page loads initially.
            const actualCurrentDBStatus = select.dataset.originalStatus || currentOrderStatus;
            const actualCurrentRank = statusHierarchy[actualCurrentDBStatus] || 0;


            Array.from(select.options).forEach(option => {
                const optionStatus = option.value;
                const optionRank = statusHierarchy[optionStatus] || 0;
                let shouldBeDisabled = false;

                if (optionStatus === actualCurrentDBStatus) { // Option matches the order's actual current status
                    shouldBeDisabled = false; 
                } else {
                    // Rule 1: If actual current status is terminal, all other options are disabled
                    if (actualCurrentDBStatus === 'Delivered' || actualCurrentDBStatus === 'Cancelled') {
                        shouldBeDisabled = true;
                    }
                    // Rule 2: Specific rules for transitioning TO 'Cancelled'
                    else if (optionStatus === 'Cancelled') {
                        if (actualCurrentDBStatus !== 'Pending' && actualCurrentDBStatus !== 'Processing') {
                            shouldBeDisabled = true;
                        }
                    }
                    // Rule 3: For main progression statuses (Pending, Processing, Shipped, Delivered)
                    // Disallow if option's rank is less than or equal to actual current rank
                    else if (statusHierarchy[optionStatus] < statusHierarchy['Cancelled']) { 
                        if (optionRank <= actualCurrentRank) {
                            shouldBeDisabled = true;
                        }
                    }
                    // If none of the above disable it, it's a valid forward or allowed 'Cancelled' transition
                }

                option.disabled = shouldBeDisabled;
                option.style.color = shouldBeDisabled ? '#999' : ''; 
                option.style.backgroundColor = shouldBeDisabled ? '#f0f0f0' : ''; 
            });
        });
    }

    function updateSingleOrderStatus(selectElement) {
        const select = $(selectElement);
        const orderId = select.data('order-id');
        const newStatus = select.val();
        // Use the 'data-original-status' attribute which was set by PHP on page load
        const originalStatus = select.data('original-status'); 

        const spinner = select.siblings('.status-spinner');

        if (!newStatus || newStatus === originalStatus) { 
            initializeStatusDropdowns(); // Re-check disabled states if selection reverted to original
            return; 
        }

        const stockDecreaseStatusJS = '<?= $stockDecreaseStatus ?>';
        let confirmationMsg = `Are you sure you want to update Order #${orderId} status from "${originalStatus}" to "${newStatus}"?`;
        if (newStatus === stockDecreaseStatusJS && originalStatus !== stockDecreaseStatusJS && originalStatus !== 'Delivered' && originalStatus !== 'Cancelled') {
            confirmationMsg += ' This action may adjust stock levels.';
        }

        if (!confirm(confirmationMsg)) {
             select.val(originalStatus); 
             initializeStatusDropdowns(); // Re-apply disabled states for the reverted dropdown value
             return;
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
                 return response.json().then(data => { throw new Error(data.message || `Authorization Error (${response.status})`); });
             }
             if (!response.ok) { 
                return response.text().then(text => { 
                     try { const data = JSON.parse(text); throw new Error(data.message || `Server Error (${response.status})`); }
                     catch (e) { throw new Error(text || `Server Error (${response.status})`); }
                 });
             }
            const contentType = response.headers.get("content-type");
             if (contentType && contentType.indexOf("application/json") !== -1) { return response.json(); }
             else {
                return response.text().then(text => {
                    console.error("Received non-JSON response:", text);
                    throw new Error("An unexpected response format was received from the server.");
                });
            }
        })
        .then(data => {
            if (data.success) {
                window.location.reload(); 
            } else {
                throw new Error(data.message || 'Update failed on server. The status change might be invalid.');
            }
        })
        .catch(error => {
            console.error('Single Order Status Update Error:', error);
            $('#messageArea').prepend(`<div class='alert alert-danger alert-dismissible fade show status-update-alert' role='alert'>Update failed for Order #${orderId}: ${error.message}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
            select.val(originalStatus); 
            select.prop('disabled', false); 
            initializeStatusDropdowns(); // Re-apply disabled/enabled states after reverting due to error
        })
        .finally(() => {
             if (!select.prop('disabled')) {
                spinner.hide();
             }
            setTimeout(() => {
                $('#messageArea .status-update-alert').fadeOut('slow', function(){ $(this).remove(); });
            }, 7000);
        });
    }

    $(document).ready(function() {
        // Set data-original-status for each select on page load using the server-rendered selected value.
        // This is done by PHP now using: data-original-status="<?= htmlspecialchars($order['OrderStatus']) ?>"
        
        initializeStatusDropdowns();

        $('#currentOrdersTable').on('draw.dt', function () {
            initializeStatusDropdowns();
        });
        
        setTimeout(function() {
            $('#messageArea .alert:not(.status-update-alert)').fadeOut('slow', function() { $(this).remove(); });
        }, 5000);

        try {
             const commonDtOptions = {
                 "pageLength": 10,
                 "order": [[ 2, 'desc' ]], 
                 "language": {
                     "search": "_INPUT_",
                     "searchPlaceholder": "Filter orders...",
                     "lengthMenu": "Show _MENU_ orders",
                     "info": "Showing _START_ to _END_ of _TOTAL_ orders",
                     "infoEmpty": "Showing 0 orders",
                     "infoFiltered": "(filtered from _MAX_ total orders)",
                     "paginate": { "first": "&laquo;", "last": "&raquo;", "next": "&rsaquo;", "previous": "&lsaquo;" }
                 }
             };

             if ($.fn.dataTable && document.getElementById('currentOrdersTable')) {
                 new DataTable('#currentOrdersTable', { ...commonDtOptions, "columnDefs": [ { "orderable": false, "targets": [6, 7] } ], "language": { ...commonDtOptions.language, "emptyTable": "No current orders (Pending, Processing, or Shipped)." } });
             }
             if ($.fn.dataTable && document.getElementById('completedOrdersTable')) {
                  new DataTable('#completedOrdersTable', { ...commonDtOptions, "columnDefs": [ { "orderable": false, "targets": 7 } ], "language": { ...commonDtOptions.language, "emptyTable": "No completed or cancelled orders found." } });
              }
        } catch(e) {
            console.error("Error initializing DataTables:", e);
            const messageArea = document.getElementById('messageArea');
            if(messageArea) {
                messageArea.insertAdjacentHTML('beforeend', "<div class='alert alert-warning alert-dismissible fade show' role='alert'>Could not initialize table sorting/filtering features.<button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>");
            }
        }
    });
</script>

<?php
if ($pdo) { $pdo = null; }
// Assuming adminFooter.php closes </body> and </html>
?>