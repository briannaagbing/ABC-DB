<?php
// adminPurchaseOrder.php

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
        header("Location: signIn.php"); // Redirect to sign-in page
        exit();
    }
}
$loggedInAdminUserId = $_SESSION['user_id']; // For logging actions, if needed
// =============================================

// --- Helper Function for JSON responses ---
function send_json_response($success, $message, $httpCode = 200, $data = []) {
    if (PHP_SAPI !== 'cli' && !headers_sent()) { // Ensure headers aren't already sent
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
$db_username = "root"; // Renamed
$db_password = "";     // Renamed
$database = "ABC_DB";
$pdo = null;
$dbError = '';
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);
$formError = '';

// --- Define PO Statuses ---
$poStatuses = ['Pending', 'Ordered', 'Shipped', 'Received', 'Cancelled'];
$currentPOStatuses = ['Pending', 'Ordered', 'Shipped'];
$historyPOStatuses = ['Received', 'Cancelled'];
$stockReceiveStatus = 'Received';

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
                    ':status' => 'Pending',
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
                $_SESSION['flash_message'] = "Purchase Order #{$purchaseOrderId} created successfully.";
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
        if (empty($newStatus) || !in_array($newStatus, $poStatuses)) { send_json_response(false, 'Invalid Status selected.', 400); }

        try {
            $stmtGetCurrent = $pdo->prepare("SELECT Status FROM PurchaseOrders WHERE PurchaseOrderID = ?");
            $stmtGetCurrent->execute([$poId]);
            $currentPO = $stmtGetCurrent->fetch();
            $currentStatus = $currentPO['Status'] ?? null;

            if ($currentStatus === null) { send_json_response(false, "Purchase Order #{$poId} not found.", 404); }
            if ($currentStatus === $newStatus) { send_json_response(true, "Status for PO #{$poId} already set to '$newStatus'. No change.", 200); }

            $shouldIncreaseStock = ($newStatus === $stockReceiveStatus && $currentStatus !== $stockReceiveStatus);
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
                } else { error_log("Warning: PO #$poId has no items to increase stock for.");}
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
            send_json_response(false, 'Error updating PO status: ' . $errorMessage, 500);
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

        if(!empty($currentPOStatuses)){
            $inPlaceholdersCurrent = implode(',', array_fill(0, count($currentPOStatuses), '?'));
            $sqlCurrent = $baseSqlPOs . " WHERE po.Status IN ($inPlaceholdersCurrent) ORDER BY po.OrderDate DESC";
            $stmtCurrent = $pdo->prepare($sqlCurrent);
            $stmtCurrent->execute($currentPOStatuses);
            $currentPurchaseOrders = $stmtCurrent->fetchAll();
        }

        if(!empty($historyPOStatuses)){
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

$pageTitle = "Manage Purchase Orders"; // Set page title for adminNav
$currentPage = basename($_SERVER['PHP_SELF']);
// $admin_username for nav is handled by adminNav.php via session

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
        .status-spinner { vertical-align: text-bottom; margin-left: 5px; width: 1rem; height: 1rem; }
        .status-pending { color: #ffc107 !important; font-weight: bold; }
        .status-ordered { color: #6f42c1 !important; font-weight: bold; }
        .status-shipped { color: #0d6efd !important; font-weight: bold; }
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
                            <?php if (!empty($suppliers)): ?>
                                <?php foreach($suppliers as $supplier): ?>
                                    <option value="<?= $supplier['SupplierID'] ?>" <?= (isset($_POST['supplier_id']) && $_POST['supplier_id'] == $supplier['SupplierID']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($supplier['SupplierName']) ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <option value="" disabled>No active suppliers found. Please add suppliers first.</option>
                            <?php endif; ?>
                        </select>
                         <div class="invalid-feedback">Please select a supplier.</div>
                    </div>
                    <div class="col-md-6">
                        <label for="expected_delivery_date" class="form-label">Expected Delivery Date (Optional)</label>
                        <input type="date" id="expected_delivery_date" name="expected_delivery_date" class="form-control" value="<?= htmlspecialchars($_POST['expected_delivery_date'] ?? '') ?>" min="<?= date('Y-m-d') ?>">
                        <div class="invalid-feedback">Please enter a valid future or current date.</div>
                    </div>

                     <hr class="my-3 col-12">
                     <h6 class="col-12">Order Item <small class="text-muted">(This form creates a PO with one item type. For multiple items, create separate POs or enhance this form.)</small></h6>

                     <div class="col-md-5">
                         <label for="product_id" class="form-label">Product</label>
                         <select id="product_id" name="product_id" class="form-select" required>
                             <option value="">-- Select Product --</option>
                             <?php if (!empty($products)): ?>
                                 <?php foreach($products as $product): ?>
                                     <option value="<?= htmlspecialchars($product['Product_ID']) ?>" <?= (isset($_POST['product_id']) && $_POST['product_id'] == $product['Product_ID']) ? 'selected' : '' ?>>
                                         <?= htmlspecialchars($product['Product_name']) ?> (Current Stock: <?= $product['StockQuantity'] ?? 0 ?>)
                                     </option>
                                 <?php endforeach; ?>
                             <?php else: ?>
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
                         <div class="invalid-feedback">Please enter a valid cost (e.g., 100.50).</div>
                     </div>

                     <div class="col-12">
                         <label for="notes" class="form-label">Notes (Optional)</label>
                         <textarea id="notes" name="notes" class="form-control" rows="3"><?= htmlspecialchars($_POST['notes'] ?? '') ?></textarea>
                     </div>

                    <div class="col-12 text-end mt-3">
                        <button type="button" class="btn btn-outline-secondary me-2" data-bs-toggle="collapse" data-bs-target="#addPurchaseOrderForm">Close Form</button>
                        <button type="submit" class="btn btn-primary" <?= (empty($suppliers) || empty($products)) ? 'disabled title="Cannot create PO: Missing suppliers or products."' : '' ?>>
                            <i class="bi bi-send-plus-fill"></i> Create Purchase Order
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <h3 class="mt-5"><i class="bi bi-list-stars"></i> Current Purchase Orders <small class="text-muted fs-6">(Pending, Ordered, Shipped)</small></h3>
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
                    <?php if (!empty($currentPurchaseOrders)): ?>
                        <?php foreach ($currentPurchaseOrders as $po): ?>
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
                                <td class="text-center text-nowrap">
                                     <a href="adminViewPurchaseOrder.php?po_id=<?= htmlspecialchars($po['PurchaseOrderID']) ?>" class="btn btn-info btn-sm" title="View PO Details">
                                        <i class="bi bi-eye-fill"></i>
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
                    <?php if (!empty($historyPurchaseOrders)): ?>
                        <?php foreach ($historyPurchaseOrders as $po):
                            $statusClass = '';
                            $statusTextLower = strtolower($po['Status'] ?? 'unknown');
                            if ($statusTextLower === 'received') $statusClass = 'status-received';
                            elseif ($statusTextLower === 'cancelled') $statusClass = 'status-cancelled';
                            else $statusClass = 'status-unknown';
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
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php elseif (!$pdo && !empty($dbError)): ?>
        <?php endif; ?>

</div><?php require 'adminFooter.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.bootstrap5.js"></script>

<script>
    function updatePOStatus(selectElement) {
        const select = $(selectElement);
        const poId = select.data('po-id');
        const newStatus = select.val();
        const originalStatus = select.data('original-status'); // Get original status
        const spinner = select.siblings('.status-spinner');
        const stockReceiveStatusJS = '<?= $stockReceiveStatus ?>';

        if (!newStatus || newStatus === originalStatus) { return; }

        let confirmMsg = `Are you sure you want to update PO #${poId} status from "${originalStatus}" to "${newStatus}"?`;
        if (newStatus === stockReceiveStatusJS && originalStatus !== stockReceiveStatusJS) {
            confirmMsg += `\n\nWARNING: This will add the ordered quantities to product stock levels. Proceed only if items are physically received.`;
        }

        if (!confirm(confirmMsg)) {
             select.val(originalStatus); return;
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
                throw new Error(data.message || 'Update failed on server for an unknown reason.');
            }
        })
        .catch(error => {
            console.error('PO Status Update Error:', error);
            $('#messageArea').prepend(`<div class='alert alert-danger alert-dismissible fade show status-update-alert'>Update failed for PO #${poId}: ${error.message}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
            select.val(originalStatus);
        })
        .finally(() => {
            if ($(`#messageArea .status-update-alert:contains('PO #${poId}')`).hasClass('alert-danger') || select.val() === originalStatus) {
                 select.prop('disabled', false);
            }
            spinner.hide();
            setTimeout(() => {
                $('#messageArea .status-update-alert').fadeOut('slow', function(){ $(this).remove(); });
            }, 7000);
        });
    }

    (function () {
        'use strict';
        $(document).ready(function() {
            $('.status-select').each(function() {
                $(this).data('original-status', $(this).val());
            });

            setTimeout(function() {
                $('#messageArea .alert:not(.status-update-alert)').fadeOut('slow', function() { $(this).remove(); });
            }, 5000);

            const initTable = (tableId, searchPlaceholder, emptyMsg) => {
                if ($.fn.dataTable && document.getElementById(tableId)) {
                    try {
                        new DataTable(`#${tableId}`, {
                            pageLength: 10,
                            order: [[2, 'desc']],
                            columnDefs: [
                                { orderable: false, targets: 'no-sort' }, // Use class 'no-sort' on TH if you want to target by class
                                { orderable: false, targets: [6, 7] },
                                { type: 'num-fmt', targets: 4 }
                            ],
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
            initTable('currentPurchaseOrdersTable', 'Filter current POs...', 'No current purchase orders found.');
            initTable('historyPurchaseOrdersTable', 'Filter PO history...', 'No received or cancelled purchase orders found.');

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