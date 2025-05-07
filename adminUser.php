<?php
// adminUser.php - MANAGES CUSTOMERS ONLY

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
$db_username = "root"; // Renamed. Use secure credentials in production
$db_password = "";     // Renamed. Use secure credentials in production
$database = "ABC_DB";
$pdo = null;
$dbError = '';
$customerTypeId = null; // To store the ID for 'Customer' type

try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, $db_username, $db_password, $options);

    $stmtType = $pdo->prepare("SELECT UserTypeID FROM UserTypes WHERE TypeName = ? LIMIT 1");
    $stmtType->execute(['Customer']);
    $customerTypeId = $stmtType->fetchColumn();

    if (!$customerTypeId) {
        $dbError = "Configuration Error: 'Customer' user type not found in the database. This page cannot function correctly.";
        error_log("CRITICAL CONFIGURATION ERROR: 'Customer' UserTypeID not found in UserTypes table for adminUser.php.");
        $pdo = null; // Prevent further DB operations
    }

} catch (PDOException $e) {
    $dbError = "Database Connection or Setup failed: " . $e->getMessage();
    error_log("Admin Customer Management Page DB Connection/Setup Error: " . $e->getMessage());
    $pdo = null;
}

// --- Initialize Variables ---
$editing = false;
$editUser = [
    'UserID' => null, 'First_name' => '', 'Last_name' => '', 'Email' => '', 'Username' => '',
    'Contact_number' => '', 'Date_of_birth' => '', 'Password' => '',
    'Street_Address' => '', 'Barangay' => '', 'City' => '', 'Province' => '', 'Zip_code' => '',
    'UserTypeID' => null
];
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);
$formError = '';
$users = [];


// --- Define Page Info for Navigation ---
$pageTitle = "Manage Customers";
$currentPage = basename($_SERVER['PHP_SELF']);
// $admin_username for adminNav.php is typically handled by adminNav.php using $_SESSION['username']

// ==============================================
// --- PROCESS ACTIONS (Delete, Create, Update CUSTOMERS) ---
// ==============================================
if ($pdo && empty($dbError) && $customerTypeId) { // Proceed only if DB connection is OK AND customerTypeId is found

    // --- 1) Handle Delete Request (GET) ---
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['delete_id'])) {
        $delete_id = filter_input(INPUT_GET, 'delete_id', FILTER_VALIDATE_INT);

        if ($delete_id) {
            try {
                $pdo->beginTransaction();
                // Fetch username for logging before deleting
                $stmtFetch = $pdo->prepare("SELECT Username FROM Users WHERE UserID = ? AND UserTypeID = ?");
                $stmtFetch->execute([$delete_id, $customerTypeId]);
                $deletedUsername = $stmtFetch->fetchColumn();

                if ($deletedUsername === false) { // User not found or not a customer
                     $pdo->rollBack();
                     $_SESSION['flash_error'] = "Customer (ID: $delete_id) not found or is not a customer type.";
                } else {
                    $stmt_user = $pdo->prepare("DELETE FROM Users WHERE UserID = :user_id AND UserTypeID = :cust_type_id");
                    $stmt_user->execute([':user_id' => $delete_id, ':cust_type_id' => $customerTypeId]);
                    $rowCount = $stmt_user->rowCount();

                    if ($rowCount > 0) {
                        $logDesc = "Admin (ID: {$_SESSION['user_id']}) deleted customer '" . htmlspecialchars($deletedUsername) . "' (ID: $delete_id)";
                        $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'User Deleted', ?, 'User', ?)");
                        $logStmt->execute([$_SESSION['user_id'], $delete_id, $logDesc]);
                        $pdo->commit();
                        $_SESSION['flash_message'] = "Customer '" . htmlspecialchars($deletedUsername) . "' (ID: $delete_id) deleted successfully.";
                    } else {
                        $pdo->rollBack();
                        $_SESSION['flash_error'] = "Customer (ID: $delete_id) could not be deleted or was not found.";
                    }
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log("Error deleting customer ID $delete_id: " . $e->getMessage());
                if ($e->getCode() == '23000') {
                    $_SESSION['flash_error'] = "Cannot delete customer (ID: $delete_id). They may have existing Orders or other related records. Consider deactivating them instead.";
                } else {
                    $_SESSION['flash_error'] = "Error deleting customer: " . $e->getMessage();
                }
            } catch (Exception $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log("Unexpected error during customer deletion process (ID: $delete_id): " . $e->getMessage());
                $_SESSION['flash_error'] = "An unexpected error occurred during deletion.";
            }
        } else {
            $_SESSION['flash_error'] = "Invalid User ID provided for deletion.";
        }
        header("Location: adminUser.php");
        exit();
    }

    // --- 2) Handle Create & Update Request (POST for CUSTOMERS) ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $userIdFromForm = filter_input(INPUT_POST, 'UserID', FILTER_VALIDATE_INT) ?: null;
        $editing = !empty($userIdFromForm);

        $firstName = trim(filter_input(INPUT_POST, 'First_name', FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES));
        $lastName = trim(filter_input(INPUT_POST, 'Last_name', FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES));
        $email = trim(filter_input(INPUT_POST, 'Email', FILTER_SANITIZE_EMAIL));
        $username_post = trim(filter_input(INPUT_POST, 'Username', FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES));
        $password_post = $_POST['Password'] ?? '';
        $contactNumber = preg_replace('/[^0-9+\-\s()ext.]/i', '', $_POST['Contact_number'] ?? '');
        $dob = trim($_POST['Date_of_birth'] ?? '');
        
        $street = trim(filter_input(INPUT_POST, 'Street_Address', FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES));
        $barangay = trim(filter_input(INPUT_POST, 'Barangay', FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES));
        $city = trim(filter_input(INPUT_POST, 'City', FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES));
        $province = trim(filter_input(INPUT_POST, 'Province', FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES));
        $zip = trim(filter_input(INPUT_POST, 'Zip_code', FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES));

        $formError = '';

        if (empty($firstName)) $formError = 'First Name is required.';
        elseif (empty($lastName)) $formError = 'Last Name is required.';
        elseif (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) $formError = 'A valid Email address is required.';
        elseif (empty($username_post)) $formError = 'Username is required.';
        elseif (!$editing && empty($password_post)) $formError = 'Password is required when adding a new customer.';
        elseif (!empty($password_post) && strlen($password_post) < 6) $formError = 'Password must be at least 6 characters long if provided.';
        elseif (!empty($dob)) { $d = DateTime::createFromFormat('Y-m-d', $dob); if (!$d || $d->format('Y-m-d') !== $dob || $d > new DateTime('today')) { $formError = 'Invalid Date of Birth format or future date (YYYY-MM-DD).'; } }
        
        $hasAnyAddressField = (!empty($street) || !empty($barangay) || !empty($city) || !empty($province) || !empty($zip));
        if (!$editing && $hasAnyAddressField) { // Only validate all address fields if adding AND at least one is filled
            if (empty($street) || empty($barangay) || empty($city) || empty($province) || empty($zip)) {
                $formError = 'If providing an initial address, all address fields (Street, Barangay, City, Province, Zip) are required.';
            } elseif (!empty($zip) && !preg_match('/^\d{4,10}$/', $zip)) {
                $formError = 'Initial address Zip Code is invalid (4-10 digits).';
            }
        }

        if (empty($formError)) {
            try {
                $pdo->beginTransaction();
                $passwordHash = null;
                $logAction = ''; $logDescription = '';
                $currentUserIdForOps = $userIdFromForm; // Use the ID from the form for updates

                if (!empty($password_post)) {
                    $passwordHash = password_hash($password_post, PASSWORD_DEFAULT);
                    if ($passwordHash === false) throw new Exception("Password hashing failed.");
                }

                if ($editing) { // UPDATE EXISTING CUSTOMER
                    $userFields = [
                        ':first_name' => $firstName, ':last_name' => $lastName, ':email' => $email,
                        ':username' => $username_post, ':contact' => $contactNumber ?: null,
                        ':dob' => $dob ?: null, ':user_id' => $currentUserIdForOps,
                        ':cust_type_id' => $customerTypeId
                    ];
                    $sqlUser = "UPDATE Users SET First_name = :first_name, Last_name = :last_name, Email = :email, Username = :username, Contact_number = :contact, Date_of_birth = :dob";
                    if ($passwordHash !== null) {
                        $sqlUser .= ", Password_hash = :password";
                        $userFields[':password'] = $passwordHash;
                    }
                    $sqlUser .= " WHERE UserID = :user_id AND UserTypeID = :cust_type_id";
                    $stmtUser = $pdo->prepare($sqlUser);
                    $stmtUser->execute($userFields);

                    if ($stmtUser->rowCount() > 0 || ($passwordHash && $stmtUser->rowCount() >=0) ) { // Check if any row affected OR password was part of update attempt
                        $logAction = "User Updated";
                        $logDescription = "Admin (ID: {$_SESSION['user_id']}) updated customer details for '" . htmlspecialchars($username_post) . "' (ID: $currentUserIdForOps)";
                        $_SESSION['flash_message'] = "Customer (ID: $currentUserIdForOps) details updated successfully.";
                    } else {
                         $_SESSION['flash_message'] = "No changes detected for customer (ID: $currentUserIdForOps).";
                         $logAction = "User Update Attempt (No Change)";
                         $logDescription = "Admin (ID: {$_SESSION['user_id']}) attempted update for '" . htmlspecialchars($username_post) . "' (ID: $currentUserIdForOps) - no changes made.";
                    }
                } else { // INSERT NEW CUSTOMER
                    if ($passwordHash === null) throw new Exception("Internal Error: Password is required for new user.");
                    $userFields = [
                        ':first_name' => $firstName, ':last_name' => $lastName, ':email' => $email,
                        ':username' => $username_post, ':password' => $passwordHash,
                        ':contact' => $contactNumber ?: null, ':dob' => $dob ?: null,
                        ':user_type_id' => $customerTypeId
                    ];
                    $sqlUser = "INSERT INTO Users (First_name, Last_name, Email, Username, Password_hash, Contact_number, Date_of_birth, UserTypeID, IsActive)
                                VALUES (:first_name, :last_name, :email, :username, :password, :contact, :dob, :user_type_id, TRUE)"; // New users active by default
                    $stmtUser = $pdo->prepare($sqlUser);
                    $stmtUser->execute($userFields);
                    $currentUserIdForOps = $pdo->lastInsertId();

                    $logAction = "User Created";
                    $logDescription = "Admin (ID: {$_SESSION['user_id']}) created customer '" . htmlspecialchars($username_post) . "' (ID: $currentUserIdForOps)";
                    $_SESSION['flash_message'] = "Customer '$firstName $lastName' added successfully (ID: $currentUserIdForOps).";

                    if ($hasAnyAddressField) { // All address fields were validated to be present if any was filled
                        $sqlAddress = "INSERT INTO AddressTable (UserID, Street_Address, Barangay, City, Province, Zip_code, Is_Default)
                                       VALUES (:user_id, :street, :barangay, :city, :province, :zip, TRUE)";
                        $stmtAddress = $pdo->prepare($sqlAddress);
                        $stmtAddress->execute([
                            ':user_id' => $currentUserIdForOps, ':street' => $street, ':barangay' => $barangay,
                            ':city' => $city, ':province' => $province, ':zip' => $zip
                        ]);
                        $logDescription .= " with an initial default address.";
                    } else {
                         $logDescription .= " without an initial address.";
                    }
                }

                if ($logAction && $currentUserIdForOps) {
                    $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, ?, ?, ?, ?)");
                    $logStmt->execute([$_SESSION['user_id'], $logAction, $currentUserIdForOps, 'User', $logDescription]);
                }

                $pdo->commit();
                header('Location: adminUser.php');
                exit();

            } catch (Exception $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log("Create/Update Customer Error: " . $e->getMessage() . " UserID attempt: " . ($currentUserIdForOps ?? 'NEW'));
                if ($e instanceof PDOException && $e->getCode() == '23000') {
                    if (stripos($e->getMessage(), 'Username_UNIQUE') !== false || stripos($e->getMessage(), "'Username'") !== false) {
                        $formError = 'Username "' . htmlspecialchars($username_post) . '" is already taken.';
                    } elseif (stripos($e->getMessage(), 'Email_UNIQUE') !== false || stripos($e->getMessage(), "'Email'") !== false) {
                        $formError = 'Email address "' . htmlspecialchars($email) . '" is already registered.';
                    } elseif (stripos($e->getMessage(), 'Contact_number_UNIQUE') !== false || stripos($e->getMessage(), "'Contact_number'") !== false) {
                         $formError = 'Contact number "' . htmlspecialchars($contactNumber) . '" is already in use.';
                    } else { $formError = 'A database constraint error occurred. Please check your input (e.g. unique fields).'; }
                } else { $formError = "An error occurred: " . $e->getMessage(); }
                $editUser = $_POST; $editUser['UserID'] = $userIdFromForm; $editUser['Password'] = ''; $editing = !empty($userIdFromForm);
            }
        } else { // Form validation failed earlier
            $editUser = $_POST; $editUser['UserID'] = $userIdFromForm; $editUser['Password'] = ''; $editing = !empty($userIdFromForm);
        }
    }

    // --- 3) Handle Edit Request (GET) ---
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['edit_id'])) {
        $edit_id = filter_input(INPUT_GET, 'edit_id', FILTER_VALIDATE_INT);
        if ($edit_id) {
            try {
                $sql = "SELECT u.*, a.Street_Address, a.Barangay, a.City, a.Province, a.Zip_code
                        FROM Users u
                        LEFT JOIN AddressTable a ON u.UserID = a.UserID AND a.Is_Default = TRUE
                        WHERE u.UserID = ? AND u.UserTypeID = ?"; // Ensure fetching a customer
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$edit_id, $customerTypeId]);
                $fetchedUser = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($fetchedUser) {
                    $editing = true;
                    $editUser = $fetchedUser;
                    $editUser['Password'] = ''; // Clear password for form
                } else {
                    $_SESSION['flash_error'] = "Customer with ID $edit_id not found or is not a customer type.";
                    header('Location: adminUser.php'); exit();
                }
            } catch (PDOException $e) {
                error_log("Error fetching customer ID $edit_id for editing: " . $e->getMessage());
                $_SESSION['flash_error'] = "Error fetching customer details: " . $e->getMessage();
                // Don't redirect, let page load with error message
                 $dbError .= (empty($dbError) ? '' : '<br>') . "Could not fetch customer details for editing.";
            }
        } else {
            $_SESSION['flash_error'] = "Invalid User ID provided for editing.";
            header('Location: adminUser.php'); exit();
        }
    }

    // --- 4) Fetch CUSTOMER Data for Display Table ---
    try {
         $sqlUsers = "SELECT u.UserID, u.First_name, u.Last_name, u.Email, u.Username, u.Contact_number, u.Date_of_birth, u.IsActive,
                           a.Street_Address, a.Barangay, a.City, a.Province, a.Zip_code
                    FROM Users u
                    LEFT JOIN AddressTable a ON u.UserID = a.UserID AND a.Is_Default = TRUE
                    WHERE u.UserTypeID = ?
                    ORDER BY u.Last_name ASC, u.First_name ASC";
         $stmtDisplay = $pdo->prepare($sqlUsers);
         $stmtDisplay->execute([$customerTypeId]);
         $users = $stmtDisplay->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error fetching customer data for table display: " . $e->getMessage());
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error occurred while fetching the customer list.";
        $users = [];
    }

} else if (!$pdo && empty($dbError)) { // Initial DB connection failed.
    $dbError = "Database connection is not available. Cannot manage customers.";
    $users = [];
}

require 'adminNav.php'; // Assumes this sets up HTML head, body, header, sidenav
?>
    <style>
        /* Minimal Styles - Assuming adminNav.css or base_design.css handles most */
        .main h2 { text-align: center; margin-bottom: 2rem; }
        .table-container { background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .table th, .table td { vertical-align: middle; font-size: 0.9em; }
        .table thead th { white-space: nowrap; }
        .address-col { max-width: 250px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .form-section-title { font-size: 1.1em; font-weight: bold; color: #007bff; border-bottom: 1px solid #dee2e6; padding-bottom: 5px; margin-top: 1.5rem; margin-bottom: 1rem; }
        .address-readonly input { background-color: #e9ecef; cursor: not-allowed; }
        .badge.bg-success, .badge.bg-danger { color: white !important; }
        @media (max-width: 768px) { .address-col { white-space: normal; max-width: none; } }
    </style>
</head> <body> <div class="main">
    <div style="text-align: center;"><h2><i class="bi bi-people-fill"></i> <?php echo htmlspecialchars($pageTitle); ?></h2></div>

    <div id="messageArea" class="container-fluid" style="max-width: 1140px; margin: 0 auto 20px auto;">
        <?php if (!empty($dbError) && !$pdo): ?>
            <div class="alert alert-danger fw-bold" role="alert"><i class="bi bi-exclamation-octagon-fill"></i> Database Connection Error: <?= nl2br(htmlspecialchars($dbError)) ?><br>Customer management is currently unavailable.</div>
        <?php elseif (!empty($dbError)): ?>
            <div class="alert alert-warning" role="alert"><?= nl2br(htmlspecialchars($dbError)) ?></div>
        <?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class="alert alert-success alert-dismissible fade show" role="alert"><?= htmlspecialchars($flashMessage) ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class="alert alert-danger alert-dismissible fade show" role="alert"><?= htmlspecialchars($flashError) ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div><?php endif; ?>
        <?php
          $formCollapseClass = ($editing || (!empty($formError) && isset($_POST['UserID']))) ? 'show' : ''; // Keep form open if editing or error on submitted form
          if (!empty($formError) && !$editing && $formCollapseClass === 'show'): // Show general form error when adding and form is open
        ?>
            <div class="alert alert-warning alert-dismissible fade show" role="alert"><strong>Validation Error:</strong> <?= htmlspecialchars($formError) ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>
        <?php endif; ?>
    </div>

    <?php
        $showAddButton = !$editing; // Default: show "Add" if not editing
        if ($editing || !empty($formError)) { // If editing, or if an error occurred (implying form was submitted and should stay open to show errors)
            $showAddButton = false;
        }
    ?>

    <?php if ($showAddButton && $pdo && empty($dbError) && $customerTypeId): // Show Add button if relevant conditions met ?>
        <div class="mb-3 text-start" style="max-width: 1140px; margin: 0 auto 20px auto;">
            <button class="btn btn-success" type="button" data-bs-toggle="collapse" data-bs-target="#addEditUserForm" aria-expanded="<?= ($formCollapseClass === 'show' ? 'true' : 'false') ?>" aria-controls="addEditUserForm">
                <i class="bi bi-person-plus-fill"></i> Add New Customer
            </button>
        </div>
    <?php endif; ?>

    <div class="collapse <?= $formCollapseClass ?> mb-4" id="addEditUserForm" style="max-width: 1140px; margin: 0 auto;">
         <div class="card border-secondary">
             <div class="card-header <?= $editing ? 'bg-warning text-dark' : 'bg-success text-white' ?>">
                 <i class="bi <?= $editing ? 'bi-person-fill-gear' : 'bi-person-plus-fill' ?>"></i>
                 <?= $editing ? 'Edit Customer (ID: ' . htmlspecialchars($editUser['UserID'] ?? '') . ')' : 'Add New Customer' ?>
             </div>
             <div class="card-body p-4">
                  <?php if (!empty($formError) && $editing && $formCollapseClass === 'show'): // Show form error inside card when editing ?>
                     <div class="alert alert-warning alert-dismissible fade show" role="alert">
                         <strong>Validation Error:</strong> <?php echo htmlspecialchars($formError); ?>
                         <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                     </div>
                  <?php endif; ?>
                <?php if ($pdo && empty($dbError) && $customerTypeId): ?>
                  <form method="post" action="adminUser.php<?= $editing ? '?edit_id='.htmlspecialchars($editUser['UserID'] ?? '').'#addEditUserForm' : '#addEditUserForm' ?>" class="row g-3 needs-validation" novalidate>
                      <input type="hidden" name="UserID" value="<?= htmlspecialchars($editUser['UserID'] ?? '') ?>">

                      <h6 class="form-section-title col-12 pt-0">User Information</h6>
                      <div class="col-md-4">
                          <label for="firstName" class="form-label">First Name <span class="text-danger">*</span></label>
                          <input type="text" class="form-control" id="firstName" name="First_name" value="<?= htmlspecialchars($editUser['First_name'] ?? '') ?>" required maxlength="50">
                          <div class="invalid-feedback">First name is required.</div>
                      </div>
                      <div class="col-md-4">
                          <label for="lastName" class="form-label">Last Name <span class="text-danger">*</span></label>
                          <input type="text" class="form-control" id="lastName" name="Last_name" value="<?= htmlspecialchars($editUser['Last_name'] ?? '') ?>" required maxlength="50">
                          <div class="invalid-feedback">Last name is required.</div>
                      </div>
                      <div class="col-md-4">
                          <label for="dob" class="form-label">Date of Birth</label>
                          <input type="date" class="form-control" id="dob" name="Date_of_birth" value="<?= htmlspecialchars($editUser['Date_of_birth'] ?? '') ?>" max="<?= date('Y-m-d') ?>">
                          <div class="invalid-feedback">Please provide a valid date (YYYY-MM-DD), not in the future.</div>
                      </div>

                      <h6 class="form-section-title col-12">Account Details</h6>
                      <div class="col-md-4">
                          <label for="username_form" class="form-label">Username <span class="text-danger">*</span></label> <input type="text" class="form-control" id="username_form" name="Username" value="<?= htmlspecialchars($editUser['Username'] ?? '') ?>" required maxlength="50" pattern="^[a-zA-Z0-9_]{3,50}$" title="3-50 chars, letters, numbers, underscore.">
                          <div class="invalid-feedback">Username is required (3-50 chars, letters, numbers, underscore).</div>
                      </div>
                      <div class="col-md-4">
                          <label for="email_form" class="form-label">Email <span class="text-danger">*</span></label> <input type="email" class="form-control" id="email_form" name="Email" value="<?= htmlspecialchars($editUser['Email'] ?? '') ?>" required maxlength="100">
                          <div class="invalid-feedback">A valid email address is required.</div>
                      </div>
                      <div class="col-md-4">
                          <label for="password_form" class="form-label">Password <?= !$editing ? '<span class="text-danger">*</span>' : '(Leave blank to keep current)' ?></label> <input type="password" class="form-control" id="password_form" name="Password" <?= !$editing ? 'required' : '' ?> minlength="6" autocomplete="new-password">
                          <div class="invalid-feedback"><?= !$editing ? 'Password is required (min 6 characters).' : 'New password must be at least 6 characters long.' ?></div>
                      </div>
                       <div class="col-md-4">
                          <label for="contact" class="form-label">Contact Number</label>
                          <input type="tel" class="form-control" id="contact" name="Contact_number" value="<?= htmlspecialchars($editUser['Contact_number'] ?? '') ?>" placeholder="e.g., 09xxxxxxxxx" maxlength="20" pattern="^(09|\+639)\d{9}$" title="Philippine Mobile Number (e.g., 09171234567 or +639171234567)">
                          <div class="invalid-feedback">Enter a valid PH mobile number.</div>
                       </div>

                      <h6 class="form-section-title col-12">Initial Default Address (<?= $editing ? 'Read-only - Use "Manage Addresses" button in table below' : 'Optional - If any field is filled, all address fields become required' ?>)</h6>
                      <?php $addressDisabledClass = $editing ? 'address-readonly' : ''; ?>
                      <div class="col-12 <?= $addressDisabledClass ?>">
                          <label for="street" class="form-label">Street Address</label>
                          <input type="text" class="form-control" id="street" name="Street_Address" value="<?= htmlspecialchars($editUser['Street_Address'] ?? '') ?>" maxlength="150" <?= $editing ? 'readonly' : '' ?>>
                           <div class="invalid-feedback">Street address is required if providing an address.</div>
                      </div>
                      <div class="col-md-4 <?= $addressDisabledClass ?>">
                          <label for="barangay" class="form-label">Barangay</label>
                          <input type="text" class="form-control" id="barangay" name="Barangay" value="<?= htmlspecialchars($editUser['Barangay'] ?? '') ?>" maxlength="50" <?= $editing ? 'readonly' : '' ?>>
                          <div class="invalid-feedback">Barangay is required if providing an address.</div>
                      </div>
                      <div class="col-md-4 <?= $addressDisabledClass ?>">
                          <label for="city" class="form-label">City / Municipality</label>
                          <input type="text" class="form-control" id="city" name="City" value="<?= htmlspecialchars($editUser['City'] ?? '') ?>" maxlength="50" <?= $editing ? 'readonly' : '' ?>>
                          <div class="invalid-feedback">City/Municipality is required if providing an address.</div>
                      </div>
                      <div class="col-md-4 <?= $addressDisabledClass ?>">
                          <label for="province" class="form-label">Province</label>
                          <input type="text" class="form-control" id="province" name="Province" value="<?= htmlspecialchars($editUser['Province'] ?? '') ?>" maxlength="50" <?= $editing ? 'readonly' : '' ?>>
                           <div class="invalid-feedback">Province is required if providing an address.</div>
                      </div>
                      <div class="col-md-4 <?= $addressDisabledClass ?>">
                          <label for="zip" class="form-label">Zip Code</label>
                          <input type="text" class="form-control" id="zip" name="Zip_code" value="<?= htmlspecialchars($editUser['Zip_code'] ?? '') ?>" maxlength="10" pattern="\d{4,10}" <?= $editing ? 'readonly' : '' ?>>
                           <div class="invalid-feedback">Zip code (4-10 digits) is required if providing an address.</div>
                      </div>
                      <?php if ($editing): ?>
                        <div class="col-12 form-text">
                            To manage this customer's addresses (add new, edit existing, set default), please use the <a href="manageAddresses.php?user_id=<?= htmlspecialchars($editUser['UserID']) ?>" class="fw-bold">Manage Addresses</a> page.
                        </div>
                      <?php endif; ?>

                      <div class="col-12 text-end mt-3">
                          <?php if ($editing): ?>
                              <a href="adminUser.php" class="btn btn-secondary" id="cancelEditBtn"><i class="bi bi-x-circle"></i> Cancel Edit</a>
                              <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle-fill"></i> Update Customer</button>
                          <?php else: ?>
                              <button type="button" class="btn btn-outline-secondary me-2" onclick="resetAddForm()">
                                <i class="bi bi-arrow-counterclockwise"></i> Reset
                              </button>
                              <button type="button" class="btn btn-secondary" data-bs-toggle="collapse" data-bs-target="#addEditUserForm"><i class="bi bi-x-circle"></i> Cancel</button>
                              <button type="submit" class="btn btn-success"><i class="bi bi-person-plus-fill"></i> Add Customer</button>
                          <?php endif; ?>
                      </div>
                  </form>
                <?php elseif(!$pdo && !empty($dbError)): /* Critical DB Error */ ?>
                     <p class="text-danger">Cannot display customer form due to a database connection issue.</p>
                <?php elseif(!$customerTypeId): /* Critical Config Error */ ?>
                     <p class="text-danger">Cannot display customer form: 'Customer' user type is not configured correctly in the database.</p>
                <?php endif; ?>
              </div>
         </div>
    </div>

    <div class="card table-container mt-4">
         <div class="card-header bg-light d-flex justify-content-between align-items-center">
             <span><i class="bi bi-list-ul"></i> Existing Customers List</span>
         </div>
         <div class="card-body">
            <?php if ($pdo && empty($dbError) && $customerTypeId ): ?>
                <div class="table-responsive">
                    <table id="userTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                        <thead class="table-dark">
                            <tr>
                                <th>ID</th>
                                <th>Full Name</th>
                                <th>Email</th>
                                <th>Username</th>
                                <th>Active</th>
                                <th>Contact</th>
                                <th>DOB</th>
                                <th class="address-col">Default Address</th>
                                <th class="text-center no-sort">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($users)): ?>
                                <?php foreach ($users as $user): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($user['UserID']) ?></td>
                                        <td><?= htmlspecialchars(($user['First_name'] ?? '') . " " . ($user['Last_name'] ?? '')) ?></td>
                                        <td><?= htmlspecialchars($user['Email']) ?></td>
                                        <td><?= htmlspecialchars($user['Username']) ?></td>
                                        <td class="text-center">
                                            <?php if ($user['IsActive']): ?>
                                                <span class="badge bg-success">Yes</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger">No</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= htmlspecialchars($user['Contact_number'] ?? 'N/A') ?></td>
                                        <td><?= !empty($user['Date_of_birth']) ? htmlspecialchars(date('M d, Y', strtotime($user['Date_of_birth']))) : 'N/A' ?></td>
                                        <td class="address-col">
                                            <?php
                                                $addressParts = array_filter([
                                                    $user['Street_Address'] ?? null, $user['Barangay'] ?? null,
                                                    $user['City'] ?? null, $user['Province'] ?? null, $user['Zip_code'] ?? null
                                                ]);
                                                if (!empty($addressParts)) {
                                                    $fullAddress = htmlspecialchars(implode(", ", $addressParts));
                                                    echo '<span title="' . $fullAddress . '">' . $fullAddress . '</span>';
                                                } else { echo "<span class='text-muted fst-italic'>No default address</span>"; }
                                            ?>
                                        </td>
                                        <td class="text-center text-nowrap">
                                            <a href="adminUser.php?edit_id=<?= htmlspecialchars($user['UserID']) ?>#addEditUserForm" class="btn btn-warning btn-sm" title="Edit Customer Details"><i class="bi bi-pencil-fill"></i></a>
                                            <a href="manageAddresses.php?user_id=<?= htmlspecialchars($user['UserID']) ?>" class="btn btn-info btn-sm" title="Manage All Addresses"><i class="bi bi-geo-alt-fill"></i></a>
                                            <a href="adminUser.php?delete_id=<?= htmlspecialchars($user['UserID']) ?>" class="btn btn-danger btn-sm"
                                               onclick="return confirm('DELETE customer \'<?= htmlspecialchars(addslashes($user['Username']), ENT_QUOTES) ?>\' (ID: <?= $user['UserID'] ?>)? This may affect related records (e.g., orders) and CANNOT BE UNDONE.')"
                                               title="Delete Customer"><i class="bi bi-trash-fill"></i></a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php elseif (!$pdo && !empty($dbError)): ?>
                <?php elseif (!$customerTypeId): ?>
                 <p class="text-danger text-center">Cannot display customer list: 'Customer' user type configuration error.</p>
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
                if ($.fn.dataTable && document.getElementById('userTable')) {
                    new DataTable('#userTable', {
                        pageLength: 10,
                        order: [[1, 'asc']],
                        columnDefs: [ { orderable: false, targets: 'no-sort' }, { type: 'num', targets: 0 } ],
                        language: {
                            search: "_INPUT_", searchPlaceholder: "Filter customers...",
                            lengthMenu: "Show _MENU_ customers", emptyTable: "No customers found.",
                            zeroRecords: "No matching customers found", info: "Showing _START_ to _END_ of _TOTAL_ customers",
                            infoEmpty: "Showing 0 customers", infoFiltered: "(filtered from _MAX_ total customers)",
                            paginate: { "first": "&laquo;", "last": "&raquo;", "next": "&rsaquo;", "previous": "&lsaquo;" }
                        }
                    });
                }
            } catch (e) {
                console.error("Error initializing DataTables:", e);
                $('#messageArea').prepend("<div class='alert alert-warning alert-dismissible fade show' role='alert'>Could not initialize table features.<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>");
            }

            const alertList = document.querySelectorAll('#messageArea .alert-dismissible');
            alertList.forEach(function (alert) {
                setTimeout(() => {
                    if (document.body.contains(alert)) { bootstrap.Alert.getOrCreateInstance(alert).close(); }
                }, 7000);
            });

            const forms = document.querySelectorAll('.needs-validation');
            Array.from(forms).forEach(form => {
                form.addEventListener('submit', event => {
                    if (!form.checkValidity()) { event.preventDefault(); event.stopPropagation(); }
                    form.classList.add('was-validated');
                }, false);
            });

            if (window.location.hash === '#addEditUserForm' || document.querySelector('#addEditUserForm.show')) {
                const formElement = document.getElementById('addEditUserForm');
                if (formElement) {
                   setTimeout(() => { formElement.scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 150);
                }
            }
        });

        window.resetAddForm = function() { // Renamed for clarity, used only by "Add New" form's reset
            const form = document.querySelector('#addEditUserForm form');
            if (form) {
                form.reset();
                form.classList.remove('was-validated');
                // If there's a hidden UserID field for adding (though typically not needed), clear it.
                const hiddenUserIdField = form.querySelector('input[name="UserID"]');
                 if (hiddenUserIdField && !<?= json_encode($editing) ?>) { // Only clear if truly adding
                     hiddenUserIdField.value = '';
                 }
            }
        }

        const addEditFormElement = document.getElementById('addEditUserForm');
        const mainAddButtonContainer = document.querySelector('div.mb-3.text-start');
        if (addEditFormElement && mainAddButtonContainer) {
            addEditFormElement.addEventListener('shown.bs.collapse', function () {
                mainAddButtonContainer.style.display = 'none';
                const isEditingPHPJS = <?= json_encode($editing) ?>; // PHP $editing state
                const currentUserIdValueJS = addEditFormElement.querySelector('input[name="UserID"]')?.value;
                if (!isEditingPHPJS && (currentUserIdValueJS === '' || currentUserIdValueJS === null) ) {
                    addEditFormElement.querySelector('form')?.classList.remove('was-validated');
                }
            });
            addEditFormElement.addEventListener('hidden.bs.collapse', function () {
                const urlParams = new URLSearchParams(window.location.search);
                if (!urlParams.has('edit_id')) { // Only show main Add button if not in edit mode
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