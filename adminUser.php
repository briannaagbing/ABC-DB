<?php
// adminUser.php - MANAGES CUSTOMERS ONLY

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

// Redirect or deny access if not an authenticated admin
if (!$isAdmin) {
    // Handle AJAX requests differently
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        http_response_code(403); // Forbidden
        header('Content-Type: application/json');
        $message = isset($_SESSION['user_id']) ? 'Access denied. Admin privileges required.' : 'Authentication required.';
        echo json_encode(['success' => false, 'message' => $message]);
        exit;
    } else {
        // Handle regular page requests
        if (isset($_SESSION['user_id'])) {
            // Logged in, but not admin
            die("<!DOCTYPE html><html><head><title>Access Denied</title><link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' rel='stylesheet'></head><body class='p-5'><div class='alert alert-danger'><h2>Access Denied</h2><p>You do not have permission to access this administrative page.</p><a href='page1.php' class='btn btn-primary'>Go to Homepage</a></div></body></html>");
        } else {
            // Not logged in
            header("Location: signIn.php");
            exit();
        }
    }
}
// =============================================


// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root";
$password = "";
$database = "ABC_DB";
$pdo = null;
$dbError = '';
$customerTypeId = null; // To store the ID for 'Customer' type

try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // Throw exceptions on errors
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // Fetch associative arrays
        PDO::ATTR_EMULATE_PREPARES   => false,                  // Use native prepared statements
    ];
    $pdo = new PDO($dsn, $username, $password, $options);

    // Fetch the UserTypeID for 'Customer' - Critical for this page's functionality
    $stmtType = $pdo->prepare("SELECT UserTypeID FROM UserTypes WHERE TypeName = ? LIMIT 1");
    $stmtType->execute(['Customer']);
    $customerTypeId = $stmtType->fetchColumn();

    if (!$customerTypeId) {
        // This is a configuration problem, log it and set an error
        $dbError .= (empty($dbError) ? '' : '<br>') . "Configuration Error: 'Customer' user type not found in the database. Cannot add or list customers.";
        error_log("CRITICAL CONFIGURATION ERROR: 'Customer' UserTypeID not found in UserTypes table.");
        $pdo = null; // Prevent further DB operations if this critical type is missing
    }

} catch (PDOException $e) {
    $dbError = "Database Connection or Setup failed: " . $e->getMessage();
    error_log("Admin Customer Management Page DB Connection/Setup Error: " . $e->getMessage());
    $pdo = null; // Ensure PDO object is null on connection failure
}

// --- Initialize Variables ---
$editing = false; // Flag to indicate if we are editing an existing user
$editUser = [     // Default structure for the user being edited/added
    'UserID' => null, 'First_name' => '', 'Last_name' => '', 'Email' => '', 'Username' => '',
    'Contact_number' => '', 'Date_of_birth' => '', 'Password' => '', // Password field in form, not hash
    'Street_Address' => '', 'Barangay' => '', 'City' => '', 'Province' => '', 'Zip_code' => '',
    'UserTypeID' => null // Will be checked against $customerTypeId
];
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']); // Get/clear flash message
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);       // Get/clear flash error
$formError = ''; // Store validation errors for the add/edit form
$users = [];     // Initialize array to hold customer data for the table


// --- Define Page Info for Navigation ---
$pageTitle = "Manage Customers"; // Specific title for this admin page
$currentPage = basename($_SERVER['PHP_SELF']); // e.g., "adminUser.php"
$admin_username = htmlspecialchars($_SESSION['username'] ?? 'Admin', ENT_QUOTES, 'UTF-8'); // Display admin username safely


// ==============================================
// --- PROCESS ACTIONS (Delete, Create, Update CUSTOMERS) ---
// ==============================================
// Only proceed if DB connection was successful AND the Customer Type ID was found
if ($pdo && !$dbError) {

    // --- 1) Handle Delete Request (GET) ---
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['delete_id'])) {
        $delete_id = filter_input(INPUT_GET, 'delete_id', FILTER_VALIDATE_INT);

        if ($delete_id) {
            // Optional: Double-check the user type before deleting (although the list should only show customers)
            /*
            $stmtCheckType = $pdo->prepare("SELECT UserTypeID FROM Users WHERE UserID = ?");
            $stmtCheckType->execute([$delete_id]);
            $userTypeToDelete = $stmtCheckType->fetchColumn();
            if ($userTypeToDelete !== $customerTypeId) {
                 $_SESSION['flash_error'] = "Error: Attempted to delete a non-customer (ID: $delete_id) from the customer management page.";
                 header("Location: adminUser.php"); exit();
            }
            */

            try {
                // Get username for logging/feedback before deleting
                $stmtFetch = $pdo->prepare("SELECT Username FROM Users WHERE UserID = ?");
                $stmtFetch->execute([$delete_id]);
                $deletedUsername = $stmtFetch->fetchColumn() ?: "ID: $delete_id"; // Fallback if user somehow gone

                $pdo->beginTransaction();

                // Delete the user - Ensure it's a customer type for extra safety
                $stmt_user = $pdo->prepare("DELETE FROM Users WHERE UserID = :user_id AND UserTypeID = :cust_type_id");
                $stmt_user->execute([':user_id' => $delete_id, ':cust_type_id' => $customerTypeId]);
                $rowCount = $stmt_user->rowCount();

                if ($rowCount > 0) {
                    // Log the deletion activity
                    $logDesc = "Admin (ID: {$_SESSION['user_id']}) deleted customer '" . htmlspecialchars($deletedUsername) . "' (ID: $delete_id)";
                    $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'User Deleted', ?, 'User', ?)");
                    $logStmt->execute([$_SESSION['user_id'], $delete_id, $logDesc]);

                    $pdo->commit();
                    $_SESSION['flash_message'] = "Customer '" . htmlspecialchars($deletedUsername) . "' (ID: $delete_id) deleted successfully.";
                } else {
                    // User ID not found or wasn't a customer
                    $pdo->rollBack();
                    $_SESSION['flash_error'] = "Customer (ID: $delete_id) could not be found or was not a customer.";
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log("Error deleting customer ID $delete_id: " . $e->getMessage());
                // Handle foreign key constraint violation (e.g., user has orders)
                if ($e->getCode() == '23000') { // Integrity constraint violation
                    $_SESSION['flash_error'] = "Cannot delete customer (ID: $delete_id). They may have existing Orders or other related records.";
                } else {
                    $_SESSION['flash_error'] = "Error deleting customer: " . $e->getMessage();
                }
            } catch (Exception $e) { // Catch potential non-PDO exceptions
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log("Unexpected error during customer deletion process (ID: $delete_id): " . $e->getMessage());
                $_SESSION['flash_error'] = "An unexpected error occurred during deletion.";
            }
        } else {
            $_SESSION['flash_error'] = "Invalid User ID provided for deletion.";
        }
        // Redirect back to the main page after processing delete
        header("Location: adminUser.php");
        exit();
    }

    // --- 2) Handle Create & Update Request (POST for CUSTOMERS) ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Sanitize and retrieve form data
        $userId = filter_input(INPUT_POST, 'UserID', FILTER_VALIDATE_INT) ?: null; // Null if adding new
        $firstName = trim(filter_input(INPUT_POST, 'First_name', FILTER_SANITIZE_STRING));
        $lastName = trim(filter_input(INPUT_POST, 'Last_name', FILTER_SANITIZE_STRING));
        $email = trim(filter_input(INPUT_POST, 'Email', FILTER_SANITIZE_EMAIL));
        $username_post = trim(filter_input(INPUT_POST, 'Username', FILTER_SANITIZE_STRING));
        $password_post = $_POST['Password'] ?? ''; // Get raw password, hash later if needed
        $contactNumber = preg_replace('/[^0-9+\-\s()]/', '', $_POST['Contact_number'] ?? ''); // Allow digits, +, -, space, ()
        $dob = trim($_POST['Date_of_birth'] ?? ''); // Date format validation below
        // Address fields (only used for initial creation)
        $street = trim(filter_input(INPUT_POST, 'Street_Address', FILTER_SANITIZE_STRING));
        $barangay = trim(filter_input(INPUT_POST, 'Barangay', FILTER_SANITIZE_STRING));
        $city = trim(filter_input(INPUT_POST, 'City', FILTER_SANITIZE_STRING));
        $province = trim(filter_input(INPUT_POST, 'Province', FILTER_SANITIZE_STRING));
        $zip = trim(filter_input(INPUT_POST, 'Zip_code', FILTER_SANITIZE_STRING));

        $formError = ''; // Reset form error

        // --- Validation ---
        if (empty($firstName)) $formError = 'First Name is required.';
        elseif (empty($lastName)) $formError = 'Last Name is required.';
        elseif (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) $formError = 'A valid Email address is required.';
        elseif (empty($username_post)) $formError = 'Username is required.';
        // Password validation: required for new users, optional for updates (unless provided)
        elseif (!$userId && empty($password_post)) $formError = 'Password is required when adding a new customer.';
        elseif (!empty($password_post) && strlen($password_post) < 6) $formError = 'Password must be at least 6 characters long if provided.';
        // Date of Birth validation (optional, but validate format if provided)
        elseif (!empty($dob)) {
            $d = DateTime::createFromFormat('Y-m-d', $dob);
            if (!$d || $d->format('Y-m-d') !== $dob) {
                $formError = 'Invalid Date of Birth format. Please use YYYY-MM-DD.';
            }
        }
        // Address validation (only enforced if creating a NEW user AND *any* address field is filled)
        elseif (!$userId && (!empty($street) || !empty($barangay) || !empty($city) || !empty($province) || !empty($zip))) {
            if (empty($street) || empty($barangay) || empty($city) || empty($province) || empty($zip)) {
                $formError = 'If providing an initial address when creating a customer, all address fields (Street, Barangay, City, Province, Zip) are required.';
            }
        }
        // Add unique checks for email/username later within the try block to handle PDO exceptions

        // --- Process if Validation Passes ---
        if (empty($formError)) {
            try {
                $pdo->beginTransaction();

                $passwordHash = null;
                $logAction = '';
                $logDescription = '';
                $currentUserId = $userId; // Use a different variable to avoid confusion with $userId from POST

                // Hash password only if it's provided
                if (!empty($password_post)) {
                    $passwordHash = password_hash($password_post, PASSWORD_DEFAULT);
                    if ($passwordHash === false) {
                        throw new Exception("Password hashing failed."); // Should not happen with default algo
                    }
                }

                if ($currentUserId) { // --- UPDATE EXISTING CUSTOMER ---
                    $userFields = [
                        ':first_name' => $firstName,
                        ':last_name' => $lastName,
                        ':email' => $email,
                        ':username' => $username_post,
                        ':contact' => $contactNumber ?: null, // Store NULL if empty
                        ':dob' => $dob ?: null,              // Store NULL if empty
                        ':user_id' => $currentUserId,
                        ':cust_type_id' => $customerTypeId // Ensure we only update customers
                    ];
                    // Base SQL
                    $sqlUser = "UPDATE Users SET First_name = :first_name, Last_name = :last_name, Email = :email, Username = :username, Contact_number = :contact, Date_of_birth = :dob";
                    // Conditionally add password update
                    if ($passwordHash !== null) {
                        $sqlUser .= ", Password_hash = :password";
                        $userFields[':password'] = $passwordHash;
                    }
                    // WHERE clause ensures we target the specific user AND they are a customer
                    $sqlUser .= " WHERE UserID = :user_id AND UserTypeID = :cust_type_id";

                    $stmtUser = $pdo->prepare($sqlUser);
                    $stmtUser->execute($userFields);

                    if ($stmtUser->rowCount() > 0) { // Check if the update actually changed rows
                        $logAction = "User Updated";
                        $logDescription = "Admin (ID: {$_SESSION['user_id']}) updated customer details for '" . htmlspecialchars($username_post) . "' (ID: $currentUserId)";
                        $_SESSION['flash_message'] = "Customer (ID: $currentUserId) details updated successfully.";
                    } else {
                        // Check if the user exists but wasn't a customer OR no changes were made
                        $checkStmt = $pdo->prepare("SELECT UserTypeID FROM Users WHERE UserID = ?");
                        $checkStmt->execute([$currentUserId]);
                        $existingUserType = $checkStmt->fetchColumn();

                        if ($existingUserType === $customerTypeId) {
                             $_SESSION['flash_message'] = "No changes detected for customer (ID: $currentUserId).";
                             $logAction = "User Update Attempt (No Change)";
                             $logDescription = "Admin (ID: {$_SESSION['user_id']}) attempted update for customer '" . htmlspecialchars($username_post) . "' (ID: $currentUserId) - no changes were detected.";
                        } elseif ($existingUserType !== false) {
                             // User exists but is NOT a customer - this shouldn't happen if edit link came from this page
                             throw new Exception("Update failed: User ID $currentUserId is not a customer.");
                        } else {
                             // User ID doesn't exist at all
                             throw new Exception("Update failed: User ID $currentUserId not found.");
                        }
                    }
                    // NOTE: Address is NOT updated here. Use the dedicated 'Manage Addresses' feature.

                } else { // --- INSERT NEW CUSTOMER ---
                    // Password is required for new users (validated earlier, but double-check hash)
                    if ($passwordHash === null) {
                        throw new Exception("Internal Error: Password hash is missing for new user creation.");
                    }
                    $userFields = [
                        ':first_name' => $firstName,
                        ':last_name' => $lastName,
                        ':email' => $email,
                        ':username' => $username_post,
                        ':password' => $passwordHash,
                        ':contact' => $contactNumber ?: null,
                        ':dob' => $dob ?: null,
                        ':user_type_id' => $customerTypeId // Assign the correct type ID for 'Customer'
                    ];
                    $sqlUser = "INSERT INTO Users (First_name, Last_name, Email, Username, Password_hash, Contact_number, Date_of_birth, UserTypeID)
                                VALUES (:first_name, :last_name, :email, :username, :password, :contact, :dob, :user_type_id)";
                    $stmtUser = $pdo->prepare($sqlUser);
                    $stmtUser->execute($userFields);
                    $currentUserId = $pdo->lastInsertId(); // Get the ID of the newly created user

                    $logAction = "User Created";
                    $_SESSION['flash_message'] = "Customer '$firstName $lastName' added successfully (ID: $currentUserId).";

                    // Insert initial address only if all parts were provided
                    if (!empty($street) && !empty($barangay) && !empty($city) && !empty($province) && !empty($zip)) {
                        $sqlAddress = "INSERT INTO AddressTable (UserID, Street_Address, Barangay, City, Province, Zip_code, Is_Default)
                                       VALUES (:user_id, :street, :barangay, :city, :province, :zip, TRUE)"; // Set as default
                        $stmtAddress = $pdo->prepare($sqlAddress);
                        $stmtAddress->execute([
                            ':user_id' => $currentUserId, ':street' => $street, ':barangay' => $barangay,
                            ':city' => $city, ':province' => $province, ':zip' => $zip
                        ]);
                         $logDescription = "Admin (ID: {$_SESSION['user_id']}) created customer '" . htmlspecialchars($username_post) . "' (ID: $currentUserId) with an initial default address.";
                    } else {
                         $logDescription = "Admin (ID: {$_SESSION['user_id']}) created customer '" . htmlspecialchars($username_post) . "' (ID: $currentUserId) without an initial address.";
                    }
                }

                // Log the successful action (Create or Update)
                if ($logAction && $currentUserId) {
                    $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, ?, ?, ?, ?)");
                    $logStmt->execute([$_SESSION['user_id'], $logAction, $currentUserId, 'User', $logDescription]);
                }

                $pdo->commit();
                header('Location: adminUser.php'); // Redirect after successful add/update
                exit();

            } catch (Exception $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); } // Roll back changes on error
                error_log("Create/Update Customer Error: " . $e->getMessage() . " in " . $e->getFile() . " on line " . $e->getLine());

                // Handle specific errors like duplicate entry
                if ($e instanceof PDOException && $e->getCode() == '23000') { // Integrity constraint violation
                    if (strpos($e->getMessage(), 'Username') !== false) {
                        $formError = 'Username "' . htmlspecialchars($username_post) . '" is already taken. Please choose another.';
                    } elseif (strpos($e->getMessage(), 'Email') !== false) {
                        $formError = 'Email address "' . htmlspecialchars($email) . '" is already registered. Please use another.';
                    } else {
                        $formError = 'A database constraint error occurred. Please check your input. (Code: 23000)';
                    }
                } else {
                    // Generic error message for other issues
                    $formError = "An error occurred while saving customer data: " . $e->getMessage();
                }

                // Repopulate form data for correction, clear password
                $editUser = $_POST; // Use POST data directly
                $editUser['UserID'] = $userId; // Keep the original UserID if it was an update attempt
                $editUser['Password'] = '';    // Never repopulate password field
                $editing = !empty($userId);    // Stay in edit mode if it was an update attempt
            }
        } else {
            // Validation failed, repopulate form with submitted data
            $editUser = $_POST; // Use POST data directly
            $editUser['UserID'] = $userId; // Keep the original UserID if it was an update attempt
            $editUser['Password'] = '';    // Never repopulate password field
            $editing = !empty($userId);    // Stay in edit mode if it was an update attempt
        }
    } // End POST handling

    // --- 3) Handle Edit Request (GET) ---
    // This is triggered when clicking the 'Edit' button on a customer row
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['edit_id'])) {
        $edit_id = filter_input(INPUT_GET, 'edit_id', FILTER_VALIDATE_INT);

        if ($edit_id) {
            try {
                // Fetch user details AND their default address (if any)
                $sql = "SELECT u.*, a.Address_ID, a.Street_Address, a.Barangay, a.City, a.Province, a.Zip_code
                        FROM Users u
                        LEFT JOIN AddressTable a ON u.UserID = a.UserID AND a.Is_Default = TRUE
                        WHERE u.UserID = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$edit_id]);
                $fetchedUser = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($fetchedUser) {
                    // CRITICAL CHECK: Ensure the user being edited IS actually a customer
                    if ($fetchedUser['UserTypeID'] != $customerTypeId) {
                        $_SESSION['flash_error'] = "Error: User ID $edit_id belongs to an Administrator or another user type. It cannot be edited on the Customer Management page. Please use the appropriate management page.";
                        header('Location: adminUser.php'); // Redirect back to customer list
                        exit();
                    }

                    // It's a customer, proceed with setting up the edit form
                    $editing = true;
                    $editUser = $fetchedUser; // Populate the $editUser array for the form
                    $editUser['Password'] = ''; // Clear password field for security
                    // Address fields are populated but will be read-only in the form

                } else {
                    // User ID not found in the database
                    $_SESSION['flash_error'] = "Customer with ID $edit_id not found.";
                    header('Location: adminUser.php');
                    exit();
                }
            } catch (PDOException $e) {
                error_log("Error fetching customer ID $edit_id for editing: " . $e->getMessage());
                $_SESSION['flash_error'] = "Error fetching customer details for editing: " . $e->getMessage();
                header('Location: adminUser.php');
                exit();
            }
        } else {
            $_SESSION['flash_error'] = "Invalid User ID provided for editing.";
            header('Location: adminUser.php');
            exit();
        }
    } // End GET Edit handling

    // --- 4) Fetch CUSTOMER Data for Display Table ---
    // This runs on every page load (unless redirected earlier) to populate the list
    try {
         // Fetch ONLY users with the Customer UserTypeID
         $sqlUsers = "SELECT u.UserID, u.First_name, u.Last_name, u.Email, u.Username, u.Contact_number, u.Date_of_birth,
                           a.Street_Address, a.Barangay, a.City, a.Province, a.Zip_code
                    FROM Users u
                    LEFT JOIN AddressTable a ON u.UserID = a.UserID AND a.Is_Default = TRUE
                    WHERE u.UserTypeID = ? -- Filter specifically for Customers
                    ORDER BY u.Last_name ASC, u.First_name ASC"; // Order by name
         $stmtDisplay = $pdo->prepare($sqlUsers);
         $stmtDisplay->execute([$customerTypeId]); // Pass the fetched customer type ID
         $users = $stmtDisplay->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {
        error_log("Error fetching customer data for table display: " . $e->getMessage());
        // Append to dbError to show a message at the top
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error occurred while fetching the customer list for display.";
        $users = []; // Ensure users array is empty on error
    }

} // End of main DB processing block ($pdo && !$dbError)
else {
    // If $pdo is null or $dbError is set from the start, ensure $users is empty
    $users = [];
    // $dbError message will be displayed near the top of the page
}
require 'adminNav.php';
?>

    <style>
        #userTable th, #userTable td { vertical-align: middle; }
        #userTable .address-col { max-width: 300px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        #userTable .address-col span[title] { cursor: help; } /* Indicate hover for full address */
        .form-section-title {
            font-size: 1.1em; font-weight: bold; color: #007bff; /* Bootstrap primary color */
            border-bottom: 1px solid #dee2e6; padding-bottom: 5px; margin-top: 1.5rem; margin-bottom: 1rem;
        }
        /* Add margin to the first section title only if the form is visible */
        #addEditUserForm.show .form-section-title:first-of-type { margin-top: 0; }
        .needs-validation .form-control:invalid { border-color: #dc3545; } /* Bootstrap danger color */
        .needs-validation .form-control:valid { border-color: #28a745; } /* Bootstrap success color */
        /* Add space below messages */
        #messageArea .alert { margin-bottom: 1rem; }
        /* Style for address fields when editing */
        .address-readonly input { background-color: #e9ecef; /* Bootstrap disabled look */ cursor: not-allowed; }
    </style>
</head>
<body>

<div class="main"> <div style="text-align: center;"><h2><?php echo htmlspecialchars($pageTitle); ?></h2></div>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <strong>Database Error:</strong> <?php echo $dbError; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        <?php if (!empty($flashMessage)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?php echo $flashMessage; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        <?php if (!empty($flashError)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <?php echo $flashError; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        <?php if (!empty($formError) && !$editing): // Show general form error only when adding, or below form header when editing ?>
             <div class="alert alert-warning alert-dismissible fade show" role="alert">
                 <strong>Validation Error:</strong> <?php echo $formError; ?>
                 <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
             </div>
        <?php endif; ?>
    </div>

    <?php // Conditionally show 'Add New Customer' button only if not editing ?>
    <?php $formCollapseClass = ($editing || !empty($formError)) ? 'show' : ''; // Keep form open if editing or error ?>
    <?php if (!$editing && $pdo): // Show Add button only if not editing and DB is potentially usable ?>
        <div class="mb-3 text-start">
            <button class="btn btn-success" type="button" data-bs-toggle="collapse" data-bs-target="#addEditUserForm" aria-expanded="<?= ($formCollapseClass == 'show' ? 'true' : 'false') ?>" aria-controls="addEditUserForm">
                <i class="bi bi-person-plus-fill"></i> Add New Customer
            </button>
        </div>
    <?php endif; ?>

    <div class="collapse <?= $formCollapseClass ?> mb-4" id="addEditUserForm">
         <div class="card border-secondary">
             <div class="card-header <?= $editing ? 'bg-warning text-dark' : 'bg-success text-white' ?>">
                 <i class="bi <?= $editing ? 'bi-person-fill-gear' : 'bi-person-plus-fill' ?>"></i>
                 <?= $editing ? 'Edit Customer (ID: ' . htmlspecialchars($editUser['UserID'] ?? '') . ')' : 'Add New Customer' ?>
             </div>
             <div class="card-body p-4">
                  <?php if (!empty($formError) && $editing): // Show form error inside card header when editing ?>
                     <div class="alert alert-warning alert-dismissible fade show" role="alert">
                         <strong>Validation Error:</strong> <?php echo $formError; ?>
                         <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                     </div>
                  <?php endif; ?>

                  <form method="post" action="adminUser.php" class="row g-3 needs-validation" novalidate>
                      <input type="hidden" name="UserID" value="<?= htmlspecialchars($editUser['UserID'] ?? '') ?>">

                      <h6 class="form-section-title col-12 pt-0">User Information</h6>
                      <div class="col-md-4">
                          <label for="firstName" class="form-label">First Name <span class="text-danger">*</span></label>
                          <input type="text" class="form-control" id="firstName" name="First_name" value="<?= htmlspecialchars($editUser['First_name'] ?? '') ?>" required maxlength="50">
                          <div class="invalid-feedback">Please provide a first name.</div>
                      </div>
                      <div class="col-md-4">
                          <label for="lastName" class="form-label">Last Name <span class="text-danger">*</span></label>
                          <input type="text" class="form-control" id="lastName" name="Last_name" value="<?= htmlspecialchars($editUser['Last_name'] ?? '') ?>" required maxlength="50">
                          <div class="invalid-feedback">Please provide a last name.</div>
                      </div>
                      <div class="col-md-4">
                          <label for="dob" class="form-label">Date of Birth</label>
                          <input type="date" class="form-control" id="dob" name="Date_of_birth" value="<?= htmlspecialchars($editUser['Date_of_birth'] ?? '') ?>" max="<?= date('Y-m-d') ?>">
                          <div class="invalid-feedback">Please provide a valid date (YYYY-MM-DD).</div>
                      </div>

                      <h6 class="form-section-title col-12">Account Details</h6>
                      <div class="col-md-4">
                          <label for="username" class="form-label">Username <span class="text-danger">*</span></label>
                          <input type="text" class="form-control" id="username" name="Username" value="<?= htmlspecialchars($editUser['Username'] ?? '') ?>" required maxlength="50">
                          <div class="invalid-feedback">Please provide a username.</div>
                      </div>
                      <div class="col-md-4">
                          <label for="email" class="form-label">Email <span class="text-danger">*</span></label>
                          <input type="email" class="form-control" id="email" name="Email" value="<?= htmlspecialchars($editUser['Email'] ?? '') ?>" required maxlength="100">
                          <div class="invalid-feedback">Please provide a valid email address.</div>
                      </div>
                      <div class="col-md-4">
                          <label for="password" class="form-label">Password <?= !$editing ? '<span class="text-danger">*</span>' : '(Leave blank to keep current)' ?></label>
                          <input type="password" class="form-control" id="password" name="Password" <?= !$editing ? 'required' : '' ?> minlength="6" autocomplete="new-password">
                          <div class="invalid-feedback"><?= !$editing ? 'Password is required (min 6 characters).' : 'Password must be at least 6 characters long if changing.' ?></div>
                      </div>
                       <div class="col-md-4">
                          <label for="contact" class="form-label">Contact Number</label>
                          <input type="tel" class="form-control" id="contact" name="Contact_number" value="<?= htmlspecialchars($editUser['Contact_number'] ?? '') ?>" placeholder="e.g., +63 917 123 4567" maxlength="20">
                           </div>

                      <h6 class="form-section-title col-12">Initial Default Address (<?= $editing ? 'Read-only - Use "Addresses" button below to manage' : 'Optional - If provided, all fields are required' ?>)</h6>
                      <?php $addressDisabled = $editing ? 'readonly disabled' : ''; ?>
                      <?php $addressClass = $editing ? 'address-readonly' : ''; ?>
                      <div class="col-12 <?= $addressClass ?>">
                          <label for="street" class="form-label">Street Address</label>
                          <input type="text" class="form-control" id="street" name="Street_Address" value="<?= htmlspecialchars($editUser['Street_Address'] ?? '') ?>" maxlength="255" <?= $addressDisabled ?>>
                           <div class="invalid-feedback">Street address is required if providing an address.</div>
                      </div>
                      <div class="col-md-4 <?= $addressClass ?>">
                          <label for="barangay" class="form-label">Barangay</label>
                          <input type="text" class="form-control" id="barangay" name="Barangay" value="<?= htmlspecialchars($editUser['Barangay'] ?? '') ?>" maxlength="100" <?= $addressDisabled ?>>
                          <div class="invalid-feedback">Barangay is required if providing an address.</div>
                      </div>
                      <div class="col-md-4 <?= $addressClass ?>">
                          <label for="city" class="form-label">City / Municipality</label>
                          <input type="text" class="form-control" id="city" name="City" value="<?= htmlspecialchars($editUser['City'] ?? '') ?>" maxlength="100" <?= $addressDisabled ?>>
                          <div class="invalid-feedback">City/Municipality is required if providing an address.</div>
                      </div>
                      <div class="col-md-4 <?= $addressClass ?>">
                          <label for="province" class="form-label">Province</label>
                          <input type="text" class="form-control" id="province" name="Province" value="<?= htmlspecialchars($editUser['Province'] ?? '') ?>" maxlength="100" <?= $addressDisabled ?>>
                           <div class="invalid-feedback">Province is required if providing an address.</div>
                      </div>
                      <div class="col-md-4 <?= $addressClass ?>">
                          <label for="zip" class="form-label">Zip Code</label>
                          <input type="text" class="form-control" id="zip" name="Zip_code" value="<?= htmlspecialchars($editUser['Zip_code'] ?? '') ?>" maxlength="20" <?= $addressDisabled ?>>
                           <div class="invalid-feedback">Zip code is required if providing an address.</div>
                      </div>

                      <div class="col-12 text-end mt-3">
                          <?php if ($editing): ?>
                              <a href="adminUser.php" class="btn btn-secondary" id="cancelEditBtn"><i class="bi bi-x-circle"></i> Cancel Edit</a>
                              <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle-fill"></i> Update Customer</button>
                          <?php else: ?>
                              <button type="button" class="btn btn-secondary" data-bs-toggle="collapse" data-bs-target="#addEditUserForm"><i class="bi bi-x-circle"></i> Cancel</button>
                              <button type="submit" class="btn btn-success"><i class="bi bi-person-plus-fill"></i> Add Customer</button>
                          <?php endif; ?>
                      </div>
                  </form>
              </div> </div> </div> <div class="card table-container mt-4">
         <div class="card-header bg-light d-flex justify-content-between align-items-center">
             <span><i class="bi bi-list-ul"></i> Existing Customers List</span>
             </div>
         <div class="card-body">
            <p class="text-muted small fst-italic">
                Note: The 'Address' column displays the customer's default address, if one is set.
                Use the <button class="btn btn-info btn-sm py-0 px-1" disabled><i class="bi bi-geo-alt-fill"></i> Addresses</button> button in the 'Actions' column to view and manage all addresses for a customer.
            </p>
            <div class="table-responsive">
                <table id="userTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Full Name</th>
                            <th>Email</th>
                            <th>Username</th>
                            <th>Contact</th>
                            <th>DOB</th>
                            <th class="address-col">Default Address</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($users)): // Loop through the fetched customer data ?>
                            <?php foreach ($users as $user): ?>
                                <tr>
                                    <td><?= htmlspecialchars($user['UserID']) ?></td>
                                    <td><?= htmlspecialchars($user['First_name'] . " " . $user['Last_name']) ?></td>
                                    <td><?= htmlspecialchars($user['Email']) ?></td>
                                    <td><?= htmlspecialchars($user['Username']) ?></td>
                                    <td><?= htmlspecialchars($user['Contact_number'] ?? 'N/A') ?></td>
                                    <td><?= !empty($user['Date_of_birth']) ? htmlspecialchars($user['Date_of_birth']) : 'N/A' ?></td>
                                    <td class="address-col">
                                        <?php
                                            // Combine address parts only if they exist
                                            $addressParts = array_filter([
                                                $user['Street_Address'] ?? null,
                                                $user['Barangay'] ?? null,
                                                $user['City'] ?? null,
                                                $user['Province'] ?? null,
                                                $user['Zip_code'] ?? null
                                            ]);
                                            if (!empty($addressParts)) {
                                                $fullAddress = htmlspecialchars(implode(", ", $addressParts));
                                                echo '<span title="' . $fullAddress . '">' . $fullAddress . '</span>'; // Show truncated, title has full
                                            } else {
                                                echo "<span class='text-muted fst-italic'>No default address set</span>";
                                            }
                                        ?>
                                    </td>
                                    <td class="text-center text-nowrap">
                                        <a href="adminUser.php?edit_id=<?= htmlspecialchars($user['UserID']) ?>#addEditUserForm" class="btn btn-warning btn-sm" title="Edit Customer Details"><i class="bi bi-pencil-fill"></i></a>
                                        <a href="adminUser.php?delete_id=<?= htmlspecialchars($user['UserID']) ?>" class="btn btn-danger btn-sm"
                                           onclick="return confirm('Are you sure you want to DELETE the customer \'<?= htmlspecialchars(addslashes($user['Username']), ENT_QUOTES) ?>\' (ID: <?= $user['UserID'] ?>)? This may affect related records (e.g., orders) and CANNOT BE UNDONE.')"
                                           title="Delete Customer"><i class="bi bi-trash-fill"></i></a>
                                        <a href="manageAddresses.php?user_id=<?= htmlspecialchars($user['UserID']) ?>" class="btn btn-info btn-sm" title="Manage All Addresses for this Customer"><i class="bi bi-geo-alt-fill"></i> Addresses</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                         <?php elseif (empty($dbError)): // Only show 'No customers' if there wasn't a DB error preventing fetch ?>
                            <tr>
                                <td colspan="8" class="text-center text-muted">No customers found in the database. Use the 'Add New Customer' button to add one.</td>
                            </tr>
                        <?php else: // Indicate that fetching failed due to DB Error ?>
                             <tr>
                                <td colspan="8" class="text-center text-danger">Could not retrieve customer list due to a database error.</td>
                            </tr>
                         <?php endif; ?>
                    </tbody>
                </table>
            </div> </div> </div> </div> <?php require 'adminFooter.php'; // Assumes adminFooter.php exists and includes closing body/html tags and potentially common JS ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.bootstrap5.js"></script>

<script>
    (function () {
        'use strict';

        // Initialize DataTables for the customer list
        try {
             // Check if DataTables and the table element exist
             if ($.fn.dataTable && document.getElementById('userTable')) {
                 new DataTable('#userTable', {
                     pageLength: 10, // Default number of rows per page
                     order: [[1, 'asc']], // Default sort by Full Name (index 1), ascending
                     columnDefs: [
                         { orderable: false, targets: 7 }, // Disable sorting on the 'Actions' column (index 7)
                         { type: 'num', targets: 0 }     // Ensure ID column sorts numerically
                         // { type: 'date', targets: 5 } // Might need if date format causes sorting issues
                     ],
                     // Customize language options for clarity
                     language: {
                         search: "Filter customers:", // More specific search label
                         lengthMenu: "Show _MENU_ customers per page",
                         emptyTable: "No customers currently in the system.", // Message when table is empty
                         zeroRecords: "No matching customers found", // Message when filtering finds no results
                         info: "Showing _START_ to _END_ of _TOTAL_ customers",
                         infoEmpty: "Showing 0 customers",
                         infoFiltered: "(filtered from _MAX_ total customers)"
                     }
                 });
             }
        } catch (e) {
            console.error("Error initializing DataTables:", e);
            // Optionally display a user-friendly message if DataTables fails
            // document.getElementById('userTable').insertAdjacentHTML('beforebegin', '<p class="text-danger">Error: Could not initialize table sorting/searching features.</p>');
        }

        // Bootstrap basic form validation (prevents submission if required fields are empty, etc.)
        var forms = document.querySelectorAll('.needs-validation');
        Array.prototype.slice.call(forms)
            .forEach(function (form) {
                form.addEventListener('submit', function (event) {
                    if (!form.checkValidity()) {
                        event.preventDefault();
                        event.stopPropagation();
                    }
                    form.classList.add('was-validated');
                }, false);
            });

        // Auto-dismiss alerts after a delay (optional)
        window.setTimeout(function() {
            $(".alert-success, .alert-info").fadeTo(500, 0).slideUp(500, function(){
                $(this).remove();
            });
        }, 5000); // 5 seconds for success/info messages
        // Longer timeout or no auto-dismiss for errors/warnings?
        // window.setTimeout(function() {
        //     $(".alert-danger, .alert-warning").fadeTo(500, 0).slideUp(500, function(){
        //         $(this).remove();
        //     });
        // }, 10000); // 10 seconds


        // Smooth scroll to the form if editing or if there was a validation error on load
        if (<?= $editing || !empty($formError) ? 'true' : 'false' ?>) {
            const formElement = document.getElementById('addEditUserForm');
            if (formElement) {
                // Slight delay to ensure the element is fully rendered/shown
                setTimeout(() => {
                     formElement.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }, 100);
            }
        }

        // Add functionality to the "Cancel Edit" button if needed (alternative to simple link)
        const cancelEditBtn = document.getElementById('cancelEditBtn');
        if (cancelEditBtn) {
            cancelEditBtn.addEventListener('click', function(e) {
                e.preventDefault(); // Prevent default link behavior
                window.location.href = 'adminUser.php'; // Redirect to the clean page state
            });
        }

    })(); // Immediately Invoked Function Expression (IIFE)
</script>

</body>
</html>
<?php
// Close the database connection explicitly if it was opened
if ($pdo) {
    $pdo = null;
}
?>