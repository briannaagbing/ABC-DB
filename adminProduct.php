<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ***************************************************************

session_start();

// 1. Check Admin Authentication
if (!isset($_SESSION['admin_id'])) {
    header("Location: signIn.php");
    exit();
}

// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root"; // Use a dedicated user in production
$password = "";     // Use a strong password in production
$database = "ABC_DB"; // Make sure this matches your DB name
$pdo = null;          // Initialize PDO variable
$dbError = '';        // Initialize DB Error message

try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    $dbError = "Database Connection failed: " . $e->getMessage();
    // Allow page load but show error
}

// Initialize variables
$editing = false;
$editProduct = [ 'Product_ID' => null, 'Product_name' => '', 'Price' => '', 'Stock' => '', 'Category_ID' => null, 'Dimension' => '', 'Features' => '' ];
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);
$formError = '';
$categories = []; $products = [];


// ==============================================
// --- PROCESS ACTIONS (Delete, Create, Update) ---
// ==============================================
if ($pdo && !$dbError) { // Proceed only if DB connection was successful
    // --- 1) Handle Delete ---
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['delete_id'])) {
        $delete_id = $_GET['delete_id']; // Product_ID is VARCHAR
        if (!empty($delete_id)) {
            try {
                $pdo->beginTransaction();
                // Log activity BEFORE deleting
                $logDesc = "Admin deleted product (ID: " . htmlspecialchars($delete_id) . ")";
                $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (AdminID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'Product Deleted', ?, 'Product', ?)");
                $logStmt->execute([$_SESSION['admin_id'], $delete_id, $logDesc]);

                // Delete associated records first
                $stmt_img = $pdo->prepare("DELETE FROM ImageTable WHERE Product_ID = :product_id"); $stmt_img->execute([':product_id' => $delete_id]);
                $stmt_desc = $pdo->prepare("DELETE FROM DescriptionTable WHERE Product_ID = :product_id"); $stmt_desc->execute([':product_id' => $delete_id]);
                $stmt_cart = $pdo->prepare("DELETE FROM CartTable WHERE Product_ID = :product_id"); $stmt_cart->execute([':product_id' => $delete_id]);
                $stmt_order_items = $pdo->prepare("DELETE FROM OrderItems WHERE ProductID = :product_id"); $stmt_order_items->execute([':product_id' => $delete_id]);
                $stmt_product = $pdo->prepare("DELETE FROM ProductTable WHERE Product_ID = :product_id"); $stmt_product->execute([':product_id' => $delete_id]);

                $pdo->commit();
                $_SESSION['flash_message'] = "Product (ID: " . htmlspecialchars($delete_id) . ") and associated data deleted successfully.";

            } catch (PDOException $e) {
                $pdo->rollBack(); error_log("Error deleting product ID $delete_id: " . $e->getMessage());
                 if ($e->getCode() == '23000') { $_SESSION['flash_error'] = "Cannot delete product (ID: $delete_id). It might be referenced in existing orders."; }
                 else { $_SESSION['flash_error'] = "Error deleting product: " . $e->getMessage(); }
            } catch (Exception $e) { // Catch potential logging errors too
                 if ($pdo->inTransaction()) { $pdo->rollBack(); }
                 error_log("Error during product deletion process (ID: $delete_id): " . $e->getMessage());
                 $_SESSION['flash_error'] = "An unexpected error occurred during deletion.";
            }
        } else { $_SESSION['flash_error'] = "Invalid Product ID provided for deletion."; }
        header("Location: adminProduct.php"); exit();
    }
    // --- 2) Handle Create & Update (POST request) ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $productId = $_POST['Product_ID'] ?: null; $productName = trim($_POST['Product_name'] ?? ''); $priceInput = $_POST['Price'] ?? ''; $stockInput = $_POST['Stock'] ?? ''; $categoryId = filter_input(INPUT_POST, 'Category_ID', FILTER_VALIDATE_INT) ?: null; $dimension = trim($_POST['Dimension'] ?? ''); $features = trim($_POST['Features'] ?? ''); $formError = '';
        if (empty($productName)) $formError = 'Product Name is required.'; elseif (empty($priceInput) || !is_numeric($priceInput) || $priceInput < 0) $formError = 'Valid Price is required.'; elseif ($stockInput === '' || !ctype_digit($stockInput)) $formError = 'Valid non-negative integer Stock quantity is required.'; elseif (empty($categoryId)) $formError = 'Valid Category is required.'; elseif (strlen($dimension) > 200) $formError = 'Dimension text is too long (max 200 chars).';
        $price = $priceInput; $stock = intval($stockInput);
        if (empty($formError)) {
            try {
                $pdo->beginTransaction(); $currentProductId = $productId; $logAction = ''; $logDescription = '';
                 if (!empty($productId)) { /* UPDATE */
                    $sql = "UPDATE ProductTable SET Product_name = :name, Price = :price, Stock = :stock, Category_ID = :cat_id WHERE Product_ID = :id"; $stmt = $pdo->prepare($sql); $stmt->execute([':name' => $productName, ':price' => $price, ':stock' => $stock, ':cat_id' => $categoryId, ':id' => $productId]);
                    $logAction = "Product Updated"; $logDescription = "Admin updated product '" . htmlspecialchars($productName) . "' (ID: " . htmlspecialchars($productId) . ")"; $_SESSION['flash_message'] = "Product (ID: " . htmlspecialchars($productId) . ") updated successfully.";
                } else { /* CREATE */
                    $newProductId = 'P' . strtoupper(substr(uniqid(), -7)); $currentProductId = $newProductId;
                    $sql = "INSERT INTO ProductTable (Product_ID, Product_name, Price, Stock, Category_ID, AddedByAdminID) VALUES (:id, :name, :price, :stock, :cat_id, :admin_id)"; $stmt = $pdo->prepare($sql); $stmt->execute([':id' => $newProductId, ':name' => $productName, ':price' => $price, ':stock' => $stock, ':cat_id' => $categoryId, ':admin_id' => $_SESSION['admin_id']]);
                    $logAction = "Product Added"; $logDescription = "Admin added product '" . htmlspecialchars($productName) . "' (ID: $newProductId)"; $_SESSION['flash_message'] = "Product '" . htmlspecialchars($productName) . "' added successfully (ID: $newProductId).";
                }
                 /* Insert/Update Description */
                 $stmtDescCheck = $pdo->prepare("SELECT Desc_ID FROM DescriptionTable WHERE Product_ID = :product_id"); $stmtDescCheck->execute([':product_id' => $currentProductId]); $existingDesc = $stmtDescCheck->fetch();
                 if ($existingDesc) { $sqlDesc = "UPDATE DescriptionTable SET Category_ID = :category_id, Dimension = :dimension, Features = :features WHERE Product_ID = :product_id"; $stmtDesc = $pdo->prepare($sqlDesc); $stmtDesc->execute([':category_id' => $categoryId,':dimension' => $dimension ?: null,':features' => $features ?: null,':product_id' => $currentProductId]); }
                 else { $sqlDesc = "INSERT INTO DescriptionTable (Product_ID, Category_ID, Dimension, Features) VALUES (:product_id, :category_id, :dimension, :features)"; $stmtDesc = $pdo->prepare($sqlDesc); $stmtDesc->execute([':product_id' => $currentProductId,':category_id' => $categoryId,':dimension' => $dimension ?: null,':features' => $features ?: null]); }
                 /* Log Admin Activity */
                 if ($logAction && $currentProductId) { $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (AdminID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, ?, ?, ?, ?)"); $logStmt->execute([ $_SESSION['admin_id'], $logAction, $currentProductId, 'Product', $logDescription ]); }
                $pdo->commit(); header('Location: adminProduct.php'); exit;
            } catch (PDOException $e) { if ($pdo->inTransaction()) { $pdo->rollBack(); } error_log("Create/Update Product Error: " . $e->getMessage()); if ($e->getCode() == '23000') { $formError = "Database error: Duplicate Product ID or constraint violation."; } else { $formError = "Database error saving product: " . $e->getMessage(); } $editProduct = $_POST; $editProduct['Product_ID'] = $productId; $editing = !empty($productId); }
              catch (Exception $e) { // Catch potential logging errors
                 if ($pdo->inTransaction()) { $pdo->rollBack(); } error_log("Create/Update Product Process Error: " . $e->getMessage()); $formError = "An unexpected error occurred: " . $e->getMessage(); $editProduct = $_POST; $editProduct['Product_ID'] = $productId; $editing = !empty($productId);
             }
        } else { $editProduct = $_POST; $editProduct['Product_ID'] = $productId; $editing = !empty($productId); }
    }
    // --- 3) Handle Edit Request (GET) ---
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['edit_id'])) {
         $edit_id = $_GET['edit_id'];
        if (!empty($edit_id)) {
            $stmt = $pdo->prepare("SELECT p.*, dt.Dimension, dt.Features FROM ProductTable p LEFT JOIN DescriptionTable dt ON p.Product_ID = dt.Product_ID WHERE p.Product_ID = ?");
            $stmt->execute([$edit_id]); $fetchedProduct = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($fetchedProduct) { $editing = true; $editProduct = $fetchedProduct; }
            else { $_SESSION['flash_error'] = "Product with ID " . htmlspecialchars($edit_id) . " not found."; header('Location: adminProduct.php'); exit; }
        }
    }
    // --- 4) Fetch Data for Display ---
    try {
        $categories = $pdo->query("SELECT Category_ID, Category_name FROM CategoryTable ORDER BY Category_name")->fetchAll(PDO::FETCH_ASSOC);
        $products = $pdo->query("SELECT p.Product_ID, p.Product_name, p.Price, p.Stock, c.Category_name, dt.Dimension, dt.Features FROM ProductTable p LEFT JOIN CategoryTable c ON p.Category_ID = c.Category_ID LEFT JOIN DescriptionTable dt ON p.Product_ID = dt.Product_ID ORDER BY p.Product_name ASC")->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching data: " . $e->getMessage(); if (stripos($e->getMessage(), 'Stock') !== false) { $dbError .= "<br><b>Note:</b> 'Stock' column missing?"; } $products = []; $categories = []; }
} else { $products = []; $categories = []; } // No data if no DB connection

// --- Define Admin Links (Logout REMOVED) ---
$admin_links = [ "Dashboard" => "adminHome.php", "Users" => "adminUser.php", "Products" => "adminProduct.php", "Orders" => "adminOrders.php", "Messages" => "adminMessages.php", "Reports" => "adminReports.php" ];
$currentPage = basename($_SERVER['PHP_SELF']);
$admin_username = htmlspecialchars($_SESSION['admin_username'] ?? 'Admin', ENT_QUOTES, 'UTF-8');

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $editing ? 'Edit Product' : 'Manage Products' ?> - Admin ABC|DB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <style>
        /* --- Base Admin Layout Styles --- */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        html { box-sizing: border-box; }
        *, *:before, *:after { box-sizing: inherit; }
        body { display: flex; flex-direction: column; min-height: 100vh; padding-top: 60px; } /* Body padding */
        header { background-color: #2e2e2e; color: white; padding: 10px 20px; position: fixed; top: 0; left: 0; width: 100%; z-index: 1020; display: flex; justify-content: space-between; align-items: center; box-sizing: border-box; height: 60px; }
        .header-left { font-weight: bold; font-size: 1.2em; } /* Admin title */
        .header-right { display: flex; align-items: center; gap: 15px; }
        .sidenav { position: fixed; top: 60px; left: 0; height: calc(100vh - 60px); width: 190px; /* Use userAcc width */ background-color: #2e2e2e; display: flex; flex-direction: column; overflow-y: hidden; overflow-x: hidden; z-index: 1000; border-right: 1px solid #444; box-sizing: border-box; }
        .sidenav .logo-container { padding: 15px 15px 15px 15px; text-align: center; border-bottom: 1px solid #444; margin-bottom: 10px; flex-shrink: 0; }
        .sidenav .logo { max-width: 70%; height: auto; }
        .sidenav-links { flex-grow: 1; overflow-y: auto; }
        .sidenav a { padding: 12px 20px; text-decoration: none; font-size: 16px; color: #e0e0e0; display: flex; align-items: flex-start; /* Align icon top */ gap: 10px; transition: background-color 0.2s ease, color 0.2s ease; white-space: normal; word-wrap: break-word; overflow-wrap: break-word; border-left: 3px solid transparent; }
        .sidenav a span{ display: inline-block; line-height: 1.3; }
        .sidenav a i { width: 1.2em; text-align: center; flex-shrink: 0; font-size: 1.1em; margin-top: 0.15em; }
        .sidenav a:hover { background-color: rgba(255, 255, 255, 0.1); color: #fff; border-left-color: #555; }
        .sidenav a.active { background-color: rgba(0, 0, 0, 0.3); color: #fff; font-weight: bold; border-left-color: #4a90e2; }
        .sidenav .logout-section { margin-top: auto; padding-top: 10px; border-top: 1px solid #444; flex-shrink: 0; }
        .sidenav .logout-section a { color: #ffc107; }
        .sidenav .logout-section a:hover { color: #fff; background-color: rgba(255, 193, 7, 0.2); border-left-color: #ffc107; }
        /* CORRECTED Footer for Admin pages (Full width) */
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; margin-left: 190px; width: calc(100% - 190px); box-sizing: border-box; }
        .main { margin-left: 190px; /* Use userAcc width */ padding: 20px 30px; box-sizing: border-box; flex: 1; width: calc(100% - 190px); /* Use userAcc width */ }
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }
        /* --- Specific Styles --- */
        .card { border: none; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .card-header { font-weight: bold; }
        .table-container { margin-top: 30px; background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .dataTables_wrapper .dataTables_paginate .paginate_button { padding: 0.3em 0.8em; }
        .dataTables_wrapper .dataTables_filter input { margin-left: 0.5em; border-radius: 4px; padding: 0.3rem 0.5rem; border: 1px solid #ccc; }
        .table th, .table td { vertical-align: middle; font-size: 0.95em; }
        .table thead th { background-color: #343a40; color: #fff; }
        .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; margin-right: 5px; }
        .alert { margin-bottom: 20px; }
        .form-section-title { margin-top: 1.5rem; margin-bottom: 0.5rem; font-weight: bold; color: #555; border-bottom: 1px solid #eee; padding-bottom: 5px; }
        textarea.form-control { min-height: 100px; }
        /* --- Responsive Styles --- */
         @media (max-width: 992px) {
             .sidenav { width: 60px; } .sidenav .logo-container { display: none; } .sidenav a span { display: none; } .sidenav .logout-section span { display: none; }
             .sidenav a { padding: 10px 0; justify-content: center; gap: 0; } .sidenav a i { margin-right: 0; font-size: 1.5em; }
             .main { margin-left: 60px; width: calc(100% - 60px); padding: 20px; }
             footer { margin-left: 0; width: 100%; } /* Corrected */
         }
         @media (max-width: 768px) {
             body { padding-top: 0; } header { position: static; height: auto; flex-direction: column; align-items: stretch; } .header-right { margin-top: 10px; width: 100%; justify-content: space-between;}
             .sidenav { display: none; }
             .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; } .main h2 { font-size: 1.6em; }
             footer { margin-left: 0; width: 100%; } /* Corrected */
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
        // Main Admin Links
        foreach ($admin_links as $name => $link) {
            $isActive = ($link === $currentPage) ? 'active' : '';
            $icon = '';
            if ($name === 'Dashboard') $icon = '<i class="bi bi-grid-1x2-fill"></i> ';
            if ($name === 'Users') $icon = '<i class="bi bi-people-fill"></i> ';
            if ($name === 'Products') $icon = '<i class="bi bi-box-seam-fill"></i> ';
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
</div><div class="main">
    <div style="text-align: center;"><h2>Manage Products</h2></div>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?><div class='alert alert-danger' role='alert'><?= nl2br(htmlspecialchars($dbError)) ?></div><?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($formError) && !$editing): ?>
            <div class='alert alert-warning alert-dismissible fade show' role='alert'><?= htmlspecialchars($formError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>
        <?php endif; ?>
    </div>

    <?php // --- Logic for Collapse ---
        $formCollapseClass = ($editing || (!empty($formError) && !$editing)) ? 'show' : '';
        $showAddButton = !$editing && empty($formError);
    ?>

    <?php if ($showAddButton): ?>
    <div class="mb-3 text-start">
        <button class="btn btn-success" type="button" data-bs-toggle="collapse" data-bs-target="#addEditProductForm" aria-expanded="<?= $formCollapseClass ? 'true' : 'false' ?>" aria-controls="addEditProductForm">
            <i class="bi bi-plus-circle-fill"></i> Add New Product
        </button>
    </div>
    <?php endif; ?>

    <div class="collapse <?= $formCollapseClass ?> mb-4" id="addEditProductForm">
        <div class="card">
            <div class="card-header <?= $editing ? 'bg-warning text-dark' : 'bg-success text-white' ?>">
                <i class="bi <?= $editing ? 'bi-pencil-square' : 'bi-plus-circle-fill' ?>"></i> <?= $editing ? 'Edit Product (ID: ' . htmlspecialchars($editProduct['Product_ID'] ?? '') . ')' : 'Add New Product Details' ?>
            </div>
            <div class="card-body">
                 <?php if (!empty($formError) && $editing): ?>
                    <div class='alert alert-warning' role='alert'><?= htmlspecialchars($formError) ?></div>
                 <?php endif; ?>

                <form method="post" action="adminProduct.php" class="row g-3">
                     <input type="hidden" name="Product_ID" value="<?= htmlspecialchars($editProduct['Product_ID'] ?? '') ?>"> <h6 class="form-section-title col-12">Basic Information</h6> <?php if ($editing): ?><div class="col-md-3"><label class="form-label">Product ID</label><input type="text" class="form-control" value="<?= htmlspecialchars($editProduct['Product_ID'] ?? '') ?>" readonly disabled></div><?php endif; ?> <div class="col-md-<?= $editing ? '9' : '12' ?>"><label for="productName" class="form-label">Product Name</label><input type="text" id="productName" name="Product_name" class="form-control" required maxlength="80" value="<?= htmlspecialchars($editProduct['Product_name'] ?? '') ?>"></div> <div class="col-md-4"><label for="productCategory" class="form-label">Category</label><select id="productCategory" name="Category_ID" class="form-select" required><option value="">— Select Category —</option><?php if (!empty($categories)): ?><?php foreach($categories as $category): ?><option value="<?= $category['Category_ID'] ?>" <?= (isset($editProduct['Category_ID']) && $category['Category_ID'] == $editProduct['Category_ID']) ? 'selected' : '' ?>><?= htmlspecialchars($category['Category_name']) ?></option><?php endforeach; ?><?php else: ?><option value="" disabled>No categories found</option><?php endif; ?></select></div> <div class="col-md-4"><label for="productPrice" class="form-label">Price (₱)</label><input type="number" id="productPrice" name="Price" class="form-control" required step="1" min="0" value="<?= htmlspecialchars($editProduct['Price'] ?? '') ?>"></div> <div class="col-md-4"><label for="productStock" class="form-label">Stock</label><input type="number" id="productStock" name="Stock" class="form-control" required min="0" pattern="[0-9]+" value="<?= htmlspecialchars($editProduct['Stock'] ?? '0') ?>"></div> <h6 class="form-section-title col-12">Description Details</h6> <div class="col-md-12"><label for="productDimension" class="form-label">Dimension <small class="text-muted">(Max 200 chars)</small></label><input type="text" id="productDimension" name="Dimension" class="form-control" maxlength="200" value="<?= htmlspecialchars($editProduct['Dimension'] ?? '') ?>"></div> <div class="col-12"><label for="productFeatures" class="form-label">Features</label><textarea id="productFeatures" name="Features" class="form-control" rows="4"><?= htmlspecialchars($editProduct['Features'] ?? '') ?></textarea></div> <div class="col-12 text-end mt-3"><?php if ($editing): ?><a href="adminProduct.php" class="btn btn-outline-secondary me-2">Cancel Edit</a><?php else: ?><button type="button" class="btn btn-outline-secondary me-2" data-bs-toggle="collapse" data-bs-target="#addEditProductForm">Cancel Add</button><?php endif; ?><button type="submit" class="btn <?= $editing ? 'btn-primary' : 'btn-success' ?>"><i class="bi <?= $editing ? 'bi-check-lg' : 'bi-plus-lg' ?>"></i> <?= $editing ? 'Update Product' : 'Add Product' ?></button></div>
                </form>
            </div>
        </div>
    </div>

    <div class="table-container">
        <h4 class="mb-3">Existing Products</h4>
        <div class="table-responsive">
             <table id="productTable" class="table table-striped table-bordered" style="width:100%;">
                <thead>
                     <tr> <th>ID</th><th>Name</th><th>Price</th><th>Stock</th><th>Category</th><th>Dimension</th><th>Features</th><th>Actions</th> </tr>
                 </thead>
                 <tbody>
                     <?php if (!empty($products)): ?>
                         <?php foreach ($products as $product): ?>
                             <tr><td><?= htmlspecialchars($product['Product_ID']) ?></td><td><?= htmlspecialchars($product['Product_name']) ?></td><td>₱<?= htmlspecialchars(number_format((int)($product['Price'] ?? 0))) ?></td><td><?= htmlspecialchars($product['Stock'] ?? 0) ?></td><td><?= htmlspecialchars($product['Category_name'] ?? 'N/A') ?></td><td><?= htmlspecialchars($product['Dimension'] ?? 'N/A') ?></td><td title="<?= htmlspecialchars($product['Features'] ?? '') ?>"><?= htmlspecialchars(substr($product['Features'] ?? '', 0, 50)) . (strlen($product['Features'] ?? '') > 50 ? '...' : '') ?></td><td> <a href="?edit_id=<?= htmlspecialchars($product['Product_ID']) ?>" class="btn btn-warning btn-sm" title="Edit Product"><i class="bi bi-pencil-fill"></i> Edit</a> <a href="?delete_id=<?= htmlspecialchars($product['Product_ID']) ?>" class="btn btn-danger btn-sm" onclick="return confirm('Delete product \'<?= htmlspecialchars(addslashes($product['Product_name']), ENT_QUOTES) ?>\' (ID: <?= htmlspecialchars($product['Product_ID']) ?>)? This also deletes associated images and descriptions.')" title="Delete Product"><i class="bi bi-trash-fill"></i> Delete</a></td></tr>
                         <?php endforeach; ?>
                     <?php elseif (empty($dbError)): ?>
                          <tr><td class="text-center text-muted" style="font-style: italic;">No products found. Add one using the button above.</td><td></td><td></td><td></td><td></td><td></td><td></td><td></td></tr>
                     <?php endif; ?>
                 </tbody>
             </table>
         </div>
     </div>

</div> <footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved. Admin Panel.</p>
</footer>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script>
    $(document).ready(function() {
        $('#productTable').DataTable({
            "pageLength": 10, "order": [[1, 'asc']],
            "columnDefs": [ { "orderable": false, "targets": 7 }, { "orderable": false, "targets": [5, 6] }, { "type": "num", "targets": [2, 3] } ],
            "language": { "search": "Filter products:" }
        });
        setTimeout(function() { $('#messageArea .alert').fadeOut('slow'); }, 4000);
    });
</script>

</body>
</html>
<?php
// Close connection if opened
if ($pdo) { $pdo = null; }
?>
