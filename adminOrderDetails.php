<?php
// adminOrderDetails.php - View Order Details (Auto-updates PaymentStatus to 'Paid' if Delivered)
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
        if (isset($_SESSION['user_id'])) {
            $_SESSION['redirect_message'] = "Access denied. You do not have permission to access this administrative page.";
            $_SESSION['redirect_message_type'] = 'danger';
        } else {
            $_SESSION['redirect_message'] = "Please log in as an administrator to access this page.";
            $_SESSION['redirect_message_type'] = 'warning';
        }
        header("Location: signIn.php");
        exit();
    }
}
// --- If execution continues, user IS an authenticated Admin ---
// =============================================

// --- Configuration & DB Connection ---
$host = "localhost";
$db_username = "root"; // Use your actual DB username
$db_password = "";     // Use your actual DB password
$database = "ABC_DB";
$pdo = null;
$dbError = '';
$pageTitle = "Order Details";

$orderDetails = null;
$orderItems = [];
$order_id_from_url = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT);

$currentPage = "adminOrders.php";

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
    $pdo = null;
}

// ==============================================
// --- REGULAR PAGE LOAD DATA FETCHING ---
// ==============================================
if ($pdo && empty($dbError)) {
    if (!$order_id_from_url) {
        $dbError = "No Order ID specified in the URL.";
        $orderDetails = null;
        $pageTitle = "Invalid Order Request";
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

                // --- Automatically update PaymentStatus to 'Paid' if OrderStatus is 'Delivered' ---
                if ($orderDetails['OrderStatus'] === 'Delivered' && $orderDetails['PaymentStatus'] !== 'Paid') {
                    try {
                        $pdo->beginTransaction(); // Start transaction for this specific update

                        $updatePaymentSql = "UPDATE Orders SET PaymentStatus = 'Paid' WHERE OrderID = :order_id AND PaymentStatus != 'Paid'";
                        $stmtUpdatePayment = $pdo->prepare($updatePaymentSql);
                        $stmtUpdatePayment->execute([':order_id' => $orderDetails['OrderID']]);

                        if ($stmtUpdatePayment->rowCount() > 0) {
                            $orderDetails['PaymentStatus'] = 'Paid'; // Update for current display

                            // Log this system action
                            $logDesc = "System automatically updated PaymentStatus to 'Paid' for Order #{$orderDetails['OrderID']} because OrderStatus is 'Delivered'.";
                            $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, ?, ?, ?, ?)");
                            // Use a system user ID or the current admin's ID if appropriate for "system" actions triggered by a user session
                            $systemOrAdminUserId = $_SESSION['user_id']; // Admin whose action of viewing triggered this
                            $logStmt->execute([$systemOrAdminUserId, 'System Payment Update', $orderDetails['OrderID'], 'Order', $logDesc]);
                            
                            $pdo->commit(); // Commit transaction
                            
                            // Set a flash message for the admin AFTER commit
                            $_SESSION['flash_message'] = "Order #" . $orderDetails['OrderID'] . " is 'Delivered'. Payment status automatically updated to 'Paid'.";
                        } else {
                            $pdo->rollBack(); // No change needed or update failed, rollback
                        }
                    } catch (PDOException $e) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        error_log("Error auto-updating PaymentStatus for OrderID {$orderDetails['OrderID']}: " . $e->getMessage());
                        $_SESSION['flash_error'] = "Notice: Could not automatically update payment status for order #" . $orderDetails['OrderID'] . ". Error: " . $e->getMessage();
                    }
                }
                // --- End of automatic PaymentStatus update ---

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
                $pageTitle = "Order Not Found";
                $orderDetails = null;
            }
        } catch (PDOException $e) {
            $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching order details: " . $e->getMessage();
            error_log("Admin Order Details DB Fetch Error (Order ID: $order_id_from_url): " . $e->getMessage());
            $pageTitle = "Error Fetching Order";
            $orderDetails = null; $orderItems = [];
        }
    }
} else if (!$pdo && empty($dbError)) {
    $dbError = "Database connection is not available. Cannot load order details.";
    $pageTitle = "Database Error";
}


$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);

require 'adminNav.php';
?>
    <style>
        /* Base Admin Layout Styles should be in a shared admin CSS file */
        body { padding-top: 60px; background-color: #f8f9fa; }
        .main { margin-left: 190px; padding: 20px 30px; width: calc(100% - 190px); flex-grow: 1; transition: margin-left 0.3s ease, width 0.3s ease; }
        .order-details-card { background-color: #fff; padding: 25px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 1.5rem; border: 1px solid #dee2e6;}
        .detail-label { font-weight: bold; color: #555; display: inline-block; min-width: 140px; margin-bottom: 0.6rem;}
        .detail-value { display: inline-block; margin-bottom: 0.6rem; word-break: break-word;}
        .address-block { margin-top: 1.5rem; padding-top: 1.5rem; border-top: 1px solid #eee; }
        .items-table th, .items-table td { vertical-align: middle; font-size: 0.95em; }
        .items-table thead th { background-color: #e9ecef; color: #333; border-bottom-width: 2px; }
        /* Status display classes */
        .status-pending { color: #ffc107 !important; font-weight: bold; }
        .status-processing { color: #0dcaf0 !important; font-weight: bold; }
        .status-shipped { color: #0d6efd !important; font-weight: bold; }
        .status-delivered { color: #198754 !important; font-weight: bold; }
        .status-cancelled { color: #dc3545 !important; font-weight: bold; }
        .status-unknown { color: #6c757d !important; font-style: italic; }
        .breadcrumb { background-color: #e9ecef; padding: 0.75rem 1rem; font-size: 0.9rem; border-radius: .25rem;}
        .breadcrumb-item a { text-decoration: none; }
        .breadcrumb-item.active { color: #6c757d; }
        .alert { margin-bottom: 20px; }

        @media (max-width: 992px) { .main { margin-left: 60px; width: calc(100% - 60px); padding: 20px; } }
        @media (max-width: 768px) { .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; } }
    </style>
</head> <body> <div class="main">
    <nav aria-label="breadcrumb">
      <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="adminHome.php"><i class="bi bi-house-fill"></i> Dashboard</a></li>
        <li class="breadcrumb-item"><a href="adminOrders.php">Manage Orders</a></li>
        <li class="breadcrumb-item active" aria-current="page"><?= htmlspecialchars($pageTitle) ?></li>
      </ol>
    </nav>

    <div id="messageArea" class="container-fluid" style="max-width: 1200px; margin: 0 auto 20px auto;">
        <?php if (!empty($dbError) && !$pdo && $pageTitle !== "Invalid Order Request" && $pageTitle !== "Order Not Found"): // Show main DB connection error if $pdo is null and no specific error already set for order fetching ?>
            <div class='alert alert-danger fw-bold' role='alert'><i class="bi bi-exclamation-octagon-fill"></i> Database Connection Error: <?= nl2br(htmlspecialchars($dbError)) ?><br>Order details cannot be displayed.</div>
        <?php elseif (!empty($dbError)): // Show other DB or order fetching errors ?>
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

    <?php if ($orderDetails && empty($dbError)): // Check $dbError again to ensure order-specific fetch errors are not overriding $orderDetails existence ?>
        <div class="order-details-card">
            <h2 class="text-center border-bottom pb-2 mb-4">Order #<?= htmlspecialchars($orderDetails['OrderID']) ?> Details</h2>

            <div class="row mb-3 gy-3">
                <div class="col-lg-6">
                    <h5><i class="bi bi-receipt-cutoff"></i> Order Information</h5>
                    <p><span class="detail-label">Order ID:</span> <span class="detail-value fw-bold"><?= htmlspecialchars($orderDetails['OrderID']) ?></span></p>
                    <p><span class="detail-label">Date Placed:</span> <span class="detail-value"><?= htmlspecialchars(date('M d, Y, h:i A', strtotime($orderDetails['OrderDate']))) ?></span></p>
                    
                    <div class="mt-3">
                        <span class="detail-label">Current Status:</span>
                        <?php
                            $currentOrderStatus = $orderDetails['OrderStatus'] ?? 'N/A';
                            $statusDisplayClasses = [
                                'pending'    => 'status-pending',
                                'processing' => 'status-processing',
                                'shipped'    => 'status-shipped',
                                'delivered'  => 'status-delivered',
                                'cancelled'  => 'status-cancelled',
                            ];
                            $statusClass = $statusDisplayClasses[strtolower($currentOrderStatus)] ?? 'status-unknown';
                        ?>
                        <span class="detail-value <?= htmlspecialchars($statusClass) ?> ps-2 pe-2" style="font-size: 0.95rem; border-radius: .25rem; padding-top: .25rem; padding-bottom: .25rem; display: inline-block;">
                            <?= htmlspecialchars($currentOrderStatus) ?>
                        </span>
                    </div>

                    <p><span class="detail-label">Payment Method:</span> <span class="detail-value"><?= htmlspecialchars($orderDetails['PaymentMethod'] ?? 'N/A') ?></span></p>
                    <p><span class="detail-label">Payment Status:</span> <span class="detail-value fw-bold <?= strtolower(htmlspecialchars($orderDetails['PaymentStatus'] ?? 'unknown')) === 'paid' ? 'text-success' : 'text-warning' ?>"><?= htmlspecialchars($orderDetails['PaymentStatus'] ?? 'N/A') ?></span></p>
                    <p><span class="detail-label">Transaction ID:</span> <span class="detail-value"><?= htmlspecialchars($orderDetails['TransactionID'] ?? 'N/A') ?></span></p>
                    <p class="mb-lg-0"><span class="detail-label">Total Amount:</span> <span class="detail-value fs-5 fw-bold text-success">₱<?= number_format($orderDetails['TotalAmount'], 2) ?></span></p>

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
    <?php elseif(empty($dbError) && $order_id_from_url && !$orderDetails): // Case: Order ID in URL, no DB connection error, but order not found
         ?>
         <div class='alert alert-warning text-center' role='alert'>
             Order #<?= htmlspecialchars($order_id_from_url) ?> could not be found.
             <br><a href="adminOrders.php" class="btn btn-sm btn-secondary mt-2">Back to Orders List</a>
         </div>
    <?php elseif(empty($dbError) && !$order_id_from_url): // Case: No Order ID in URL, no DB connection error
         ?>
         <div class='alert alert-info text-center' role='alert'>
             No Order ID was specified. Please select an order from the list.
             <br><a href="adminOrders.php" class="btn btn-sm btn-secondary mt-2">Go to Orders List</a>
         </div>
    <?php endif; ?>

</div> <?php require 'adminFooter.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

<script>
    $(document).ready(function() {
        // Auto-hide initial page load flash messages (both success and error types)
        setTimeout(function() {
            $('#messageArea .alert-dismissible').fadeOut('slow', function() { $(this).remove(); });
        }, 7000);
    });
</script>

<?php
if ($pdo) { $pdo = null; }
?>