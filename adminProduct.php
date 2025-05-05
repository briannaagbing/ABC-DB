<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL); // <-- UNCOMMENT THIS LINE
// ini_set('display_errors', 1); // <-- UNCOMMENT THIS LINE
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
    // For AJAX requests (though none on this page currently, good practice)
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


// --- Helper Function for JSON responses (Define or include if needed elsewhere) ---
// Not strictly needed on this page unless AJAX features are added later
/*
function send_json_response($success, $message, $httpCode = 200, $data = []) {
    http_response_code($httpCode);
    if (PHP_SAPI !== 'cli' && !headers_sent()) { header('Content-Type: application/json'); }
    $response = ['success' => (bool)$success, 'message' => $message];
    if (!empty($data)) { $response = array_merge($response, $data); }
    echo json_encode($response); exit();
}
*/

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
    error_log("Admin Product Page DB Error: " . $e->getMessage());
    // Allow page load but show error
}

// Initialize variables
$editing = false;
$editProduct = [ // Default structure, including StockQuantity
    'Product_ID' => null,
    'Product_name' => '',
    'Price' => '',
    'StockQuantity' => '', // Use correct key
    'Category_ID' => null,
    'Dimension' => '',
    'Features' => ''
];
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);
$formError = '';
$categories = [];
$products = [];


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

                // Fetch product name for logging
                $stmtGetName = $pdo->prepare("SELECT Product_name FROM ProductTable WHERE Product_ID = ?");
                $stmtGetName->execute([$delete_id]);
                $deletedProductName = $stmtGetName->fetchColumn() ?: $delete_id;

                // Log activity using correct UserID column and session variable
                $logDesc = "Admin (ID: {$_SESSION['user_id']}) deleted product '" . htmlspecialchars($deletedProductName) . "' (ID: " . htmlspecialchars($delete_id) . ")";
                $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'Product Deleted', ?, 'Product', ?)");
                $logStmt->execute([$_SESSION['user_id'], $delete_id, $logDesc]);

                // Delete associated records using correct table names
                $stmt_img = $pdo->prepare("DELETE FROM ProductImages WHERE Product_ID = :product_id");
                $stmt_img->execute([':product_id' => $delete_id]);

                $stmt_desc = $pdo->prepare("DELETE FROM ProductDescriptions WHERE Product_ID = :product_id");
                $stmt_desc->execute([':product_id' => $delete_id]);

                $stmt_cart = $pdo->prepare("DELETE FROM CartTable WHERE Product_ID = :product_id");
                $stmt_cart->execute([':product_id' => $delete_id]);

                // Delete the product itself
                $stmt_product = $pdo->prepare("DELETE FROM ProductTable WHERE Product_ID = :product_id");
                $deleteResult = $stmt_product->execute([':product_id' => $delete_id]);

                if ($deleteResult && $stmt_product->rowCount() > 0) {
                     $pdo->commit();
                     $_SESSION['flash_message'] = "Product '" . htmlspecialchars($deletedProductName) . "' (ID: " . htmlspecialchars($delete_id) . ") and associated data deleted successfully.";
                 } else {
                      $pdo->rollBack();
                      $_SESSION['flash_error'] = "Product (ID: $delete_id) not found for deletion.";
                 }

            } catch (PDOException $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log("Error deleting product ID $delete_id: " . $e->getMessage());
                 if ($e->getCode() == '23000') { // Foreign key constraint violation
                      $_SESSION['flash_error'] = "Cannot delete product (ID: $delete_id). It is referenced in existing orders or purchase orders.";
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
        header("Location: adminProduct.php"); // Redirect after action
        exit();
    }

    // --- 2) Handle Create & Update (POST request) ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Sanitize and retrieve form data, using StockQuantity
        $productId = $_POST['Product_ID'] ?: null;
        $productName = trim(filter_input(INPUT_POST, 'Product_name', FILTER_SANITIZE_STRING));
        $priceInput = $_POST['Price'] ?? '';
        $stockQuantityInput = $_POST['StockQuantity'] ?? ''; // Use correct name
        $categoryId = filter_input(INPUT_POST, 'Category_ID', FILTER_VALIDATE_INT) ?: null;
        $dimension = trim(filter_input(INPUT_POST, 'Dimension', FILTER_SANITIZE_STRING));
        // Allow basic HTML in features? If so, adjust sanitization (e.g., use a library like HTMLPurifier)
        // For now, basic sanitization:
        $features = trim($_POST['Features'] ?? ''); // Use $_POST directly if filter_input strips too much
        $formError = '';

        // Validation
        if (empty($productName)) $formError = 'Product Name is required.';
        elseif (empty($priceInput) || !is_numeric($priceInput) || $priceInput < 0) $formError = 'Valid Price is required (must be 0 or more).';
        elseif ($stockQuantityInput === '' || !ctype_digit($stockQuantityInput)) $formError = 'Valid non-negative integer Stock quantity is required.'; // Validate StockQuantity
        elseif (empty($categoryId)) $formError = 'Valid Category is required.';
        elseif (strlen($dimension) > 200) $formError = 'Dimension text is too long (max 200 chars).';
        elseif (empty($features)) $formError = 'Features description is required (cannot be empty as per DB schema).'; // Check based on NOT NULL

        $price = $priceInput;
        $stockQuantity = intval($stockQuantityInput); // Use correct variable name

        if (empty($formError)) {
            try {
                $pdo->beginTransaction();
                $currentProductId = $productId;
                $logAction = '';
                $logDescription = '';

                 if (!empty($productId)) {
                    // --- UPDATE ---
                    // SQL uses StockQuantity
                    $sql = "UPDATE ProductTable SET
                                Product_name = :name, Price = :price, StockQuantity = :stock_qty, Category_ID = :cat_id
                            WHERE Product_ID = :id";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([
                        ':name' => $productName,
                        ':price' => $price,
                        ':stock_qty' => $stockQuantity, // Correct param
                        ':cat_id' => $categoryId,
                        ':id' => $productId
                    ]);
                    $logAction = "Product Updated";
                    $logDescription = "Admin (ID: {$_SESSION['user_id']}) updated product '" . htmlspecialchars($productName) . "' (ID: " . htmlspecialchars($productId) . ")";
                    $_SESSION['flash_message'] = "Product (ID: " . htmlspecialchars($productId) . ") updated successfully.";

                } else {
                    // --- CREATE ---
                    // Generate Product ID
                    $isUnique = false; $attempts = 0; $newProductId = '';
                    while (!$isUnique && $attempts < 10) {
                         $newProductId = 'P' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 7));
                         $checkStmt = $pdo->prepare("SELECT 1 FROM ProductTable WHERE Product_ID = ?");
                         $checkStmt->execute([$newProductId]);
                         if ($checkStmt->fetchColumn() === false) { $isUnique = true; }
                         $attempts++;
                    }
                    if (!$isUnique) { throw new Exception("Could not generate a unique Product ID."); }

                    $currentProductId = $newProductId;

                    // SQL uses StockQuantity, removed AddedByAdminID
                    $sql = "INSERT INTO ProductTable (Product_ID, Product_name, Price, StockQuantity, Category_ID)
                            VALUES (:id, :name, :price, :stock_qty, :cat_id)";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([
                        ':id' => $newProductId,
                        ':name' => $productName,
                        ':price' => $price,
                        ':stock_qty' => $stockQuantity, // Correct param
                        ':cat_id' => $categoryId
                    ]);
                    $logAction = "Product Added";
                    $logDescription = "Admin (ID: {$_SESSION['user_id']}) added product '" . htmlspecialchars($productName) . "' (ID: $newProductId)";
                    $_SESSION['flash_message'] = "Product '" . htmlspecialchars($productName) . "' added successfully (ID: $newProductId).";
                }

                 // --- Insert/Update Description (ProductDescriptions table) ---
                 $stmtDescCheck = $pdo->prepare("SELECT COUNT(*) FROM ProductDescriptions WHERE Product_ID = :product_id");
                 $stmtDescCheck->execute([':product_id' => $currentProductId]);
                 $descriptionExists = $stmtDescCheck->fetchColumn() > 0;

                 if ($descriptionExists) {
                     // Update existing description based on Product_ID, removed Category_ID
                     $sqlDesc = "UPDATE ProductDescriptions SET Dimension = :dimension, Features = :features
                                  WHERE Product_ID = :product_id";
                     $stmtDesc = $pdo->prepare($sqlDesc);
                     $stmtDesc->execute([
                         ':dimension' => $dimension ?: null,
                         ':features' => $features, // Features is NOT NULL in schema
                         ':product_id' => $currentProductId
                     ]);
                 } else {
                     // Insert new description, removed Category_ID
                     $sqlDesc = "INSERT INTO ProductDescriptions (Product_ID, Dimension, Features)
                                 VALUES (:product_id, :dimension, :features)";
                     $stmtDesc = $pdo->prepare($sqlDesc);
                     $stmtDesc->execute([
                         ':product_id' => $currentProductId,
                         ':dimension' => $dimension ?: null,
                         ':features' => $features // Features is NOT NULL in schema
                     ]);
                 }

                 // Log Admin Activity using correct UserID column and session variable
                 if ($logAction && $currentProductId) {
                     $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, ?, ?, ?, ?)");
                     $logStmt->execute([ $_SESSION['user_id'], $logAction, $currentProductId, 'Product', $logDescription ]);
                 }

                $pdo->commit();
                header('Location: adminProduct.php'); // Redirect after success
                exit;

            } catch (PDOException $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log("Create/Update Product PDO Error: " . $e->getMessage());
                 if ($e->getCode() == '23000') {
                    if (stripos($e->getMessage(), 'PRIMARY') !== false) { $formError = "Database error: Product ID '$currentProductId' might already exist."; }
                    else { $formError = "Database error: Constraint violation (e.g., invalid category ID)."; }
                 } else { $formError = "Database error saving product: " . $e->getMessage(); }
            } catch (Exception $e) {
                 if ($pdo->inTransaction()) { $pdo->rollBack(); }
                 error_log("Create/Update Product Process Error: " . $e->getMessage());
                 $formError = "An unexpected error occurred: " . $e->getMessage();
            }
             // Repopulate form data ONLY if there was an error
             $editProduct = $_POST;
             $editProduct['StockQuantity'] = $stockQuantityInput; // Repopulate with correct key
             $editProduct['Product_ID'] = $productId;
             $editing = !empty($productId);
        } else {
            // Validation failed, repopulate form
            $editProduct = $_POST;
            $editProduct['StockQuantity'] = $stockQuantityInput; // Repopulate with correct key
            $editProduct['Product_ID'] = $productId;
            $editing = !empty($productId);
        }
    } // End POST handling

    // --- 3) Handle Edit Request (GET) ---
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['edit_id'])) {
         $edit_id = $_GET['edit_id'];
        if (!empty($edit_id)) {
             try {
                 // Fetch product joining ProductDescriptions, select StockQuantity
                $stmt = $pdo->prepare("SELECT p.Product_ID, p.Product_name, p.Price, p.StockQuantity, p.Category_ID, pd.Dimension, pd.Features
                                      FROM ProductTable p
                                      LEFT JOIN ProductDescriptions pd ON p.Product_ID = pd.Product_ID
                                      WHERE p.Product_ID = ?");
                $stmt->execute([$edit_id]);
                $fetchedProduct = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($fetchedProduct) {
                    $editing = true;
                    $editProduct = $fetchedProduct; // Pre-fill form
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
    } // End GET Edit handling

    // --- 4) Fetch Data for Display ---
    try {
        // Fetch Categories
        $categories = $pdo->query("SELECT Category_ID, Category_name FROM CategoryTable ORDER BY Category_name")->fetchAll(PDO::FETCH_ASSOC);

        // Fetch Products joining ProductDescriptions, select StockQuantity
        $products = $pdo->query("SELECT p.Product_ID, p.Product_name, p.Price, p.StockQuantity, c.Category_name, pd.Dimension, pd.Features
                                FROM ProductTable p
                                LEFT JOIN CategoryTable c ON p.Category_ID = c.Category_ID
                                LEFT JOIN ProductDescriptions pd ON p.Product_ID = pd.Product_ID
                                ORDER BY p.Product_name ASC")->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching data for display: " . $e->getMessage();
        error_log("Admin Product Fetch Error: " . $e->getMessage());
        $products = []; $categories = [];
    }

} else { // No DB connection
    $products = []; $categories = [];
}

// --- Define Admin Links ---
$admin_links = [
    "Dashboard" => "adminHome.php",
    "Users" => "adminUser.php",
    "Products" => "adminProduct.php", // Current page
    "Orders" => "adminOrders.php",
    "Purchasing" => "adminPurchaseOrder.php",
    "Suppliers" => "adminSuppliers.php",
    "Messages" => "adminMessages.php",
    "Reports" => "adminReports.php"
];
$currentPage = basename($_SERVER['PHP_SELF']); // adminProduct.php
$admin_username = htmlspecialchars($_SESSION['username'] ?? 'Admin', ENT_QUOTES, 'UTF-8'); // Use username from session

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $editing ? 'Edit Product' : 'Manage Products' ?> - Admin ABC|DB</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png"> <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link href="https://cdn.datatables.net/2.0.7/css/dataTables.bootstrap5.css" rel="stylesheet">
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
        .card { border: none; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .card-header { font-weight: bold; }
        .table-container { background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-top: 1.5rem; overflow-x: auto; }
        .table th, .table td { vertical-align: middle; font-size: 0.95em; }
        .table thead th { background-color: #343a40; color: #fff; white-space: nowrap;}
        .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; margin-right: 5px; margin-bottom: 5px; }
        .alert { margin-bottom: 20px; }
        .form-section-title { margin-top: 1.5rem; margin-bottom: 0.5rem; font-weight: bold; color: #555; border-bottom: 1px solid #eee; padding-bottom: 5px; }
        textarea.form-control { min-height: 100px; }
        .features-col { max-width: 250px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .text-nowrap { white-space: nowrap !important; }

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
             .features-col { white-space: normal; max-width: none; }
        }
        @media (max-width: 480px) { .main h2 { font-size: 1.4em; } .table th, .table td { font-size: 0.85em; } }
    </style>
</head>
<body>

<header>
    <div class="header-left">ABC|DB Admin - Products</div>
    <div class="header-right"><span>Logged in as: <?php echo $admin_username; ?></span></div>
</header>

<div class="sidenav">
    <div class="logo-container"><a href="adminHome.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a></div>
    <div class="sidenav-links">
        <?php
        // Sidenav Loop
        if (isset($admin_links) && is_array($admin_links)) {
            foreach ($admin_links as $name => $link) {
                $linkFile = basename($link);
                $isActive = ($linkFile === $currentPage) ? 'active' : '';
                $icon = '';
                if ($name === 'Dashboard') $icon = '<i class="bi bi-grid-1x2-fill"></i> ';
                if ($name === 'Users') $icon = '<i class="bi bi-people-fill"></i> ';
                if ($name === 'Products') $icon = '<i class="bi bi-box-seam-fill"></i> '; // Active icon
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
    <div style="text-align: center;"><h2>Manage Products</h2></div>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?><div class='alert alert-danger fw-bold' role='alert'><?= nl2br(htmlspecialchars($dbError)) ?></div><?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php // Form specific error if not editing
              if (!empty($formError) && !$editing): ?>
            <div class='alert alert-warning alert-dismissible fade show' role='alert'><?= htmlspecialchars($formError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>
        <?php endif; ?>
    </div>

    <?php // --- Logic for Add Button / Form Collapse ---
        $formCollapseClass = ($editing || !empty($formError)) ? 'show' : '';
        $showAddButton = !$editing; // Show button only if not editing
    ?>

    <?php if ($showAddButton): ?>
        <div class="mb-3 text-start">
            <button class="btn btn-success" type="button" data-bs-toggle="collapse" data-bs-target="#addEditProductForm" aria-expanded="false" aria-controls="addEditProductForm">
                <i class="bi bi-plus-circle-fill"></i> Add New Product
            </button>
        </div>
    <?php endif; ?>

    <div class="collapse <?= $formCollapseClass ?> mb-4" id="addEditProductForm">
        <div class="card border-secondary">
            <div class="card-header <?= $editing ? 'bg-warning text-dark' : 'bg-success text-white' ?>">
                <i class="bi <?= $editing ? 'bi-pencil-square' : 'bi-plus-circle-fill' ?>"></i> <?= $editing ? 'Edit Product (ID: ' . htmlspecialchars($editProduct['Product_ID'] ?? '') . ')' : 'Add New Product Details' ?>
            </div>
            <div class="card-body p-4">
                 <?php if (!empty($formError) && $editing): // Show form error here when editing ?>
                    <div class='alert alert-warning' role='alert'><?= htmlspecialchars($formError) ?></div>
                 <?php endif; ?>

                <form method="post" action="adminProduct.php" class="row g-3 needs-validation" novalidate>
                     <input type="hidden" name="Product_ID" value="<?= htmlspecialchars($editProduct['Product_ID'] ?? '') ?>">

                     <h6 class="form-section-title col-12 pt-0">Basic Information</h6>
                     <?php if ($editing): ?>
                         <div class="col-md-3">
                             <label class="form-label">Product ID</label>
                             <input type="text" class="form-control" value="<?= htmlspecialchars($editProduct['Product_ID'] ?? '') ?>" readonly disabled>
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
                             <?php if (!empty($categories)): ?>
                                 <?php foreach($categories as $category): ?>
                                     <option value="<?= $category['Category_ID'] ?>" <?= (isset($editProduct['Category_ID']) && $category['Category_ID'] == $editProduct['Category_ID']) ? 'selected' : '' ?>>
                                         <?= htmlspecialchars($category['Category_name']) ?>
                                     </option>
                                 <?php endforeach; ?>
                             <?php else: ?>
                                 <option value="" disabled>No categories loaded</option>
                             <?php endif; ?>
                         </select>
                         <div class="invalid-feedback">Please select a category.</div>
                     </div>
                     <div class="col-md-4">
                         <label for="productPrice" class="form-label">Price (₱)</label>
                         <input type="number" id="productPrice" name="Price" class="form-control" required step="0.01" min="0" value="<?= htmlspecialchars($editProduct['Price'] ?? '') ?>">
                         <div class="invalid-feedback">Please enter a valid price (e.g., 123.45).</div>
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
                          <div class="invalid-feedback">Features description is required (cannot be empty).</div>
                     </div>

                     <div class="col-12 text-end mt-3">
                         <?php if ($editing): ?>
                             <a href="adminProduct.php" class="btn btn-outline-secondary me-2"><i class="bi bi-x-lg"></i> Cancel Edit</a>
                         <?php else: ?>
                             <button type="button" class="btn btn-outline-secondary me-2" data-bs-toggle="collapse" data-bs-target="#addEditProductForm"><i class="bi bi-x-lg"></i> Cancel Add</button>
                         <?php endif; ?>
                         <button type="submit" class="btn <?= $editing ? 'btn-primary' : 'btn-success' ?>">
                             <i class="bi <?= $editing ? 'bi-check-lg' : 'bi-plus-lg' ?>"></i> <?= $editing ? 'Update Product' : 'Add Product' ?>
                         </button>
                     </div>
                </form>
            </div></div></div><div class="card table-container mt-4">
         <div class="card-header bg-light"><i class="bi bi-list-ul"></i> Existing Products List</div>
         <div class="card-body">
            <div class="table-responsive">
                 <table id="productTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                    <thead class="table-dark">
                         <tr>
                             <th>ID</th>
                             <th>Name</th>
                             <th>Price</th>
                             <th>Stock Qty</th> <th>Category</th>
                             <th>Dimension</th>
                             <th class="features-col">Features</th>
                             <th class="text-center">Actions</th>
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
                                     <td><?= htmlspecialchars($product['Dimension'] ?? 'N/A') ?></td>
                                     <td class="features-col" title="<?= htmlspecialchars($product['Features'] ?? '') ?>">
                                         <?= htmlspecialchars($product['Features'] ?? 'N/A') ?>
                                     </td>
                                     <td class="text-center text-nowrap">
                                         <a href="adminProduct.php?edit_id=<?= htmlspecialchars($product['Product_ID']) ?>#addEditProductForm" class="btn btn-warning btn-sm" title="Edit Product"><i class="bi bi-pencil-fill"></i></a>
                                         <a href="adminProduct.php?delete_id=<?= htmlspecialchars($product['Product_ID']) ?>" class="btn btn-danger btn-sm" onclick="return confirm('DELETE product \'<?= htmlspecialchars(addslashes($product['Product_name']), ENT_QUOTES) ?>\' (ID: <?= htmlspecialchars($product['Product_ID']) ?>)? This also deletes associated images and descriptions and CANNOT BE UNDONE.')" title="Delete Product"><i class="bi bi-trash-fill"></i></a>
                                          </td>
                                 </tr>
                             <?php endforeach; ?>
                          <?php endif; // End if !empty($products) ?>
                          <?php
                                // *** REMOVED the manual "No products found" row with colspan ***
                                // DataTables will use the 'language.emptyTable' setting if the loop generates no rows.
                          ?>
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
    (function () {
        'use strict'; // Enable strict mode

        // Initialize DataTables
        try {
             if ($.fn.dataTable && document.getElementById('productTable')) {
                 new DataTable('#productTable', {
                     pageLength: 10, // Show 10 entries by default
                     order: [[1, 'asc']], // Default sort by Product Name (index 1) ascending
                     columnDefs: [
                         { orderable: false, targets: 7 }, // Disable sorting on Actions column (index 7)
                         { orderable: false, targets: [5, 6] }, // Disable sorting on Dimension, Features (index 5, 6)
                         { type: "num-fmt", targets: 2 }, // Treat Price column (index 2) as formatted number for sorting
                         { type: "num", targets: 3 }      // Treat Stock Qty column (index 3) as number for sorting
                     ],
                     language: {
                         search: "Filter products:",
                         emptyTable: "No products found. Use the 'Add New Product' button to add one.", // Custom message
                         lengthMenu: "Show _MENU_ products",
                         info: "Showing _START_ to _END_ of _TOTAL_ products",
                         infoEmpty: "Showing 0 products",
                         infoFiltered: "(filtered from _MAX_ total products)"
                     }
                 });
             }
        } catch(e) {
            console.error("Error initializing DataTable:", e);
             $('#messageArea').prepend("<div class='alert alert-warning alert-dismissible fade show' role='alert'>Could not initialize table sorting/filtering features.<button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>");
        }


        // Auto-hide Bootstrap alerts after 5 seconds
        const alertList = document.querySelectorAll('#messageArea .alert-dismissible');
        alertList.forEach(function (alert) {
            setTimeout(() => {
                // Check if the alert still exists in the DOM before trying to close it
                if (document.body.contains(alert)) {
                     const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
                     if (bsAlert) {
                         bsAlert.close();
                     }
                }
            }, 5000);
        });

         // Standard Bootstrap Form Validation Script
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

         // Scroll to form if editing or if there was a form error on page load
         // Checks URL hash OR if the form has the 'show' class (from validation error)
         if (window.location.hash === '#addEditProductForm' || document.querySelector('#addEditProductForm.show')) {
             const formElement = document.getElementById('addEditProductForm');
             if (formElement) {
                setTimeout(() => { // Use timeout to ensure layout is stable
                    formElement.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }, 150);
             }
         }

         // Handle cancel button ('Cancel Add') for add form specifically to hide the form
         const cancelAddButton = document.querySelector('#addEditProductForm button[data-bs-target="#addEditProductForm"]');
         if(cancelAddButton) {
               cancelAddButton.addEventListener('click', function(event) {
                   event.preventDefault(); // Prevent default button behavior just in case
                   const collapseElement = document.getElementById('addEditProductForm');
                   if (collapseElement) {
                        const bsCollapse = bootstrap.Collapse.getInstance(collapseElement) || new bootstrap.Collapse(collapseElement, {toggle: false});
                        bsCollapse.hide();

                        // Reset form validation state
                        const addForm = document.querySelector('#addEditProductForm form');
                        if (addForm) {
                             addForm.classList.remove('was-validated');
                             // Optionally reset the form fields
                             // addForm.reset();
                        }
                   }
                   // Show the main "Add New Product" button again
                    const mainAddButtonContainer = document.querySelector('.mb-3.text-start');
                     if (mainAddButtonContainer) {
                        mainAddButtonContainer.style.display = 'block'; // Or 'flex', etc., depending on its default
                    }
               });
         }

         // Make sure the main 'Add New Product' button hides the form if it's already shown
         // (This might already be handled by Bootstrap collapse, but adds robustness)
         const mainAddButton = document.querySelector('.mb-3.text-start button[data-bs-toggle="collapse"]');
         if(mainAddButton) {
            mainAddButton.addEventListener('click', function(event) {
                const collapseElement = document.getElementById('addEditProductForm');
                if (collapseElement && collapseElement.classList.contains('show')) {
                    // If the form is currently shown, clicking Add should perhaps just ensure it stays shown,
                    // or potentially reset it. Default collapse behavior might be sufficient.
                } else if (collapseElement) {
                    // If the form is hidden, ensure validation state is reset when opening
                    const addForm = document.querySelector('#addEditProductForm form');
                    if (addForm) {
                         addForm.classList.remove('was-validated');
                    }
                }
            });
         }


    })(); // Immediately Invoked Function Expression (IIFE)
</script>

</body>
</html>
<?php
// Close connection if opened
if ($pdo) {
    $pdo = null;
}
?>