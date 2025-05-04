<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL); // Uncomment during development
// ini_set('display_errors', 1); // Uncomment during development
// ***************************************************************

session_start();

// 1. Check Admin Authentication
if (!isset($_SESSION['admin_id'])) {
    // For AJAX requests, send JSON error, otherwise redirect
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        http_response_code(401); header('Content-Type: application/json'); echo json_encode(['success' => false, 'message' => 'Authentication required.']); exit;
    } else {
        header("Location: signIn.php"); exit();
    }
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
$username = "root"; // Use a dedicated user in production
$password = "";     // Use a strong password in production
$database = "ABC_DB"; // Make sure this matches your DB name
$pdo = null;          // Initialize PDO variable
$dbError = '';        // Initialize DB Error message
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);
$formError = '';

// --- Define PO Statuses ---
$poStatuses = ['Pending', 'Ordered', 'Shipped', 'Received', 'Cancelled']; // All possible statuses for dropdown
$currentPOStatuses = ['Pending', 'Ordered', 'Shipped']; // Statuses for the 'Current' table
$historyPOStatuses = ['Received', 'Cancelled'];        // Statuses for the 'History' table
$stockReceiveStatus = 'Received'; // Status that triggers stock increase

// Initialize data arrays
$suppliers = [];
$products = [];
$currentPurchaseOrders = []; // For Pending, Ordered, Shipped
$historyPurchaseOrders = []; // For Received, Cancelled

try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    $dbError = "Database Connection failed: " . $e->getMessage();
    error_log("Purchase Order Page DB Error: " . $e->getMessage());
    // Handle AJAX error during DB connection
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        send_json_response(false, 'Database connection error.', 500);
    }
    // Allow regular page load but show error
}

// ==============================================
// --- PROCESS ACTIONS (Create PO, Update Status) ---
// ==============================================
if ($pdo && !$dbError && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? null;

    // --- Handle Create Purchase Order ---
    if ($action === 'create_po') {
        // (Create PO Logic - Remains the same as previous version)
        $supplierId = filter_input(INPUT_POST, 'supplier_id', FILTER_VALIDATE_INT);
        $productId = $_POST['product_id'] ?? null;
        $quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);
        $costPerItemInput = $_POST['cost_per_item'] ?? '';
        $expectedDeliveryDate = trim($_POST['expected_delivery_date'] ?? '');
        $notes = trim($_POST['notes'] ?? '');
        $currentAdminId = $_SESSION['admin_id'];
        if (empty($supplierId)) $formError = 'Please select a supplier.';
        elseif (empty($productId)) $formError = 'Please select a product.';
        elseif ($quantity === false || $quantity < 1) $formError = 'Please enter a valid quantity (1+).';
        elseif (empty($costPerItemInput) || !is_numeric($costPerItemInput) || $costPerItemInput < 0) $formError = 'Please enter a valid cost per item (0+).';
        elseif (!empty($expectedDeliveryDate)) { $d = DateTime::createFromFormat('Y-m-d', $expectedDeliveryDate); if (!$d || $d->format('Y-m-d') !== $expectedDeliveryDate) { $formError = 'Invalid Expected Delivery Date format (YYYY-MM-DD).'; } }
        if (empty($formError)) {
            $costPerItem = floatval($costPerItemInput); $totalCost = $quantity * $costPerItem;
            try {
                $pdo->beginTransaction();
                $sqlPO = "INSERT INTO PurchaseOrders (SupplierID, AdminID, OrderDate, ExpectedDeliveryDate, Status, TotalCost, Notes) VALUES (:supplier_id, :admin_id, NOW(), :delivery_date, :status, :total_cost, :notes)";
                $stmtPO = $pdo->prepare($sqlPO);
                $stmtPO->execute([':supplier_id' => $supplierId, ':admin_id' => $currentAdminId, ':delivery_date' => !empty($expectedDeliveryDate) ? $expectedDeliveryDate : null, ':status' => 'Pending', ':total_cost' => $totalCost, ':notes' => $notes ?: null]);
                $purchaseOrderId = $pdo->lastInsertId();
                $sqlItem = "INSERT INTO PurchaseOrderItems (PurchaseOrderID, ProductID, QuantityOrdered, CostPerItem) VALUES (:po_id, :product_id, :quantity, :cost)";
                $stmtItem = $pdo->prepare($sqlItem);
                $stmtItem->execute([':po_id' => $purchaseOrderId, ':product_id' => $productId, ':quantity' => $quantity, ':cost' => $costPerItem]);
                $logDesc = "Admin created Purchase Order #{$purchaseOrderId} for Supplier ID {$supplierId}";
                // Ensure AdminActivityLog table exists before logging
                $stmtExists = $pdo->query("SHOW TABLES LIKE 'AdminActivityLog'");
                if ($stmtExists->rowCount() > 0) {
                    $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (AdminID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'Purchase Order Created', ?, 'PurchaseOrder', ?)");
                    $logStmt->execute([$currentAdminId, $purchaseOrderId, $logDesc]);
                } else { error_log("AdminActivityLog table not found. Skipping log entry for PO #{$purchaseOrderId}."); }
                $pdo->commit();
                $_SESSION['flash_message'] = "Purchase Order #{$purchaseOrderId} created successfully."; header("Location: adminPurchaseOrder.php"); exit();
            } catch (Exception $e) { if ($pdo->inTransaction()) { $pdo->rollBack(); } error_log("Create PO Error: " . $e->getMessage()); $formError = "Database error creating PO: " . ($e instanceof PDOException && $e->getCode() == '23000' ? 'Constraint violation.' : $e->getMessage()); }
        }
    } // End action 'create_po'

    // --- Handle AJAX Status Update ---
    elseif ($action === 'update_po_status') {
        header('Content-Type: application/json'); // Ensure JSON header for AJAX response
        $response = ['success' => false, 'message' => 'An unknown error occurred.']; // Default response

        if (!isset($_SESSION['admin_id'])) { send_json_response(false, 'Authentication required.', 401); }
        $poId = filter_input(INPUT_POST, 'PurchaseOrderID', FILTER_VALIDATE_INT);
        $newStatus = $_POST['new_status'] ?? null;

        if (!$poId) { send_json_response(false, 'Invalid Purchase Order ID.', 400); }
        if (empty($newStatus) || !in_array($newStatus, $poStatuses)) { send_json_response(false, 'Invalid Status selected.', 400); }

        try {
            // Get current status BEFORE starting transaction
            $stmtGetCurrent = $pdo->prepare("SELECT Status FROM PurchaseOrders WHERE PurchaseOrderID = ?");
            $stmtGetCurrent->execute([$poId]);
            $currentPO = $stmtGetCurrent->fetch();
            $currentStatus = $currentPO['Status'] ?? null;

            if ($currentStatus === null) { send_json_response(false, "Purchase Order #{$poId} not found.", 404); }
            if ($currentStatus === $newStatus) { send_json_response(true, "Status already set to '$newStatus'.", 200); } // No change needed

            // Determine if stock should be ADDED
            $shouldIncreaseStock = ($newStatus === $stockReceiveStatus && $currentStatus !== $stockReceiveStatus);

            $pdo->beginTransaction();

            // 1. Update Stock if status changed to 'Received'
            $stockMessage = "";
            if ($shouldIncreaseStock) {
                $stmtItems = $pdo->prepare("SELECT ProductID, QuantityOrdered FROM PurchaseOrderItems WHERE PurchaseOrderID = ?");
                $stmtItems->execute([$poId]);
                $poItemsForStock = $stmtItems->fetchAll();

                if (empty($poItemsForStock)) {
                    error_log("Warning: PO #$poId has no items to increase stock for.");
                } else {
                    $stmtUpdateStock = $pdo->prepare("UPDATE ProductTable SET Stock = Stock + :quantity WHERE Product_ID = :productId");
                    foreach ($poItemsForStock as $item) {
                        $quantityToAdd = $item['QuantityOrdered'] ?? 0;
                        $productId = $item['ProductID'] ?? null;
                        if ($productId && $quantityToAdd > 0) {
                            $stmtUpdateStock->execute([':quantity' => $quantityToAdd, ':productId' => $productId]);
                            // We assume the product exists. Add checks if needed.
                        }
                    }
                    $stockMessage = " Stock levels updated.";
                }
            } // End stock increase logic

            // 2. Log the activity
            $logDesc = "Admin updated status for PO #" . $poId . " from '" . htmlspecialchars($currentStatus) . "' to '" . htmlspecialchars($newStatus) . "'" . ($shouldIncreaseStock ? " (Stock Added)" : "");
             // Ensure AdminActivityLog table exists before logging
             $stmtExists = $pdo->query("SHOW TABLES LIKE 'AdminActivityLog'");
             if ($stmtExists->rowCount() > 0) {
                 $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (AdminID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'PO Status Update', ?, 'PurchaseOrder', ?)");
                 $logStmt->execute([$_SESSION['admin_id'], $poId, $logDesc]);
             } else { error_log("AdminActivityLog table not found. Skipping log entry for PO #{$poId} status update."); }


            // 3. Update the Purchase Order status
            $sqlUpdateStatus = "UPDATE PurchaseOrders SET Status = :newStatus WHERE PurchaseOrderID = :poId";
            $stmtUpdateStatus = $pdo->prepare($sqlUpdateStatus);
            $stmtUpdateStatus->execute([':newStatus' => $newStatus, ':poId' => $poId]);

            $pdo->commit(); // Commit transaction

            $_SESSION['flash_message'] = "PO #$poId status updated to '$newStatus'.$stockMessage";
            send_json_response(true, "PO #$poId status updated.$stockMessage", 200);

        } catch (Exception $e) { // Catch PDOException or general Exception
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $errorCode = ($e instanceof PDOException) ? $e->getCode() : 'General';
            error_log("AJAX PO Status Update Error (POID $poId): [" . $errorCode . "] " . $e->getMessage());
            send_json_response(false, 'Error updating PO status: ' . $e->getMessage(), 500);
        }
        exit; // Stop script after AJAX response
    } // End action 'update_po_status'

} // End POST handling block


// ==============================================
// --- Fetch Data for Display ---
// ==============================================
if ($pdo && !$dbError) {
    try {
        // Fetch Suppliers (Only active ones for creating new POs)
        $suppliers = $pdo->query("SELECT SupplierID, SupplierName FROM Suppliers WHERE IsActive = 1 ORDER BY SupplierName")->fetchAll();

        // Fetch Products
        $products = $pdo->query("SELECT Product_ID, Product_name, Stock FROM ProductTable ORDER BY Product_name")->fetchAll();

        // Fetch Purchase Orders (Split into Current and History)
        $baseSqlPOs = "SELECT po.*, s.SupplierName
                       FROM PurchaseOrders po
                       LEFT JOIN Suppliers s ON po.SupplierID = s.SupplierID"; // Use LEFT JOIN

        // Fetch Current POs
        $inPlaceholdersCurrent = implode(',', array_fill(0, count($currentPOStatuses), '?'));
        $sqlCurrent = $baseSqlPOs . " WHERE po.Status IN ($inPlaceholdersCurrent) ORDER BY po.OrderDate DESC";
        $stmtCurrent = $pdo->prepare($sqlCurrent);
        $stmtCurrent->execute($currentPOStatuses);
        $currentPurchaseOrders = $stmtCurrent->fetchAll();

        // Fetch History POs
        $inPlaceholdersHistory = implode(',', array_fill(0, count($historyPOStatuses), '?'));
        $sqlHistory = $baseSqlPOs . " WHERE po.Status IN ($inPlaceholdersHistory) ORDER BY po.OrderDate DESC";
        $stmtHistory = $pdo->prepare($sqlHistory);
        $stmtHistory->execute($historyPOStatuses);
        $historyPurchaseOrders = $stmtHistory->fetchAll();


    } catch (PDOException $e) {
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching data for display: " . $e->getMessage();
        error_log("PO Page Fetch Error: " . $e->getMessage());
        $suppliers = []; $products = []; $currentPurchaseOrders = []; $historyPurchaseOrders = [];
    }
} else {
     $suppliers = []; $products = []; $currentPurchaseOrders = []; $historyPurchaseOrders = []; // No data if no DB connection
}

// --- Define Admin Links ---
$admin_links = [
    "Dashboard" => "adminHome.php",
    "Users" => "adminUser.php",
    "Products" => "adminProduct.php",
    "Orders" => "adminOrders.php",
    "Purchasing" => "adminPurchaseOrder.php", // This page
    "Suppliers" => "adminSuppliers.php",
    "Messages" => "adminMessages.php",
    "Reports" => "adminReports.php"
];
$currentPage = basename($_SERVER['PHP_SELF']); // Should be adminPurchaseOrder.php
$admin_username = htmlspecialchars($_SESSION['admin_username'] ?? 'Admin', ENT_QUOTES, 'UTF-8');

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Purchase Orders - Admin ABC|DB</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link href="https://cdn.datatables.net/2.0.7/css/dataTables.bootstrap5.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        /* --- Base Admin Layout Styles (Consistent) --- */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        html { box-sizing: border-box; }
        *, *:before, *:after { box-sizing: inherit; }
        body { display: flex; flex-direction: column; min-height: 100vh; padding-top: 60px; } /* Body padding */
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
        /* --- Specific Styles --- */
        .card { border: none; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .card-header { font-weight: bold; }
        .table-container { margin-top: 30px; background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); overflow-x: auto; }
        .table th, .table td { vertical-align: middle; font-size: 0.95em; white-space: nowrap; }
        .table thead th { background-color: #343a40; color: #fff; }
        .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; margin-right: 5px; margin-bottom: 5px; }
        .alert { margin-bottom: 20px; }
         .status-select { min-width: 130px; max-width: 150px; display: inline-block; height: calc(1.5em + 0.5rem + 2px); padding: .25rem .5rem; font-size: .875rem; }
         .status-spinner { vertical-align: middle; margin-left: 5px; width: 1rem; height: 1rem; }
        /* Status text colors */
         .status-pending { color: #ffc107; font-weight: bold; } .status-ordered { color: #6f42c1; font-weight: bold; } /* Example color */ .status-shipped { color: #0d6efd; font-weight: bold; } .status-received { color: #198754; font-weight: bold; } .status-cancelled { color: #dc3545; font-weight: bold; } .status-unknown { color: #6c757d; font-style: italic; }
        /* --- Responsive Styles --- */
        @media (max-width: 992px) {
             .sidenav { width: 60px; } .sidenav .logo-container { display: none; } .sidenav a span { display: none; } .sidenav .logout-section span { display: none; }
             .sidenav a { padding: 10px 0; justify-content: center; gap: 0; border-left-width: 0; border-right: 3px solid transparent; transition: background-color 0.2s ease, color 0.2s ease, border-right-color 0.2s ease; }
             .sidenav a:hover { border-left-color: transparent; border-right-color: #555; }
             .sidenav a.active { border-left-color: transparent; border-right-color: #4a90e2; }
             .sidenav .logout-section a { border-right-color: transparent !important; }
             .sidenav .logout-section a:hover { border-right-color: #ffc107 !important; }
             .sidenav a i { margin-right: 0; font-size: 1.5em; }
             .main { margin-left: 60px; width: calc(100% - 60px); padding: 20px; }
             footer { margin-left: 60px; width: calc(100% - 60px); }
        }
        @media (max-width: 768px) {
             body { padding-top: 0; } header { position: static; height: auto; flex-direction: column; align-items: stretch; } .header-right { margin-top: 10px; width: 100%; justify-content: space-between;}
             .sidenav { display: none; }
             .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; } .main h2 { font-size: 1.6em; }
             footer { margin-left: 0; width: 100%; }
             .table th, .table td { white-space: normal; }
        }
        @media (max-width: 480px) { .main h2 { font-size: 1.4em; } .table th, .table td { font-size: 0.85em; } }
    </style>
</head>
<body>

<header>
    <div class="header-left">ABC|DB Admin - Purchase Orders</div>
    <div class="header-right"><span>Logged in as: <?php echo $admin_username; ?></span></div>
</header>

<div class="sidenav">
    <div class="logo-container"><a href="adminHome.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a></div>
    <div class="sidenav-links">
        <?php
        // Main Admin Links - Loop using $admin_links and $currentPage defined above
        if (isset($admin_links) && is_array($admin_links)) {
            foreach ($admin_links as $name => $link) {
                $linkFile = basename($link); // Get the filename part of the link
                $isActive = ($linkFile === $currentPage) ? 'active' : '';

                $icon = ''; // Determine icon based on name
                if ($name === 'Dashboard') $icon = '<i class="bi bi-grid-1x2-fill"></i> ';
                if ($name === 'Users') $icon = '<i class="bi bi-people-fill"></i> ';
                if ($name === 'Products') $icon = '<i class="bi bi-box-seam-fill"></i> ';
                if ($name === 'Purchasing') $icon = '<i class="bi bi-receipt"></i> '; // Icon for PO
                if ($name === 'Suppliers') $icon = '<i class="bi bi-truck"></i> '; // Icon for Suppliers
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

<div class="main"> <div style="text-align: center;"><h2>Manage Purchase Orders</h2><br>        
<h3><i class="bi bi-clock-history"></i> Current Purchase Orders (Pending / Ordered / Shipped)</h3>
</div><br>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?><div class='alert alert-danger fw-bold' role='alert'><?= nl2br(htmlspecialchars($dbError)) ?></div><?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show status-update-alert' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php // Show form-specific error if one occurred during POST
              if (!empty($formError)): ?>
            <div class='alert alert-warning alert-dismissible fade show' role='alert'><?= htmlspecialchars($formError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>
        <?php endif; ?>
    </div>

     <div class="mb-3 text-start">
        <button class="btn btn-success" type="button" data-bs-toggle="collapse" data-bs-target="#addPurchaseOrderForm" aria-expanded="<?= !empty($formError)? 'true' : 'false' ?>" aria-controls="addPurchaseOrderForm">
            <i class="bi bi-plus-circle-fill"></i> Create New Purchase Order
        </button>
    </div>

    <div class="collapse <?= !empty($formError)? 'show' : '' ?> mb-4" id="addPurchaseOrderForm">
        <div class="card">
            <div class="card-header bg-success text-white">
                <i class="bi bi-receipt"></i> Create New Purchase Order
            </div>
            <div class="card-body">
                <form method="post" action="adminPurchaseOrder.php" class="row g-3 needs-validation" novalidate>
                    <input type="hidden" name="action" value="create_po">

                    <div class="col-md-6">
                        <label for="supplier_id" class="form-label">Supplier</label>
                        <select id="supplier_id" name="supplier_id" class="form-select" required>
                            <option value="">-- Select Supplier --</option>
                            <?php if (!empty($suppliers)): ?>
                                <?php foreach($suppliers as $supplier): ?>
                                    <option value="<?= $supplier['SupplierID'] ?>">
                                        <?= htmlspecialchars($supplier['SupplierName']) ?> (ID: <?= $supplier['SupplierID'] ?>)
                                    </option>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <option value="" disabled>No active suppliers found.</option>
                            <?php endif; ?>
                        </select>
                         <div class="invalid-feedback">Please select a supplier.</div>
                    </div>
                    <div class="col-md-6">
                        <label for="expected_delivery_date" class="form-label">Expected Delivery Date (Optional)</label>
                        <input type="date" id="expected_delivery_date" name="expected_delivery_date" class="form-control">
                    </div>

                     <hr class="my-3">
                     <h6>Order Item (Add one item type per PO for now)</h6>

                     <div class="col-md-5">
                         <label for="product_id" class="form-label">Product</label>
                         <select id="product_id" name="product_id" class="form-select" required>
                             <option value="">-- Select Product --</option>
                             <?php if (!empty($products)): ?>
                                 <?php foreach($products as $product): ?>
                                     <option value="<?= htmlspecialchars($product['Product_ID']) ?>">
                                         <?= htmlspecialchars($product['Product_name']) ?> (ID: <?= htmlspecialchars($product['Product_ID']) ?>) - Stock: <?= $product['Stock'] ?? 0 ?>
                                     </option>
                                 <?php endforeach; ?>
                             <?php else: ?>
                                 <option value="" disabled>No products found.</option>
                             <?php endif; ?>
                         </select>
                         <div class="invalid-feedback">Please select a product.</div>
                     </div>
                     <div class="col-md-3">
                         <label for="quantity" class="form-label">Quantity</label>
                         <input type="number" id="quantity" name="quantity" class="form-control" min="1" required>
                         <div class="invalid-feedback">Please enter a quantity of 1 or more.</div>
                     </div>
                     <div class="col-md-4">
                         <label for="cost_per_item" class="form-label">Cost Per Item (₱)</label>
                         <input type="number" id="cost_per_item" name="cost_per_item" class="form-control" min="0" step="0.01" required>
                         <div class="invalid-feedback">Please enter a valid cost (0 or more).</div>
                     </div>

                     <div class="col-12">
                         <label for="notes" class="form-label">Notes (Optional)</label>
                         <textarea id="notes" name="notes" class="form-control" rows="3"></textarea>
                     </div>

                    <div class="col-12 text-end mt-3">
                        <button type="button" class="btn btn-outline-secondary me-2" data-bs-toggle="collapse" data-bs-target="#addPurchaseOrderForm">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-send-plus-fill"></i> Place Purchase Order
                        </button>
                    </div>
                </form>
            </div></div></div>
            <div class="card table-container mb-5">
         <div class="card-header"><i class="bi bi-clock-history"></i> Current Purchase Orders (Pending/Ordered/Shipped)</div>
         <div class="card-body">
            <div class="table-responsive">
                <table id="currentPurchaseOrdersTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                    <thead class="table-dark">
                        <tr>
                            <th>PO ID</th>
                            <th>Supplier</th>
                            <th>Order Date</th>
                            <th>Expected Delivery</th>
                            <th class="text-end">Total Cost</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($currentPurchaseOrders)): ?>
                            <?php foreach ($currentPurchaseOrders as $po): ?>
                                <tr id="po-row-<?= $po['PurchaseOrderID'] ?>">
                                    <td><?= htmlspecialchars($po['PurchaseOrderID']) ?></td>
                                    <td><?= htmlspecialchars($po['SupplierName'] ?? 'N/A') ?></td>
                                    <td><?= htmlspecialchars(date("Y-m-d H:i", strtotime($po['OrderDate']))) ?></td>
                                    <td><?= !empty($po['ExpectedDeliveryDate']) ? htmlspecialchars(date("Y-m-d", strtotime($po['ExpectedDeliveryDate']))) : 'N/A' ?></td>
                                    <td class="text-end">₱<?= htmlspecialchars(number_format($po['TotalCost'] ?? 0.00, 2)) ?></td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <select class="form-select form-select-sm status-select"
                                                    data-po-id="<?= htmlspecialchars($po['PurchaseOrderID']) ?>"
                                                    onchange="updatePOStatus(this)"
                                                    <?= ($po['Status'] === 'Received' || $po['Status'] === 'Cancelled') ? 'disabled' : '' ?> >
                                                <?php foreach ($poStatuses as $status): ?>
                                                    <option value="<?= htmlspecialchars($status) ?>" <?= ($po['Status'] == $status) ? 'selected' : '' ?>>
                                                        <?= htmlspecialchars($status) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <span class="spinner-border spinner-border-sm status-spinner ms-2" role="status" aria-hidden="true" style="display: none;"></span>
                                        </div>
                                    </td>
                                    <td>
                                        <a href="adminViewPurchaseOrder.php?id=<?= htmlspecialchars($po['PurchaseOrderID']) ?>" class="btn btn-info btn-sm" title="View Details">
                                            <i class="bi bi-eye-fill"></i> Details
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php elseif (empty($dbError)): ?>
                            <?php elseif (empty($dbError)): ?>
                             <tr>
                                 <td class="text-center text-muted" style="font-style: italic;">No current purchase orders found.</td>
                                 <td></td> <td></td> <td></td> <td></td> <td></td> <td></td> </tr>
                         <?php else: ?>
                             <tr>
                                <td class="text-center text-danger">Error loading current purchase orders.</td>
                                <td></td> <td></td> <td></td> <td></td> <td></td> <td></td> </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div></div></div><hr class="my-5">
    <h3><i class="bi bi-check-circle-fill"></i> Purchase Order History (Received / Cancelled)</h3>
    <div class="card table-container">
         <div class="card-header"><i class="bi bi-table"></i> Completed/Cancelled Purchase Orders</div>
         <div class="card-body">
            <div class="table-responsive">
                <table id="historyPurchaseOrdersTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                    <thead class="table-dark">
                        <tr>
                            <th>PO ID</th>
                            <th>Supplier</th>
                            <th>Order Date</th>
                            <th>Expected Delivery</th>
                            <th class="text-end">Total Cost</th>
                            <th>Final Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($historyPurchaseOrders)): ?>
                            <?php foreach ($historyPurchaseOrders as $po):
                                // Add status class for visual distinction if desired
                                $statusClass = '';
                                if ($po['Status'] === 'Received') $statusClass = 'status-received';
                                elseif ($po['Status'] === 'Cancelled') $statusClass = 'status-cancelled';
                            ?>
                                <tr>
                                    <td><?= htmlspecialchars($po['PurchaseOrderID']) ?></td>
                                    <td><?= htmlspecialchars($po['SupplierName'] ?? 'N/A') ?></td>
                                    <td><?= htmlspecialchars(date("Y-m-d H:i", strtotime($po['OrderDate']))) ?></td>
                                    <td><?= !empty($po['ExpectedDeliveryDate']) ? htmlspecialchars(date("Y-m-d", strtotime($po['ExpectedDeliveryDate']))) : 'N/A' ?></td>
                                    <td class="text-end">₱<?= htmlspecialchars(number_format($po['TotalCost'] ?? 0.00, 2)) ?></td>
                                    <td>
                                        <span class="<?= $statusClass ?>"><?= htmlspecialchars($po['Status']) ?></span>
                                    </td>
                                    <td>
                                        <a href="adminViewPurchaseOrder.php?id=<?= htmlspecialchars($po['PurchaseOrderID']) ?>" class="btn btn-info btn-sm" title="View Details">
                                            <i class="bi bi-eye-fill"></i> Details
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php elseif (empty($dbError)): ?>
                            <tr>
                                 <td class="text-center text-muted" style="font-style: italic;">No received or cancelled purchase orders found.</td>
                                 <td></td> <td></td> <td></td> <td></td> <td></td> <td></td> </tr>
                         <?php else: ?>
                             <tr>
                                <td class="text-center text-danger">Error loading purchase order history.</td>
                                <td></td> <td></td> <td></td> <td></td> <td></td> <td></td> </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div></div></div></div> <footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved. Admin Panel.</p>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.bootstrap5.js"></script>

<script>
    // Function to handle PO status update via AJAX
    function updatePOStatus(selectElement) {
        const select = $(selectElement);
        const poId = select.data('po-id');
        const newStatus = select.val();
        // Find the original selected value more reliably
        const originalStatus = select.find('option').filter(function() { return this.defaultSelected; }).val();
        const spinner = select.siblings('.status-spinner');
        const stockReceiveStatus = '<?= $stockReceiveStatus ?>'; // Get status from PHP

        if (!newStatus || newStatus === originalStatus) {
             select.val(originalStatus); // Reset if no change or invalid
             return;
        }

        let confirmMsg = `Are you sure you want to update PO #${poId} status to "${newStatus}"?`;
        if (newStatus === stockReceiveStatus && originalStatus !== stockReceiveStatus) {
            confirmMsg += `\n\nWARNING: This will add the ordered quantities to the product stock levels. This action should only be done once the items are physically received.`;
        }

        if (!confirm(confirmMsg)) {
             select.val(originalStatus); // Revert dropdown if cancelled
             return;
        }

        select.prop('disabled', true);
        spinner.show();
        $('#messageArea .status-update-alert').remove(); // Clear previous alerts

        const formData = new FormData();
        formData.append('action', 'update_po_status'); // New action name
        formData.append('PurchaseOrderID', poId);     // Use correct ID name
        formData.append('new_status', newStatus);

        fetch('adminPurchaseOrder.php', { // Post back to the same page
            method: 'POST',
            body: formData
        })
        .then(response => {
            // Check if response is ok and is JSON
            if (!response.ok) {
                return response.text().then(text => { throw new Error(text || `Server error ${response.status}`) });
            }
            const contentType = response.headers.get("content-type");
             if (contentType && contentType.indexOf("application/json") !== -1) {
                 return response.json();
             } else {
                  // Handle cases where response isn't JSON (e.g., HTML error page)
                  return response.text().then(text => {
                      console.error("Received non-JSON response:", text);
                      throw new Error("Received an unexpected response from the server.")
                  });
             }
        })
        .then(data => {
            if (data.success) {
                // Reload the page to reflect changes and show flash message from session
                window.location.reload();
            } else {
                throw new Error(data.message || 'Update failed on server.');
            }
        })
        .catch(error => {
            console.error('PO Status Update Error:', error);
            $('#messageArea').prepend(`<div class='alert alert-danger alert-dismissible fade show status-update-alert'>Update failed for PO #${poId}: ${error.message || 'Unknown error'}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
            // Revert dropdown to original value on error
            select.val(originalStatus);
        })
        .finally(() => {
            // Re-enable dropdown only if there was an error message shown for this specific update
            if ($(`#messageArea .status-update-alert:contains('PO #${poId}')`).hasClass('alert-danger')) {
                 select.prop('disabled', false);
            }
            // Spinner is hidden implicitly by page reload on success, or here on error
            spinner.hide();
            // Auto-hide the new alert after a delay
            setTimeout(() => {
                $('#messageArea .status-update-alert').fadeOut('slow', function(){ $(this).remove(); });
            }, 6000);
        });
    }


    (function () {
        'use strict' // Enable strict mode

        // Initialize DataTables for BOTH tables
        const initTable = (tableId, searchLabel) => {
             if (document.getElementById(tableId)) {
                try {
                    new DataTable(`#${tableId}`, {
                        pageLength: 10,
                        order: [[2, 'desc']], // Sort by Order Date desc initially
                        columnDefs: [
                            { orderable: false, targets: [5, 6] }, // Disable sorting on Status select & Actions
                            { type: 'num-fmt', targets: 4 } // Format currency column if needed
                        ],
                        language: { search: searchLabel }
                    });
                } catch (e) { console.error(`Error initializing DataTable for ${tableId}:`, e); }
            }
        };

        initTable('currentPurchaseOrdersTable', 'Filter current POs:');
        initTable('historyPurchaseOrdersTable', 'Filter PO history:');


        // Auto-hide Bootstrap alerts
        const alertList = document.querySelectorAll('.alert-dismissible');
        alertList.forEach(function (alert) {
            setTimeout(() => {
                const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
                if (bsAlert) { bsAlert.close(); }
            }, 5000); // 5 seconds
        });

         // Bootstrap Form Validation
         const forms = document.querySelectorAll('.needs-validation');
         Array.from(forms).forEach(form => {
             form.addEventListener('submit', event => {
                 if (!form.checkValidity()) { event.preventDefault(); event.stopPropagation(); }
                 form.classList.add('was-validated');
             }, false);
         });

    })(); // Immediately Invoked Function Expression (IIFE)
</script>

</body>
</html>
<?php
// Close connection if opened
if ($pdo) { $pdo = null; }
?>
