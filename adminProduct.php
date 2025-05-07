<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
error_reporting(E_ALL); // <-- UNCOMMENT THIS LINE (for development)
ini_set('display_errors', 1); // <-- UNCOMMENT THIS LINE (for development)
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
        header("Location: signIn.php"); // Redirect to sign-in
        exit();
    }
}
// --- If execution continues, the user IS an authenticated Admin ---
// =============================================

// --- Configuration & DB Connection ---
$host = "localhost";
$db_username = "root"; // Renamed. Use a dedicated user in production
$db_password = "";     // Renamed. Use a strong password in production
$database = "ABC_DB";
$pdo = null;
$dbError = '';

try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $db_username, $db_password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    $dbError = "Database Connection failed: " . $e->getMessage();
    error_log("Admin Product Page DB Connection Error: " . $e->getMessage());
    $pdo = null;
}

// Initialize variables
$editing = false;
$editProduct = [
    'Product_ID' => null, 'Product_name' => '', 'Price' => '',
    'StockQuantity' => '0', // Default to string '0' for form prefill consistency
    'Category_ID' => null,  'Dimension' => '',    'Features' => ''
];
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);
$formError = '';
$categoriesList = [];
$products = [];

// ==============================================
// --- PROCESS ACTIONS (Delete, Create, Update) ---
// ==============================================
if ($pdo && empty($dbError)) {

    // --- 1) Handle Delete ---
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['delete_id'])) {
        $delete_id = $_GET['delete_id'];
        if (!empty($delete_id)) {
            try {
                $pdo->beginTransaction();

                $stmtGetName = $pdo->prepare("SELECT Product_name FROM ProductTable WHERE Product_ID = ?");
                $stmtGetName->execute([$delete_id]);
                $deletedProductName = $stmtGetName->fetchColumn() ?: $delete_id;

                $logDesc = "Admin (ID: {$_SESSION['user_id']}) deleted product '" . htmlspecialchars($deletedProductName) . "' (ID: " . htmlspecialchars($delete_id) . ")";
                $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'Product Deleted', ?, 'Product', ?)");
                $logStmt->execute([$_SESSION['user_id'], $delete_id, $logDesc]);

                $stmt_img = $pdo->prepare("DELETE FROM ProductImages WHERE Product_ID = :product_id");
                $stmt_img->execute([':product_id' => $delete_id]);

                $stmt_desc = $pdo->prepare("DELETE FROM ProductDescriptions WHERE Product_ID = :product_id");
                $stmt_desc->execute([':product_id' => $delete_id]);
                
                $stmt_cart = $pdo->prepare("DELETE FROM CartTable WHERE Product_ID = :product_id");
                $stmt_cart->execute([':product_id' => $delete_id]);

                $stmt_product = $pdo->prepare("DELETE FROM ProductTable WHERE Product_ID = :product_id");
                $deleteResult = $stmt_product->execute([':product_id' => $delete_id]);

                if ($deleteResult && $stmt_product->rowCount() > 0) {
                     $pdo->commit();
                     $_SESSION['flash_message'] = "Product '" . htmlspecialchars($deletedProductName) . "' (ID: " . htmlspecialchars($delete_id) . ") and associated data deleted successfully.";
                } else {
                      $pdo->rollBack();
                      $_SESSION['flash_error'] = "Product (ID: " . htmlspecialchars($delete_id) . ") not found for deletion or no rows affected.";
                }

            } catch (PDOException $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log("Error deleting product ID $delete_id: " . $e->getMessage());
                 if ($e->getCode() == '23000') {
                      $_SESSION['flash_error'] = "Cannot delete product (ID: $delete_id). It is referenced in existing orders or purchase orders. Consider deactivating it instead.";
                 } else {
                      $_SESSION['flash_error'] = "Error deleting product: " . $e->getMessage();
                 }
            } catch (Exception $e) {
                 if ($pdo->inTransaction()) { $pdo->rollBack(); }
                 error_log("Error during product deletion process (ID: $delete_id): " . $e->getMessage());
                 $_SESSION['flash_error'] = "An unexpected error occurred during deletion.";
            }
        } else {
            $_SESSION['flash_error'] = "Invalid Product ID provided for deletion.";
        }
        header("Location: adminProduct.php");
        exit();
    }

    // --- 2) Handle Create & Update (POST request) ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $productId = $_POST['Product_ID'] ?: null;
        $editing = !empty($productId); 
        
        $productName = trim(filter_input(INPUT_POST, 'Product_name', FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES));
        $priceInput = $_POST['Price'] ?? '';
        $stockQuantityInput = $_POST['StockQuantity'] ?? '';
        $categoryId = filter_input(INPUT_POST, 'Category_ID', FILTER_VALIDATE_INT) ?: null;
        $dimension = trim(filter_input(INPUT_POST, 'Dimension', FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES));
        $features = trim($_POST['Features'] ?? '');
        $formError = '';

        if (empty($productName)) $formError = 'Product Name is required.';
        elseif (strlen($productName) > 100) $formError = 'Product Name must be 100 characters or less.';
        elseif ($priceInput === '' || !is_numeric($priceInput) || (float)$priceInput < 0) $formError = 'Valid Price is required (must be 0 or more).';
        elseif ($stockQuantityInput === '' || !ctype_digit($stockQuantityInput)) $formError = 'Valid non-negative integer Stock Quantity is required.';
        elseif (empty($categoryId)) $formError = 'Valid Category is required.';
        elseif (strlen($dimension) > 200) $formError = 'Dimension text is too long (max 200 chars).';
        elseif (empty($features)) $formError = 'Features description is required.';
        // CORRECTED Product_ID validation for editing
        if ($editing && !empty($productId) && (strlen($productId) > 10 || !preg_match('/^[a-zA-Z0-9]{1,10}$/', $productId))) {
            $formError = 'Product ID format is invalid for editing. It should be alphanumeric and up to 10 characters.';
        }

        $price = (float)$priceInput;
        $stockQuantity = (int)$stockQuantityInput;

        if (empty($formError)) {
            try {
                $pdo->beginTransaction();
                $currentProductId = $productId;
                $logAction = '';
                $logDescription = '';

                if ($editing && !empty($currentProductId)) {
                    $sql = "UPDATE ProductTable SET
                                Product_name = :name, Price = :price, StockQuantity = :stock_qty, Category_ID = :cat_id
                            WHERE Product_ID = :id";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([
                        ':name' => $productName, ':price' => $price, ':stock_qty' => $stockQuantity,
                        ':cat_id' => $categoryId, ':id' => $currentProductId
                    ]);
                    $logAction = "Product Updated";
                    $logDescription = "Admin (ID: {$_SESSION['user_id']}) updated product '" . htmlspecialchars($productName) . "' (ID: " . htmlspecialchars($currentProductId) . ")";
                    $_SESSION['flash_message'] = "Product (ID: " . htmlspecialchars($currentProductId) . ") updated successfully.";

                } else {
                    $editing = false;
                    $isUnique = false; $attempts = 0; $newProductId = '';
                    while (!$isUnique && $attempts < 10) {
                         $newProductId = 'P' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 7));
                         $checkStmt = $pdo->prepare("SELECT 1 FROM ProductTable WHERE Product_ID = ?");
                         $checkStmt->execute([$newProductId]);
                         if ($checkStmt->fetchColumn() === false) { $isUnique = true; }
                         $attempts++;
                    }
                    if (!$isUnique) { throw new Exception("Could not generate a unique Product ID after $attempts attempts."); }
                    $currentProductId = $newProductId;

                    $sql = "INSERT INTO ProductTable (Product_ID, Product_name, Price, StockQuantity, Category_ID, IsActive)
                            VALUES (:id, :name, :price, :stock_qty, :cat_id, TRUE)";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([
                        ':id' => $currentProductId, ':name' => $productName, ':price' => $price,
                        ':stock_qty' => $stockQuantity, ':cat_id' => $categoryId
                    ]);
                    $logAction = "Product Added";
                    $logDescription = "Admin (ID: {$_SESSION['user_id']}) added product '" . htmlspecialchars($productName) . "' (ID: $currentProductId)";
                    $_SESSION['flash_message'] = "Product '" . htmlspecialchars($productName) . "' added successfully (ID: $currentProductId).";
                }

                 $stmtDescCheck = $pdo->prepare("SELECT COUNT(*) FROM ProductDescriptions WHERE Product_ID = :product_id");
                 $stmtDescCheck->execute([':product_id' => $currentProductId]);
                 $descriptionExists = $stmtDescCheck->fetchColumn() > 0;

                 if ($descriptionExists) {
                     $sqlDesc = "UPDATE ProductDescriptions SET Dimension = :dimension, Features = :features WHERE Product_ID = :product_id";
                 } else {
                     $sqlDesc = "INSERT INTO ProductDescriptions (Product_ID, Dimension, Features) VALUES (:product_id, :dimension, :features)";
                 }
                 $stmtDesc = $pdo->prepare($sqlDesc);
                 $stmtDesc->execute([
                     ':product_id' => $currentProductId,
                     ':dimension' => !empty($dimension) ? $dimension : null,
                     ':features' => $features
                 ]);

                 if ($logAction && $currentProductId) {
                     $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, ?, ?, ?, ?)");
                     $logStmt->execute([ $_SESSION['user_id'], $logAction, $currentProductId, 'Product', $logDescription ]);
                 }

                $pdo->commit();
                header('Location: adminProduct.php');
                exit;

            } catch (PDOException $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log("Create/Update Product PDO Error (Prod ID attempted: {$currentProductId}): " . $e->getMessage() . " SQLSTATE: " . $e->getCode());
                 if ($e->getCode() == '23000') {
                    if (stripos($e->getMessage(), 'PRIMARY') !== false && !$editing) { $formError = "Database error: Product ID '$currentProductId' generation failed or collision. Please try again."; }
                    elseif (stripos($e->getMessage(), 'Category_ID') !== false) { $formError = "Database error: Invalid Category ID selected.";}
                    else { $formError = "Database error: A constraint was violated. " . $e->getMessage(); }
                 } else { $formError = "Database error saving product: " . $e->getMessage(); }
            } catch (Exception $e) {
                 if ($pdo->inTransaction()) { $pdo->rollBack(); }
                 error_log("Create/Update Product Process Error: " . $e->getMessage());
                 $formError = "An unexpected error occurred: " . $e->getMessage();
            }
             $editProduct = $_POST;
             $editProduct['Product_ID'] = $productId;
             $editing = !empty($productId);
        } else {
            $editProduct = $_POST;
            $editProduct['Product_ID'] = $productId;
            $editing = !empty($productId);
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['edit_id'])) {
        $edit_id = $_GET['edit_id'];
        if (!empty($edit_id)) {
             try {
                $stmt = $pdo->prepare("SELECT p.Product_ID, p.Product_name, p.Price, p.StockQuantity, p.Category_ID, pd.Dimension, pd.Features
                                      FROM ProductTable p
                                      LEFT JOIN ProductDescriptions pd ON p.Product_ID = pd.Product_ID
                                      WHERE p.Product_ID = ?");
                $stmt->execute([$edit_id]);
                $fetchedProduct = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($fetchedProduct) {
                    $editing = true;
                    $editProduct = $fetchedProduct;
                } else {
                    $_SESSION['flash_error'] = "Product with ID '" . htmlspecialchars($edit_id) . "' not found.";
                    header('Location: adminProduct.php'); exit;
                }
            } catch (PDOException $e) {
                 $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching product for edit: " . $e->getMessage();
                 error_log("Fetch Product Edit Error (ID: $edit_id): " . $e->getMessage());
            }
        } else {
             $_SESSION['flash_error'] = "Invalid Product ID specified for editing.";
             header('Location: adminProduct.php'); exit;
        }
    }

    try {
        $categoriesList = $pdo->query("SELECT Category_ID, Category_name FROM CategoryTable ORDER BY Category_name")->fetchAll(PDO::FETCH_ASSOC);
        $products = $pdo->query("
            SELECT p.Product_ID, p.Product_name, p.Price, p.StockQuantity, p.IsActive, c.Category_name, pd.Dimension, pd.Features
            FROM ProductTable p
            LEFT JOIN CategoryTable c ON p.Category_ID = c.Category_ID
            LEFT JOIN ProductDescriptions pd ON p.Product_ID = pd.Product_ID
            ORDER BY p.Product_name ASC")->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching data for display: " . $e->getMessage();
        error_log("Admin Product Page Data Fetch Error: " . $e->getMessage());
        $products = []; $categoriesList = [];
    }

} else if (!$pdo && empty($dbError)) {
    $dbError = "Database connection is not available. Cannot load product data.";
    $products = []; $categoriesList = [];
}

$pageTitle = "Manage Products";
$currentPage = basename($_SERVER['PHP_SELF']);

require 'adminNav.php'; // Assumes this includes HTML up to the main content area
?>
    <style>
        body { padding-top: 60px; background-color: #f8f9fa; }
        .main { margin-left: 190px; padding: 20px 30px; width: calc(100% - 190px); flex-grow: 1; transition: margin-left 0.3s ease, width 0.3s ease; }
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }
        .card { border: none; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .card-header { font-weight: bold; }
        .table-container { background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-top: 1.5rem; overflow-x: auto; }
        .table th, .table td { vertical-align: middle; font-size: 0.9em; }
        .table thead th { background-color: #343a40; color: #fff; white-space: nowrap;}
        .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; margin-right: 5px; margin-bottom: 5px; }
        .alert { margin-bottom: 20px; }
        .form-section-title { margin-top: 1.5rem; margin-bottom: 0.5rem; font-weight: bold; color: #555; border-bottom: 1px solid #eee; padding-bottom: 5px; }
        textarea.form-control { min-height: 100px; }
        .features-col { max-width: 200px; min-width:150px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .text-nowrap { white-space: nowrap !important; }
        .badge.bg-success, .badge.bg-danger { color: white !important; }
        @media (max-width: 992px) { .main { margin-left: 60px; width: calc(100% - 60px); } }
        @media (max-width: 768px) { .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; } .main h2 { font-size: 1.6em; } .table th, .table td { white-space: normal; } .features-col { white-space: normal; max-width: none; } }
    </style>
</head>
<body>

<div class="main">
    <div style="text-align: center;"><h2><i class="bi bi-box-seam"></i> Manage Products</h2></div>

    <div id="messageArea" class="container-fluid" style="max-width: 1140px; margin: 0 auto;">
        <?php if (!empty($dbError) && !$pdo): ?>
            <div class='alert alert-danger fw-bold' role='alert'><i class="bi bi-exclamation-octagon-fill"></i> Database Connection Error: <?= nl2br(htmlspecialchars($dbError)) ?><br>Product management is currently unavailable.</div>
        <?php elseif (!empty($dbError)): ?>
            <div class='alert alert-warning' role='alert'><?= nl2br(htmlspecialchars($dbError)) ?></div>
        <?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php
          $formCollapseClass = ($editing || !empty($formError)) ? 'show' : '';
          if (!empty($formError) && !$editing && $formCollapseClass === 'show'):
        ?>
            <div class='alert alert-warning alert-dismissible fade show' role='alert'><?= htmlspecialchars($formError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>
        <?php endif; ?>
    </div>

    <?php
        $showAddButton = !$editing; // Simpler logic: show "Add" if not currently editing. Error state keeps form open.
        if ($editing || !empty($formError)) {
            $showAddButton = false;
        }
    ?>

    <?php if ($showAddButton && $pdo && empty($dbError)): ?>
        <div class="mb-3 text-start" style="max-width: 1140px; margin: 0 auto 20px auto;">
            <button class="btn btn-success" type="button" data-bs-toggle="collapse" data-bs-target="#addEditProductForm" aria-expanded="<?= $formCollapseClass === 'show' ? 'true' : 'false' ?>" aria-controls="addEditProductForm">
                <i class="bi bi-plus-circle-fill"></i> Add New Product
            </button>
        </div>
    <?php endif; ?>

    <div class="collapse <?= $formCollapseClass ?> mb-4" id="addEditProductForm" style="max-width: 1140px; margin: 0 auto;">
        <div class="card border-secondary">
            <div class="card-header <?= $editing ? 'bg-warning text-dark' : 'bg-success text-white' ?>">
                <i class="bi <?= $editing ? 'bi-pencil-square' : 'bi-plus-circle-fill' ?>"></i> <?= $editing ? 'Edit Product (ID: ' . htmlspecialchars($editProduct['Product_ID'] ?? '') . ')' : 'Add New Product Details' ?>
            </div>
            <div class="card-body p-4">
                 <?php if (!empty($formError) && $editing && $formCollapseClass === 'show'): ?>
                    <div class='alert alert-warning' role='alert'><?= htmlspecialchars($formError) ?></div>
                 <?php endif; ?>

                <?php if ($pdo && empty($dbError)): ?>
                <form method="post" action="adminProduct.php<?= $editing ? '?edit_id='.htmlspecialchars($editProduct['Product_ID'] ?? '').'#addEditProductForm' : '#addEditProductForm' ?>" class="row g-3 needs-validation" novalidate>
                     <input type="hidden" name="Product_ID" value="<?= htmlspecialchars($editProduct['Product_ID'] ?? '') ?>">

                     <h6 class="form-section-title col-12 pt-0">Basic Information</h6>
                     <?php if ($editing): ?>
                         <div class="col-md-3">
                             <label class="form-label">Product ID</label>
                             <input type="text" class="form-control" value="<?= htmlspecialchars($editProduct['Product_ID'] ?? '') ?>" readonly>
                         </div>
                     <?php endif; ?>
                     <div class="col-md-<?= $editing ? '9' : '12' ?>">
                         <label for="productName" class="form-label">Product Name</label>
                         <input type="text" id="productName" name="Product_name" class="form-control" required maxlength="100" value="<?= htmlspecialchars($editProduct['Product_name'] ?? '') ?>">
                         <div class="invalid-feedback">Product Name is required (max 100 chars).</div>
                     </div>
                     <div class="col-md-4">
                         <label for="productCategory" class="form-label">Category</label>
                         <select id="productCategory" name="Category_ID" class="form-select" required>
                             <option value="">— Select Category —</option>
                             <?php if (!empty($categoriesList)): ?>
                                 <?php foreach($categoriesList as $category): ?>
                                     <option value="<?= $category['Category_ID'] ?>" <?= (isset($editProduct['Category_ID']) && $category['Category_ID'] == $editProduct['Category_ID']) ? 'selected' : '' ?>>
                                         <?= htmlspecialchars($category['Category_name']) ?>
                                     </option>
                                 <?php endforeach; ?>
                             <?php else: ?>
                                 <option value="" disabled>No categories loaded. Please add categories first.</option>
                             <?php endif; ?>
                         </select>
                         <div class="invalid-feedback">Please select a category.</div>
                     </div>
                     <div class="col-md-4">
                         <label for="productPrice" class="form-label">Price (₱)</label>
                         <input type="number" id="productPrice" name="Price" class="form-control" required step="0.01" min="0" value="<?= htmlspecialchars($editProduct['Price'] ?? '') ?>">
                         <div class="invalid-feedback">Please enter a valid price (e.g., 123.45, cannot be negative).</div>
                     </div>
                     <div class="col-md-4">
                         <label for="productStockQuantity" class="form-label">Stock Quantity</label>
                         <input type="number" id="productStockQuantity" name="StockQuantity" class="form-control" required min="0" pattern="[0-9]+" value="<?= htmlspecialchars($editProduct['StockQuantity'] ?? '0') ?>">
                         <div class="invalid-feedback">Please enter a valid stock quantity (0 or more).</div>
                     </div>

                     <h6 class="form-section-title col-12">Description Details</h6>
                     <div class="col-md-12">
                         <label for="productDimension" class="form-label">Dimension <small class="text-muted">(Optional, Max 200 chars)</small></label>
                         <input type="text" id="productDimension" name="Dimension" class="form-control" maxlength="200" value="<?= htmlspecialchars($editProduct['Dimension'] ?? '') ?>">
                     </div>
                     <div class="col-12">
                         <label for="productFeatures" class="form-label">Features</label>
                         <textarea id="productFeatures" name="Features" class="form-control" rows="4" required><?= htmlspecialchars($editProduct['Features'] ?? '') ?></textarea>
                          <div class="invalid-feedback">Features description is required.</div>
                     </div>

                     <div class="col-12 text-end mt-3">
                         <?php if ($editing): ?>
                             <a href="adminProduct.php" class="btn btn-outline-secondary me-2"><i class="bi bi-x-lg"></i> Cancel Edit</a>
                         <?php else: ?>
                             <button type="button" class="btn btn-outline-secondary me-2" onclick="resetAddProductForm()">
                                 <i class="bi bi-arrow-counterclockwise"></i> Reset Form
                             </button>
                             <button type="button" class="btn btn-outline-danger me-2" data-bs-toggle="collapse" data-bs-target="#addEditProductForm" aria-expanded="true" aria-controls="addEditProductForm">
                                 <i class="bi bi-x-lg"></i> Close Form
                             </button>
                         <?php endif; ?>
                         <button type="submit" class="btn <?= $editing ? 'btn-primary' : 'btn-success' ?>" <?= empty($categoriesList) && !$editing ? 'disabled title="Cannot add product: No categories available. Please add categories first."' : '' ?> >
                             <i class="bi <?= $editing ? 'bi-check-lg' : 'bi-plus-lg' ?>"></i> <?= $editing ? 'Update Product' : 'Add Product' ?>
                         </button>
                     </div>
                </form>
                <?php else: ?>
                    <p class="text-danger">Cannot display product form due to a database issue.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="card table-container mt-4" style="max-width: 1140px; margin: 0 auto;">
         <div class="card-header bg-light"><i class="bi bi-list-ul"></i> Existing Products List</div>
         <div class="card-body">
            <?php if ($pdo && empty($dbError)): ?>
                <div class="table-responsive">
                    <table id="productTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                        <thead class="table-dark">
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th class="text-end">Price</th>
                                <th class="text-center">Stock</th>
                                <th>Category</th>
                                <th>Active</th>
                                <th>Dimension</th>
                                <th class="features-col">Features</th>
                                <th class="text-center no-sort">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($products)): ?>
                                <?php foreach ($products as $product): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($product['Product_ID']) ?></td>
                                        <td><?= htmlspecialchars($product['Product_name']) ?></td>
                                        <td class="text-end">₱<?= htmlspecialchars(number_format((float)($product['Price'] ?? 0), 2)) ?></td>
                                        <td class="text-center"><?= htmlspecialchars($product['StockQuantity'] ?? 0) ?></td>
                                        <td><?= htmlspecialchars($product['Category_name'] ?? 'N/A') ?></td>
                                        <td class="text-center">
                                            <?php if ($product['IsActive']): ?>
                                                <span class="badge bg-success">Yes</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger">No</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= htmlspecialchars($product['Dimension'] ?? 'N/A') ?></td>
                                        <td class="features-col" title="<?= htmlspecialchars($product['Features'] ?? '') ?>">
                                            <?= htmlspecialchars($product['Features'] ?? 'N/A') ?>
                                        </td>
                                        <td class="text-center text-nowrap">
                                            <a href="adminProduct.php?edit_id=<?= htmlspecialchars($product['Product_ID']) ?>#addEditProductForm" class="btn btn-warning btn-sm" title="Edit Product"><i class="bi bi-pencil-fill"></i></a>
                                            <a href="adminProductImages.php?product_id=<?= htmlspecialchars($product['Product_ID']) ?>" class="btn btn-info btn-sm" title="Manage Images"><i class="bi bi-images"></i></a>
                                            <a href="adminProduct.php?delete_id=<?= htmlspecialchars($product['Product_ID']) ?>" class="btn btn-danger btn-sm" onclick="return confirm('DELETE product \'<?= htmlspecialchars(addslashes($product['Product_name']), ENT_QUOTES) ?>\' (ID: <?= htmlspecialchars($product['Product_ID']) ?>)? This also deletes associated images, descriptions, and cart entries. This CANNOT BE UNDONE.')" title="Delete Product"><i class="bi bi-trash-fill"></i></a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php elseif (!$pdo && !empty($dbError)): ?>
                <?php endif; ?>
        </div>
    </div>
</div>

<?php require 'adminFooter.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.bootstrap5.js"></script>

<script>
    (function () {
        'use strict';

        $(document).ready(function() {
            try {
                if ($.fn.dataTable && document.getElementById('productTable')) {
                    new DataTable('#productTable', {
                        pageLength: 10,
                        order: [[1, 'asc']],
                        columnDefs: [
                            { orderable: false, targets: 'no-sort' },
                            { type: "num-fmt", targets: 2 },
                            { type: "num", targets: 3 }
                        ],
                        language: {
                            search: "_INPUT_",
                            searchPlaceholder: "Filter products...",
                            emptyTable: "No products found. Use the 'Add New Product' button to create one.",
                            lengthMenu: "Show _MENU_ products",
                            info: "Showing _START_ to _END_ of _TOTAL_ products",
                            infoEmpty: "Showing 0 products",
                            infoFiltered: "(filtered from _MAX_ total products)",
                            paginate: { "first": "&laquo;", "last": "&raquo;", "next": "&rsaquo;", "previous": "&lsaquo;" }
                        }
                    });
                }
            } catch(e) {
                console.error("Error initializing DataTable:", e);
                $('#messageArea').prepend("<div class='alert alert-warning alert-dismissible fade show' role='alert'>Could not initialize table sorting/filtering features.<button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>");
            }

            const alertList = document.querySelectorAll('#messageArea .alert-dismissible');
            alertList.forEach(function (alert) {
                setTimeout(() => {
                    if (document.body.contains(alert)) {
                        bootstrap.Alert.getOrCreateInstance(alert).close();
                    }
                }, 7000);
            });

            const forms = document.querySelectorAll('.needs-validation');
            Array.from(forms).forEach(form => {
                form.addEventListener('submit', event => {
                    if (!form.checkValidity()) {
                        event.preventDefault();
                        event.stopPropagation();
                    }
                    form.classList.add('was-validated');
                }, false);
            });

            if (window.location.hash === '#addEditProductForm' || document.querySelector('#addEditProductForm.show')) {
                const formElement = document.getElementById('addEditProductForm');
                if (formElement) {
                   setTimeout(() => {
                       formElement.scrollIntoView({ behavior: 'smooth', block: 'start' });
                   }, 150);
                }
            }
        });

        window.resetAddProductForm = function() {
            const form = document.querySelector('#addEditProductForm form');
            if (form) {
                form.reset();
                form.classList.remove('was-validated');
            }
             const productIdField = form.querySelector('input[name="Product_ID"]');
             const isEditingJS = <?= json_encode($editing) ?>;
             if (!isEditingJS && productIdField) { // Only clear Product_ID if it was an "add" form
                 productIdField.value = '';
             }
        }

        const addEditFormElement = document.getElementById('addEditProductForm');
        const mainAddButtonContainer = document.querySelector('div.mb-3.text-start');

        if (addEditFormElement && mainAddButtonContainer) {
            addEditFormElement.addEventListener('shown.bs.collapse', function () {
                mainAddButtonContainer.style.display = 'none';
                const isEditingPHPJS = <?= json_encode($editing) ?>;
                const currentProductIdValueJS = addEditFormElement.querySelector('input[name="Product_ID"]')?.value;
                if (!isEditingPHPJS && (currentProductIdValueJS === '' || currentProductIdValueJS === null)) {
                    // window.resetAddProductForm(); // Resets all fields, might clear user input on validation error.
                    // Only remove 'was-validated' if it's a true "add new" action.
                    addEditFormElement.querySelector('form')?.classList.remove('was-validated');
                }
            });
            addEditFormElement.addEventListener('hidden.bs.collapse', function () {
                const urlParams = new URLSearchParams(window.location.search);
                if (!urlParams.has('edit_id')) {
                     mainAddButtonContainer.style.display = 'block';
                }
            });
        }
    })();
</script>

</body>
</html>
<?php
if ($pdo) { $pdo = null; }
?>