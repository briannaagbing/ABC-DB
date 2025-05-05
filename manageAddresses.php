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
$pdo = null; // Initialize PDO variable
$dbError = ''; // Initialize DB Error message

try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    error_log("Database Connection failed (Manage Addresses): " . $e->getMessage());
    $dbError = "Database connection failed. Please try again later.";
    // Allow page load but show error, maybe prevent actions if severe
    $pdo = null; // Ensure PDO is null if connection failed
}

// --- Initializations ---
$userId = filter_input(INPUT_GET, 'user_id', FILTER_VALIDATE_INT);
$userInfo = null;
$addresses = [];
$editingAddress = null; // Holds address data if editing
$formError = '';
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);

// --- Define Admin Links & Current Page Info ---
$admin_links = [
    "Dashboard" => "adminHome.php",
    "Users" => "adminUser.php", // Parent page
    "Products" => "adminProduct.php",
    "Orders" => "adminOrders.php",
    "Purchasing" => "adminPurchaseOrder.php",
    "Suppliers" => "adminSuppliers.php",
    "Messages" => "adminMessages.php",
    "Reports" => "adminReports.php"
];
$currentPage = "adminUser.php"; // Highlight the parent 'Users' link
$admin_username = htmlspecialchars($_SESSION['username'] ?? 'Admin', ENT_QUOTES, 'UTF-8');

// --- Validate User ID ---
if (!$userId) {
    $_SESSION['flash_error'] = "Invalid or missing User ID.";
    header("Location: adminUser.php"); // Redirect back to user list
    exit();
}

// --- Fetch User Info (for display) ---
// Fetch only if DB connection was successful
if ($pdo) {
    try {
        // *** UPDATED: Query Users table ***
        $stmtUser = $pdo->prepare("SELECT UserID, First_name, Last_name, Username FROM Users WHERE UserID = ?");
        $stmtUser->execute([$userId]);
        $userInfo = $stmtUser->fetch();
        if (!$userInfo) {
            $_SESSION['flash_error'] = "User with ID $userId not found.";
            header("Location: adminUser.php");
            exit();
        }
    } catch (PDOException $e) {
        error_log("Error fetching user information (Manage Addresses - UserID: $userId): " . $e->getMessage());
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching user information.";
        $userInfo = ['UserID' => $userId, 'Username' => 'Unknown', 'First_name' => 'User', 'Last_name' => '']; // Provide defaults on error
    }
}


// ==============================================
// --- PROCESS ACTIONS (Add, Update, Delete Address) ---
// ==============================================

// Proceed only if DB connection was successful
if ($pdo && !$dbError) {

    // --- Handle POST Requests (Add / Update) ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        $addressId = filter_input(INPUT_POST, 'Address_ID', FILTER_VALIDATE_INT); // For updates
        $street = trim(filter_input(INPUT_POST, 'Street_Address', FILTER_SANITIZE_STRING));
        $barangay = trim(filter_input(INPUT_POST, 'Barangay', FILTER_SANITIZE_STRING));
        $city = trim(filter_input(INPUT_POST, 'City', FILTER_SANITIZE_STRING));
        $province = trim(filter_input(INPUT_POST, 'Province', FILTER_SANITIZE_STRING));
        $zip = trim(filter_input(INPUT_POST, 'Zip_code', FILTER_SANITIZE_STRING));
        $isDefault = isset($_POST['Is_Default']) && $_POST['Is_Default'] == '1'; // Check if making default

        // Basic Validation
        if (empty($street)) $formError = 'Street Address is required.';
        elseif (empty($barangay)) $formError = 'Barangay is required.';
        elseif (empty($city)) $formError = 'City / Municipality is required.';
        elseif (empty($province)) $formError = 'Province is required.';
        elseif (empty($zip)) $formError = 'Zip Code is required.';
        // Add zip format validation if needed

        if (empty($formError)) {
            try {
                $pdo->beginTransaction(); // Start transaction

                // If making this address default, unset default from all others for this user first
                if ($isDefault) {
                    $stmtUnsetDefault = $pdo->prepare("UPDATE AddressTable SET Is_Default = FALSE WHERE UserID = ? AND Address_ID != ?");
                    // We use a placeholder for addressId, even if it's null during add (it won't match anything)
                    $stmtUnsetDefault->execute([$userId, $addressId ?? 0]);
                }

                if ($_POST['action'] === 'add_address' && !$addressId) {
                    // --- ADD ADDRESS ---
                    $sql = "INSERT INTO AddressTable (UserID, Street_Address, Barangay, City, Province, Zip_code, Is_Default)
                            VALUES (:user_id, :street, :barangay, :city, :province, :zip, :is_default)";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([
                        ':user_id' => $userId,
                        ':street' => $street,
                        ':barangay' => $barangay,
                        ':city' => $city,
                        ':province' => $province,
                        ':zip' => $zip,
                        ':is_default' => $isDefault ? 1 : 0 // Store boolean as 1 or 0
                    ]);
                    $newAddressId = $pdo->lastInsertId();

                    // Log Add action
                    $logDesc = "Admin (ID: {$_SESSION['user_id']}) added address (ID: $newAddressId) for user '" . htmlspecialchars($userInfo['Username']) . "' (ID: $userId).";
                    $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'Address Added', ?, 'Address', ?)");
                    $logStmt->execute([$_SESSION['user_id'], $newAddressId, $logDesc]);

                    $_SESSION['flash_message'] = "Address added successfully for user " . htmlspecialchars($userInfo['Username']) . ".";

                } elseif ($_POST['action'] === 'update_address' && $addressId) {
                    // --- UPDATE ADDRESS ---
                    // Verify address belongs to the user first
                    $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM AddressTable WHERE Address_ID = ? AND UserID = ?");
                    $stmtCheck->execute([$addressId, $userId]);
                    if ($stmtCheck->fetchColumn() > 0) {
                        $sql = "UPDATE AddressTable SET
                                    Street_Address = :street, Barangay = :barangay, City = :city,
                                    Province = :province, Zip_code = :zip, Is_Default = :is_default
                                WHERE Address_ID = :address_id AND UserID = :user_id";
                        $stmt = $pdo->prepare($sql);
                        $stmt->execute([
                            ':street' => $street, ':barangay' => $barangay, ':city' => $city,
                            ':province' => $province, ':zip' => $zip, ':is_default' => $isDefault ? 1 : 0,
                            ':address_id' => $addressId, ':user_id' => $userId
                        ]);

                        // Log Update action
                        $logDesc = "Admin (ID: {$_SESSION['user_id']}) updated address (ID: $addressId) for user '" . htmlspecialchars($userInfo['Username']) . "' (ID: $userId).";
                        $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'Address Updated', ?, 'Address', ?)");
                        $logStmt->execute([$_SESSION['user_id'], $addressId, $logDesc]);

                        $_SESSION['flash_message'] = "Address (ID: $addressId) updated successfully.";
                    } else {
                         $pdo->rollBack(); // Rollback before setting error
                         $_SESSION['flash_error'] = "Update failed: Address ID $addressId not found or does not belong to user " . htmlspecialchars($userInfo['Username']) . ".";
                         // No redirect here, let the form show with error
                    }
                } else {
                     $pdo->rollBack(); // Rollback if action is invalid
                     $_SESSION['flash_error'] = "Invalid action specified.";
                     // No redirect here
                }

                // Commit only if no errors occurred during the main operations (or rollback handled specific cases)
                 if ($pdo->inTransaction()) {
                    $pdo->commit();
                    // Redirect ONLY if commit was successful
                    header("Location: manageAddresses.php?user_id=" . $userId);
                    exit();
                 }


            } catch (Exception $e) { // Catch PDO or other exceptions
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log("Error saving address for UserID $userId: " . $e->getMessage());
                $formError = "Database error saving address. Please check details and try again.";
                // Repopulate form fields
                $editingAddress = $_POST;
                $editingAddress['Address_ID'] = $addressId;
            }
        } else {
             // Validation failed - repopulate form
             $editingAddress = $_POST;
             $editingAddress['Address_ID'] = $addressId;
        }
    } // End POST handling

    // --- Handle GET Requests (Delete / Edit Prep) ---
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        if (isset($_GET['delete_addr_id'])) {
            // --- DELETE ADDRESS ---
            $deleteAddrId = filter_input(INPUT_GET, 'delete_addr_id', FILTER_VALIDATE_INT);
            if ($deleteAddrId) {
                try {
                    $pdo->beginTransaction();
                    // Fetch details for logging BEFORE deleting
                    $stmtFetchAddr = $pdo->prepare("SELECT Street_Address FROM AddressTable WHERE Address_ID = ? AND User_ID = ?");
                    $stmtFetchAddr->execute([$deleteAddrId, $userId]);
                    $deletedStreet = $stmtFetchAddr->fetchColumn();

                    if ($deletedStreet !== false) { // Check if address was found before attempting delete
                        $stmtDelete = $pdo->prepare("DELETE FROM AddressTable WHERE Address_ID = ? AND User_ID = ?");
                        $deleteResult = $stmtDelete->execute([$deleteAddrId, $userId]);

                        if ($deleteResult && $stmtDelete->rowCount() > 0) {
                            // Log Delete action
                            $logDesc = "Admin (ID: {$_SESSION['user_id']}) deleted address (ID: $deleteAddrId, Street: " . htmlspecialchars($deletedStreet) . ") for user '" . htmlspecialchars($userInfo['Username']) . "' (ID: $userId).";
                            $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'Address Deleted', ?, 'Address', ?)");
                            $logStmt->execute([$_SESSION['user_id'], $deleteAddrId, $logDesc]);

                            $pdo->commit();
                            $_SESSION['flash_message'] = "Address (ID: $deleteAddrId) deleted successfully.";
                        } else {
                            // Should not happen if fetch worked, but good safeguard
                             $pdo->rollBack();
                            $_SESSION['flash_error'] = "Failed to delete address ID $deleteAddrId.";
                        }
                    } else {
                         $pdo->rollBack();
                        $_SESSION['flash_error'] = "Address ID $deleteAddrId not found or does not belong to this user.";
                    }
                } catch (Exception $e) { // Catch PDO or other Exceptions
                    if ($pdo->inTransaction()) { $pdo->rollBack(); }
                    error_log("Error deleting address ID $deleteAddrId for UserID $userId: " . $e->getMessage());
                    $_SESSION['flash_error'] = "Error deleting address.";
                }
                header("Location: manageAddresses.php?user_id=" . $userId); // Redirect after action attempt
                exit();
            }
        } elseif (isset($_GET['edit_addr_id'])) {
            // --- PREPARE FOR EDIT ---
            $editAddrId = filter_input(INPUT_GET, 'edit_addr_id', FILTER_VALIDATE_INT);
            if ($editAddrId) {
                 try {
                    // Fetch the specific address to edit, ensuring it belongs to the user
                    $stmtEdit = $pdo->prepare("SELECT * FROM AddressTable WHERE Address_ID = ? AND UserID = ?");
                    $stmtEdit->execute([$editAddrId, $userId]);
                    $editingAddress = $stmtEdit->fetch(); // Populates form if found
                    if (!$editingAddress) {
                         $_SESSION['flash_error'] = "Address ID $editAddrId not found or does not belong to this user.";
                         // Don't redirect here, let the form show as 'Add New'
                         $editingAddress = null;
                    }
                 } catch (PDOException $e) {
                      error_log("Error fetching address for edit (AddrID: $editAddrId, UserID: $userId): " . $e->getMessage());
                      $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching address for editing.";
                      $editingAddress = null; // Don't populate form on error
                 }
            }
        }
    } // End GET handling


    // --- Fetch Existing Addresses for Display ---
    // Always fetch after potential POST/GET actions have modified data
    try {
        // *** Fetch from correct AddressTable ***
        $stmtAddresses = $pdo->prepare("SELECT * FROM AddressTable WHERE UserID = ? ORDER BY Is_Default DESC, Address_ID ASC"); // Show default first
        $stmtAddresses->execute([$userId]);
        $addresses = $stmtAddresses->fetchAll();
    } catch (PDOException $e) {
        error_log("Error fetching addresses for UserID $userId: " . $e->getMessage());
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching addresses.";
        $addresses = []; // Ensure empty array on error
    }

} // End of check for $pdo && !$dbError


?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Addresses for <?= $userInfo ? htmlspecialchars($userInfo['Username']) : "User ID $userId" ?> - Admin ABC|DB</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png"> <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <style>
        /* --- Base Admin Layout Styles (Copied from adminUser.php) --- */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        html { box-sizing: border-box; }
        *, *:before, *:after { box-sizing: inherit; }
        body { display: flex; flex-direction: column; min-height: 100vh; padding-top: 60px; /* Body padding for fixed header */ }
        header { background-color: #2e2e2e; color: white; padding: 10px 20px; position: fixed; top: 0; left: 0; width: 100%; z-index: 1020; display: flex; justify-content: space-between; align-items: center; box-sizing: border-box; height: 60px; }
        .header-left { font-weight: bold; font-size: 1.2em; }
        .header-right { display: flex; align-items: center; gap: 15px; }
        .sidenav { position: fixed; top: 60px; left: 0; height: calc(100vh - 60px); width: 190px; background-color: #2e2e2e; display: flex; flex-direction: column; overflow-y: hidden; overflow-x: hidden; z-index: 1000; border-right: 1px solid #444; box-sizing: border-box; transition: width 0.3s ease; }
        .sidenav:hover { overflow-y: auto; }
        .sidenav .logo-container { padding: 15px; text-align: center; border-bottom: 1px solid #444; margin-bottom: 10px; flex-shrink: 0; }
        .sidenav .logo { max-width: 70%; height: auto; }
        .sidenav-links { flex-grow: 1; overflow-y: auto; }
        .sidenav a { padding: 12px 20px; text-decoration: none; font-size: 16px; color: #e0e0e0; display: flex; align-items: flex-start; gap: 10px; transition: background-color 0.2s ease, color 0.2s ease, border-left-color 0.2s ease; white-space: normal; word-wrap: break-word; overflow-wrap: break-word; border-left: 3px solid transparent; }
        .sidenav a span{ display: inline-block; line-height: 1.3; }
        .sidenav a i { width: 1.2em; text-align: center; flex-shrink: 0; font-size: 1.1em; margin-top: 0.15em; }
        .sidenav a:hover { background-color: rgba(255, 255, 255, 0.1); color: #fff; border-left-color: #555; }
        .sidenav a.active { background-color: rgba(0, 0, 0, 0.3); color: #fff; font-weight: bold; border-left-color: #4a90e2; }
        .sidenav .logout-section { margin-top: auto; padding-top: 10px; border-top: 1px solid #444; flex-shrink: 0; }
        .sidenav .logout-section a { color: #ffc107; border-left-color: transparent !important; }
        .sidenav .logout-section a:hover { color: #fff; background-color: rgba(255, 193, 7, 0.2); border-left-color: #ffc107 !important; }
        .main { margin-left: 190px; /* Sidenav width */ padding: 20px 30px; box-sizing: border-box; flex: 1; width: calc(100% - 190px); transition: margin-left 0.3s ease, width 0.3s ease; }
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; z-index: 1000; position: relative; margin-top: auto; /* Pushes footer down */ font-size: 14px; margin-left: 190px; /* Sidenav width */ width: calc(100% - 190px); /* Adjust width */ box-sizing: border-box; transition: margin-left 0.3s ease, width 0.3s ease; }
        /* --- Specific Styles --- */
        .card { border: none; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 2rem;}
        .card-header { font-weight: bold; }
        .table-container { margin-top: 1rem; background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .table th, .table td { vertical-align: middle; font-size: 0.95em; }
        .table thead th { background-color: #343a40; color: #fff; white-space: nowrap;}
        .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; margin-right: 5px; }
        .alert { margin-bottom: 20px; }
        .action-buttons form { display: inline-block; } /* Keep buttons inline */
        .action-buttons .btn-sm { margin-bottom: 5px; white-space: nowrap;} /* Ensure buttons fit */
        .breadcrumb { background-color: transparent; padding: 0 0 1rem 0; font-size: 0.9rem; }
        .breadcrumb-item a { text-decoration: none; }
        .breadcrumb-item.active { color: #6c757d; }
        .default-badge { font-size: 0.75em; vertical-align: middle; margin-left: 5px;}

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
            .table th, .table td { white-space: normal; } /* Allow wrapping */
        }
        @media (max-width: 480px) { .main h2 { font-size: 1.4em; } .table th, .table td { font-size: 0.85em; } }
    </style>
</head>
<body>

<header>
    <div class="header-left">ABC|DB Admin - Manage Addresses</div>
    <div class="header-right">
        <span>Logged in as: <?php echo $admin_username; ?></span>
    </div>
</header>

<div class="sidenav">
    <div class="logo-container"><a href="adminHome.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a></div>
    <div class="sidenav-links">
        <?php
        // Sidenav Loop - Highlighting 'Users' as the parent active page
        foreach ($admin_links as $name => $link) {
            $isActive = ($link === $currentPage) ? 'active' : ''; // Use $currentPage='adminUser.php'
            $icon = '';
            if ($name === 'Dashboard') $icon = '<i class="bi bi-grid-1x2-fill"></i> ';
            if ($name === 'Users') $icon = '<i class="bi bi-people-fill"></i> '; // Active icon
            if ($name === 'Products') $icon = '<i class="bi bi-box-seam-fill"></i> ';
            if ($name === 'Purchasing') $icon = '<i class="bi bi-receipt"></i> ';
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
      <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="adminHome.php"><i class="bi bi-house-fill"></i> Dashboard</a></li>
        <li class="breadcrumb-item"><a href="adminUser.php">Manage Users</a></li>
        <li class="breadcrumb-item active" aria-current="page">
            Manage Addresses for <?= $userInfo ? htmlspecialchars($userInfo['Username']) : "User ID $userId" ?>
        </li>
      </ol>
    </nav>

    <div class="text-center">
        <h2>Manage Addresses for <?= $userInfo ? htmlspecialchars($userInfo['First_name'] . ' ' . $userInfo['Last_name']) . ' (@' . htmlspecialchars($userInfo['Username']) . ')' : "User ID $userId" ?></h2>
    </div>
    <p class="text-center mb-4"><a href="adminUser.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left-circle"></i> Back to User List</a></p>

    <div id="messageArea" class="container" style="max-width: 900px;">
        <?php if (!empty($dbError)): ?><div class='alert alert-danger' role='alert'>Database Error: <?= nl2br(htmlspecialchars($dbError)) ?></div><?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
    </div>

    <div class="card table-container">
        <div class="card-header bg-light"><i class="bi bi-geo-alt-fill"></i> Existing Addresses</div>
        <div class="card-body">
            <?php if (empty($addresses) && !$dbError): ?>
                <p class="text-muted fst-italic">No addresses found for this user. Use the form below to add one.</p>
            <?php elseif (!empty($addresses)): ?>
                <div class="table-responsive">
                    <table class="table table-striped table-bordered table-hover">
                        <thead class="table-dark">
                            <tr>
                                <th>ID</th>
                                <th>Street Address</th>
                                <th>Barangay</th>
                                <th>City / Municipality</th>
                                <th>Province</th>
                                <th>Zip Code</th>
                                <th>Default</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($addresses as $address): ?>
                                <tr>
                                    <td><?= htmlspecialchars($address['Address_ID']) ?></td>
                                    <td><?= htmlspecialchars($address['Street_Address']) ?></td>
                                    <td><?= htmlspecialchars($address['Barangay']) ?></td>
                                    <td><?= htmlspecialchars($address['City']) ?></td>
                                    <td><?= htmlspecialchars($address['Province']) ?></td>
                                    <td><?= htmlspecialchars($address['Zip_code']) ?></td>
                                    <td class="text-center">
                                        <?= $address['Is_Default'] ? '<span class="badge bg-success default-badge"><i class="bi bi-check-circle-fill"></i> Default</span>' : '' ?>
                                    </td>
                                    <td class="action-buttons text-center text-nowrap">
                                        <a href="manageAddresses.php?user_id=<?= $userId ?>&edit_addr_id=<?= $address['Address_ID'] ?>#addressForm" class="btn btn-warning btn-sm" title="Edit Address">
                                            <i class="bi bi-pencil-fill"></i>
                                        </a>
                                        <a href="manageAddresses.php?user_id=<?= $userId ?>&delete_addr_id=<?= $address['Address_ID'] ?>" class="btn btn-danger btn-sm"
                                           onclick="return confirm('Are you sure you want to delete address ID <?= $address['Address_ID'] ?>? This cannot be undone.')" title="Delete Address">
                                            <i class="bi bi-trash-fill"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div><?php endif; ?>
        </div></div><div class="card mt-4 border-secondary" id="addressForm">
        <div class="card-header <?= $editingAddress ? 'bg-warning text-dark' : 'bg-success text-white' ?>">
             <i class="bi <?= $editingAddress ? 'bi-pencil-square' : 'bi-plus-circle-fill' ?>"></i>
             <?= $editingAddress ? 'Edit Address (ID: ' . htmlspecialchars($editingAddress['Address_ID']) . ')' : 'Add New Address' ?>
        </div>
        <div class="card-body p-4">
            <?php if (!empty($formError)): ?>
                <div class='alert alert-warning' role='alert'><?= htmlspecialchars($formError) ?></div>
            <?php endif; ?>

            <form method="post" action="manageAddresses.php?user_id=<?= $userId ?>" class="row g-3 needs-validation" novalidate>
                 <input type="hidden" name="action" value="<?= $editingAddress ? 'update_address' : 'add_address' ?>">
                 <?php if ($editingAddress): ?>
                    <input type="hidden" name="Address_ID" value="<?= htmlspecialchars($editingAddress['Address_ID']) ?>">
                 <?php endif; ?>

                 <div class="col-12">
                    <label for="street" class="form-label">Street Address</label>
                    <input type="text" id="street" name="Street_Address" class="form-control" required maxlength="150" value="<?= htmlspecialchars($editingAddress['Street_Address'] ?? '') ?>">
                     <div class="invalid-feedback">Street address is required.</div>
                 </div>
                 <div class="col-md-6">
                    <label for="barangay" class="form-label">Barangay</label>
                    <input type="text" id="barangay" name="Barangay" class="form-control" required maxlength="50" value="<?= htmlspecialchars($editingAddress['Barangay'] ?? '') ?>">
                     <div class="invalid-feedback">Barangay is required.</div>
                 </div>
                 <div class="col-md-6">
                    <label for="city" class="form-label">City / Municipality</label>
                    <input type="text" id="city" name="City" class="form-control" required maxlength="50" value="<?= htmlspecialchars($editingAddress['City'] ?? '') ?>">
                     <div class="invalid-feedback">City / Municipality is required.</div>
                 </div>
                 <div class="col-md-6">
                    <label for="province" class="form-label">Province</label>
                    <input type="text" id="province" name="Province" class="form-control" required maxlength="50" value="<?= htmlspecialchars($editingAddress['Province'] ?? '') ?>">
                     <div class="invalid-feedback">Province is required.</div>
                 </div>
                 <div class="col-md-6">
                    <label for="zip" class="form-label">Zip Code</label>
                    <input type="text" id="zip" name="Zip_code" class="form-control" required maxlength="10" value="<?= htmlspecialchars($editingAddress['Zip_code'] ?? '') ?>">
                     <div class="invalid-feedback">Zip code is required.</div>
                 </div>
                 <div class="col-12">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="Is_Default" value="1" id="isDefaultCheck" <?= isset($editingAddress['Is_Default']) && $editingAddress['Is_Default'] ? 'checked' : '' ?>>
                        <label class="form-check-label" for="isDefaultCheck">
                            Set as Default Address
                        </label>
                    </div>
                     <div class="form-text">Setting this as default will automatically unset any other default address for this user.</div>
                 </div>


                 <div class="col-12 text-end mt-3">
                     <?php if ($editingAddress): ?>
                        <a href="manageAddresses.php?user_id=<?= $userId ?>" class="btn btn-outline-secondary me-2"><i class="bi bi-x-lg"></i> Cancel Edit</a>
                     <?php endif; ?>
                    <button type="submit" class="btn <?= $editingAddress ? 'btn-primary' : 'btn-success' ?>">
                        <i class="bi <?= $editingAddress ? 'bi-check-lg' : 'bi-plus-lg' ?>"></i> <?= $editingAddress ? 'Update Address' : 'Add Address' ?>
                    </button>
                 </div>
            </form>
        </div></div></div> <footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved. Admin Panel.</p>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    (function () {
        'use strict'; // Enable strict mode

        // Auto-hide flash messages after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('#messageArea .alert-dismissible');
            alerts.forEach(alert => {
                if (document.body.contains(alert)) {
                    bootstrap.Alert.getOrCreateInstance(alert).close();
                }
            });
        }, 5000);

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


         // If URL has #addressForm (from clicking Edit button), scroll to it
         if(window.location.hash === '#addressForm') {
             const formElement = document.getElementById('addressForm');
             if (formElement) {
                // Scroll after a short delay to ensure DOM is ready and any potential layout shifts
                setTimeout(() => {
                     formElement.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }, 150);
             }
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