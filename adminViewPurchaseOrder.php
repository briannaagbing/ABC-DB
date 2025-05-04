<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ***************************************************************

session_start();

// 1. Check Admin Authentication
if (!isset($_SESSION['admin_id'])) {
    header("Location: signIn.php"); // Adjust to your admin login page
    exit();
}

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
    $sqlPO = "SELECT po.*, s.SupplierName, ad.Admin_username as PlacedByAdmin
              FROM PurchaseOrders po
              JOIN Suppliers s ON po.SupplierID = s.SupplierID -- Use Suppliers or SupplierTable
              JOIN AdminTable ad ON po.AdminID = ad.Admin_ID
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
    $sqlItems = "SELECT poi.*, p.Product_name
                 FROM PurchaseOrderItems poi
                 JOIN ProductTable p ON poi.ProductID = p.Product_ID
                 WHERE poi.PurchaseOrderID = ?
                 ORDER BY p.Product_name ASC";
    $stmtItems = $pdo->prepare($sqlItems);
    $stmtItems->execute([$po_id]);
    $poItems = $stmtItems->fetchAll();


} catch (PDOException $e) {
    $dbError = "Database Connection or Query Failed: " . $e->getMessage();
    error_log("View PO Page DB Error (PO ID: $po_id): " . $e->getMessage());
    // Allow page load but show error
    $purchaseOrder = null; // Ensure PO data is cleared on error
    $poItems = [];
}

// --- Define Admin Links & Current Page Info ---
$admin_links = [
    "Dashboard" => "adminHome.php",
    "Users" => "adminUser.php",
    "Products" => "adminProduct.php",
    "Orders" => "adminOrders.php",
    "Purchasing" => "adminPurchaseOrder.php", // Added
    "Suppliers" => "adminSuppliers.php",         // Added
    "Messages" => "adminMessages.php",
    "Reports" => "adminReports.php"
];
// Keep 'Purchase Orders' active in the sidenav
$currentPage = "adminPurchaseOrder.php";
$admin_username = htmlspecialchars($_SESSION['admin_username'] ?? 'Admin', ENT_QUOTES, 'UTF-8');

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?> - Admin ABC|DB</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        /* --- Base Admin Layout Styles (Copied from adminProduct.php) --- */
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
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; margin-left: 190px; width: calc(100% - 190px); box-sizing: border-box; transition: margin-left 0.3s ease, width 0.3s ease; }
        /* --- Specific Styles --- */
        .card { border: none; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 1.5rem; }
        .card-header { font-weight: bold; }
        .table-container { background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); overflow-x: auto; }
        .table th, .table td { vertical-align: middle; font-size: 0.95em; white-space: nowrap; }
        .table thead th { background-color: #343a40; color: #fff; }
        .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; margin-right: 5px; margin-bottom: 5px; }
        .alert { margin-bottom: 20px; }
        .detail-label { font-weight: bold; color: #555; }
        .detail-value { margin-bottom: 0.5rem; }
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
    <div class="header-left">ABC|DB Admin</div>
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
                if ($name === 'Orders') $icon = '<i class="bi bi-clipboard-check-fill"></i> ';
                if ($name === 'Suppliers') $icon = '<i class="bi bi-truck"></i> '; // Icon for Suppliers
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

    <div style="text-align: center;"><h2><?= $pageTitle ?></h2></div>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?><div class='alert alert-danger fw-bold' role='alert'><?= nl2br(htmlspecialchars($dbError)) ?></div><?php endif; ?>
        <?php // Display flash messages if redirected here ?>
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

    <?php if ($purchaseOrder): // Display details only if PO was found ?>
        <div class="card mb-4">
            <div class="card-header">
                <i class="bi bi-file-earmark-text-fill"></i> Purchase Order Information
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <p><span class="detail-label">Purchase Order ID:</span><br><span class="detail-value"><?= htmlspecialchars($purchaseOrder['PurchaseOrderID']) ?></span></p>
                        <p><span class="detail-label">Supplier:</span><br><span class="detail-value"><?= htmlspecialchars($purchaseOrder['SupplierName'] ?? 'N/A') ?> (ID: <?= htmlspecialchars($purchaseOrder['SupplierID']) ?>)</span></p>
                        <p><span class="detail-label">Placed By Admin:</span><br><span class="detail-value"><?= htmlspecialchars($purchaseOrder['PlacedByAdmin'] ?? 'N/A') ?> (ID: <?= htmlspecialchars($purchaseOrder['AdminID']) ?>)</span></p>
                    </div>
                    <div class="col-md-6">
                        <p><span class="detail-label">Order Date:</span><br><span class="detail-value"><?= htmlspecialchars(date("Y-m-d H:i:s", strtotime($purchaseOrder['OrderDate']))) ?></span></p>
                        <p><span class="detail-label">Expected Delivery:</span><br><span class="detail-value"><?= !empty($purchaseOrder['ExpectedDeliveryDate']) ? htmlspecialchars(date("Y-m-d", strtotime($purchaseOrder['ExpectedDeliveryDate']))) : 'Not Specified' ?></span></p>
                        <p><span class="detail-label">Status:</span><br><span class="detail-value fw-bold"><?= htmlspecialchars($purchaseOrder['Status']) ?></span></p>
                        <p><span class="detail-label">Total Cost:</span><br><span class="detail-value fw-bold">₱<?= htmlspecialchars(number_format($purchaseOrder['TotalCost'] ?? 0.00, 2)) ?></span></p>
                    </div>
                     <?php if (!empty($purchaseOrder['Notes'])): ?>
                        <div class="col-12 mt-2">
                             <p><span class="detail-label">Notes:</span><br><span class="detail-value"><?= nl2br(htmlspecialchars($purchaseOrder['Notes'])) ?></span></p>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="mt-3 border-top pt-3 text-end">
                     <a href="adminPurchaseOrder.php" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Back to PO List</a>
                     </div>
            </div>
        </div>

        <div class="card table-container">
            <div class="card-header">
                <i class="bi bi-box-seam-fill"></i> Items Ordered
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover">
                        <thead class="table-dark">
                            <tr>
                                <th>Product ID</th>
                                <th>Product Name</th>
                                <th class="text-end">Quantity Ordered</th>
                                <th class="text-end">Cost Per Item</th>
                                <th class="text-end">Line Total</th>
                                </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($poItems)): ?>
                                <?php foreach ($poItems as $item):
                                    $lineTotal = ($item['QuantityOrdered'] ?? 0) * ($item['CostPerItem'] ?? 0);
                                ?>
                                    <tr>
                                        <td><?= htmlspecialchars($item['ProductID']) ?></td>
                                        <td><?= htmlspecialchars($item['Product_name'] ?? 'N/A') ?></td>
                                        <td class="text-end"><?= htmlspecialchars($item['QuantityOrdered']) ?></td>
                                        <td class="text-end">₱<?= htmlspecialchars(number_format($item['CostPerItem'], 2)) ?></td>
                                        <td class="text-end">₱<?= htmlspecialchars(number_format($lineTotal, 2)) ?></td>
                                        </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="text-center text-muted">No items found for this purchase order.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    <?php elseif (empty($dbError)): // PO not found, but no DB error ?>
        <div class="alert alert-warning">Purchase Order #<?= htmlspecialchars($po_id) ?> could not be found.</div>
         <div class="text-center">
             <a href="adminPurchaseOrder.php" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Back to PO List</a>
         </div>
    <?php endif; // End if ($purchaseOrder) ?>

</div> <footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved. Admin Panel.</p>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<script>
    // Auto-hide Bootstrap alerts
    (function () {
        'use strict'
        const alertList = document.querySelectorAll('.alert-dismissible');
        alertList.forEach(function (alert) {
            setTimeout(() => {
                const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
                if (bsAlert) {
                    bsAlert.close();
                }
            }, 5000); // 5 seconds
        });
    })();
</script>

</body>
</html>
