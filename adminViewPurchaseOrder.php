<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL); // Keep commented out for production
// ini_set('display_errors', 1); // Keep commented out for production
// ***************************************************************

session_start();

// 1. Check Admin Authentication & Authorization
// =============================================
$isAdmin = false;
$adminTypeId = 1; // Define the Admin UserTypeID

if (isset($_SESSION['user_id']) && isset($_SESSION['user_type_id'])) {
    if ($_SESSION['user_type_id'] == $adminTypeId) {
        $isAdmin = true;
    }
}

if (!$isAdmin) {
    // For AJAX requests (none expected here, but good practice)
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        http_response_code(403);
        header('Content-Type: application/json');
        $message = isset($_SESSION['user_id']) ? 'Access denied. Admin privileges required.' : 'Authentication required.';
        echo json_encode(['success' => false, 'message' => $message]);
        exit;
    } else {
        // Standard browser request
        if (isset($_SESSION['user_id'])) {
            die("<!DOCTYPE html><html><head><title>Access Denied</title><link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' rel='stylesheet'></head><body class='p-5'><div class='alert alert-danger'><h2>Access Denied</h2><p>You do not have permission to access this administrative page.</p><a href='page1.php' class='btn btn-primary'>Go to Homepage</a></div></body></html>");
        } else {
            header("Location: signIn.php");
            exit();
        }
    }
}
// --- If execution continues, the user IS an authenticated Admin ---
// =============================================


// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root"; // Use your actual DB username
$password = "";     // Use your actual DB password
$database = "ABC_DB"; // Make sure this matches your DB name
$pdo = null;
$dbError = '';
$pageTitle = 'View Purchase Order'; // Default Title

// Initialize data variables
$purchaseOrder = null;
$poItems = [];
$po_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT); // Get PO ID from URL

// --- Validate PO ID ---
if (!$po_id) {
    $_SESSION['flash_error'] = "Invalid Purchase Order ID specified.";
    header("Location: adminPurchaseOrder.php"); // Redirect back to the list
    exit();
}

// --- Connect to Database & Fetch Data ---
try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    // --- Fetch Purchase Order Header ---
    // *** UPDATED: Join Users table on PerformedByUserID ***
    $sqlPO = "SELECT po.*, s.SupplierName, performed_by.Username as PlacedByUsername
              FROM PurchaseOrders po
              LEFT JOIN Suppliers s ON po.SupplierID = s.SupplierID -- Use LEFT JOIN in case supplier deleted
              LEFT JOIN Users performed_by ON po.PerformedByUserID = performed_by.UserID -- Use LEFT JOIN as PerformedByUserID can be NULL
              WHERE po.PurchaseOrderID = ?";
    $stmtPO = $pdo->prepare($sqlPO);
    $stmtPO->execute([$po_id]);
    $purchaseOrder = $stmtPO->fetch();

    // If PO not found, redirect back
    if (!$purchaseOrder) {
        $_SESSION['flash_error'] = "Purchase Order #{$po_id} not found.";
        header("Location: adminPurchaseOrder.php");
        exit();
    }
    $pageTitle = "Details for Purchase Order #" . htmlspecialchars($purchaseOrder['PurchaseOrderID']); // Update title

    // --- Fetch Purchase Order Items ---
    // *** UPDATED: Select using correct column names ***
    $sqlItems = "SELECT poi.POItemID, poi.ProductID, poi.QuantityOrdered, poi.CostPerItem, poi.QuantityReceived, poi.LineCost,
                        p.Product_name
                 FROM PurchaseOrderItems poi
                 LEFT JOIN ProductTable p ON poi.ProductID = p.Product_ID -- Use LEFT JOIN in case product deleted
                 WHERE poi.PurchaseOrderID = ?
                 ORDER BY p.Product_name ASC";
    $stmtItems = $pdo->prepare($sqlItems);
    $stmtItems->execute([$po_id]);
    $poItems = $stmtItems->fetchAll();


} catch (PDOException $e) {
    $dbError = "Database Connection or Query Failed: " . $e->getMessage();
    error_log("View PO Page DB Error (PO ID: $po_id): " . $e->getMessage());
    $purchaseOrder = null; // Ensure PO data is cleared on error
    $poItems = [];
    $pdo = null; // Ensure PDO is null
}

// --- Define Admin Links & Current Page Info ---
$admin_links = [
    "Dashboard" => "adminHome.php",
    "Users" => "adminUser.php",
    "Products" => "adminProduct.php",
    "Orders" => "adminOrders.php",
    "Purchasing" => "adminPurchaseOrder.php", // This page's parent
    "Suppliers" => "adminSuppliers.php",
    "Messages" => "adminMessages.php",
    "Reports" => "adminReports.php"
];
$currentPage = "adminPurchaseOrder.php"; // Highlight the parent PO link
$admin_username = htmlspecialchars($_SESSION['username'] ?? 'Admin', ENT_QUOTES, 'UTF-8'); // Use username from session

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
        .card { border: 1px solid #dee2e6; box-shadow: 0 1px 3px rgba(0,0,0,0.04); margin-bottom: 1.5rem; }
        .card-header { font-weight: bold; background-color: #e9ecef; border-bottom: 1px solid #dee2e6;}
        .table-container { background-color: #fff; padding: 0; border: 1px solid #dee2e6; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); overflow-x: auto; }
        .table th, .table td { vertical-align: middle; font-size: 0.95em; }
        .table thead th { background-color: #343a40; color: #fff; white-space: nowrap; border-color: #495057;}
        .table tfoot td { font-weight: bold; background-color: #f8f9fa; }
        .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; margin-right: 5px; margin-bottom: 5px; }
        .alert { margin-bottom: 20px; }
        .detail-label { font-weight: 600; color: #495057; display: inline-block; margin-bottom: 0.2rem;}
        .detail-value { display: block; margin-bottom: 0.75rem; word-break: break-word;}
        .breadcrumb { background-color: transparent; padding: 0 0 1rem 0; font-size: 0.9rem; }
        .breadcrumb-item a { text-decoration: none; }
        .breadcrumb-item.active { color: #6c757d; }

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
    <div class="header-left">ABC|DB Admin - PO Details</div>
    <div class="header-right"><span>Logged in as: <?php echo $admin_username; ?></span></div>
</header>

<div class="sidenav">
    <div class="logo-container"><a href="adminHome.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a></div>
    <div class="sidenav-links">
        <?php
        // Sidenav Loop - Highlighting 'Purchasing' as the active parent page
        foreach ($admin_links as $name => $link) {
            $linkFile = basename($link);
             $isActive = ($linkFile === $currentPage) ? 'active' : ''; // $currentPage is 'adminPurchaseOrder.php'
            $icon = '';
            if ($name === 'Dashboard') $icon = '<i class="bi bi-grid-1x2-fill"></i> ';
            if ($name === 'Users') $icon = '<i class="bi bi-people-fill"></i> ';
            if ($name === 'Products') $icon = '<i class="bi bi-box-seam-fill"></i> ';
            if ($name === 'Purchasing') $icon = '<i class="bi bi-receipt"></i> '; // Active Icon
            if ($name === 'Suppliers') $icon = '<i class="bi bi-truck"></i> ';
            if ($name === 'Orders') $icon = '<i class="bi bi-clipboard-check-fill"></i> ';
            if ($name === 'Messages') $icon = '<i class="bi bi-envelope-fill"></i> ';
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
</div>

<div class="main">
    <nav aria-label="breadcrumb">
      <ol class="breadcrumb bg-light rounded-3 p-2 ps-3 mb-4">
        <li class="breadcrumb-item"><a href="adminHome.php"><i class="bi bi-house-fill"></i> Dashboard</a></li>
        <li class="breadcrumb-item"><a href="adminPurchaseOrder.php">Manage Purchase Orders</a></li>
        <li class="breadcrumb-item active" aria-current="page">
            <?= htmlspecialchars($pageTitle) ?> </li>
      </ol>
    </nav>

    <div style="text-align: center;"><h2><?= htmlspecialchars($pageTitle) ?></h2></div>

    <div id="messageArea" class="container" style="max-width: 900px;">
        <?php if (!empty($dbError)): ?>
            <div class='alert alert-danger fw-bold' role='alert'><?= nl2br(htmlspecialchars($dbError)) ?></div>
        <?php endif; ?>
        <?php // Display flash messages if redirected here (e.g., from parent page) ?>
        <?php if (isset($_SESSION['flash_message'])): ?>
            <div class='alert alert-success alert-dismissible fade show' role='alert'>
                <?= htmlspecialchars($_SESSION['flash_message']) ?>
                <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
            </div>
            <?php unset($_SESSION['flash_message']); ?>
        <?php endif; ?>
        <?php if (isset($_SESSION['flash_error'])): ?>
            <div class='alert alert-danger alert-dismissible fade show' role='alert'>
                <?= htmlspecialchars($_SESSION['flash_error']) ?>
                <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
            </div>
            <?php unset($_SESSION['flash_error']); ?>
        <?php endif; ?>
    </div>

    <?php if ($purchaseOrder && !$dbError): // Display details only if PO was found and no critical DB error ?>
        <div class="card mb-4">
            <div class="card-header bg-secondary text-white">
                <i class="bi bi-file-earmark-text-fill"></i> Purchase Order Summary
            </div>
            <div class="card-body p-4">
                <div class="row gy-3">
                    <div class="col-md-6 col-lg-4">
                        <span class="detail-label">Purchase Order ID:</span>
                        <span class="detail-value"><?= htmlspecialchars($purchaseOrder['PurchaseOrderID']) ?></span>
                    </div>
                    <div class="col-md-6 col-lg-4">
                        <span class="detail-label">Supplier:</span>
                        <span class="detail-value"><?= htmlspecialchars($purchaseOrder['SupplierName'] ?? 'N/A') ?> (ID: <?= htmlspecialchars($purchaseOrder['SupplierID']) ?>)</span>
                    </div>
                     <div class="col-md-6 col-lg-4">
                         <span class="detail-label">Placed By User:</span>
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
                        <span class="detail-label">Status:</span>
                        <span class="detail-value fw-bold"><?= htmlspecialchars($purchaseOrder['Status']) ?></span>
                    </div>
                    <div class="col-md-6 col-lg-4">
                         <span class="detail-label">Total Cost:</span>
                         <span class="detail-value fs-5 fw-bold text-primary">₱<?= htmlspecialchars(number_format($purchaseOrder['TotalCost'] ?? 0.00, 2)) ?></span>
                     </div>
                     <?php if (!empty($purchaseOrder['Notes'])): ?>
                        <div class="col-12 mt-2">
                             <span class="detail-label">Notes:</span>
                             <div class="detail-value bg-light p-2 rounded border" style="white-space: pre-wrap;"><?= nl2br(htmlspecialchars($purchaseOrder['Notes'])) ?></div>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="mt-3 border-top pt-3 text-end">
                     <a href="adminPurchaseOrder.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left-circle"></i> Back to PO List</a>
                     </div>
            </div></div><div class="card table-container">
            <div class="card-header bg-light">
                <i class="bi bi-box-seam-fill"></i> Items Ordered
            </div>
            <div class="card-body p-0"> <div class="table-responsive">
                    <table class="table table-bordered table-hover table-striped mb-0"> <thead class="table-dark">
                            <tr>
                                <th>Item ID</th>
                                <th>Product ID</th>
                                <th>Product Name</th>
                                <th class="text-end">Qty Ordered</th>
                                <th class="text-end">Cost Per Item</th>
                                <th class="text-end">Qty Received</th> <th class="text-end">Line Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($poItems)): ?>
                                <?php
                                    $calculatedGrandTotal = 0; // To verify against header total
                                ?>
                                <?php foreach ($poItems as $item):
                                    // Use LineCost from DB if available (it's GENERATED), otherwise calculate
                                    $lineTotal = $item['LineCost'] ?? (($item['QuantityOrdered'] ?? 0) * ($item['CostPerItem'] ?? 0));
                                    $calculatedGrandTotal += $lineTotal;
                                ?>
                                    <tr>
                                        <td><?= htmlspecialchars($item['POItemID']) ?></td>
                                        <td><?= htmlspecialchars($item['ProductID']) ?></td>
                                        <td><?= htmlspecialchars($item['Product_name'] ?? 'N/A') ?></td>
                                        <td class="text-end"><?= htmlspecialchars($item['QuantityOrdered']) ?></td>
                                        <td class="text-end">₱<?= htmlspecialchars(number_format($item['CostPerItem'], 2)) ?></td>
                                        <td class="text-end"><?= htmlspecialchars($item['QuantityReceived'] ?? 0) ?></td> <td class="text-end fw-semibold">₱<?= htmlspecialchars(number_format($lineTotal, 2)) ?></td>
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
                                    <td colspan="6" class="text-end align-middle">Grand Total:</td>
                                    <td class="text-end align-middle">₱<?= htmlspecialchars(number_format($calculatedGrandTotal, 2)) ?></td>
                                </tr>
                                <?php
                                    // Optional: Compare calculated total with header total
                                    if (abs($calculatedGrandTotal - ($purchaseOrder['TotalCost'] ?? 0)) > 0.01): ?>
                                        <tr>
                                             <td colspan="7" class="text-center text-warning small fst-italic">
                                                 Note: Calculated item total (₱<?= number_format($calculatedGrandTotal, 2) ?>) differs slightly from stored PO total (₱<?= number_format($purchaseOrder['TotalCost'] ?? 0, 2) ?>).
                                             </td>
                                        </tr>
                                <?php endif; ?>
                            </tfoot>
                         <?php endif; ?>
                    </table>
                </div></div></div><?php elseif (empty($dbError)): // PO not found message (already handled by redirect, but as fallback) ?>
        <div class="alert alert-warning text-center">Purchase Order #<?= htmlspecialchars($po_id) ?> could not be found.</div>
         <div class="text-center">
             <a href="adminPurchaseOrder.php" class="btn btn-secondary"><i class="bi bi-arrow-left-circle"></i> Back to PO List</a>
         </div>
    <?php endif; // End if ($purchaseOrder) ?>

</div> <footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved. Admin Panel.</p>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Auto-hide Bootstrap flash messages after 5 seconds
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

</body>
</html>
<?php
// Close connection if opened
if ($pdo) {
    $pdo = null;
}
?>