<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL); // Uncomment during development if needed
// ini_set('display_errors', 1); // Uncomment during development if needed
// ***************************************************************

session_start();

// 1. Check Admin Authentication & Authorization
// =============================================
$isAdmin = false;
$adminTypeId = 1; // Define the Admin UserTypeID (matches INSERT statements)

// Check if user is logged in and if their type ID is set in the session
if (isset($_SESSION['user_id']) && isset($_SESSION['user_type_id'])) {
    // Check if the user type ID matches the Admin type ID
    if ($_SESSION['user_type_id'] == $adminTypeId) {
        $isAdmin = true; // User is logged in and is an admin
    }
}

// If the user is NOT an admin, handle accordingly
if (!$isAdmin) {
    // For AJAX requests, send JSON error (Forbidden)
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        http_response_code(403); // 403 Forbidden is appropriate
        header('Content-Type: application/json');
        $message = isset($_SESSION['user_id']) ? 'Access denied. Admin privileges required.' : 'Authentication required.';
        echo json_encode(['success' => false, 'message' => $message]);
        exit;
    } else {
        // Standard browser request
        if (isset($_SESSION['user_id'])) {
            // User is logged in, but NOT an admin
             die("<!DOCTYPE html><html><head><title>Access Denied</title><link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' rel='stylesheet'></head><body class='p-5'><div class='alert alert-danger'><h2>Access Denied</h2><p>You do not have permission to access this administrative page.</p><a href='page1.php' class='btn btn-primary'>Go to Homepage</a></div></body></html>"); // Change page1.php if needed
        } else {
            // User is not logged in at all
            header("Location: signIn.php");
            exit();
        }
    }
}
// --- If execution continues past this point, the user IS an authenticated Admin ---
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
$database = "ABC_DB"; // Ensure matches DB name
$pdo = null;
$dbError = '';
$pageTitle = "Order Details"; // Default Title

// --- Define statuses ---
$orderStatuses = ['Pending', 'Processing', 'Shipped', 'Delivered', 'Cancelled'];
$stockDecreaseStatus = 'Shipped';

// Initialize data arrays
$orderDetails = null;
$orderItems = [];

// --- Get Order ID from URL ---
$order_id_from_url = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT);

// --- Define Admin Links for Sidenav ---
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
$currentPage = "adminOrders.php"; // Highlight the parent link 'Orders'
$admin_username = htmlspecialchars($_SESSION['username'] ?? 'Admin', ENT_QUOTES, 'UTF-8'); // Use username from session


// --- Connect to Database ---
try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [ PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false ]);
} catch (PDOException $e) {
    $dbError = "Database Connection failed: " . $e->getMessage();
    error_log("Admin Order Details Page DB Error: " . $e->getMessage());
    // If AJAX request, send error (though connection should happen before AJAX)
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
         send_json_response(false, 'Database connection error.', 500);
    }
    // Allow regular page load but show error
}

// ======================================================
// --- PROCESS AJAX **SINGLE ORDER** STATUS UPDATE ---
// ======================================================
// This block allows updating status directly from the details page
if ($pdo && !$dbError && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_single_order_status') {
    // Authentication check already performed at the top
    header('Content-Type: application/json');
    $response = ['success' => false, 'message' => 'An unknown error occurred.'];

    // Double-check admin status for AJAX specifically
     if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type_id']) || $_SESSION['user_type_id'] != $adminTypeId) {
         send_json_response(false, 'Admin privileges required.', 403);
     }

    $orderId = filter_input(INPUT_POST, 'OrderID', FILTER_VALIDATE_INT); // OrderID from POST data
    $newStatus = $_POST['new_status'] ?? null;

    // Use $order_id_from_url for context if $orderId from POST is missing/invalid? Or just fail. Let's fail.
    if (!$orderId) {
        send_json_response(false, 'Invalid Order ID in request data.', 400);
    }
    if (empty($newStatus) || !in_array($newStatus, $orderStatuses)) {
        send_json_response(false, 'Invalid Order Status selected.', 400);
    }

    // Get current status before update to check stock logic
    $stmtGetCurrentStatus = $pdo->prepare("SELECT OrderStatus FROM Orders WHERE OrderID = ?");
    $stmtGetCurrentStatus->execute([$orderId]);
    $currentOrder = $stmtGetCurrentStatus->fetch();

    // Check if order exists before proceeding
    if (!$currentOrder) {
         send_json_response(false, "Order #{$orderId} not found for status update.", 404);
    }
    $currentStatus = $currentOrder['OrderStatus'];


    // Determine if stock should be decreased
    $shouldDecreaseStock = ($newStatus === $stockDecreaseStatus && $currentStatus !== $stockDecreaseStatus && $currentStatus !== 'Delivered' && $currentStatus !== 'Cancelled');

    $pdo->beginTransaction();
    try {
        // Decrease stock if applicable
        if ($shouldDecreaseStock) {
            $stmtItems = $pdo->prepare("SELECT ProductID, Quantity FROM OrderItems WHERE OrderID = ?");
            $stmtItems->execute([$orderId]);
            $orderItemsForStock = $stmtItems->fetchAll();

            if (empty($orderItemsForStock)) {
                error_log("Warning: Order #$orderId has no items to decrease stock for during status update.");
            }

            // *** UPDATED: Use StockQuantity column name ***
            $stmtUpdateStock = $pdo->prepare("UPDATE ProductTable SET StockQuantity = GREATEST(0, StockQuantity - :quantity) WHERE Product_ID = :productId AND StockQuantity >= :quantity");
            foreach ($orderItemsForStock as $item) {
                $quantityToDecrease = $item['Quantity'] ?? 0;
                $productId = $item['ProductID'] ?? null;

                if ($productId && $quantityToDecrease > 0) {
                    $stmtUpdateStock->execute([':quantity' => $quantityToDecrease, ':productId' => $productId]);
                    if ($stmtUpdateStock->rowCount() == 0) {
                        throw new Exception("Could not decrease stock sufficiently for Product ID {$productId}. Order status not updated.");
                    }
                }
            }
        } // End stock decrease logic

        // *** UPDATED: Log admin activity using UserID column and $_SESSION['user_id'] ***
        $logDesc = "Admin (ID: {$_SESSION['user_id']}) updated status for Order #" . $orderId . " to '" . htmlspecialchars($newStatus) . "'";
        $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'Order Status Update', ?, 'Order', ?)");
        $logStmt->execute([$_SESSION['user_id'], $orderId, $logDesc]);

        // Update the Order status itself
        $sqlUpdateStatus = "UPDATE Orders SET OrderStatus = :newStatus WHERE OrderID = :orderId";
        $stmtUpdateStatus = $pdo->prepare($sqlUpdateStatus);
        $stmtUpdateStatus->execute([':newStatus' => $newStatus, ':orderId' => $orderId]);
        $updatedCount = $stmtUpdateStatus->rowCount();

        $pdo->commit(); // Commit transaction if all steps succeeded

        // Determine success message
        $successMsg = "Order #$orderId status updated to '$newStatus'.";
        if ($shouldDecreaseStock) { $successMsg .= " Stock levels adjusted."; }

        if ($updatedCount > 0 || $shouldDecreaseStock) { // Consider success even if only stock changed
            $_SESSION['flash_message'] = $successMsg; // Set flash message for page reload
            send_json_response(true, $successMsg, 200);
        } else {
             // Status might already be the target status
             send_json_response(true, "Order #$orderId status already set to '$newStatus'.", 200); // Still success
        }
    } catch (Exception $e) { // Catch PDOException or general Exception
        if ($pdo->inTransaction()) { $pdo->rollBack(); } // Ensure rollback
        $errorMessage = 'Error updating order: ' . $e->getMessage();
         if ($e instanceof PDOException) {
             error_log("AJAX Status Update PDO Error (Order ID: $orderId): [" . $e->getCode() . "] " . $e->getMessage());
             $errorMessage = 'Database error during status update.'; // More generic for user
         } else {
             error_log("AJAX Status Update General Error (Order ID: $orderId): " . $e->getMessage());
             $errorMessage = 'An unexpected error occurred during status update.';
         }
        send_json_response(false, $errorMessage, 500);
    }
    // exit; // exit is handled by send_json_response
}


// ==============================================
// --- REGULAR PAGE LOAD DATA FETCHING ---
// ==============================================
if ($pdo && !$dbError) {
    if (!$order_id_from_url) {
        $dbError = "No Order ID specified.";
        $orderDetails = null;
    } else {
        try {
            // *** UPDATED: Fetch Main Order Details joining Users table ***
            $sqlOrder = "
                SELECT o.*, u.Username, u.Email as UserEmail, u.Contact_number as UserContact,
                       CONCAT(u.First_name, ' ', u.Last_name) AS CustomerName
                FROM Orders o
                LEFT JOIN Users u ON o.UserID = u.UserID -- Correct JOIN
                WHERE o.OrderID = :order_id
                LIMIT 1";
            $stmtOrder = $pdo->prepare($sqlOrder);
            $stmtOrder->execute([':order_id' => $order_id_from_url]);
            $orderDetails = $stmtOrder->fetch();

            if ($orderDetails) {
                $pageTitle = "Order Details #" . htmlspecialchars($orderDetails['OrderID']); // Update page title

                // Fetch Order Items joined with Product info
                $sqlItems = "
                    SELECT oi.Quantity, oi.PricePerItem, oi.LineTotal, -- Added LineTotal
                           pt.Product_name, pt.Product_ID
                    FROM OrderItems oi
                    LEFT JOIN ProductTable pt ON oi.ProductID = pt.Product_ID
                    WHERE oi.OrderID = :order_id
                    ORDER BY pt.Product_name ASC"; // Order items alphabetically
                $stmtItems = $pdo->prepare($sqlItems);
                $stmtItems->execute([':order_id' => $order_id_from_url]);
                $orderItems = $stmtItems->fetchAll();
            } else {
                // Order ID was provided but not found in the database
                $dbError = "Order with ID #" . htmlspecialchars($order_id_from_url) . " not found.";
                $orderDetails = null; // Ensure order details are null
            }
        } catch (PDOException $e) {
            $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching order details: " . $e->getMessage();
            error_log("Admin Order Details DB Error (Order ID: $order_id_from_url): " . $e->getMessage());
            $orderDetails = null;
            $orderItems = [];
        }
    }
} else {
    // Handle case where DB connection failed earlier
    $orderDetails = null;
    $orderItems = [];
}

// Prepare flash message from session (potentially set by AJAX redirect)
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?> - Admin ABC|DB</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png"> <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        /* --- Base Admin Layout Styles (Keep consistent) --- */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        html { box-sizing: border-box; }
        *, *:before, *:after { box-sizing: inherit; }
        body { display: flex; flex-direction: column; min-height: 100vh; padding-top: 60px; } /* Padding for fixed header */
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
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; margin-left: 190px; width: calc(100% - 190px); box-sizing: border-box; transition: margin-left 0.3s ease, width 0.3s ease; }
        /* --- Specific Styles --- */
        .order-details-card { background-color: #fff; padding: 25px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 1.5rem; border: 1px solid #dee2e6;}
        .detail-label { font-weight: bold; color: #555; display: inline-block; min-width: 140px; margin-bottom: 0.6rem;}
        .detail-value { display: inline-block; margin-bottom: 0.6rem; word-break: break-word;}
        .address-block { margin-top: 1.5rem; padding-top: 1.5rem; border-top: 1px solid #eee; }
        .items-table th, .items-table td { vertical-align: middle; font-size: 0.95em; }
        .items-table thead th { background-color: #e9ecef; color: #333; border-bottom-width: 2px; }
        .alert { margin-bottom: 20px; }
        .status-select { min-width: 150px; max-width: 180px; display: inline-block; height: calc(1.5em + 0.5rem + 2px); padding: .25rem .5rem; font-size: .875rem; }
        .status-spinner { vertical-align: middle; margin-left: 5px; width: 1rem; height: 1rem; }
        .status-pending { color: #ffc107; font-weight: bold; } .status-processing { color: #0dcaf0; font-weight: bold; } .status-shipped { color: #0d6efd; font-weight: bold; } .status-delivered { color: #198754; font-weight: bold; } .status-cancelled { color: #dc3545; font-weight: bold; } .status-unknown { color: #6c757d; font-style: italic; }
        .breadcrumb-item a { text-decoration: none; }
        .breadcrumb-item.active { color: #6c757d; }

        /* --- Responsive Styles --- */
        @media (max-width: 992px) {
             /* Sidenav collapse styles */
             .sidenav { width: 60px; } .sidenav .logo-container { display: none; } .sidenav a span { display: none; } .sidenav .logout-section span { display: none; }
             .sidenav a { padding: 10px 0; justify-content: center; gap: 0; border-left-width: 0; border-right: 3px solid transparent; transition: background-color 0.2s ease, color 0.2s ease, border-right-color 0.2s ease; }
             .sidenav a:hover { border-left-color: transparent; border-right-color: #555; }
             .sidenav a.active { border-left-color: transparent; border-right-color: #4a90e2; }
             .sidenav .logout-section a { border-right-color: transparent !important; }
             .sidenav .logout-section a:hover { border-right-color: #ffc107 !important; }
             .sidenav a i { margin-right: 0; font-size: 1.5em; }
             /* Main content adjust */
             .main { margin-left: 60px; width: calc(100% - 60px); padding: 20px; }
             footer { margin-left: 60px; width: calc(100% - 60px); }
        }
        @media (max-width: 768px) {
             /* Mobile styles: static header, no sidenav */
             body { padding-top: 0; } header { position: static; height: auto; flex-direction: column; align-items: stretch; } .header-right { margin-top: 10px; width: 100%; justify-content: space-between;}
             .sidenav { display: none; }
             .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; } .main h2 { font-size: 1.6em; }
             footer { margin-left: 0; width: 100%; }
        }
        @media (max-width: 480px) {
             /* Extra small device adjustments */
             .main h2 { font-size: 1.4em; }
             .table th, .table td { font-size: 0.9em; }
             .detail-label { min-width: 100px; } /* Adjust label width */
        }
    </style>
</head>
<body>

<header>
    <div class="header-left">ABC|DB Admin - <?= htmlspecialchars($pageTitle) ?></div>
    <div class="header-right"><span>Logged in as: <?php echo $admin_username; ?></span></div>
</header>

<div class="sidenav">
    <div class="logo-container"><a href="adminHome.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a></div>
    <div class="sidenav-links">
        <?php
        // Sidenav Loop - Highlights 'Orders' link
        if (isset($admin_links) && is_array($admin_links)) {
            foreach ($admin_links as $name => $link) {
                $linkFile = basename($link);
                $isOrdersPage = ($linkFile === 'adminOrders.php');
                $isActive = ($isOrdersPage && ($currentPage === 'adminOrders.php' || $currentPage === 'adminOrderDetails.php')) ? 'active' : (($linkFile === $currentPage) ? 'active' : '');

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

<div class="main">
    <nav aria-label="breadcrumb">
      <ol class="breadcrumb bg-light rounded-3 p-2 ps-3 mb-4">
        <li class="breadcrumb-item"><a href="adminHome.php"><i class="bi bi-house-fill"></i> Dashboard</a></li>
        <li class="breadcrumb-item"><a href="adminOrders.php">Manage Orders</a></li>
        <li class="breadcrumb-item active" aria-current="page"><?= htmlspecialchars($pageTitle) ?></li>
      </ol>
    </nav>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?>
            <div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError) ?></div>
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

    <?php if ($orderDetails && !$dbError): // Display details only if order was found and no major DB error ?>
        <div class="order-details-card">
             <h2 class="text-center border-bottom pb-2 mb-4">Order #<?= htmlspecialchars($orderDetails['OrderID']) ?> Details</h2>

            <div class="row mb-3 gy-3"> <div class="col-lg-6">
                    <h5><i class="bi bi-receipt-cutoff"></i> Order Information</h5>
                    <p><span class="detail-label">Order ID:</span> <span class="detail-value"><?= htmlspecialchars($orderDetails['OrderID']) ?></span></p>
                    <p><span class="detail-label">Date Placed:</span> <span class="detail-value"><?= htmlspecialchars(date('M d, Y, h:i A', strtotime($orderDetails['OrderDate']))) ?></span></p>
                    <p><span class="detail-label">Payment Method:</span> <span class="detail-value"><?= htmlspecialchars($orderDetails['PaymentMethod'] ?? 'N/A') ?></span></p>
                     <p><span class="detail-label">Payment Status:</span> <span class="detail-value"><?= htmlspecialchars($orderDetails['PaymentStatus'] ?? 'N/A') ?></span></p>
                     <p><span class="detail-label">Transaction ID:</span> <span class="detail-value"><?= htmlspecialchars($orderDetails['TransactionID'] ?? 'N/A') ?></span></p>
                    <p class="mb-lg-0"><span class="detail-label">Total Amount:</span> <span class="detail-value fs-5 fw-bold text-success">₱<?= number_format($orderDetails['TotalAmount'], 2) ?></span></p>

                    <hr class="d-lg-none"> <div class="mt-3 mt-lg-0"> <label for="status-select-<?= $orderDetails['OrderID'] ?>" class="detail-label">Status:</label>
                         <div class="d-inline-flex align-items-center"> <select id="status-select-<?= $orderDetails['OrderID'] ?>" class="form-select form-select-sm status-select" data-order-id="<?= htmlspecialchars($orderDetails['OrderID']) ?>" onchange="updateSingleOrderStatus(this)">
                                 <?php foreach ($orderStatuses as $status): ?>
                                     <option value="<?= htmlspecialchars($status) ?>" <?= ($orderDetails['OrderStatus'] == $status) ? 'selected' : '' ?>><?= htmlspecialchars($status) ?></option>
                                 <?php endforeach; ?>
                             </select>
                             <span class="spinner-border spinner-border-sm status-spinner ms-2" role="status" aria-hidden="true" style="display: none;"></span>
                         </div>
                     </div>
                      <?php if(!empty($orderDetails['Notes'])): ?>
                         <p class="mt-3"><span class="detail-label">Order Notes:</span></p>
                         <div class="detail-value bg-light p-2 rounded border" style="display: block; white-space: pre-wrap;"><?= nl2br(htmlspecialchars($orderDetails['Notes'])) ?></div>
                      <?php endif; ?>
                </div>

                <div class="col-lg-6">
                     <h5><i class="bi bi-person-badge"></i> Customer Information</h5>
                     <p><span class="detail-label">Customer Name:</span> <span class="detail-value"><?= htmlspecialchars($orderDetails['CustomerName'] ?? 'N/A') ?></span></p>
                     <p><span class="detail-label">Username:</span> <span class="detail-value"><?= !empty($orderDetails['Username']) ? '@' . htmlspecialchars($orderDetails['Username']) : 'N/A' ?></span></p>
                     <p><span class="detail-label">User ID:</span> <span class="detail-value"><?= htmlspecialchars($orderDetails['UserID']) ?></span></p>
                     <p><span class="detail-label">Registered Email:</span> <span class="detail-value"><?= !empty($orderDetails['UserEmail']) ? htmlspecialchars($orderDetails['UserEmail']) : 'N/A' ?></span></p>
                     <p><span class="detail-label">Registered Contact:</span> <span class="detail-value"><?= !empty($orderDetails['UserContact']) ? htmlspecialchars($orderDetails['UserContact']) : 'N/A' ?></span></p>

                     <div class="address-block">
                        <h5 class="mb-3"><i class="bi bi-geo-alt-fill"></i> Shipping Address</h5>
                        <?php
                            // *** UPDATED: Use correct address columns from database ***
                            $ship_address_parts = array_filter([
                                $orderDetails['ShipStreetAddress'],
                                $orderDetails['ShipBarangay'],
                                $orderDetails['ShipCity'],
                                $orderDetails['ShipProvince'],
                                $orderDetails['ShipZipCode']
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
                             <p class="text-muted">Shipping address details not available.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <hr> <h4 class="mt-4 mb-3"><i class="bi bi-box-seam"></i> Order Items</h4>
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
                                // Use LineTotal calculated by DB if available, otherwise calculate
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
                             <tr><td colspan="5" class="text-center text-muted fst-italic p-3">No items found for this order.</td></tr>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr class="table-secondary fw-bold fs-5">
                            <td colspan="4" class="text-end align-middle">Grand Total:</td>
                            <td class="text-end align-middle">₱<?= number_format((float)($orderDetails['TotalAmount'] ?? 0), 2) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div> <div class="text-center mt-4 pt-3 border-top">
                <a href="adminOrders.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left-circle"></i> Back to Orders List</a>
                </div>

        </div><?php elseif(empty($dbError)): // Show message if order ID was provided but not found ?>
         <div class='alert alert-warning text-center' role='alert'>
             The requested order (ID: <?= isset($order_id_from_url) ? htmlspecialchars($order_id_from_url) : 'Unknown' ?>) could not be found. It may have been deleted or the ID is incorrect.
         </div>
         <div class="text-center">
             <a href="adminOrders.php" class="btn btn-secondary"><i class="bi bi-arrow-left-circle"></i> Back to Orders List</a>
         </div>
    <?php endif; // End if ($orderDetails) checking also $dbError implicitly ?>

</div> <footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved. Admin Panel.</p>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script>
    // Function to handle status update via AJAX
    function updateSingleOrderStatus(selectElement) {
        const select = $(selectElement);
        const orderId = select.data('order-id');
        const newStatus = select.val();
        // Find original value reliably
        const originalOption = select.find('option').filter(function() { return this.defaultSelected; });
        const originalStatusValue = originalOption.val();
        const spinner = select.siblings('.status-spinner');

        if (!newStatus || newStatus === originalStatusValue) {
             return; // No change
        }

        // Use stockDecreaseStatus variable passed from PHP
        const stockStatus = '<?= $stockDecreaseStatus ?>';
        const confirmationMsg = `Are you sure you want to update Order #${orderId} status to "${newStatus}"? ${newStatus === stockStatus ? ' This may adjust stock levels.' : ''}`;
        if (!confirm(confirmationMsg)) {
             select.val(originalStatusValue); // Revert dropdown if cancelled
             return;
        }

        select.prop('disabled', true);
        spinner.show();
        $('#messageArea .status-update-alert').remove();

        const formData = new FormData();
        formData.append('action', 'update_single_order_status');
        formData.append('OrderID', orderId);
        formData.append('new_status', newStatus);

        // Post back to the same page (adminOrderDetails.php) including the order_id in URL
        fetch(`adminOrderDetails.php?order_id=${orderId}`, { // Pass order_id in URL for context if needed, POST body has primary data
            method: 'POST',
            body: formData,
             headers: { 'X-Requested-With': 'XMLHttpRequest' } // Identify as AJAX
        })
        .then(response => {
             if (response.status === 401 || response.status === 403) {
                 return response.json().then(data => { throw new Error(data.message || `Server error ${response.status}`); });
             }
             if (!response.ok) {
                return response.text().then(text => { throw new Error(text || `Server error ${response.status}`) });
            }
            const contentType = response.headers.get("content-type");
             if (contentType && contentType.indexOf("application/json") !== -1) { return response.json(); }
             else { throw new Error("Received non-JSON response: " + text) }
        })
        .then(data => {
            if (data.success) {
                // Set flash message via session is handled server-side
                window.location.reload(); // Reload page to show flash message and updated details
            } else {
                throw new Error(data.message || 'Update failed on server.');
            }
        })
        .catch(error => {
            console.error('Single Status Update Error:', error);
            $('#messageArea').prepend(`<div class='alert alert-danger alert-dismissible fade show status-update-alert'>Update failed for Order #${orderId}: ${error.message || 'Unknown error'}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
            select.val(originalStatusValue); // Revert dropdown on error
        })
        .finally(() => {
            // Re-enable only if error shown for this specific update
             if ($(`#messageArea .status-update-alert:contains('Order #${orderId}')`).hasClass('alert-danger')) {
                 select.prop('disabled', false);
            }
            spinner.hide();
            // Auto-hide the new alert after a delay
            setTimeout(() => {
                $('#messageArea .status-update-alert').fadeOut('slow', function(){ $(this).remove(); });
            }, 7000);
        });
    }

    // Auto-hide initial flash messages on page load
    $(document).ready(function() {
        setTimeout(function() {
            // Target alerts not added dynamically by AJAX status updates
            $('#messageArea .alert:not(.status-update-alert)').fadeOut('slow');
        }, 5000); // Increased delay slightly
    });
</script>

</body>
</html>
<?php
// Close connection if it was opened
if ($pdo) {
    $pdo = null;
}
?>