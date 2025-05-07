<?php
// adminViewPurchaseOrder.php (Assumed filename)
// Displays details for a specific Purchase Order.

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
// --- If execution continues, the user IS an authenticated Admin ---
// =============================================

// --- Helper Function for JSON responses (if needed for future AJAX on this page) ---
/*
function send_json_response($success, $message, $httpCode = 200, $data = []) {
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        http_response_code($httpCode);
        header('Content-Type: application/json');
    } elseif (PHP_SAPI !== 'cli' && headers_sent()) {
        error_log("send_json_response: Headers already sent for message: {$message}. Cannot set HTTP code {$httpCode} or Content-Type.");
    }
    $response = ['success' => (bool)$success, 'message' => $message];
    if (!empty($data)) { $response = array_merge($response, $data); }
    echo json_encode($response);
    exit();
}
*/

// --- Configuration & DB Connection ---
$host = "localhost";
$db_username = "root"; // Renamed. Use a dedicated user in production
$db_password = "";     // Renamed. Use a strong password in production
$database = "ABC_DB";
$pdo = null;
$dbError = '';
$pageTitle = 'View Purchase Order'; // Default Title

// Initialize data variables
$purchaseOrder = null;
$poItems = [];
// CORRECTED: Expect 'po_id' from URL to match links from adminPurchaseOrder.php
$po_id = filter_input(INPUT_GET, 'po_id', FILTER_VALIDATE_INT);

// --- Validate PO ID ---
if (!$po_id) {
    if (session_status() === PHP_SESSION_NONE) session_start(); // Ensure session for flash message
    $_SESSION['flash_error'] = "Invalid or missing Purchase Order ID specified.";
    header("Location: adminPurchaseOrder.php"); // Redirect back to the list
    exit();
}

// --- Connect to Database & Fetch Data ---
try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $db_username, $db_password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    // --- Fetch Purchase Order Header ---
    $sqlPO = "SELECT po.*, s.SupplierName, performed_by.Username as PlacedByUsername
              FROM PurchaseOrders po
              LEFT JOIN Suppliers s ON po.SupplierID = s.SupplierID
              LEFT JOIN Users performed_by ON po.PerformedByUserID = performed_by.UserID
              WHERE po.PurchaseOrderID = ?"; // Use positional placeholder
    $stmtPO = $pdo->prepare($sqlPO);
    $stmtPO->execute([$po_id]); // Pass $po_id in an array
    $purchaseOrder = $stmtPO->fetch();

    if (!$purchaseOrder) {
        if (session_status() === PHP_SESSION_NONE) session_start();
        $_SESSION['flash_error'] = "Purchase Order #" . htmlspecialchars($po_id) . " not found.";
        header("Location: adminPurchaseOrder.php");
        exit();
    }
    $pageTitle = "Details for Purchase Order #" . htmlspecialchars($purchaseOrder['PurchaseOrderID']);

    // --- Fetch Purchase Order Items ---
    $sqlItems = "SELECT poi.POItemID, poi.ProductID, poi.QuantityOrdered, poi.CostPerItem, poi.QuantityReceived, poi.LineCost,
                        p.Product_name
                 FROM PurchaseOrderItems poi
                 LEFT JOIN ProductTable p ON poi.ProductID = p.Product_ID
                 WHERE poi.PurchaseOrderID = ?
                 ORDER BY p.Product_name ASC";
    $stmtItems = $pdo->prepare($sqlItems);
    $stmtItems->execute([$po_id]); // Pass $po_id in an array
    $poItems = $stmtItems->fetchAll();

} catch (PDOException $e) {
    $dbError = "Database Connection or Query Failed: " . $e->getMessage();
    error_log("View PO Page DB Error (PO ID: " . htmlspecialchars($po_id) . "): " . $e->getMessage());
    $purchaseOrder = null; $poItems = []; $pdo = null;
}

// Variables for adminNav.php
$currentPage = "adminPurchaseOrder.php";
// $admin_username handled by adminNav.php from session

// --- Flash messages from session (usually from redirects) ---
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);

require 'adminNav.php'; // Assumes this includes HTML head, body start, header, sidenav
?>
    <style>
        body { padding-top: 60px; background-color: #f8f9fa; }
        .main { margin-left: 190px; padding: 20px 30px; width: calc(100% - 190px); flex-grow: 1; transition: margin-left 0.3s ease, width 0.3s ease; }
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }
        .card { border: 1px solid #dee2e6; box-shadow: 0 1px 3px rgba(0,0,0,0.04); margin-bottom: 1.5rem; }
        .card-header { font-weight: bold; background-color: #e9ecef; border-bottom: 1px solid #dee2e6;}
        .table-container { background-color: #fff; padding: 0; border: 1px solid #dee2e6; border-radius: .25rem; box-shadow: 0 1px 3px rgba(0,0,0,0.04); overflow-x: auto; }
        .table th, .table td { vertical-align: middle; font-size: 0.9em; }
        .table thead th { background-color: #343a40; color: #fff; white-space: nowrap; border-color: #495057;}
        .table tfoot td { font-weight: bold; background-color: #f8f9fa; }
        .detail-label { font-weight: 600; color: #495057; display: inline-block; min-width: 150px; margin-bottom: 0.2rem;}
        .detail-value { display: block; margin-bottom: 0.75rem; word-break: break-word;}
        .breadcrumb { background-color: #e9ecef; padding: 0.75rem 1rem; font-size: 0.9rem; border-radius: .25rem;}
        .breadcrumb-item a { text-decoration: none; }
        .breadcrumb-item.active { color: #6c757d; }
        .alert { margin-bottom: 20px; }
        .status-pending { color: #ffc107 !important; font-weight: bold; }
        .status-ordered { color: #6f42c1 !important; font-weight: bold; }
        .status-shipped { color: #0d6efd !important; font-weight: bold; }
        .status-received { color: #198754 !important; font-weight: bold; }
        .status-cancelled { color: #dc3545 !important; font-weight: bold; }
        .status-unknown { color: #6c757d !important; font-style: italic; }

        @media (max-width: 992px) { .main { margin-left: 60px; width: calc(100% - 60px); } }
        @media (max-width: 768px) { .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; } .main h2 { font-size: 1.6em; } .table th, .table td { white-space: normal; } }
    </style>
<div class="main">
    <nav aria-label="breadcrumb">
      <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="adminHome.php"><i class="bi bi-house-fill"></i> Dashboard</a></li>
        <li class="breadcrumb-item"><a href="adminPurchaseOrder.php">Manage Purchase Orders</a></li>
        <li class="breadcrumb-item active" aria-current="page">
            <?= htmlspecialchars($pageTitle) ?>
        </li>
      </ol>
    </nav>

    <div style="text-align: center;"><h2><i class="bi bi-file-earmark-medical-fill"></i> <?= htmlspecialchars($pageTitle) ?></h2></div>

    <div id="messageArea" class="container-fluid" style="max-width: 1140px; margin: 0 auto 20px auto;">
        <?php if (!empty($dbError) && !$pdo && $po_id): ?>
            <div class='alert alert-danger fw-bold' role='alert'><i class="bi bi-exclamation-octagon-fill"></i> Database Connection Error: <?= nl2br(htmlspecialchars($dbError)) ?><br>Purchase Order details cannot be displayed.</div>
        <?php elseif (!empty($dbError)): ?>
            <div class='alert alert-warning' role='alert'><?= nl2br(htmlspecialchars($dbError)) ?></div>
        <?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
    </div>

    <?php if ($purchaseOrder && empty($dbError)): ?>
        <div class="card mb-4">
            <div class="card-header bg-secondary text-white">
                <i class="bi bi-info-circle-fill"></i> Purchase Order Summary
            </div>
            <div class="card-body p-4">
                <div class="row gy-3">
                    <div class="col-md-6 col-lg-4">
                        <span class="detail-label">PO ID:</span>
                        <span class="detail-value fw-bold"><?= htmlspecialchars($purchaseOrder['PurchaseOrderID']) ?></span>
                    </div>
                    <div class="col-md-6 col-lg-4">
                        <span class="detail-label">Supplier:</span>
                        <span class="detail-value"><?= htmlspecialchars($purchaseOrder['SupplierName'] ?? 'N/A') ?> (ID: <?= htmlspecialchars($purchaseOrder['SupplierID']) ?>)</span>
                    </div>
                     <div class="col-md-6 col-lg-4">
                         <span class="detail-label">Placed By Admin:</span>
                        <span class="detail-value">
                            <?= htmlspecialchars($purchaseOrder['PlacedByUsername'] ?? 'N/A') ?>
                            (ID: <?= htmlspecialchars($purchaseOrder['PerformedByUserID'] ?? 'N/A') ?>)
                        </span>
                    </div>
                    <div class="col-md-6 col-lg-4">
                        <span class="detail-label">Order Date:</span>
                        <span class="detail-value"><?= htmlspecialchars(date("M d, Y, h:i A", strtotime($purchaseOrder['OrderDate']))) ?></span>
                    </div>
                    <div class="col-md-6 col-lg-4">
                        <span class="detail-label">Expected Delivery:</span>
                        <span class="detail-value"><?= !empty($purchaseOrder['ExpectedDeliveryDate']) ? htmlspecialchars(date("M d, Y", strtotime($purchaseOrder['ExpectedDeliveryDate']))) : 'Not Specified' ?></span>
                    </div>
                    <div class="col-md-6 col-lg-4">
                        <span class="detail-label">Current Status:</span>
                        <span class="detail-value fw-bold status-<?= strtolower(htmlspecialchars($purchaseOrder['Status'])) ?>"><?= htmlspecialchars($purchaseOrder['Status']) ?></span>
                    </div>
                    <div class="col-md-6 col-lg-4">
                         <span class="detail-label">Total Cost:</span>
                         <span class="detail-value fs-5 fw-bold text-primary">₱<?= htmlspecialchars(number_format($purchaseOrder['TotalCost'] ?? 0.00, 2)) ?></span>
                     </div>
                     <?php if (!empty($purchaseOrder['Notes'])): ?>
                        <div class="col-12 mt-2">
                             <span class="detail-label">Notes/Remarks:</span>
                             <div class="detail-value bg-light p-2 rounded border" style="white-space: pre-wrap;"><?= nl2br(htmlspecialchars($purchaseOrder['Notes'])) ?></div>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="mt-3 border-top pt-3 text-end">
                     <a href="adminPurchaseOrder.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left-circle"></i> Back to PO List</a>
                </div>
            </div>
        </div>

        <div class="card table-container">
            <div class="card-header bg-light">
                <i class="bi bi-list-ol"></i> Items in this Purchase Order
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover table-striped mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th>Item ID (PO)</th>
                                <th>Product ID</th>
                                <th>Product Name</th>
                                <th class="text-end">Qty Ordered</th>
                                <th class="text-end">Cost Per Item</th>
                                <th class="text-end">Qty Received</th>
                                <th class="text-end">Line Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($poItems)): ?>
                                <?php $calculatedGrandTotal = 0; ?>
                                <?php foreach ($poItems as $item):
                                    $lineTotal = $item['LineCost'] ?? (($item['QuantityOrdered'] ?? 0) * ($item['CostPerItem'] ?? 0));
                                    $calculatedGrandTotal += $lineTotal;
                                ?>
                                    <tr>
                                        <td><?= htmlspecialchars($item['POItemID']) ?></td>
                                        <td><?= htmlspecialchars($item['ProductID']) ?></td>
                                        <td><?= htmlspecialchars($item['Product_name'] ?? 'N/A (Product may have been deleted)') ?></td>
                                        <td class="text-end"><?= htmlspecialchars($item['QuantityOrdered']) ?></td>
                                        <td class="text-end">₱<?= htmlspecialchars(number_format($item['CostPerItem'], 2)) ?></td>
                                        <td class="text-end"><?= htmlspecialchars($item['QuantityReceived'] ?? 0) ?></td>
                                        <td class="text-end fw-semibold">₱<?= htmlspecialchars(number_format($lineTotal, 2)) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted fst-italic p-3">No items found for this purchase order.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                         <?php if (!empty($poItems)): ?>
                            <tfoot>
                                <tr class="table-secondary fw-bold fs-5">
                                    <td colspan="6" class="text-end align-middle">Calculated Grand Total:</td>
                                    <td class="text-end align-middle">₱<?= htmlspecialchars(number_format($calculatedGrandTotal, 2)) ?></td>
                                </tr>
                                <?php if (abs($calculatedGrandTotal - ($purchaseOrder['TotalCost'] ?? 0)) > 0.01): ?>
                                    <tr>
                                        <td colspan="7" class="text-center text-warning small fst-italic">
                                            Note: Calculated item total (₱<?= number_format($calculatedGrandTotal, 2) ?>) differs from stored PO total (₱<?= number_format($purchaseOrder['TotalCost'] ?? 0, 2) ?>).
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tfoot>
                         <?php endif; ?>
                    </table>
                </div>
            </div>
        </div>
    <?php elseif (empty($dbError) && $po_id): ?>
         <div class='alert alert-warning text-center'>Purchase Order #<?= htmlspecialchars($po_id) ?> could not be found. It may have been deleted or the ID is incorrect.</div>
         <div class="text-center">
             <a href="adminPurchaseOrder.php" class="btn btn-secondary"><i class="bi bi-arrow-left-circle"></i> Back to PO List</a>
         </div>
    <?php endif; ?>

</div> <?php require 'adminFooter.php'; // Assumes this closes body and html tags ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    (function () {
        'use strict';
        const alertList = document.querySelectorAll('#messageArea .alert-dismissible');
        alertList.forEach(function (alert) {
            setTimeout(() => {
                 if (document.body.contains(alert)) {
                     bootstrap.Alert.getOrCreateInstance(alert).close();
                 }
            }, 5000);
        });
    })();
</script>

<?php
if ($pdo) { $pdo = null; }
?>