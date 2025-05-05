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
            die("<!DOCTYPE html><html><head><title>Access Denied</title><link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' rel='stylesheet'></head><body class='p-5'><div class='alert alert-danger'><h2>Access Denied</h2><p>You do not have permission to access this administrative page.</p><a href='page1.php' class='btn btn-primary'>Go to Homepage</a></div></body></html>"); // Change page1.php if needed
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
    error_log("Admin Suppliers Page DB Error: " . $e->getMessage());
    $pdo = null; // Ensure PDO is null if connection failed
}

// Initialize variables
$editing = false;
$editSupplier = [ // Default structure
    'SupplierID' => null,
    'SupplierName' => '',
    'ContactPerson' => '',
    'Email' => '',
    'Phone' => '',
    'Address' => '',
    'IsActive' => 1 // Default to active when adding
];
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);
$formError = '';
$suppliers = []; // Initialize suppliers array

// --- Define Admin Links & Current Page Info ---
$admin_links = [
    "Dashboard" => "adminHome.php",
    "Users" => "adminUser.php",
    "Products" => "adminProduct.php",
    "Orders" => "adminOrders.php",
    "Purchasing" => "adminPurchaseOrder.php",
    "Suppliers" => "adminSuppliers.php", // This page
    "Messages" => "adminMessages.php",
    "Reports" => "adminReports.php"
];
$currentPage = basename($_SERVER['PHP_SELF']); // adminSuppliers.php
$admin_username = htmlspecialchars($_SESSION['username'] ?? 'Admin', ENT_QUOTES, 'UTF-8'); // Use username from session


// ==============================================
// --- PROCESS ACTIONS (Add, Update, Edit Prep, Delete?) ---
// ==============================================
// Proceed only if DB connection was successful
if ($pdo && !$dbError) {

    // --- Handle POST Requests (Add / Update) ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        $action = $_POST['action'];
        // Sanitize and retrieve form data
        $supplierId = filter_input(INPUT_POST, 'supplier_id', FILTER_VALIDATE_INT); // Only for update
        $supplierName = trim(filter_input(INPUT_POST, 'supplier_name', FILTER_SANITIZE_STRING));
        $contactPerson = trim(filter_input(INPUT_POST, 'contact_person', FILTER_SANITIZE_STRING));
        $email = trim(filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL));
        $phone = preg_replace('/[^0-9+\-\s()]/', '', $_POST['phone'] ?? ''); // Allow basic phone chars
        $address = trim(filter_input(INPUT_POST, 'address', FILTER_SANITIZE_STRING));
        $isActive = isset($_POST['is_active']) ? 1 : 0; // Checkbox value

        // Basic Validation
        if (empty($supplierName)) {
            $formError = 'Supplier Name is required.';
        } elseif (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $formError = 'Invalid Email format provided.';
        }
        // Add more validation (phone format, address length etc.) if needed

        if (empty($formError)) {
            try {
                 // *** ADDED: Start Transaction ***
                $pdo->beginTransaction();
                $logDesc = ''; // Initialize log description
                $logRecordId = null; // Initialize log record ID

                if ($action === 'add_supplier') {
                    // --- ADD SUPPLIER ---
                    $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM Suppliers WHERE SupplierName = ?");
                    $checkStmt->execute([$supplierName]);
                    if ($checkStmt->fetchColumn() > 0) {
                        throw new Exception("A supplier with this name already exists.");
                    }

                    $sql = "INSERT INTO Suppliers (SupplierName, ContactPerson, Email, Phone, Address, IsActive)
                            VALUES (:name, :contact, :email, :phone, :address, :is_active)";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([
                        ':name' => $supplierName,
                        ':contact' => $contactPerson ?: null,
                        ':email' => $email ?: null,
                        ':phone' => $phone ?: null,
                        ':address' => $address ?: null,
                        ':is_active' => $isActive
                    ]);
                    $newSupplierId = $pdo->lastInsertId();
                    $logRecordId = $newSupplierId;
                    $logDesc = "Admin (ID: {$_SESSION['user_id']}) added supplier '" . htmlspecialchars($supplierName) . "' (ID: $newSupplierId)";
                    $logAction = 'Supplier Added';
                    $_SESSION['flash_message'] = "Supplier '" . htmlspecialchars($supplierName) . "' added successfully.";

                } elseif ($action === 'update_supplier' && $supplierId) {
                    // --- UPDATE SUPPLIER ---
                     $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM Suppliers WHERE SupplierName = ? AND SupplierID != ?");
                     $checkStmt->execute([$supplierName, $supplierId]);
                     if ($checkStmt->fetchColumn() > 0) {
                         throw new Exception("Another supplier with this name already exists.");
                     }

                    $sql = "UPDATE Suppliers SET
                                SupplierName = :name, ContactPerson = :contact, Email = :email,
                                Phone = :phone, Address = :address, IsActive = :is_active
                            WHERE SupplierID = :id";
                    $stmt = $pdo->prepare($sql);
                    $updateResult = $stmt->execute([
                        ':name' => $supplierName,
                        ':contact' => $contactPerson ?: null,
                        ':email' => $email ?: null,
                        ':phone' => $phone ?: null,
                        ':address' => $address ?: null,
                        ':is_active' => $isActive,
                        ':id' => $supplierId
                    ]);
                    if ($updateResult) {
                        $logRecordId = $supplierId;
                        $logDesc = "Admin (ID: {$_SESSION['user_id']}) updated supplier '" . htmlspecialchars($supplierName) . "' (ID: $supplierId)";
                        $logAction = 'Supplier Updated';
                        $_SESSION['flash_message'] = "Supplier '" . htmlspecialchars($supplierName) . "' (ID: $supplierId) updated successfully.";
                    } else {
                        // Should not happen if ID is valid, but good practice
                         throw new Exception("Failed to execute supplier update.");
                    }

                } else {
                    throw new Exception("Invalid action or missing Supplier ID for update.");
                }

                // *** ADDED: Log activity within transaction ***
                 if ($logAction && $logRecordId) {
                     $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, ?, ?, ?, ?)");
                     $logStmt->execute([$_SESSION['user_id'], $logAction, $logRecordId, 'Supplier', $logDesc]);
                 }

                // *** ADDED: Commit Transaction ***
                 $pdo->commit();

                // Redirect only after successful commit
                header("Location: adminSuppliers.php");
                exit();

            } catch (Exception $e) { // Catch PDO or other Exceptions
                 // *** ADDED: Rollback Transaction ***
                 if ($pdo->inTransaction()) { $pdo->rollBack(); }
                 error_log("Add/Update Supplier Error: " . $e->getMessage());
                 if ($e instanceof PDOException && $e->getCode() == '23000') {
                     $formError = "Database error: A supplier with this name or email might already exist.";
                 } else {
                     $formError = "An error occurred: " . $e->getMessage();
                 }
                 // Repopulate form data on error
                 $editSupplier = $_POST;
                 $editSupplier['SupplierID'] = $supplierId;
                 $editSupplier['IsActive'] = $isActive;
                 $editing = !empty($supplierId);
            }
        } else {
            // Validation failed earlier, repopulate form
            $editSupplier = $_POST;
            $editSupplier['SupplierID'] = $supplierId;
            $editSupplier['IsActive'] = $isActive;
            $editing = !empty($supplierId);
        }
    } // End POST handling

    // --- Handle GET Requests (Edit Prep) ---
    // Delete is handled via commented-out code for now
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        if (isset($_GET['edit_id'])) {
            $editId = filter_input(INPUT_GET, 'edit_id', FILTER_VALIDATE_INT);
            if ($editId) {
                try {
                    $stmt = $pdo->prepare("SELECT * FROM Suppliers WHERE SupplierID = ?");
                    $stmt->execute([$editId]);
                    $fetchedSupplier = $stmt->fetch();
                    if ($fetchedSupplier) {
                        $editing = true;
                        $editSupplier = $fetchedSupplier; // Pre-fill form
                    } else {
                        $_SESSION['flash_error'] = "Supplier with ID $editId not found.";
                        header('Location: adminSuppliers.php'); exit;
                    }
                } catch (PDOException $e) {
                    $dbError .= "<br>Error fetching supplier for edit: " . $e->getMessage();
                    error_log("Fetch Supplier Edit Error (ID: $editId): " . $e->getMessage());
                }
            } else {
                 $_SESSION['flash_error'] = "Invalid Supplier ID for editing.";
                 header('Location: adminSuppliers.php'); exit;
            }
        }
        // --- DELETE LOGIC (Keep commented or implement safely) ---
        /* elseif (isset($_GET['delete_id'])) { ... } */
    } // End GET handling

    // --- Fetch All Suppliers for Display Table ---
    // Always fetch after potential actions to reflect changes
    try {
        // *** Fetch from Suppliers table ***
        $suppliers = $pdo->query("SELECT * FROM Suppliers ORDER BY SupplierName ASC")->fetchAll();
    } catch (PDOException $e) {
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching suppliers list: " . $e->getMessage();
        error_log("Fetch Suppliers List Error: " . $e->getMessage());
        $suppliers = []; // Ensure empty on error
    }

} // End of check for $pdo && !$dbError


?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $editing ? 'Edit Supplier' : 'Manage Suppliers' ?> - Admin ABC|DB</title>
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
        .card { border: 1px solid #dee2e6; box-shadow: 0 1px 3px rgba(0,0,0,0.04); }
        .card-header { font-weight: bold; }
        .table-container { margin-top: 30px; background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); overflow-x: auto; }
        .table th, .table td { vertical-align: middle; font-size: 0.95em; white-space: nowrap; }
        .table thead th { background-color: #343a40; color: #fff; }
        .table .address-col { max-width: 250px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; margin-right: 5px; margin-bottom: 5px; }
        .alert { margin-bottom: 20px; }
        textarea.form-control { min-height: 80px; }
        .fst-italic { font-style: italic !important; }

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
             .table th, .table td { white-space: normal; } .address-col { white-space: normal; max-width: none; }
        }
        @media (max-width: 768px) {
             body { padding-top: 0; } header { position: static; height: auto; flex-direction: column; align-items: stretch; } .header-right { margin-top: 10px; width: 100%; justify-content: space-between;}
             .sidenav { display: none; }
             .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; } .main h2 { font-size: 1.6em; }
             footer { margin-left: 0; width: 100%; }
        }
        @media (max-width: 480px) { .main h2 { font-size: 1.4em; } .table th, .table td { font-size: 0.85em; } }
    </style>
</head>
<body>

<header>
    <div class="header-left">ABC|DB Admin - Suppliers</div>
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
                if ($name === 'Products') $icon = '<i class="bi bi-box-seam-fill"></i> ';
                if ($name === 'Purchasing') $icon = '<i class="bi bi-receipt"></i> ';
                if ($name === 'Suppliers') $icon = '<i class="bi bi-truck"></i> '; // Active Icon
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
    <div style="text-align: center;"><h2>Manage Suppliers</h2></div>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?><div class='alert alert-danger fw-bold' role='alert'><?= nl2br(htmlspecialchars($dbError)) ?></div><?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($formError) && !$editing): // Show form error only when adding failed ?>
            <div class='alert alert-warning alert-dismissible fade show' role='alert'><?= htmlspecialchars($formError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>
        <?php endif; ?>
    </div>

    <?php // --- Logic for Add Button / Form Collapse ---
        $formCollapseClass = ($editing || !empty($formError)) ? 'show' : '';
        $showAddButton = !$editing; // Only show add button if not editing
    ?>

    <?php if ($showAddButton): ?>
        <div class="mb-3 text-start">
            <button class="btn btn-success" type="button" data-bs-toggle="collapse" data-bs-target="#addEditSupplierForm" aria-expanded="false" aria-controls="addEditSupplierForm">
                <i class="bi bi-plus-circle-fill"></i> Add New Supplier
            </button>
        </div>
    <?php endif; ?>

    <div class="collapse <?= $formCollapseClass ?> mb-4" id="addEditSupplierForm">
        <div class="card border-secondary">
            <div class="card-header <?= $editing ? 'bg-warning text-dark' : 'bg-success text-white' ?>">
                <i class="bi <?= $editing ? 'bi-pencil-square' : 'bi-truck' ?>"></i>
                <?= $editing ? 'Edit Supplier (ID: ' . htmlspecialchars($editSupplier['SupplierID']) . ')' : 'Add New Supplier' ?>
            </div>
            <div class="card-body p-4">
                <?php if (!empty($formError) && $editing): // Show form error when editing failed ?>
                    <div class='alert alert-warning' role='alert'><?= htmlspecialchars($formError) ?></div>
                <?php endif; ?>

                <form method="post" action="adminSuppliers.php" class="row g-3 needs-validation" novalidate>
                    <input type="hidden" name="action" value="<?= $editing ? 'update_supplier' : 'add_supplier' ?>">
                    <?php if ($editing): ?>
                        <input type="hidden" name="supplier_id" value="<?= htmlspecialchars($editSupplier['SupplierID']) ?>">
                    <?php endif; ?>

                    <div class="col-md-6">
                        <label for="supplier_name" class="form-label">Supplier Name</label>
                        <input type="text" id="supplier_name" name="supplier_name" class="form-control" required maxlength="100" value="<?= htmlspecialchars($editSupplier['SupplierName'] ?? '') ?>">
                        <div class="invalid-feedback">Supplier Name is required.</div>
                    </div>
                     <div class="col-md-6">
                        <label for="contact_person" class="form-label">Contact Person (Optional)</label>
                        <input type="text" id="contact_person" name="contact_person" class="form-control" maxlength="100" value="<?= htmlspecialchars($editSupplier['ContactPerson'] ?? '') ?>">
                    </div>
                     <div class="col-md-6">
                        <label for="email" class="form-label">Email (Optional)</label>
                        <input type="email" id="email" name="email" class="form-control" maxlength="100" value="<?= htmlspecialchars($editSupplier['Email'] ?? '') ?>">
                         <div class="invalid-feedback">Please provide a valid email address.</div>
                    </div>
                     <div class="col-md-6">
                        <label for="phone" class="form-label">Phone (Optional)</label>
                        <input type="tel" id="phone" name="phone" class="form-control" maxlength="50" value="<?= htmlspecialchars($editSupplier['Phone'] ?? '') ?>">
                    </div>
                    <div class="col-12">
                        <label for="address" class="form-label">Address (Optional)</label>
                        <textarea id="address" name="address" class="form-control" rows="3"><?= htmlspecialchars($editSupplier['Address'] ?? '') ?></textarea>
                    </div>
                    <div class="col-12">
                         <div class="form-check form-switch">
                             <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" <?= (isset($editSupplier['IsActive']) && $editSupplier['IsActive'] == 1) ? 'checked' : '' ?>>
                             <label class="form-check-label" for="is_active">Is Active</label>
                         </div>
                         <div class="form-text">Inactive suppliers cannot be selected when creating new Purchase Orders.</div>
                    </div>

                    <div class="col-12 text-end mt-3">
                        <?php if ($editing): ?>
                            <a href="adminSuppliers.php" class="btn btn-outline-secondary me-2"><i class="bi bi-x-lg"></i> Cancel Edit</a>
                        <?php else: ?>
                            <button type="button" class="btn btn-outline-secondary me-2" data-bs-toggle="collapse" data-bs-target="#addEditSupplierForm"><i class="bi bi-x-lg"></i> Cancel Add</button>
                        <?php endif; ?>
                        <button type="submit" class="btn <?= $editing ? 'btn-primary' : 'btn-success' ?>">
                            <i class="bi <?= $editing ? 'bi-check-lg' : 'bi-plus-lg' ?>"></i> <?= $editing ? 'Update Supplier' : 'Add Supplier' ?>
                        </button>
                    </div>
                </form>
            </div></div></div><div class="card table-container mt-4">
         <div class="card-header bg-light"><i class="bi bi-list-ul"></i> Existing Suppliers List</div>
         <div class="card-body">
            <div class="table-responsive">
                <table id="suppliersTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Contact Person</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th class="address-col">Address</th>
                            <th class="text-center">Status</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($suppliers)): ?>
                            <?php foreach ($suppliers as $supplier): ?>
                                <tr>
                                    <td><?= htmlspecialchars($supplier['SupplierID']) ?></td>
                                    <td><?= htmlspecialchars($supplier['SupplierName']) ?></td>
                                    <td><?= htmlspecialchars($supplier['ContactPerson'] ?? 'N/A') ?></td>
                                    <td><?= htmlspecialchars($supplier['Email'] ?? 'N/A') ?></td>
                                    <td><?= htmlspecialchars($supplier['Phone'] ?? 'N/A') ?></td>
                                    <td class="address-col" title="<?= htmlspecialchars($supplier['Address'] ?? '') ?>">
                                        <?= htmlspecialchars($supplier['Address'] ?? 'N/A') ?>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge <?= $supplier['IsActive'] ? 'bg-success' : 'bg-secondary' ?>">
                                            <?= $supplier['IsActive'] ? 'Active' : 'Inactive' ?>
                                        </span>
                                    </td>
                                    <td class="text-center text-nowrap">
                                        <a href="adminSuppliers.php?edit_id=<?= htmlspecialchars($supplier['SupplierID']) ?>#addEditSupplierForm" class="btn btn-warning btn-sm" title="Edit Supplier">
                                            <i class="bi bi-pencil-fill"></i>
                                        </a>
                                        <?php /* Delete button is commented out for safety
                                        <a href="adminSuppliers.php?delete_id=<?= htmlspecialchars($supplier['SupplierID']) ?>" class="btn btn-danger btn-sm" onclick="return confirm('DELETE supplier \'<?= htmlspecialchars(addslashes($supplier['SupplierName']), ENT_QUOTES) ?>\' (ID: <?= $supplier['SupplierID'] ?>)? This might fail if linked to POs.')" title="Delete Supplier (Use with caution)">
                                            <i class="bi bi-trash-fill"></i>
                                        </a>
                                         */ ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                         <?php endif; // End if !empty($suppliers) ?>
                          <?php
                                // *** REMOVED the manual "No suppliers found" row with colspan ***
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
             if ($.fn.dataTable && document.getElementById('suppliersTable')) {
                 new DataTable('#suppliersTable', {
                     pageLength: 10,
                     order: [[1, 'asc']], // Sort by Supplier Name initially
                     columnDefs: [
                         { orderable: false, targets: 7 }, // Disable sorting on Actions
                         { orderable: false, targets: [2, 3, 4, 5, 6] } // Disable sorting on contact details, address, status
                     ],
                     language: {
                         search: "Filter suppliers:",
                         emptyTable: "No suppliers found. Use the 'Add New Supplier' button to add one.", // Custom message
                         lengthMenu: "Show _MENU_ suppliers",
                         info: "Showing _START_ to _END_ of _TOTAL_ suppliers",
                         infoEmpty: "Showing 0 suppliers",
                         infoFiltered: "(filtered from _MAX_ total suppliers)"
                     }
                 });
             }
        } catch (e) {
            console.error("Error initializing DataTable:", e);
             $('#messageArea').prepend("<div class='alert alert-warning alert-dismissible fade show' role='alert'>Could not initialize table sorting/filtering features.<button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>");
        }

        // Auto-hide Bootstrap alerts
        const alertList = document.querySelectorAll('#messageArea .alert-dismissible');
        alertList.forEach(function (alert) {
            setTimeout(() => {
                 if (document.body.contains(alert)) {
                     const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
                     if (bsAlert) { bsAlert.close(); }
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
         if (window.location.hash === '#addEditSupplierForm' || document.querySelector('#addEditSupplierForm.show')) {
             const formElement = document.getElementById('addEditSupplierForm');
             if (formElement) {
                setTimeout(() => { formElement.scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 150);
             }
         }

         // Handle 'Cancel Add' button specifically to hide form and reset validation
          const cancelAddButton = document.querySelector('#addEditSupplierForm button[data-bs-target="#addEditSupplierForm"]');
          if(cancelAddButton) {
               cancelAddButton.addEventListener('click', function(event) {
                   event.preventDefault();
                   const collapseElement = document.getElementById('addEditSupplierForm');
                   if (collapseElement) {
                        const bsCollapse = bootstrap.Collapse.getInstance(collapseElement) || new bootstrap.Collapse(collapseElement, {toggle: false});
                        bsCollapse.hide();
                        const addForm = document.querySelector('#addEditSupplierForm form');
                        if (addForm) { addForm.classList.remove('was-validated'); /* addForm.reset(); */ }
                   }
                   const mainAddButtonContainer = document.querySelector('.mb-3.text-start');
                   if (mainAddButtonContainer) { mainAddButtonContainer.style.display = 'block'; }
               });
         }

          // Ensure main 'Add' button resets validation state when opening the form
          const mainAddButton = document.querySelector('.mb-3.text-start button[data-bs-toggle="collapse"]');
          if(mainAddButton) {
             mainAddButton.addEventListener('click', function(event) {
                 const collapseElement = document.getElementById('addEditSupplierForm');
                 if (collapseElement && !collapseElement.classList.contains('show')) {
                     const addForm = document.querySelector('#addEditSupplierForm form');
                     if (addForm) { addForm.classList.remove('was-validated'); /* addForm.reset(); */ }
                 }
             });
          }

    })(); // IIFE
</script>

</body>
</html>
<?php
// Close connection if opened
if ($pdo) {
    $pdo = null;
}
?>