<?php
// manageAddresses.php (Assumed filename based on redirects)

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
    error_log("Database Connection failed (Manage Addresses): " . $e->getMessage());
    $dbError = "Database connection failed. Page may not function correctly.";
    $pdo = null;
}

// --- Initializations ---
$userId = filter_input(INPUT_GET, 'user_id', FILTER_VALIDATE_INT);
$userInfo = null;
$addresses = [];
$editingAddress = null;
$formError = '';
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);

$currentPage = "adminUser.php"; // Highlight the parent 'Manage Users' link in adminNav
// $admin_username for nav is handled by adminNav.php via session

// --- Validate User ID from GET param ---
if (!$userId) {
    // Check if already started for flash message (might be from auth block)
    if (session_status() === PHP_SESSION_NONE) session_start();
    $_SESSION['flash_error'] = "Invalid or missing User ID to manage addresses for.";
    header("Location: adminUser.php"); // Redirect back to user list
    exit();
}

// --- Fetch User Info (for display) ---
if ($pdo && empty($dbError)) { // Proceed only if DB connection OK
    try {
        $stmtUser = $pdo->prepare("SELECT UserID, First_name, Last_name, Username FROM Users WHERE UserID = ?");
        $stmtUser->execute([$userId]);
        $userInfo = $stmtUser->fetch();
        if (!$userInfo) {
            if (session_status() === PHP_SESSION_NONE) session_start();
            $_SESSION['flash_error'] = "User with ID $userId not found. Cannot manage addresses.";
            header("Location: adminUser.php");
            exit();
        }
    } catch (PDOException $e) {
        error_log("Error fetching user information (Manage Addresses - UserID: $userId): " . $e->getMessage());
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching user information.";
        $userInfo = ['UserID' => $userId, 'Username' => 'Unknown', 'First_name' => 'User', 'Last_name' => ''];
    }
} else if (!$pdo && empty($dbError)) { // DB connection failed initially
    $dbError = $dbError ?: "Database connection not available. Cannot load user data.";
    $userInfo = ['UserID' => $userId, 'Username' => 'N/A', 'First_name' => 'Error', 'Last_name' => ''];
}


// ==============================================
// --- PROCESS ACTIONS (Add, Update, Delete Address) ---
// ==============================================
if ($pdo && empty($dbError) && $userInfo) { // Proceed only if DB connection OK and UserInfo is loaded

    // --- Handle POST Requests (Add / Update) ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        $addressId = filter_input(INPUT_POST, 'Address_ID', FILTER_VALIDATE_INT);
        $street = trim(filter_input(INPUT_POST, 'Street_Address', FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES));
        $barangay = trim(filter_input(INPUT_POST, 'Barangay', FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES));
        $city = trim(filter_input(INPUT_POST, 'City', FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES));
        $province = trim(filter_input(INPUT_POST, 'Province', FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES));
        $zip = trim(filter_input(INPUT_POST, 'Zip_code', FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES));
        $isDefault = isset($_POST['Is_Default']) && $_POST['Is_Default'] == '1';

        if (empty($street)) $formError = 'Street Address is required.';
        elseif (empty($barangay)) $formError = 'Barangay is required.';
        elseif (empty($city)) $formError = 'City / Municipality is required.';
        elseif (empty($province)) $formError = 'Province is required.';
        elseif (empty($zip) || !preg_match('/^\d{4,10}$/', $zip)) $formError = 'Valid Zip Code (4-10 digits) is required.';


        if (empty($formError)) {
            try {
                $pdo->beginTransaction();

                if ($isDefault) {
                    $stmtUnsetDefault = $pdo->prepare("UPDATE AddressTable SET Is_Default = FALSE WHERE UserID = ? AND Address_ID != ?");
                    $stmtUnsetDefault->execute([$userId, $addressId ?? 0]);
                }

                if ($_POST['action'] === 'add_address' && !$addressId) {
                    $sql = "INSERT INTO AddressTable (UserID, Street_Address, Barangay, City, Province, Zip_code, Is_Default)
                            VALUES (:user_id, :street, :barangay, :city, :province, :zip, :is_default)";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([
                        ':user_id' => $userId, ':street' => $street, ':barangay' => $barangay,
                        ':city' => $city, ':province' => $province, ':zip' => $zip,
                        ':is_default' => $isDefault ? 1 : 0
                    ]);
                    $newAddressId = $pdo->lastInsertId();

                    $logDesc = "Admin (ID: {$_SESSION['user_id']}) added address (ID: $newAddressId) for user '" . htmlspecialchars($userInfo['Username']) . "' (ID: $userId).";
                    $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'Address Added', ?, 'Address', ?)");
                    $logStmt->execute([$_SESSION['user_id'], $newAddressId, $logDesc]);
                    $_SESSION['flash_message'] = "Address added successfully for user " . htmlspecialchars($userInfo['Username']) . ".";

                } elseif ($_POST['action'] === 'update_address' && $addressId) {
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
                        $logDesc = "Admin (ID: {$_SESSION['user_id']}) updated address (ID: $addressId) for user '" . htmlspecialchars($userInfo['Username']) . "' (ID: $userId).";
                        $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'Address Updated', ?, 'Address', ?)");
                        $logStmt->execute([$_SESSION['user_id'], $addressId, $logDesc]);
                        $_SESSION['flash_message'] = "Address (ID: $addressId) updated successfully.";
                    } else {
                         $pdo->rollBack();
                         $_SESSION['flash_error'] = "Update failed: Address ID $addressId not found or does not belong to user " . htmlspecialchars($userInfo['Username']) . ".";
                    }
                } else {
                     $pdo->rollBack();
                     $_SESSION['flash_error'] = "Invalid action specified.";
                }

                 if ($pdo->inTransaction() && empty($_SESSION['flash_error'])) { // Only commit if no specific error was flashed
                    $pdo->commit();
                 }
                // Redirect only if no error has been set by logic inside the specific actions
                if (empty($_SESSION['flash_error'])) {
                    header("Location: manageAddresses.php?user_id=" . $userId);
                    exit();
                }

            } catch (Exception $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log("Error saving address for UserID $userId: " . $e->getMessage());
                $formError = "Database error saving address. Details: " . $e->getMessage();
                $editingAddress = $_POST; $editingAddress['Address_ID'] = $addressId;
            }
        } else { // Form validation error
             $editingAddress = $_POST; $editingAddress['Address_ID'] = $addressId;
        }
    }

    // --- Handle GET Requests (Delete / Edit Prep) ---
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        if (isset($_GET['delete_addr_id'])) {
            $deleteAddrId = filter_input(INPUT_GET, 'delete_addr_id', FILTER_VALIDATE_INT);
            if ($deleteAddrId) {
                try {
                    $pdo->beginTransaction();
                    $stmtFetchAddr = $pdo->prepare("SELECT Street_Address FROM AddressTable WHERE Address_ID = ? AND UserID = ?");
                    $stmtFetchAddr->execute([$deleteAddrId, $userId]);
                    $deletedStreet = $stmtFetchAddr->fetchColumn();

                    if ($deletedStreet !== false) {
                        $stmtDelete = $pdo->prepare("DELETE FROM AddressTable WHERE Address_ID = ? AND UserID = ?");
                        $deleteResult = $stmtDelete->execute([$deleteAddrId, $userId]);

                        if ($deleteResult && $stmtDelete->rowCount() > 0) {
                            $logDesc = "Admin (ID: {$_SESSION['user_id']}) deleted address (ID: $deleteAddrId, Street: " . htmlspecialchars($deletedStreet) . ") for user '" . htmlspecialchars($userInfo['Username']) . "' (ID: $userId).";
                            $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'Address Deleted', ?, 'Address', ?)");
                            $logStmt->execute([$_SESSION['user_id'], $deleteAddrId, $logDesc]);
                            $pdo->commit();
                            $_SESSION['flash_message'] = "Address (ID: $deleteAddrId) deleted successfully.";
                        } else {
                             $pdo->rollBack();
                            $_SESSION['flash_error'] = "Failed to delete address ID $deleteAddrId. It might have been already deleted or an issue occurred.";
                        }
                    } else {
                         $pdo->rollBack();
                        $_SESSION['flash_error'] = "Address ID $deleteAddrId not found for this user or does not exist.";
                    }
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) { $pdo->rollBack(); }
                    error_log("Error deleting address ID $deleteAddrId for UserID $userId: " . $e->getMessage());
                    if ($e instanceof PDOException && $e->getCode() == '23000') { // Foreign key constraint
                        $_SESSION['flash_error'] = "Cannot delete address ID $deleteAddrId. It is currently in use (e.g., linked to an order).";
                    } else {
                        $_SESSION['flash_error'] = "Error deleting address: " . $e->getMessage();
                    }
                }
                header("Location: manageAddresses.php?user_id=" . $userId);
                exit();
            } else { // Invalid $deleteAddrId from filter_input
                 $_SESSION['flash_error'] = "Invalid Address ID format for deletion.";
                 header("Location: manageAddresses.php?user_id=" . $userId);
                 exit();
            }
        } elseif (isset($_GET['edit_addr_id'])) {
            $editAddrId = filter_input(INPUT_GET, 'edit_addr_id', FILTER_VALIDATE_INT);
            if ($editAddrId) {
                 try {
                    $stmtEdit = $pdo->prepare("SELECT * FROM AddressTable WHERE Address_ID = ? AND UserID = ?");
                    $stmtEdit->execute([$editAddrId, $userId]);
                    $editingAddress = $stmtEdit->fetch();
                    if (!$editingAddress) {
                         $_SESSION['flash_error'] = "Address ID $editAddrId not found for this user or does not exist.";
                         $editingAddress = null; // Ensure form shows as 'Add New' if edit target not found
                    }
                 } catch (PDOException $e) {
                      error_log("Error fetching address for edit (AddrID: $editAddrId, UserID: $userId): " . $e->getMessage());
                      $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching address for editing.";
                      $editingAddress = null;
                 }
            } else { // Invalid $editAddrId from filter_input
                $_SESSION['flash_error'] = "Invalid Address ID format for editing.";
                // Optionally redirect, or let the page load and show error. Current logic lets it load.
            }
        }
    }

    // Always fetch addresses after actions to show current state
    try {
        $stmtAddresses = $pdo->prepare("SELECT * FROM AddressTable WHERE UserID = ? ORDER BY Is_Default DESC, Address_ID ASC");
        $stmtAddresses->execute([$userId]);
        $addresses = $stmtAddresses->fetchAll();
    } catch (PDOException $e) {
        error_log("Error fetching addresses for UserID $userId (main display): " . $e->getMessage());
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching current addresses for display.";
        $addresses = [];
    }
} else if (!$pdo && empty($dbError)) { // Initial DB connection failed.
    $dbError = $dbError ?: "Database connection not available. Address management features disabled.";
}

// --- Page variables for adminNav.php ---
$pageTitle = $userInfo ? "Manage Addresses for " . htmlspecialchars($userInfo['Username']) : "Manage Addresses";
// $currentPage and $admin_username are already set

require 'adminNav.php';
?>
    <style>
        /* Styles from previous version - ensure consistency or use shared admin.css */
        body { padding-top: 60px; background-color: #f8f9fa; }
        .main { margin-left: 190px; padding: 20px 30px; width: calc(100% - 190px); flex-grow: 1; transition: margin-left 0.3s ease, width 0.3s ease; }
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }
        .card { border: none; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 2rem;}
        .card-header { font-weight: bold; }
        .table-container { margin-top: 1rem; background-color: #fff; padding: 20px; border-radius: 8px; }
        .table th, .table td { vertical-align: middle; font-size: 0.9em; }
        .table thead th { background-color: #343a40; color: #fff; white-space: nowrap;}
        .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; margin-right: 5px; }
        .alert { margin-bottom: 20px; }
        .action-buttons .btn-sm { margin-bottom: 5px; white-space: nowrap;}
        .breadcrumb { background-color: #e9ecef; padding: 0.75rem 1rem; font-size: 0.9rem; border-radius: .25rem;}
        .default-badge { font-size: 0.75em; vertical-align: middle; margin-left: 5px;}
        .badge.bg-success {color: white !important;} /* Ensure text visibility */
        @media (max-width: 992px) { .main { margin-left: 60px; width: calc(100% - 60px); } }
        @media (max-width: 768px) { .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; } .main h2 { font-size: 1.6em; } .table th, .table td { white-space: normal; } }
    </style>
</head> <body>

<div class="main">
    <nav aria-label="breadcrumb">
      <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="adminHome.php"><i class="bi bi-house-fill"></i> Dashboard</a></li>
        <li class="breadcrumb-item"><a href="adminUser.php">Manage Customers</a></li>
        <li class="breadcrumb-item active" aria-current="page">
            Manage Addresses for <?= $userInfo ? htmlspecialchars($userInfo['Username']) : "User ID " . htmlspecialchars($userId) ?>
        </li>
      </ol>
    </nav>

    <div class="text-center">
        <h2>Manage Addresses for<br><small class="text-muted"><?= $userInfo ? htmlspecialchars($userInfo['First_name'] . ' ' . $userInfo['Last_name']) . ' (@' . htmlspecialchars($userInfo['Username']) . ')' : "User ID " . htmlspecialchars($userId) ?></small></h2>
    </div>
    <p class="text-center mb-4"><a href="adminUser.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left-circle"></i> Back to Customer List</a></p>

    <div id="messageArea" class="container" style="max-width: 900px;">
        <?php if (!empty($dbError) && !$pdo): ?>
            <div class='alert alert-danger fw-bold' role='alert'><i class="bi bi-exclamation-octagon-fill"></i> Database Connection Error: <?= nl2br(htmlspecialchars($dbError)) ?><br>Address management is currently unavailable.</div>
        <?php elseif (!empty($dbError)): ?>
            <div class='alert alert-warning' role='alert'><?= nl2br(htmlspecialchars($dbError)) ?></div>
        <?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
    </div>

    <?php if ($pdo && empty($dbError) && $userInfo): // Proceed only if DB connected and user info loaded ?>
    <div class="card table-container" style="max-width: 1140px; margin: 0 auto;">
        <div class="card-header bg-light"><i class="bi bi-geo-alt-fill"></i> Existing Addresses for <?= htmlspecialchars($userInfo['Username']) ?></div>
        <div class="card-body">
            <?php if (empty($addresses) && empty($dbError)): ?>
                <p class="text-muted fst-italic p-3">No addresses found for this user. Use the form below to add one.</p>
            <?php elseif (!empty($addresses)): ?>
                <div class="table-responsive">
                    <table id="addressesTable" class="table table-striped table-bordered table-hover">
                        <thead class="table-dark">
                            <tr>
                                <th>ID</th><th>Street Address</th><th>Barangay</th><th>City</th>
                                <th>Province</th><th>Zip</th><th class="text-center">Default</th>
                                <th class="text-center no-sort">Actions</th>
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
                                        <?= $address['Is_Default'] ? '<span class="badge bg-success default-badge"><i class="bi bi-check-circle-fill"></i> Yes</span>' : '<span class="badge bg-secondary">No</span>' ?>
                                    </td>
                                    <td class="action-buttons text-center text-nowrap">
                                        <a href="manageAddresses.php?user_id=<?= $userId ?>&edit_addr_id=<?= $address['Address_ID'] ?>#addressForm" class="btn btn-warning btn-sm" title="Edit Address">
                                            <i class="bi bi-pencil-fill"></i> Edit
                                        </a>
                                        <a href="manageAddresses.php?user_id=<?= $userId ?>&delete_addr_id=<?= $address['Address_ID'] ?>" class="btn btn-danger btn-sm"
                                           onclick="return confirm('Are you sure you want to delete address ID <?= $address['Address_ID'] ?>? This cannot be undone and might affect past order records if not handled carefully.')" title="Delete Address">
                                            <i class="bi bi-trash-fill"></i> Delete
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php elseif (!empty($dbError)): /* Error fetching addresses */ ?>
                <?php endif; ?>
        </div>
    </div>

    <div class="card mt-4 border-secondary" id="addressForm" style="max-width: 900px; margin: 2rem auto;">
        <div class="card-header <?= $editingAddress ? 'bg-warning text-dark' : 'bg-primary text-white' ?>">
             <i class="bi <?= $editingAddress ? 'bi-pencil-square' : 'bi-plus-circle-fill' ?>"></i>
             <?= $editingAddress ? 'Edit Address (ID: ' . htmlspecialchars($editingAddress['Address_ID']) . ')' : 'Add New Address for ' . htmlspecialchars($userInfo['Username']) ?>
        </div>
        <div class="card-body p-4">
            <?php if (!empty($formError)): ?>
                <div class='alert alert-warning' role='alert'><?= htmlspecialchars($formError) ?></div>
            <?php endif; ?>

            <form method="post" action="manageAddresses.php?user_id=<?= $userId ?><?= $editingAddress ? '#addressForm' : '' ?>" class="row g-3 needs-validation" novalidate>
                 <input type="hidden" name="action" value="<?= $editingAddress ? 'update_address' : 'add_address' ?>">
                 <?php if ($editingAddress): ?>
                    <input type="hidden" name="Address_ID" value="<?= htmlspecialchars($editingAddress['Address_ID']) ?>">
                 <?php endif; ?>

                 <div class="col-12">
                    <label for="street" class="form-label">Street Address <span class="text-danger">*</span></label>
                    <input type="text" id="street" name="Street_Address" class="form-control" required maxlength="150" value="<?= htmlspecialchars($editingAddress['Street_Address'] ?? $_POST['Street_Address'] ?? '') ?>">
                     <div class="invalid-feedback">Street address is required.</div>
                 </div>
                 <div class="col-md-6">
                    <label for="barangay" class="form-label">Barangay <span class="text-danger">*</span></label>
                    <input type="text" id="barangay" name="Barangay" class="form-control" required maxlength="50" value="<?= htmlspecialchars($editingAddress['Barangay'] ?? $_POST['Barangay'] ?? '') ?>">
                     <div class="invalid-feedback">Barangay is required.</div>
                 </div>
                 <div class="col-md-6">
                    <label for="city" class="form-label">City / Municipality <span class="text-danger">*</span></label>
                    <input type="text" id="city" name="City" class="form-control" required maxlength="50" value="<?= htmlspecialchars($editingAddress['City'] ?? $_POST['City'] ?? '') ?>">
                     <div class="invalid-feedback">City / Municipality is required.</div>
                 </div>
                 <div class="col-md-6">
                    <label for="province" class="form-label">Province <span class="text-danger">*</span></label>
                    <input type="text" id="province" name="Province" class="form-control" required maxlength="50" value="<?= htmlspecialchars($editingAddress['Province'] ?? $_POST['Province'] ?? '') ?>">
                     <div class="invalid-feedback">Province is required.</div>
                 </div>
                 <div class="col-md-6">
                    <label for="zip" class="form-label">Zip Code <span class="text-danger">*</span></label>
                    <input type="text" id="zip" name="Zip_code" class="form-control" required pattern="\d{4,10}" maxlength="10" value="<?= htmlspecialchars($editingAddress['Zip_code'] ?? $_POST['Zip_code'] ?? '') ?>">
                     <div class="invalid-feedback">Valid Zip Code (4-10 digits) is required.</div>
                 </div>
                 <div class="col-12">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="Is_Default" value="1" id="isDefaultCheck"
                            <?= (isset($editingAddress['Is_Default']) && $editingAddress['Is_Default']) || (isset($_POST['Is_Default']) && $_POST['Is_Default'] == '1') ? 'checked' : '' ?>>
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
        </div>
    </div>
    <?php elseif (!$pdo && !empty($dbError)): ?>
        <?php elseif (!$userInfo && $userId && empty($dbError)): ?>
         <div class='alert alert-warning text-center'>User information could not be loaded. Cannot manage addresses.</div>
    <?php endif; ?>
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
                if ($.fn.dataTable && document.getElementById('addressesTable')) {
                    new DataTable('#addressesTable', {
                        pageLength: 5, // Show fewer entries for addresses
                        order: [[6, 'desc'], [0, 'asc']], // Sort by Default first, then ID
                        columnDefs: [ { orderable: false, targets: 'no-sort' } ], // If you add a no-sort class to Actions TH
                        language: {
                            search: "_INPUT_",
                            searchPlaceholder: "Filter addresses...",
                            emptyTable: "No addresses found for this user.",
                            lengthMenu: "Show _MENU_ addresses",
                            info: "Showing _START_ to _END_ of _TOTAL_ addresses",
                            infoEmpty: "Showing 0 addresses",
                            infoFiltered: "(filtered from _MAX_ total addresses)",
                            paginate: { "first": "&laquo;", "last": "&raquo;", "next": "&rsaquo;", "previous": "&lsaquo;" }
                        }
                    });
                }
            } catch (e) {
                console.error("Error initializing DataTables for addresses:", e);
                 $('#messageArea').prepend("<div class='alert alert-warning'>Could not initialize table features.</div>");
            }

            setTimeout(function() {
                $('#messageArea .alert-dismissible').fadeOut('slow', function(){ $(this).remove(); });
            }, 7000); // Auto-hide alerts after 7 seconds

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

            if (window.location.hash === '#addressForm') {
                const formElement = document.getElementById('addressForm');
                if (formElement) {
                   setTimeout(() => { formElement.scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 150);
                }
            }
        });
    })();
</script>

</body> </html> <?php
if ($pdo) { $pdo = null; }
?>