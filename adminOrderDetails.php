<?php
// adminOrderDetails.php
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
        header("Location: signIn.php"); // Redirect to sign-in
        exit();
    }
}
// --- If execution continues, user IS an authenticated Admin ---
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
$db_username = "root"; // Renamed. Use your actual DB username
$db_password = "";     // Renamed. Use your actual DB password
$database = "ABC_DB";
$pdo = null;
$dbError = '';
$pageTitle = "Order Details";

$orderStatuses = ['Pending', 'Processing', 'Shipped', 'Delivered', 'Cancelled'];
$stockDecreaseStatus = 'Shipped'; // Status upon which stock is decreased

$orderDetails = null;
$orderItems = [];
$order_id_from_url = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT);

$currentPage = "adminOrders.php"; // For highlighting parent link in adminNav
// $admin_username for adminNav.php usually comes from $_SESSION['username'] inside adminNav.php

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
    error_log("Admin Order Details Page DB Connection Error: " . $e->getMessage());
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
         send_json_response(false, 'Database connection error.', 500);
    }
    $pdo = null;
}

// ======================================================
// --- PROCESS AJAX SINGLE ORDER STATUS UPDATE ---
// ======================================================
if ($pdo && empty($dbError) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_single_order_status') {
    // Admin auth already checked for page access, double-check for AJAX action
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type_id']) || (int)$_SESSION['user_type_id'] !== $adminTypeId) {
         send_json_response(false, 'Admin privileges required for this action.', 403);
    }

    $orderId = filter_input(INPUT_POST, 'OrderID', FILTER_VALIDATE_INT);
    $newStatus = $_POST['new_status'] ?? null;

    if (!$orderId) { send_json_response(false, 'Invalid Order ID in request data.', 400); }
    if (empty($newStatus) || !in_array($newStatus, $orderStatuses)) { send_json_response(false, 'Invalid Order Status selected.', 400); }

    try {
        $stmtGetCurrentStatus = $pdo->prepare("SELECT OrderStatus FROM Orders WHERE OrderID = ?");
        $stmtGetCurrentStatus->execute([$orderId]);
        $currentOrder = $stmtGetCurrentStatus->fetch();

        if (!$currentOrder) { send_json_response(false, "Order #{$orderId} not found for status update.", 404); }
        $currentStatus = $currentOrder['OrderStatus'];

        $shouldDecreaseStock = ($newStatus === $stockDecreaseStatus && $currentStatus !== $stockDecreaseStatus && $currentStatus !== 'Delivered' && $currentStatus !== 'Cancelled');

        $pdo->beginTransaction();

        if ($shouldDecreaseStock) {
            $stmtItems = $pdo->prepare("SELECT ProductID, Quantity FROM OrderItems WHERE OrderID = ?");
            $stmtItems->execute([$orderId]);
            $orderItemsForStock = $stmtItems->fetchAll();

            $stmtUpdateStock = $pdo->prepare("UPDATE ProductTable SET StockQuantity = GREATEST(0, StockQuantity - :quantity) WHERE Product_ID = :productId AND StockQuantity >= :quantity");
            foreach ($orderItemsForStock as $item) {
                $quantityToDecrease = $item['Quantity'] ?? 0;
                $productId = $item['ProductID'] ?? null;
                if ($productId && $quantityToDecrease > 0) {
                    $stmtUpdateStock->execute([':quantity' => $quantityToDecrease, ':productId' => $productId]);
                    if ($stmtUpdateStock->rowCount() == 0) {
                        throw new Exception("Could not decrease stock sufficiently for Product ID {$productId}. Status not updated.");
                    }
                }
            }
        }

        $logDesc = "Admin (ID: {$_SESSION['user_id']}) updated status for Order #" . $orderId . " to '" . htmlspecialchars($newStatus) . "'";
        $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'Order Status Update', ?, 'Order', ?)");
        $logStmt->execute([$_SESSION['user_id'], $orderId, $logDesc]);

        $sqlUpdateStatus = "UPDATE Orders SET OrderStatus = :newStatus WHERE OrderID = :orderId";
        $stmtUpdateStatus = $pdo->prepare($sqlUpdateStatus);
        $stmtUpdateStatus->execute([':newStatus' => $newStatus, ':orderId' => $orderId]);
        $updatedCount = $stmtUpdateStatus->rowCount();

        $pdo->commit();

        $successMsg = "Order #$orderId status updated to '$newStatus'.";
        if ($shouldDecreaseStock && $updatedCount > 0) { $successMsg .= " Stock levels adjusted."; } // Add stock info if status actually changed

        if ($updatedCount > 0 || ($shouldDecreaseStock && !empty($orderItemsForStock)) ) { // Success if status changed OR if stock was adjusted
            $_SESSION['flash_message'] = $successMsg;
            send_json_response(true, $successMsg, 200);
        } elseif ($currentStatus === $newStatus) {
             send_json_response(true, "Order #$orderId status already set to '$newStatus'. No change made.", 200);
        } else {
             send_json_response(false, "Order #$orderId status not updated. Current status may already be '$newStatus' or order not found.", 404);
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $errorMessage = 'Error updating order: ' . $e->getMessage();
        error_log("AJAX Order Status Update Error (OrderID: $orderId): " . $e->getMessage());
        send_json_response(false, $errorMessage, 500);
    }
}

// ==============================================
// --- REGULAR PAGE LOAD DATA FETCHING ---
// ==============================================
if ($pdo && empty($dbError)) {
    if (!$order_id_from_url) {
        $dbError = "No Order ID specified in the URL.";
        $orderDetails = null;
    } else {
        try {
            $sqlOrder = "
                SELECT o.*, u.Username, u.Email as UserEmail, u.Contact_number as UserContact,
                       CONCAT(u.First_name, ' ', u.Last_name) AS CustomerName
                FROM Orders o
                LEFT JOIN Users u ON o.UserID = u.UserID
                WHERE o.OrderID = :order_id
                LIMIT 1";
            $stmtOrder = $pdo->prepare($sqlOrder);
            $stmtOrder->execute([':order_id' => $order_id_from_url]);
            $orderDetails = $stmtOrder->fetch();

            if ($orderDetails) {
                $pageTitle = "Order Details #" . htmlspecialchars($orderDetails['OrderID']);

                $sqlItems = "
                    SELECT oi.OrderItemID, oi.Quantity, oi.PricePerItem, oi.LineTotal,
                           pt.Product_name, pt.Product_ID
                    FROM OrderItems oi
                    LEFT JOIN ProductTable pt ON oi.ProductID = pt.Product_ID
                    WHERE oi.OrderID = :order_id
                    ORDER BY pt.Product_name ASC";
                $stmtItems = $pdo->prepare($sqlItems);
                $stmtItems->execute([':order_id' => $order_id_from_url]);
                $orderItems = $stmtItems->fetchAll();
            } else {
                $dbError = "Order with ID #" . htmlspecialchars($order_id_from_url) . " not found.";
                $orderDetails = null;
            }
        } catch (PDOException $e) {
            $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching order details: " . $e->getMessage();
            error_log("Admin Order Details DB Fetch Error (Order ID: $order_id_from_url): " . $e->getMessage());
            $orderDetails = null; $orderItems = [];
        }
    }
} else if (!$pdo && empty($dbError)) { // If $pdo is null but $dbError not set by initial try-catch
    $dbError = "Database connection is not available. Cannot load order details.";
}


$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);

require 'adminNav.php';
?>
    <style>
        /* Base Admin Layout Styles should be in a shared admin CSS file */
        .order-details-card { background-color: #fff; padding: 25px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 1.5rem; border: 1px solid #dee2e6;}
        .detail-label { font-weight: bold; color: #555; display: inline-block; min-width: 140px; margin-bottom: 0.6rem;}
        .detail-value { display: inline-block; margin-bottom: 0.6rem; word-break: break-word;}
        .address-block { margin-top: 1.5rem; padding-top: 1.5rem; border-top: 1px solid #eee; }
        .items-table th, .items-table td { vertical-align: middle; font-size: 0.95em; }
        .items-table thead th { background-color: #e9ecef; color: #333; border-bottom-width: 2px; }
        .status-select { min-width: 150px; max-width: 200px; display: inline-block; height: auto; padding: .375rem .75rem; font-size: 0.9rem; } /* Adjusted size */
        .status-spinner { vertical-align: middle; margin-left: 8px; width: 1.2rem; height: 1.2rem; } /* Slightly larger */
        .status-pending { color: #ffc107 !important; font-weight: bold; } /* Bootstrap warning */
        .status-processing { color: #0dcaf0 !important; font-weight: bold; } /* Bootstrap info */
        .status-shipped { color: #0d6efd !important; font-weight: bold; } /* Bootstrap primary */
        .status-delivered { color: #198754 !important; font-weight: bold; } /* Bootstrap success */
        .status-cancelled { color: #dc3545 !important; font-weight: bold; } /* Bootstrap danger */
        .status-unknown { color: #6c757d !important; font-style: italic; } /* Bootstrap secondary */
        .breadcrumb { background-color: #e9ecef; padding: 0.75rem 1rem; font-size: 0.9rem; border-radius: .25rem;}
        .breadcrumb-item a { text-decoration: none; }
        .breadcrumb-item.active { color: #6c757d; }
    </style>
</head> <body> <div class="main">
    <nav aria-label="breadcrumb">
      <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="adminHome.php"><i class="bi bi-house-fill"></i> Dashboard</a></li>
        <li class="breadcrumb-item"><a href="adminOrders.php">Manage Orders</a></li>
        <li class="breadcrumb-item active" aria-current="page"><?= htmlspecialchars($pageTitle) ?></li>
      </ol>
    </nav>

    <div id="messageArea" class="container-fluid" style="max-width: 1200px; margin: 0 auto 20px auto;"> <?php if (!empty($dbError) && !$pdo): ?>
            <div class='alert alert-danger fw-bold' role='alert'><i class="bi bi-exclamation-octagon-fill"></i> Database Connection Error: <?= nl2br(htmlspecialchars($dbError)) ?><br>Order details cannot be displayed.</div>
        <?php elseif (!empty($dbError)): ?>
            <div class='alert alert-warning' role='alert'><?= nl2br(htmlspecialchars($dbError)) ?></div>
        <?php endif; ?>
        <?php if (!empty($flashMessage)): ?>
            <div class='alert alert-success alert-dismissible fade show status-update-alert' role='alert'>
                <?= htmlspecialchars($flashMessage) ?>
                <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
            </div>
        <?php endif; ?>
        <?php if (!empty($flashError)): ?>
            <div class='alert alert-danger alert-dismissible fade show status-update-alert' role='alert'>
                 <?= htmlspecialchars($flashError) ?>
                 <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
             </div>
         <?php endif; ?>
    </div>

    <?php if ($orderDetails && !$dbError): ?>
        <div class="order-details-card">
            <h2 class="text-center border-bottom pb-2 mb-4">Order #<?= htmlspecialchars($orderDetails['OrderID']) ?> Details</h2>

            <div class="row mb-3 gy-3">
                <div class="col-lg-6">
                    <h5><i class="bi bi-receipt-cutoff"></i> Order Information</h5>
                    <p><span class="detail-label">Order ID:</span> <span class="detail-value fw-bold"><?= htmlspecialchars($orderDetails['OrderID']) ?></span></p>
                    <p><span class="detail-label">Date Placed:</span> <span class="detail-value"><?= htmlspecialchars(date('M d, Y, h:i A', strtotime($orderDetails['OrderDate']))) ?></span></p>
                    <p><span class="detail-label">Payment Method:</span> <span class="detail-value"><?= htmlspecialchars($orderDetails['PaymentMethod'] ?? 'N/A') ?></span></p>
                    <p><span class="detail-label">Payment Status:</span> <span class="detail-value fw-bold <?= strtolower(htmlspecialchars($orderDetails['PaymentStatus'] ?? 'unknown')) === 'paid' ? 'text-success' : 'text-warning' ?>"><?= htmlspecialchars($orderDetails['PaymentStatus'] ?? 'N/A') ?></span></p>
                    <p><span class="detail-label">Transaction ID:</span> <span class="detail-value"><?= htmlspecialchars($orderDetails['TransactionID'] ?? 'N/A') ?></span></p>
                    <p class="mb-lg-0"><span class="detail-label">Total Amount:</span> <span class="detail-value fs-5 fw-bold text-success">₱<?= number_format($orderDetails['TotalAmount'], 2) ?></span></p>

                    <div class="mt-3 mt-lg-0">
                        <label for="status-select-<?= $orderDetails['OrderID'] ?>" class="detail-label d-block mb-1">Current Status:</label>
                        <div class="d-inline-flex align-items-center">
                            <select id="status-select-<?= $orderDetails['OrderID'] ?>" class="form-select form-select-md status-select" data-order-id="<?= htmlspecialchars($orderDetails['OrderID']) ?>" onchange="updateSingleOrderStatus(this)">
                                 <?php foreach ($orderStatuses as $status): ?>
                                     <option value="<?= htmlspecialchars($status) ?>" <?= ($orderDetails['OrderStatus'] == $status) ? 'selected' : '' ?>><?= htmlspecialchars($status) ?></option>
                                 <?php endforeach; ?>
                             </select>
                             <span class="spinner-border spinner-border-sm status-spinner ms-2" role="status" aria-hidden="true" style="display: none;"></span>
                         </div>
                     </div>
                      <?php if(!empty($orderDetails['Notes'])): ?>
                         <p class="mt-3"><span class="detail-label">Order Notes (from customer):</span></p>
                         <div class="detail-value bg-light p-2 rounded border" style="display: block; white-space: pre-wrap;"><?= nl2br(htmlspecialchars($orderDetails['Notes'])) ?></div>
                      <?php endif; ?>
                </div>

                <div class="col-lg-6">
                     <h5><i class="bi bi-person-badge"></i> Customer Information</h5>
                     <p><span class="detail-label">Customer Name:</span> <span class="detail-value"><?= !empty(trim($orderDetails['CustomerName'])) ? htmlspecialchars(trim($orderDetails['CustomerName'])) : 'N/A (Guest or Profile Incomplete)' ?></span></p>
                     <p><span class="detail-label">Username:</span> <span class="detail-value"><?= !empty($orderDetails['Username']) ? '@' . htmlspecialchars($orderDetails['Username']) : 'N/A' ?></span></p>
                     <p><span class="detail-label">User ID:</span> <span class="detail-value"><?= htmlspecialchars($orderDetails['UserID']) ?></span></p>
                     <p><span class="detail-label">Registered Email:</span> <span class="detail-value"><?= !empty($orderDetails['UserEmail']) ? htmlspecialchars($orderDetails['UserEmail']) : 'N/A' ?></span></p>
                     <p><span class="detail-label">Registered Contact:</span> <span class="detail-value"><?= !empty($orderDetails['UserContact']) ? htmlspecialchars($orderDetails['UserContact']) : 'N/A' ?></span></p>

                     <div class="address-block">
                        <h5 class="mb-3"><i class="bi bi-geo-alt-fill"></i> Shipping Address</h5>
                        <?php
                            $ship_address_parts = array_filter([
                                $orderDetails['ShipStreetAddress'], $orderDetails['ShipBarangay'],
                                $orderDetails['ShipCity'], $orderDetails['ShipProvince'], $orderDetails['ShipZipCode']
                             ]);
                        ?>
                        <p class="mb-1"><strong>Recipient:</strong> <?= htmlspecialchars($orderDetails['ShipName']) ?></p>
                        <?php if (!empty($ship_address_parts)): ?>
                            <p class="mb-1"><?= htmlspecialchars($orderDetails['ShipStreetAddress']) ?></p>
                            <p class="mb-1">
                                <?= htmlspecialchars($orderDetails['ShipBarangay']) ?>,
                                <?= htmlspecialchars($orderDetails['ShipCity']) ?>
                            </p>
                             <p class="mb-0">
                                <?= htmlspecialchars($orderDetails['ShipProvince']) ?>,
                                <?= htmlspecialchars($orderDetails['ShipZipCode']) ?>
                            </p>
                        <?php else: ?>
                             <p class="text-muted fst-italic">Shipping address details not provided or incomplete.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <hr>
            <h4 class="mt-4 mb-3"><i class="bi bi-box-seam"></i> Order Items</h4>
            <div class="table-responsive">
                <table class="table items-table table-bordered table-hover">
                    <thead class="table-light">
                        <tr>
                            <th>Product ID</th>
                            <th>Product Name</th>
                            <th class="text-center">Quantity</th>
                            <th class="text-end">Price Paid (per item)</th>
                            <th class="text-end">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($orderItems)): ?>
                            <?php foreach($orderItems as $item):
                                $subtotal = $item['LineTotal'] ?? (($item['Quantity'] ?? 0) * ($item['PricePerItem'] ?? 0));
                            ?>
                            <tr>
                                <td><?= htmlspecialchars($item['Product_ID'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($item['Product_name'] ?? 'N/A') ?></td>
                                <td class="text-center"><?= htmlspecialchars($item['Quantity'] ?? 0) ?></td>
                                <td class="text-end">₱<?= number_format((float)($item['PricePerItem'] ?? 0), 2) ?></td>
                                <td class="text-end fw-semibold">₱<?= number_format((float)$subtotal, 2) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                             <tr><td colspan="5" class="text-center text-muted fst-italic p-3">No items found for this order record. This might indicate an issue.</td></tr>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr class="table-secondary fw-bold fs-5">
                            <td colspan="4" class="text-end align-middle">Grand Total:</td>
                            <td class="text-end align-middle">₱<?= number_format((float)($orderDetails['TotalAmount'] ?? 0), 2) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <div class="text-center mt-4 pt-3 border-top">
                <a href="adminOrders.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left-circle"></i> Back to Orders List</a>
            </div>
        </div>
    <?php elseif(empty($dbError) && $order_id_from_url): // Order ID was valid but order wasn't found ?>
         <div class='alert alert-warning text-center' role='alert'>
             Order #<?= htmlspecialchars($order_id_from_url) ?> could not be found.
             <br><a href="adminOrders.php" class="btn btn-sm btn-secondary mt-2">Back to Orders List</a>
         </div>
    <?php elseif(empty($dbError) && !$order_id_from_url): // No order ID provided in URL ?>
         <div class='alert alert-info text-center' role='alert'>
             No Order ID was specified. Please select an order from the list.
             <br><a href="adminOrders.php" class="btn btn-sm btn-secondary mt-2">Go to Orders List</a>
         </div>
    <?php endif; ?>

</div> <?php require 'adminFooter.php'; // Assumes this closes body and html tags ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<?php /* DataTables JS not strictly needed for this details page, but harmless if included by adminFooter
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.bootstrap5.js"></script>
*/ ?>

<script>
    function updateSingleOrderStatus(selectElement) {
        const select = $(selectElement);
        const orderId = select.data('order-id');
        const newStatus = select.val();
        const originalStatusValue = select.find('option').filter(function() { return this.defaultSelected; }).val() || select.find('option:selected').text();
        const spinner = select.siblings('.status-spinner');

        if (!newStatus || newStatus === originalStatusValue) { return; }

        const stockDecreaseStatusJS = '<?= $stockDecreaseStatus // PHP var to JS ?>'; // Get status from PHP
        let confirmationMsg = `Are you sure you want to update Order #${orderId} status to "${newStatus}"?`;
        if (newStatus === stockDecreaseStatusJS && originalStatusValue !== stockDecreaseStatusJS && originalStatusValue !== 'Delivered' && originalStatusValue !== 'Cancelled') {
            confirmationMsg += ' This action may adjust stock levels.';
        }

        if (!confirm(confirmationMsg)) {
             select.val(originalStatusValue);
             return;
        }

        select.prop('disabled', true);
        spinner.show();
        $('#messageArea .status-update-alert').remove(); // Clear previous AJAX alerts

        const formData = new FormData();
        formData.append('action', 'update_single_order_status');
        formData.append('OrderID', orderId);
        formData.append('new_status', newStatus);

        fetch(`adminOrderDetails.php?order_id=${orderId}`, { // POST to current page
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(response => {
             if (response.status === 401 || response.status === 403) {
                 return response.json().then(data => { throw new Error(data.message || `Authorization error (${response.status})`); });
             }
             if (!response.ok) {
                return response.text().then(text => { throw new Error(text || `Server error (${response.status})`) });
            }
            const contentType = response.headers.get("content-type");
             if (contentType && contentType.indexOf("application/json") !== -1) { return response.json(); }
             else {
                return response.text().then(text => {throw new Error("Received non-JSON response from server: " + text.substring(0,200))});
             }
        })
        .then(data => {
            if (data.success) {
                // Session flash message is set by PHP, page reload will show it.
                window.location.reload();
            } else {
                throw new Error(data.message || 'Update failed on server.');
            }
        })
        .catch(error => {
            console.error('Single Order Status Update Error:', error);
            let friendlyError = `Update failed for Order #${orderId}: ${error.message}`;
            $('#messageArea').prepend(`<div class='alert alert-danger alert-dismissible fade show status-update-alert'>${friendlyError}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
            select.val(originalStatusValue); // Revert dropdown
        })
        .finally(() => {
            select.prop('disabled', false); // Always re-enable select unless page reloads
            spinner.hide();
            setTimeout(() => {
                $('#messageArea .status-update-alert').fadeOut('slow', function(){ $(this).remove(); });
            }, 7000);
        });
    }

    $(document).ready(function() {
        // Auto-hide initial page load flash messages (not ones from AJAX)
        setTimeout(function() {
            $('#messageArea .alert:not(.status-update-alert)').fadeOut('slow', function() { $(this).remove(); });
        }, 5000);
    });
</script>

<?php
// Assumed to be in adminFooter.php:
// </body>
// </html>
if ($pdo) { $pdo = null; }
?>