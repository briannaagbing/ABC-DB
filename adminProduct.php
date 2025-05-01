<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
error_reporting(E_ALL);
ini_set('display_errors', 1);
// ***************************************************************

session_start();

// 1. Check Admin Authentication
if (!isset($_SESSION['admin_id'])) {
    header("Location: signIn.php");
    exit();
}

// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root";
$password = "";
$database = "ABC_DB"; // <<<--- DOUBLE CHECK THIS is the correct database name
$pdo = null;
$dbError = '';

try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    // ***** DEBUG: Explicit Connection Confirmation *****
    // echo "<div class='alert alert-info'>DEBUG: Database Connection Successful!</div>";
    // error_log("DEBUG: Database Connection Successful!"); // Also log it
    // ***** END DEBUG *****

} catch (PDOException $e) {
    $dbError = "Database Connection failed: " . $e->getMessage();
    // No point continuing if connection failed
    die("<div class='alert alert-danger'>".$dbError."</div>");
}

// Initialize variables
$editing = false;
$editProduct = [ /* ...defaults... */ ];
// ... other initializations ...
$products = []; // Ensure products starts empty
$categories = [];

// ==============================================
// --- PROCESS ACTIONS (Delete, Create, Update) ---
// ==============================================
// (DELETE, CREATE, UPDATE logic remains the same as previous version - assuming it works)
// ... [PREVIOUS CODE FOR DELETE/CREATE/UPDATE/EDIT] ...
// --- 1) Handle Delete ---
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['delete_id'])) {
    $delete_id = $_GET['delete_id']; // Already a string (VARCHAR)
    if (!empty($delete_id)) {
        try {
            $pdo->beginTransaction();
            $stmt_img = $pdo->prepare("DELETE FROM ImageTable WHERE Product_ID = :product_id");
            $stmt_img->execute([':product_id' => $delete_id]);
            $stmt_desc = $pdo->prepare("DELETE FROM DescriptionTable WHERE Product_ID = :product_id");
            $stmt_desc->execute([':product_id' => $delete_id]);
            $stmt_product = $pdo->prepare("DELETE FROM ProductTable WHERE Product_ID = :product_id");
            $stmt_product->execute([':product_id' => $delete_id]);
            $pdo->commit();
            $_SESSION['flash_message'] = "Product (ID: " . htmlspecialchars($delete_id) . ") and its associated data deleted successfully.";
        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log("Error deleting product ID $delete_id: " . $e->getMessage());
             if ($e->getCode() == '23000') { $_SESSION['flash_error'] = "Cannot delete product (ID: $delete_id). It is referenced in existing carts or orders."; }
             else { $_SESSION['flash_error'] = "Error deleting product: " . $e->getMessage(); }
        }
    } else {
        $_SESSION['flash_error'] = "Invalid Product ID provided for deletion.";
    }
    header("Location: adminProduct.php"); // Redirect back to the product page
    exit();
}

// --- 2) Handle Create & Update (POST request) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // ... [Sanitization and Validation code from previous version] ...
    $productId = $_POST['Product_ID'] ?: null;
    $productName = trim($_POST['Product_name'] ?? '');
    $priceInput = $_POST['Price'] ?? '';
    $stockInput = $_POST['Stock'] ?? '';
    $categoryId = filter_input(INPUT_POST, 'Category_ID', FILTER_VALIDATE_INT) ?: null;
    $dimension = trim($_POST['Dimension'] ?? '');
    $features = trim($_POST['Features'] ?? '');
    $formError = ''; // Reset form error for this submission
    if (empty($productName)) $formError = 'Product Name is required.';
    elseif (empty($priceInput) || !is_numeric($priceInput) || $priceInput < 0) $formError = 'Valid Price is required.';
    elseif ($stockInput === '' || !ctype_digit($stockInput)) $formError = 'Valid non-negative integer Stock quantity is required.';
    elseif (empty($categoryId)) $formError = 'Valid Category is required.';
    elseif (strlen($dimension) > 200) $formError = 'Dimension text is too long (max 200 chars).';
    $price = $priceInput;
    $stock = intval($stockInput);

    if (empty($formError)) {
        try {
            $pdo->beginTransaction();
            $currentProductId = $productId;
            // ... [Create/Update logic from previous version] ...
             if (!empty($productId)) { // --- UPDATE ---
                $sql = "UPDATE ProductTable SET Product_name = :name, Price = :price, Stock = :stock, Category_ID = :cat_id WHERE Product_ID = :id";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([':name' => $productName, ':price' => $price, ':stock' => $stock, ':cat_id' => $categoryId, ':id' => $productId]);
                $_SESSION['flash_message'] = "Product (ID: " . htmlspecialchars($productId) . ") updated successfully.";
            } else { // --- CREATE ---
                $newProductId = 'P' . strtoupper(substr(uniqid(), -7)); $currentProductId = $newProductId;
                $sql = "INSERT INTO ProductTable (Product_ID, Product_name, Price, Stock, Category_ID) VALUES (:id, :name, :price, :stock, :cat_id)";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([':id' => $newProductId, ':name' => $productName, ':price' => $price, ':stock' => $stock, ':cat_id' => $categoryId]);
                $_SESSION['flash_message'] = "Product '" . htmlspecialchars($productName) . "' added successfully (ID: $newProductId).";
            }
             // --- Logic to Insert or Update DescriptionTable ---
             $stmtDescCheck = $pdo->prepare("SELECT Desc_ID FROM DescriptionTable WHERE Product_ID = :product_id");
             $stmtDescCheck->execute([':product_id' => $currentProductId]);
             $existingDesc = $stmtDescCheck->fetch();
             if ($existingDesc) { // UPDATE
                 $sqlDesc = "UPDATE DescriptionTable SET Category_ID = :category_id, Dimension = :dimension, Features = :features WHERE Product_ID = :product_id";
                 $stmtDesc = $pdo->prepare($sqlDesc);
                 $stmtDesc->execute([':category_id' => $categoryId,':dimension' => $dimension ?: null,':features' => $features ?: null,':product_id' => $currentProductId]);
             } else { // INSERT
                 $sqlDesc = "INSERT INTO DescriptionTable (Product_ID, Category_ID, Dimension, Features) VALUES (:product_id, :category_id, :dimension, :features)";
                 $stmtDesc = $pdo->prepare($sqlDesc);
                 $stmtDesc->execute([':product_id' => $currentProductId,':category_id' => $categoryId,':dimension' => $dimension ?: null,':features' => $features ?: null]);
             }
            $pdo->commit();
            header('Location: adminProduct.php'); exit;
        } catch (PDOException $e) { // ... [Error Handling from previous version] ...
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            error_log("Create/Update Product Error: " . $e->getMessage());
            if ($e->getCode() == '23000') { $formError = "Database error: Duplicate entry or constraint violation."; }
            else { $formError = "Database error saving product: " . $e->getMessage(); }
            $editProduct = $_POST; $editProduct['Product_ID'] = $productId; $editing = !empty($productId);
        }
    } else { // Form validation failed
         $editProduct = $_POST; $editProduct['Product_ID'] = $productId; $editing = !empty($productId);
    }
}

// --- 3) Handle Edit Request (GET request to load form) ---
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['edit_id'])) {
    // ... [Edit loading logic from previous version] ...
     $edit_id = $_GET['edit_id'];
    if (!empty($edit_id)) {
        $stmt = $pdo->prepare("SELECT p.Product_ID, p.Product_name, p.Price, p.Stock, p.Category_ID, dt.Dimension, dt.Features FROM ProductTable p LEFT JOIN DescriptionTable dt ON p.Product_ID = dt.Product_ID WHERE p.Product_ID = ?");
        $stmt->execute([$edit_id]);
        $fetchedProduct = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($fetchedProduct) { $editing = true; $editProduct = $fetchedProduct; }
        else { $_SESSION['flash_error'] = "Product with ID " . htmlspecialchars($edit_id) . " not found."; header('Location: adminProduct.php'); exit; }
    }
}

// --- 4) Fetch Data for Display ---
try {
    // Fetch categories first (needed for form regardless of products)
    $categories = $pdo->query("SELECT Category_ID, Category_name FROM CategoryTable ORDER BY Category_name")
                 ->fetchAll(PDO::FETCH_ASSOC);

    // Fetch products
    // CHECK TABLE/COLUMN NAMES AND CASE SENSITIVITY HERE!
    $productsQuery = "
        SELECT p.Product_ID, p.Product_name, p.Price, p.Stock, c.Category_name, dt.Dimension, dt.Features
        FROM ProductTable p
        LEFT JOIN CategoryTable c ON p.Category_ID = c.Category_ID
        LEFT JOIN DescriptionTable dt ON p.Product_ID = dt.Product_ID
        ORDER BY p.Product_name ASC
    ";
    $stmt = $pdo->query($productsQuery);

    // ***** DEBUG: Check row count *****
    $productCount = $stmt->rowCount(); // Note: May not be reliable across all drivers for SELECT
    error_log("DEBUG: Product fetch query rowCount: " . $productCount);
    // ***** END DEBUG *****

    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // ***** DEBUG: Check actual fetched count *****
    error_log("DEBUG: Actual count of fetched products: " . count($products));
    // ***** END DEBUG *****

    // ***** DEBUG: If count is zero, try simpler query *****
    if (count($products) === 0) {
        error_log("DEBUG: Complex product query returned 0 rows. Trying simple COUNT(*)...");
        try {
            // Ensure 'ProductTable' name and case are exactly correct
            $simpleCount = $pdo->query("SELECT COUNT(*) FROM ProductTable")->fetchColumn();
            error_log("DEBUG: Simple 'SELECT COUNT(*) FROM ProductTable' returned: " . $simpleCount);
            if ($simpleCount === 0) {
                 error_log("DEBUG: Confirmation: ProductTable appears empty according to simple COUNT(*).");
                 // Optional: Set a specific message if needed, though the standard "No products found" will show.
                 // $dbError .= "<br>Debug Info: Confirmed 0 rows in ProductTable.";
            } else {
                 error_log("DEBUG: Simple COUNT(*) shows rows, but complex query didn't. Check JOINs, WHERE clauses (none here), or user permissions.");
                 // This suggests the JOINs might be failing unexpectedly or permissions issue
                 $dbError .= "<br>Debug Info: ProductTable has data, but the main query failed to retrieve it. Check permissions or JOIN logic.";
            }
        } catch (PDOException $countError) {
             error_log("DEBUG: Error during simple COUNT(*): " . $countError->getMessage());
             $dbError .= "<br>Debug Info: Could not even run simple COUNT(*) on ProductTable. Error: " . $countError->getMessage();
        }
    }
    // ***** END DEBUG *****


} catch (PDOException $e) {
     $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching product/category data: " . $e->getMessage();
     if (stripos($e->getMessage(), 'Stock') !== false) { // Check specifically for Stock column error
          $dbError .= "<br><b>Note:</b> The 'Stock' column might be missing from 'ProductTable'. Please verify your database schema.";
     } elseif (stripos($e->getMessage(), 'ProductTable') !== false && stripos($e->getMessage(), 'exist') !== false) {
         $dbError .= "<br><b>Note:</b> The table named 'ProductTable' might not exist or is misspelled. Check database.";
     }
     $products = []; // Ensure $products is empty on error
     $categories = []; // Also clear categories on fetch error
}

// Prepare admin username for header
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
        /* --- Styles remain the same --- */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        body { display: flex; flex-direction: column; min-height: 100vh; }
        header { background-color: #2e2e2e; color: white; padding: 15px 20px; position: sticky; top: 0; width: 100%; z-index: 1020; display: flex; justify-content: space-between; align-items: center; box-sizing: border-box; }
        .header-left { font-weight: bold; font-size: 1.2em; }
        .header-right { display: flex; align-items: center; gap: 15px; }
        .sidenav { position: fixed; top: 0; left: 0; height: 100%; width: 180px; background-color: #2e2e2e; padding-top: 70px; overflow-y: auto; overflow-x: hidden; z-index: 1000; border-right: 1px solid #444; }
        .sidenav .logo-container { padding: 10px 15px 20px 15px; text-align: center; margin-top: -60px; }
        .sidenav .logo { max-width: 80%; height: auto; }
        .sidenav a { padding: 12px 15px; text-decoration: none; font-size: 16px; color: white; display: block; transition: background-color 0.2s ease, transform 0.2s ease; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .sidenav a i { margin-right: 8px; }
        .sidenav a:hover { background-color: rgba(255, 255, 255, 0.14); transform: translateX(5px); }
        .sidenav a.active { background-color: rgba(255, 255, 255, 0.2); font-weight: bold; }
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; width: 100%; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; }
        .main { margin-left: 180px; padding: 30px 20px 60px 20px; box-sizing: border-box; flex: 1; }
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; }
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
         @media (max-width: 768px) { /* Responsive styles */ }
         @media (max-width: 480px) { /* Responsive styles */ }
    </style>
</head>
<body>

<header>
    <div class="header-left">ABC|DB Admin</div>
    <div class="header-right"><span>Logged in as: <?php echo $admin_username; ?></span></div>
</header>

<div class="sidenav">
    <br><br>
    <div class="logo-container"><a href="adminHome.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a></div>
    <?php
     $admin_links = [ "Dashboard" => "adminHome.php", "Users" => "adminUser.php", "Products" => "adminProduct.php", "Orders" => "adminOrders.php", "Reports" => "adminReports.php", "Logout" => "adminLogout.php" ]; $currentPage = basename($_SERVER['PHP_SELF']); foreach ($admin_links as $name => $link) { $isActive = ($link === $currentPage) ? 'active' : ''; $icon = ''; if ($name === 'Dashboard') $icon = '<i class="bi bi-grid-1x2-fill"></i> '; if ($name === 'Users') $icon = '<i class="bi bi-people-fill"></i> '; if ($name === 'Products') $icon = '<i class="bi bi-box-seam-fill"></i> '; if ($name === 'Orders') $icon = '<i class="bi bi-clipboard-check-fill"></i> '; if ($name === 'Reports') $icon = '<i class="bi bi-file-earmark-bar-graph-fill"></i> '; if ($name === 'Logout') $icon = '<i class="bi bi-box-arrow-right"></i> '; echo "<a href='$link' class='$isActive' title='$name'>$icon$name</a>"; }
    ?>
</div>

<div class="main">
    <div style="text-align: center;"><h2>Manage Products</h2></div>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?><div class='alert alert-danger' role='alert'><?= nl2br(htmlspecialchars($dbError)) ?></div><?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($formError) && !$editing): ?>
            <div class='alert alert-warning alert-dismissible fade show' role='alert'><?= htmlspecialchars($formError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>
        <?php endif; ?>
    </div>

    <?php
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
                    <input type="hidden" name="Product_ID" value="<?= htmlspecialchars($editProduct['Product_ID'] ?? '') ?>">

                    <h6 class="form-section-title col-12">Basic Information</h6>
                     <?php if ($editing): ?>
                         <div class="col-md-3"><label class="form-label">Product ID</label><input type="text" class="form-control" value="<?= htmlspecialchars($editProduct['Product_ID'] ?? '') ?>" readonly disabled></div>
                     <?php endif; ?>
                    <div class="col-md-<?= $editing ? '9' : '12' ?>"><label for="productName" class="form-label">Product Name</label><input type="text" id="productName" name="Product_name" class="form-control" required maxlength="80" value="<?= htmlspecialchars($editProduct['Product_name'] ?? '') ?>"></div>
                    <div class="col-md-4"><label for="productCategory" class="form-label">Category</label><select id="productCategory" name="Category_ID" class="form-select" required><option value="">— Select Category —</option><?php if (!empty($categories)): ?><?php foreach($categories as $category): ?><option value="<?= $category['Category_ID'] ?>" <?= (isset($editProduct['Category_ID']) && $category['Category_ID'] == $editProduct['Category_ID']) ? 'selected' : '' ?>><?= htmlspecialchars($category['Category_name']) ?></option><?php endforeach; ?><?php else: ?><option value="" disabled>No categories found</option><?php endif; ?></select></div>
                    <div class="col-md-4"><label for="productPrice" class="form-label">Price (₱)</label><input type="number" id="productPrice" name="Price" class="form-control" required step="1" min="0" value="<?= htmlspecialchars($editProduct['Price'] ?? '') ?>"></div>
                    <div class="col-md-4"><label for="productStock" class="form-label">Stock</label><input type="number" id="productStock" name="Stock" class="form-control" required min="0" pattern="[0-9]+" value="<?= htmlspecialchars($editProduct['Stock'] ?? '0') ?>"></div>

                    <h6 class="form-section-title col-12">Description Details</h6>
                    <div class="col-md-12"><label for="productDimension" class="form-label">Dimension <small class="text-muted">(Max 200 chars)</small></label><input type="text" id="productDimension" name="Dimension" class="form-control" maxlength="200" value="<?= htmlspecialchars($editProduct['Dimension'] ?? '') ?>"></div>
                    <div class="col-12"><label for="productFeatures" class="form-label">Features</label><textarea id="productFeatures" name="Features" class="form-control" rows="4"><?= htmlspecialchars($editProduct['Features'] ?? '') ?></textarea></div>

                    <div class="col-12 text-end mt-3">
                         <?php if ($editing): ?><a href="adminProduct.php" class="btn btn-outline-secondary me-2">Cancel Edit</a><?php else: ?><button type="button" class="btn btn-outline-secondary me-2" data-bs-toggle="collapse" data-bs-target="#addEditProductForm">Cancel Add</button><?php endif; ?>
                         <button type="submit" class="btn <?= $editing ? 'btn-primary' : 'btn-success' ?>"><i class="bi <?= $editing ? 'bi-check-lg' : 'bi-plus-lg' ?>"></i> <?= $editing ? 'Update Product' : 'Add Product' ?></button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="table-container">
        <h4 class="mb-3">Existing Products</h4>
        <div class="table-responsive">
            <table id="productTable" class="table table-striped table-bordered" style="width:100%;">
                <thead>
                    <tr>
                        <th>ID</th>           <th>Name</th>         <th>Price</th>        <th>Stock</th>        <th>Category</th>     <th>Dimension</th>    <th>Features</th>     <th>Actions</th>      </tr>
                </thead>
                <tbody>
                    <?php if (!empty($products)): ?>
                        <?php foreach ($products as $product): ?>
                            <tr>
                                <td><?= htmlspecialchars($product['Product_ID']) ?></td>
                                <td><?= htmlspecialchars($product['Product_name']) ?></td>
                                <td>₱<?= htmlspecialchars(number_format((int)($product['Price'] ?? 0))) ?></td>
                                <td><?= htmlspecialchars($product['Stock'] ?? 0) ?></td> <td><?= htmlspecialchars($product['Category_name'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($product['Dimension'] ?? 'N/A') ?></td>
                                <td title="<?= htmlspecialchars($product['Features'] ?? '') ?>">
                                    <?= htmlspecialchars(substr($product['Features'] ?? '', 0, 50)) . (strlen($product['Features'] ?? '') > 50 ? '...' : '') ?>
                                </td>
                                <td>
                                    <a href="?edit_id=<?= htmlspecialchars($product['Product_ID']) ?>" class="btn btn-warning btn-sm" title="Edit Product"><i class="bi bi-pencil-fill"></i> Edit</a>
                                    <a href="?delete_id=<?= htmlspecialchars($product['Product_ID']) ?>" class="btn btn-danger btn-sm" onclick="return confirm('Delete product \'<?= htmlspecialchars(addslashes($product['Product_name']), ENT_QUOTES) ?>\' (ID: <?= htmlspecialchars($product['Product_ID']) ?>)? This also deletes associated images and descriptions.')" title="Delete Product"><i class="bi bi-trash-fill"></i> Delete</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php elseif (empty($dbError)): ?>
                         <tr>
                            <td class="text-center text-muted" style="font-style: italic;">No products found. Add one using the button above.</td>
                            <td></td> <td></td> <td></td> <td></td> <td></td> <td></td> <td></td> </tr>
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
            "pageLength": 10,
             "order": [[1, 'asc']],
            "columnDefs": [
                 { "orderable": false, "targets": 7 },
                 { "orderable": false, "targets": [5, 6] },
                 { "type": "num", "targets": [2, 3] }
            ],
             "language": { "search": "Filter products:" }
        });

        setTimeout(function() { $('#messageArea .alert').fadeOut('slow'); }, 4000);
    });
</script>

</body>
</html>
<?php
if ($pdo) { $pdo = null; }
?>