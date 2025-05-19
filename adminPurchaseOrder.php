<?php
// adminPurchaseOrder.php

// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ***************************************************************

session_start();

// 1. Check Admin Authentication & Authorization
$isAdmin = false;
$adminTypeId = 1; 

if (isset($_SESSION['user_id']) && isset($_SESSION['user_type_id'])) {
    if ((int)$_SESSION['user_type_id'] === $adminTypeId) {
        $isAdmin = true;
    }
}

if (!$isAdmin) {
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        http_response_code(403); 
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
$loggedInAdminUserId = $_SESSION['user_id']; 

// --- Helper Function for JSON responses ---
function send_json_response($success, $message, $httpCode = 200, $data = []) {
    if (PHP_SAPI !== 'cli' && !headers_sent()) { 
        http_response_code($httpCode);
        header('Content-Type: application/json');
    } elseif (PHP_SAPI !== 'cli' && headers_sent()) {
        error_log("send_json_response: Headers already sent. Cannot set HTTP code {$httpCode} or Content-Type for message: {$message}");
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
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);
$formError = '';

// --- Define PO Statuses (Simplified) ---
$poStatuses = ['Ordered', 'Received', 'Cancelled']; // UPDATED
$currentPOStatuses = ['Ordered'];                   // UPDATED
$historyPOStatuses = ['Received', 'Cancelled'];     // Remains the same
$stockReceiveStatus = 'Received';                   // Remains the same

// Define the hierarchy for new PO statuses
$poStatusHierarchy = [
    'Ordered'   => 1,
    'Received'  => 2, // Terminal state (stock updated)
    'Cancelled' => 3  // Terminal state
];
$jsPoStatusHierarchy = json_encode($poStatusHierarchy); // For JavaScript

// Initialize data arrays
$suppliers = [];
$products = [];
$currentPurchaseOrders = [];
$historyPurchaseOrders = [];

try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $db_username, $db_password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    $dbError = "Database Connection failed: " . $e->getMessage();
    error_log("Purchase Order Page DB Error: " . $e->getMessage());
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        send_json_response(false, 'Database connection error.', 500);
    }
    $pdo = null;
}

// ==============================================
// --- PROCESS ACTIONS (Create PO, Update Status) ---
// ==============================================
if ($pdo && empty($dbError) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? null;
    $currentAdminUserId = $_SESSION['user_id'];

    if ($action === 'create_po') {
        $supplierId = filter_input(INPUT_POST, 'supplier_id', FILTER_VALIDATE_INT);
        $productId = $_POST['product_id'] ?? null;
        $quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);
        $costPerItemInput = $_POST['cost_per_item'] ?? '';
        $expectedDeliveryDate = trim($_POST['expected_delivery_date'] ?? '');
        $notes = trim(filter_input(INPUT_POST, 'notes', FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES));

        if (empty($supplierId)) $formError = 'Please select a supplier.';
        elseif (empty($productId)) $formError = 'Please select a product.';
        elseif ($quantity === false || $quantity < 1) $formError = 'Please enter a valid quantity (1+).';
        elseif ($costPerItemInput === '' || !is_numeric($costPerItemInput) || $costPerItemInput < 0) $formError = 'Please enter a valid cost per item (0+).';
        elseif (!empty($expectedDeliveryDate)) { $d = DateTime::createFromFormat('Y-m-d', $expectedDeliveryDate); if (!$d || $d->format('Y-m-d') !== $expectedDeliveryDate || $d < new DateTime('today')) { $formError = 'Expected Delivery Date must be today or a future date (YYYY-MM-DD).'; } }

        if (empty($formError)) {
            $costPerItem = floatval($costPerItemInput);
            $totalCost = $quantity * $costPerItem;

            try {
                $pdo->beginTransaction();
                $sqlPO = "INSERT INTO PurchaseOrders (SupplierID, PerformedByUserID, OrderDate, ExpectedDeliveryDate, Status, TotalCost, Notes)
                          VALUES (:supplier_id, :user_id, NOW(), :delivery_date, :status, :total_cost, :notes)";
                $stmtPO = $pdo->prepare($sqlPO);
                $stmtPO->execute([
                    ':supplier_id' => $supplierId,
                    ':user_id' => $currentAdminUserId,
                    ':delivery_date' => !empty($expectedDeliveryDate) ? $expectedDeliveryDate : null,
                    ':status' => 'Ordered', // UPDATED initial status
                    ':total_cost' => $totalCost,
                    ':notes' => $notes ?: null
                ]);
                $purchaseOrderId = $pdo->lastInsertId();

                $sqlItem = "INSERT INTO PurchaseOrderItems (PurchaseOrderID, ProductID, QuantityOrdered, CostPerItem)
                            VALUES (:po_id, :product_id, :quantity, :cost)";
                $stmtItem = $pdo->prepare($sqlItem);
                $stmtItem->execute([
                    ':po_id' => $purchaseOrderId, ':product_id' => $productId,
                    ':quantity' => $quantity, ':cost' => $costPerItem
                ]);

                $logDesc = "Admin (ID: {$currentAdminUserId}) created Purchase Order #{$purchaseOrderId} for Supplier ID {$supplierId}";
                $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'Purchase Order Created', ?, 'PurchaseOrder', ?)");
                $logStmt->execute([$currentAdminUserId, $purchaseOrderId, $logDesc]);

                $pdo->commit();
                $_SESSION['flash_message'] = "Purchase Order #{$purchaseOrderId} created successfully with status 'Ordered'.";
                header("Location: adminPurchaseOrder.php"); exit();

            } catch (Exception $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log("Create PO Error: " . $e->getMessage());
                if ($e instanceof PDOException && $e->getCode() == '23000') {
                     if (stripos($e->getMessage(), 'ProductID')) { $formError = "Error: Invalid Product selected or constraint violation."; }
                     elseif (stripos($e->getMessage(), 'SupplierID')) { $formError = "Error: Invalid Supplier selected or constraint violation."; }
                     else { $formError = "Database error: Could not create Purchase Order due to a data conflict."; }
                } else { $formError = "An unexpected database error occurred while creating the PO."; }
            }
        }
    }
    elseif ($action === 'update_po_status') {
        if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type_id']) || (int)$_SESSION['user_type_id'] !== $adminTypeId) {
             send_json_response(false, 'Authentication failure for action.', 403);
        }

        $poId = filter_input(INPUT_POST, 'PurchaseOrderID', FILTER_VALIDATE_INT);
        $newStatus = $_POST['new_status'] ?? null;

        if (!$poId) { send_json_response(false, 'Invalid Purchase Order ID.', 400); }
        if (empty($newStatus) || !in_array($newStatus, $poStatuses)) { // Validate against new $poStatuses
            send_json_response(false, "Invalid Status selected. Allowed statuses are: " . implode(', ', $poStatuses) . ".", 400);
        }

        try {
            $stmtGetCurrent = $pdo->prepare("SELECT Status FROM PurchaseOrders WHERE PurchaseOrderID = ?");
            $stmtGetCurrent->execute([$poId]);
            $currentPO = $stmtGetCurrent->fetch();
            $currentStatus = $currentPO['Status'] ?? null;

            if ($currentStatus === null) { send_json_response(false, "Purchase Order #{$poId} not found.", 404); }
            if ($currentStatus === $newStatus) { send_json_response(true, "Status for PO #{$poId} already set to '$newStatus'. No change.", 200); }

            // --- BEGIN PO STATUS TRANSITION VALIDATION ---
            global $poStatusHierarchy; // Ensure global $poStatusHierarchy is used
            
            // Rule 1: Cannot change status if it's already 'Received' or 'Cancelled' (terminal states)
            if (in_array($currentStatus, ['Received', 'Cancelled'])) {
                send_json_response(false, "PO #{$poId} is already '{$currentStatus}' and its status cannot be changed.", 400);
            }

            // Rule 2: Specific transition rules based on the new status for the simplified flow
            $validTransition = false;
            if ($currentStatus === 'Ordered') {
                if ($newStatus === 'Received' || $newStatus === 'Cancelled') {
                    $validTransition = true;
                }
            }
            // No other transitions are allowed from 'Ordered' if it's not to 'Received' or 'Cancelled'.
            // And no transitions from 'Received' or 'Cancelled' are allowed (covered by Rule 1).

            if (!$validTransition) {
                send_json_response(false, "Invalid status transition from '{$currentStatus}' to '{$newStatus}'. PO #{$poId} can only move from 'Ordered' to 'Received' or 'Cancelled'.", 400);
            }
            // --- END PO STATUS TRANSITION VALIDATION ---

            $shouldIncreaseStock = ($newStatus === $stockReceiveStatus && $currentStatus === 'Ordered'); // Stock only increases when moving from Ordered to Received
            $stockMessage = "";

            $pdo->beginTransaction();

            if ($shouldIncreaseStock) {
                $stmtItems = $pdo->prepare("SELECT ProductID, QuantityOrdered FROM PurchaseOrderItems WHERE PurchaseOrderID = ?");
                $stmtItems->execute([$poId]);
                $poItemsForStock = $stmtItems->fetchAll();

                if (!empty($poItemsForStock)) {
                    $stmtUpdateStock = $pdo->prepare("UPDATE ProductTable SET StockQuantity = StockQuantity + :quantity WHERE Product_ID = :productId");
                    $stmtUpdateReceived = $pdo->prepare("UPDATE PurchaseOrderItems SET QuantityReceived = QuantityOrdered WHERE PurchaseOrderID = ? AND ProductID = ?");

                    foreach ($poItemsForStock as $item) {
                        $quantityToAdd = $item['QuantityOrdered'] ?? 0;
                        $productId = $item['ProductID'] ?? null;
                        if ($productId && $quantityToAdd > 0) {
                            $stmtUpdateStock->execute([':quantity' => $quantityToAdd, ':productId' => $productId]);
                            $stmtUpdateReceived->execute([$poId, $productId]);
                        }
                    }
                    $stockMessage = " Stock levels updated.";
                } else { error_log("Warning: PO #$poId has no items to increase stock for when status changed to Received.");}
            }

            $logDesc = "Admin (ID: {$currentAdminUserId}) updated status for PO #{$poId} from '{$currentStatus}' to '" . htmlspecialchars($newStatus) . "'" . ($shouldIncreaseStock && !empty($poItemsForStock) ? " (Stock Updated)" : "");
            $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'PO Status Update', ?, 'PurchaseOrder', ?)");
            $logStmt->execute([$currentAdminUserId, $poId, $logDesc]);

            $sqlUpdateStatus = "UPDATE PurchaseOrders SET Status = :newStatus WHERE PurchaseOrderID = :poId";
            $stmtUpdateStatus = $pdo->prepare($sqlUpdateStatus);
            $stmtUpdateStatus->execute([':newStatus' => $newStatus, ':poId' => $poId]);

            $pdo->commit();
            $_SESSION['flash_message'] = "PO #$poId status updated to '$newStatus'.$stockMessage";
            send_json_response(true, "PO #$poId status updated.$stockMessage", 200);

        } catch (Exception $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $errorMessage = $e->getMessage();
            error_log("AJAX PO Status Update Error (POID $poId): " . $errorMessage);
            send_json_response(false, 'Error updating PO status: ' . htmlspecialchars($errorMessage), 500);
        }
    }
}

// ==============================================
// --- Fetch Data for Display ---
// ==============================================
if ($pdo && empty($dbError)) {
    try {
        $suppliers = $pdo->query("SELECT SupplierID, SupplierName FROM Suppliers WHERE IsActive = TRUE ORDER BY SupplierName")->fetchAll();
        $products = $pdo->query("SELECT Product_ID, Product_name, StockQuantity FROM ProductTable WHERE IsActive = TRUE ORDER BY Product_name")->fetchAll();

        $baseSqlPOs = "SELECT po.*, s.SupplierName, performed_by.Username as PerformedByUsername
                       FROM PurchaseOrders po
                       JOIN Suppliers s ON po.SupplierID = s.SupplierID
                       LEFT JOIN Users performed_by ON po.PerformedByUserID = performed_by.UserID";

        if(!empty($currentPOStatuses)){ // Uses updated $currentPOStatuses = ['Ordered']
            $inPlaceholdersCurrent = implode(',', array_fill(0, count($currentPOStatuses), '?'));
            $sqlCurrent = $baseSqlPOs . " WHERE po.Status IN ($inPlaceholdersCurrent) ORDER BY po.OrderDate DESC";
            $stmtCurrent = $pdo->prepare($sqlCurrent);
            $stmtCurrent->execute($currentPOStatuses);
            $currentPurchaseOrders = $stmtCurrent->fetchAll();
        }

        if(!empty($historyPOStatuses)){ // Uses $historyPOStatuses = ['Received', 'Cancelled']
            $inPlaceholdersHistory = implode(',', array_fill(0, count($historyPOStatuses), '?'));
            $sqlHistory = $baseSqlPOs . " WHERE po.Status IN ($inPlaceholdersHistory) ORDER BY po.OrderDate DESC";
            $stmtHistory = $pdo->prepare($sqlHistory);
            $stmtHistory->execute($historyPOStatuses);
            $historyPurchaseOrders = $stmtHistory->fetchAll();
        }

    } catch (PDOException $e) {
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching data for display: " . $e->getMessage();
        error_log("PO Page Fetch Error: " . $e->getMessage());
        $suppliers = []; $products = []; $currentPurchaseOrders = []; $historyPurchaseOrders = [];
    }
} else if (!$pdo && empty($dbError)) {
    $dbError = "Database connection is not available. Cannot load purchase order data.";
}

$pageTitle = "Manage Purchase Orders"; 
$currentPage = basename($_SERVER['PHP_SELF']);

require 'adminNav.php';
?>
    <style>
        body { padding-top: 60px; background-color: #f8f9fa; }
        .main { margin-left: 190px; padding: 20px 30px; width: calc(100% - 190px); flex-grow: 1; transition: margin-left 0.3s ease, width 0.3s ease; }
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }
        .main h3 { margin-top: 2rem; margin-bottom: 1rem; text-align: center; color: #444; font-size: 1.5em; }
        .card { border: none; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .card-header { font-weight: bold; }
        .table-container { margin-top: 1.5rem; background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); overflow-x: auto; }
        .table thead th { background-color: #343a40; color: #fff; white-space: nowrap;}
        .table th, .table td { vertical-align: middle; font-size: 0.9em; }
        .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; }
        .status-select { min-width: 130px; max-width: 160px; display: inline-block; height: auto; padding: .3rem .6rem; font-size: .85rem; }
        .status-select option:disabled { color: #999 !important; background-color: #f0f0f0 !important; } /* ADDED/ENSURED for disabled options */
        .status-spinner { vertical-align: text-bottom; margin-left: 5px; width: 1rem; height: 1rem; }
        /* Updated Status colors if needed - 'Pending' is removed, 'Ordered' might need a style */
        .status-ordered { color: #6f42c1 !important; font-weight: bold; } /* Example: Purple for Ordered */
        .status-pending { color: #ffc107 !important; font-weight: bold; } /* Kept if legacy data might have it, though new POs won't */
        .status-shipped { color: #0d6efd !important; font-weight: bold; } /* Kept if legacy data might have it */
        .status-received { color: #198754 !important; font-weight: bold; }
        .status-cancelled { color: #dc3545 !important; font-weight: bold; }
        .status-unknown { color: #6c757d !important; font-style: italic; }
        .alert { margin-bottom: 20px; }
        @media (max-width: 992px) { .main { margin-left: 60px; width: calc(100% - 60px); } }
        @media (max-width: 768px) { .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; } .main h2 { font-size: 1.6em; } .table th, .table td { white-space: normal; } }
    </style>
</head>
<body>

<div class="main">
    <div style="text-align: center;"><h2><i class="bi bi-receipt-cutoff"></i> Manage Purchase Orders</h2></div>

    <div id="messageArea" class="container-fluid" style="max-width: 1140px; margin: 0 auto 20px auto;">
        <?php if (!empty($dbError) && !$pdo): ?>
            <div class='alert alert-danger fw-bold' role='alert'><i class="bi bi-exclamation-octagon-fill"></i> Database Error: <?= nl2br(htmlspecialchars($dbError)) ?><br>Purchase Order management is unavailable.</div>
        <?php elseif (!empty($dbError)): ?>
            <div class='alert alert-warning' role='alert'><?= nl2br(htmlspecialchars($dbError)) ?></div>
        <?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show status-update-alert' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($formError)): ?>
            <div class='alert alert-warning alert-dismissible fade show' role='alert'><?= htmlspecialchars($formError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>
        <?php endif; ?>
    </div>

    <?php if ($pdo && empty($dbError)): ?>
    <div class="mb-3 text-start" style="max-width: 1140px; margin: 0 auto 20px auto;">
        <button class="btn btn-success" type="button" data-bs-toggle="collapse" data-bs-target="#addPurchaseOrderForm" aria-expanded="<?= !empty($formError)? 'true' : 'false' ?>" aria-controls="addPurchaseOrderForm">
            <i class="bi bi-plus-circle-fill"></i> Create New Purchase Order
        </button>
    </div>

    <div class="collapse <?= !empty($formError)? 'show' : '' ?> mb-4" id="addPurchaseOrderForm" style="max-width: 1140px; margin: 0 auto;">
        <div class="card border-primary">
            <div class="card-header bg-primary text-white">
                <i class="bi bi-file-earmark-plus-fill"></i> Create New Purchase Order
            </div>
            <div class="card-body p-4">
                <form method="post" action="adminPurchaseOrder.php#addPurchaseOrderForm" class="row g-3 needs-validation" novalidate>
                    <input type="hidden" name="action" value="create_po">
                    <div class="col-md-6">
                        <label for="supplier_id" class="form-label">Supplier</label>
                        <select id="supplier_id" name="supplier_id" class="form-select" required>
                            <option value="">-- Select Supplier --</option>
                            <?php if (!empty($suppliers)): foreach($suppliers as $supplier): ?>
                                <option value="<?= $supplier['SupplierID'] ?>" <?= (isset($_POST['supplier_id']) && $_POST['supplier_id'] == $supplier['SupplierID']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($supplier['SupplierName']) ?>
                                </option>
                            <?php endforeach; else: ?>
                                <option value="" disabled>No active suppliers found.</option>
                            <?php endif; ?>
                        </select>
                         <div class="invalid-feedback">Please select a supplier.</div>
                    </div>
                    <div class="col-md-6">
                        <label for="expected_delivery_date" class="form-label">Expected Delivery Date (Optional)</label>
                        <input type="date" id="expected_delivery_date" name="expected_delivery_date" class="form-control" value="<?= htmlspecialchars($_POST['expected_delivery_date'] ?? '') ?>" min="<?= date('Y-m-d') ?>">
                    </div>
                     <hr class="my-3 col-12">
                     <h6 class="col-12">Order Item <small class="text-muted">(Single item type per PO)</small></h6>
                     <div class="col-md-5">
                         <label for="product_id" class="form-label">Product</label>
                         <select id="product_id" name="product_id" class="form-select" required>
                             <option value="">-- Select Product --</option>
                             <?php if (!empty($products)): foreach($products as $product): ?>
                                 <option value="<?= htmlspecialchars($product['Product_ID']) ?>" <?= (isset($_POST['product_id']) && $_POST['product_id'] == $product['Product_ID']) ? 'selected' : '' ?>>
                                     <?= htmlspecialchars($product['Product_name']) ?> (Stock: <?= $product['StockQuantity'] ?? 0 ?>)
                                 </option>
                             <?php endforeach; else: ?>
                                 <option value="" disabled>No active products found.</option>
                             <?php endif; ?>
                         </select>
                         <div class="invalid-feedback">Please select a product.</div>
                     </div>
                     <div class="col-md-3">
                         <label for="quantity" class="form-label">Quantity to Order</label>
                         <input type="number" id="quantity" name="quantity" class="form-control" min="1" required value="<?= htmlspecialchars($_POST['quantity'] ?? '1') ?>">
                         <div class="invalid-feedback">Please enter a quantity of 1 or more.</div>
                     </div>
                     <div class="col-md-4">
                         <label for="cost_per_item" class="form-label">Cost Per Item (₱)</label>
                         <input type="number" id="cost_per_item" name="cost_per_item" class="form-control" min="0" step="0.01" required value="<?= htmlspecialchars($_POST['cost_per_item'] ?? '') ?>">
                         <div class="invalid-feedback">Please enter a valid cost.</div>
                     </div>
                     <div class="col-12">
                         <label for="notes" class="form-label">Notes (Optional)</label>
                         <textarea id="notes" name="notes" class="form-control" rows="3"><?= htmlspecialchars($_POST['notes'] ?? '') ?></textarea>
                     </div>
                    <div class="col-12 text-end mt-3">
                        <button type="button" class="btn btn-outline-secondary me-2" data-bs-toggle="collapse" data-bs-target="#addPurchaseOrderForm">Close</button>
                        <button type="submit" class="btn btn-primary" <?= (empty($suppliers) || empty($products)) ? 'disabled title="Cannot create PO: Missing suppliers or products."' : '' ?>>
                            <i class="bi bi-send-plus-fill"></i> Create PO
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <h3 class="mt-5"><i class="bi bi-list-stars"></i> Current Purchase Orders <small class="text-muted fs-6">(Mainly 'Ordered')</small></h3>
    <div class="table-container">
        <div class="table-responsive">
            <table id="currentPurchaseOrdersTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                <thead class="table-dark">
                    <tr>
                        <th>PO ID</th><th>Supplier</th><th>Order Date</th><th>Expected Delivery</th>
                        <th class="text-end">Total Cost</th><th>Placed By</th>
                        <th style="min-width:180px;">Status</th><th class="text-center no-sort">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($currentPurchaseOrders)): foreach ($currentPurchaseOrders as $po): ?>
                        <tr id="po-row-current-<?= $po['PurchaseOrderID'] ?>">
                            <td><?= htmlspecialchars($po['PurchaseOrderID']) ?></td>
                            <td><?= htmlspecialchars($po['SupplierName'] ?? 'N/A') ?></td>
                            <td data-sort="<?= strtotime($po['OrderDate']) ?>"><?= htmlspecialchars(date("Y-m-d H:i", strtotime($po['OrderDate']))) ?></td>
                            <td data-sort="<?= !empty($po['ExpectedDeliveryDate']) ? strtotime($po['ExpectedDeliveryDate']) : 0 ?>"><?= !empty($po['ExpectedDeliveryDate']) ? htmlspecialchars(date("Y-m-d", strtotime($po['ExpectedDeliveryDate']))) : 'N/A' ?></td>
                            <td class="text-end">₱<?= htmlspecialchars(number_format($po['TotalCost'] ?? 0.00, 2)) ?></td>
                            <td><?= htmlspecialchars($po['PerformedByUsername'] ?? 'N/A') ?></td>
                            <td>
                                <div class="d-flex align-items-center">
                                    <select class="form-select form-select-sm status-select"
                                            data-po-id="<?= htmlspecialchars($po['PurchaseOrderID']) ?>"
                                            data-original-status="<?= htmlspecialchars($po['Status']) ?>"
                                            onchange="updatePOStatus(this)">
                                        <?php foreach ($poStatuses as $status): // Use new simplified $poStatuses ?>
                                            <option value="<?= htmlspecialchars($status) ?>" <?= ($po['Status'] == $status) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($status) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <span class="spinner-border spinner-border-sm status-spinner ms-2" role="status" aria-hidden="true" style="display: none;"></span>
                                </div>
                            </td>
                            <td class="text-center text-nowrap">
                                 <a href="adminViewPurchaseOrder.php?po_id=<?= htmlspecialchars($po['PurchaseOrderID']) ?>" class="btn btn-info btn-sm" title="View PO Details">
                                    <i class="bi bi-eye-fill"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <hr class="my-5">

    <h3><i class="bi bi-check-all"></i> Purchase Order History <small class="text-muted fs-6">(Received, Cancelled)</small></h3>
     <div class="table-container">
        <div class="table-responsive">
            <table id="historyPurchaseOrdersTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                <thead class="table-dark">
                    <tr>
                        <th>PO ID</th><th>Supplier</th><th>Order Date</th><th>Expected Delivery</th>
                        <th class="text-end">Total Cost</th><th>Placed By</th><th>Final Status</th>
                        <th class="text-center no-sort">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($historyPurchaseOrders)): foreach ($historyPurchaseOrders as $po):
                        $statusClass = '';
                        $statusTextLower = strtolower($po['Status'] ?? 'unknown');
                        if ($statusTextLower === 'received') $statusClass = 'status-received';
                        elseif ($statusTextLower === 'cancelled') $statusClass = 'status-cancelled';
                        else $statusClass = 'status-unknown'; // Should not happen with new statuses
                    ?>
                        <tr>
                            <td><?= htmlspecialchars($po['PurchaseOrderID']) ?></td>
                            <td><?= htmlspecialchars($po['SupplierName'] ?? 'N/A') ?></td>
                            <td data-sort="<?= strtotime($po['OrderDate']) ?>"><?= htmlspecialchars(date("Y-m-d H:i", strtotime($po['OrderDate']))) ?></td>
                            <td data-sort="<?= !empty($po['ExpectedDeliveryDate']) ? strtotime($po['ExpectedDeliveryDate']) : 0 ?>"><?= !empty($po['ExpectedDeliveryDate']) ? htmlspecialchars(date("Y-m-d", strtotime($po['ExpectedDeliveryDate']))) : 'N/A' ?></td>
                            <td class="text-end">₱<?= htmlspecialchars(number_format($po['TotalCost'] ?? 0.00, 2)) ?></td>
                            <td><?= htmlspecialchars($po['PerformedByUsername'] ?? 'N/A') ?></td>
                            <td><span class="<?= $statusClass ?>"><?= htmlspecialchars($po['Status']) ?></span></td>
                            <td class="text-center text-nowrap">
                                <a href="adminViewPurchaseOrder.php?po_id=<?= htmlspecialchars($po['PurchaseOrderID']) ?>" class="btn btn-info btn-sm" title="View PO Details">
                                    <i class="bi bi-eye-fill"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div><?php require 'adminFooter.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.bootstrap5.js"></script>

<script>
    const poStatusHierarchy = JSON.parse('<?= $jsPoStatusHierarchy ?>'); // Use the PO specific hierarchy

    function initializePOStatusDropdowns() {
        document.querySelectorAll('#currentPurchaseOrdersTable .status-select').forEach(select => {
            const currentPOStatus = select.dataset.originalStatus || select.value;
            // const currentRank = poStatusHierarchy[currentPOStatus] || 0; // Not strictly needed for this simplified logic

            // Ensure data-original-status is set from PHP initial render
            if (select.dataset.originalStatus === undefined) {
                select.dataset.originalStatus = select.value;
            }
            
            Array.from(select.options).forEach(option => {
                const optionStatus = option.value;
                let shouldBeDisabled = false;

                if (optionStatus === currentPOStatus) {
                    shouldBeDisabled = false; // Current status is always selectable (no change)
                } else {
                    if (currentPOStatus === 'Received' || currentPOStatus === 'Cancelled') {
                        shouldBeDisabled = true; // Terminal states, no other options allowed
                    } else if (currentPOStatus === 'Ordered') {
                        // From 'Ordered', can only go to 'Received' or 'Cancelled'
                        if (optionStatus !== 'Received' && optionStatus !== 'Cancelled') {
                            shouldBeDisabled = true;
                        }
                    } else {
                        // Should not happen with well-defined current statuses
                        shouldBeDisabled = true; 
                    }
                }
                option.disabled = shouldBeDisabled;
                option.style.color = shouldBeDisabled ? '#999' : '';
                option.style.backgroundColor = shouldBeDisabled ? '#f0f0f0' : '';
            });
        });
    }

    function updatePOStatus(selectElement) {
        const select = $(selectElement);
        const poId = select.data('po-id');
        const newStatus = select.val();
        const originalStatus = select.data('original-status'); 
        const spinner = select.siblings('.status-spinner');
        const stockReceiveStatusJS = '<?= $stockReceiveStatus ?>';

        if (!newStatus || newStatus === originalStatus) { 
            initializePOStatusDropdowns(); // Re-check options if selection reverted
            return; 
        }

        let confirmMsg = `Are you sure you want to update PO #${poId} status from "${originalStatus}" to "${newStatus}"?`;
        if (newStatus === stockReceiveStatusJS && originalStatus === 'Ordered') { // Only confirm stock for Ordered -> Received
            confirmMsg += `\n\nWARNING: This will add the ordered quantities to product stock levels. Proceed only if items are physically received.`;
        }

        if (!confirm(confirmMsg)) {
             select.val(originalStatus); 
             initializePOStatusDropdowns(); // Re-apply disabled states
             return;
        }

        select.prop('disabled', true);
        spinner.show();
        $('#messageArea .status-update-alert').remove();

        const formData = new FormData();
        formData.append('action', 'update_po_status');
        formData.append('PurchaseOrderID', poId);
        formData.append('new_status', newStatus);

        fetch('adminPurchaseOrder.php', {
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
                     catch (e) { throw new Error(text.substring(0, 300) || `Server Error (${response.status})`); }
                 });
             }
            const contentType = response.headers.get("content-type");
             if (contentType && contentType.indexOf("application/json") !== -1) { return response.json(); }
             else {
                return response.text().then(text => {
                    console.error("Received non-JSON response:", text);
                    throw new Error("An unexpected response format was received from the server. Check console for details.");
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
            console.error('PO Status Update Error:', error);
            $('#messageArea').prepend(`<div class='alert alert-danger alert-dismissible fade show status-update-alert'>Update failed for PO #${poId}: ${error.message}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
            select.val(originalStatus);
            select.prop('disabled', false); // Re-enable on error
            initializePOStatusDropdowns(); // Re-apply disabled states
        })
        .finally(() => {
            if (!select.prop('disabled')) { // If not disabled (e.g. after error and re-enable)
                spinner.hide();
            }
            setTimeout(() => {
                $('#messageArea .status-update-alert').fadeOut('slow', function(){ $(this).remove(); });
            }, 7000);
        });
    }

    (function () {
        'use strict';
        $(document).ready(function() {
            // Ensure data-original-status is properly initialized on each select by PHP initially
            // The line `data-original-status="<?= htmlspecialchars($po['Status']) ?>"` in PHP handles this.
            initializePOStatusDropdowns();

            $('#currentPurchaseOrdersTable').on('draw.dt', function () {
                initializePOStatusDropdowns(); // Re-initialize for newly drawn rows
            });


            setTimeout(function() {
                $('#messageArea .alert:not(.status-update-alert)').fadeOut('slow', function() { $(this).remove(); });
            }, 5000);

            const initTable = (tableId, searchPlaceholder, emptyMsg, columnDefs) => {
                if ($.fn.dataTable && document.getElementById(tableId)) {
                    try {
                        new DataTable(`#${tableId}`, {
                            pageLength: 10,
                            order: tableId === 'currentPurchaseOrdersTable' ? [[2, 'desc']] : [[2, 'desc']], // Default sort: Order Date
                            columnDefs: columnDefs,
                            language: {
                                search: "_INPUT_", searchPlaceholder: searchPlaceholder,
                                emptyTable: emptyMsg, lengthMenu: "Show _MENU_ POs",
                                info: "Showing _START_ to _END_ of _TOTAL_ POs",
                                infoEmpty: "Showing 0 POs",
                                infoFiltered: "(filtered from _MAX_ total POs)",
                                paginate: { "first": "&laquo;", "last": "&raquo;", "next": "&rsaquo;", "previous": "&lsaquo;" }
                            }
                        });
                    } catch (e) {
                        console.error(`Error initializing DataTable for ${tableId}:`, e);
                        $('#messageArea').prepend(`<div class='alert alert-warning alert-dismissible fade show' role='alert'>Could not initialize table features for ${tableId.replace('Table','')}.<button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>`);
                    }
                }
            };
            // For current POs, status is column 6, actions is 7 (0-indexed)
            initTable('currentPurchaseOrdersTable', 'Filter current POs...', 'No current purchase orders found (status: Ordered).', [{ orderable: false, targets: [6, 7] }]);
            // For history POs, actions is column 7
            initTable('historyPurchaseOrdersTable', 'Filter PO history...', 'No received or cancelled purchase orders found.', [{ orderable: false, targets: 7 }]);


            const forms = document.querySelectorAll('.needs-validation');
            Array.from(forms).forEach(form => {
                form.addEventListener('submit', event => {
                    if (!form.checkValidity()) { event.preventDefault(); event.stopPropagation(); }
                    form.classList.add('was-validated');
                }, false);
            });
        });
    })();
</script>

</body>
</html>
<?php
if ($pdo) { $pdo = null; }
?>