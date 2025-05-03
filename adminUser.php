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
$password = ""; // Use a strong password in production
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
    $dbError = "Database Connection failed: " . $e->getMessage();
    // Allow page load but show error
}

// Initialize variables
$editing = false;
// Initialize with Address_ID as well now, in case we fetch it
$editUser = [ 'User_ID' => null, 'First_name' => '', 'Last_name' => '', 'Email' => '', 'Username' => '', 'Contact_number' => '', 'Date_of_birth' => '', 'Address_ID' => null, 'Street_Address' => '', 'Barangay' => '', 'City' => '', 'Province' => '', 'Zip_code' => '' ];
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);
$formError = '';
$users = [];

$admin_links = [
    "Dashboard" => "adminHome.php",
    "Users" => "adminUser.php", // Parent page
    "Products" => "adminProduct.php",
    "Orders" => "adminOrders.php",
    "Messages" => "adminMessages.php",
    "Reports" => "adminReports.php"
];


// ==============================================
// --- PROCESS ACTIONS (Delete, Create, Update) ---
// ==============================================
if ($pdo && !$dbError) { // Proceed only if DB connection was successful
    // --- 1) Handle Delete ---
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['delete_id'])) {
        $delete_id = filter_input(INPUT_GET, 'delete_id', FILTER_VALIDATE_INT);
        if ($delete_id) {
            try {
                // Fetch user details before deleting for logging
                $stmtFetch = $pdo->prepare("SELECT Username FROM UserTable WHERE User_ID = ?");
                $stmtFetch->execute([$delete_id]);
                $deletedUsername = $stmtFetch->fetchColumn() ?: "ID: $delete_id"; // Get username or use ID

                $pdo->beginTransaction();

                // Delete associated records first
                // Note: This deletes ALL addresses for the user
                $stmt_address = $pdo->prepare("DELETE FROM AddressTable WHERE User_ID = :user_id");
                $stmt_address->execute([':user_id' => $delete_id]);
                // Add deletes for CartTable, OrderItems, ContactMessages if needed based on constraints
                $stmt_cart = $pdo->prepare("DELETE FROM CartTable WHERE User_ID = :user_id");
                $stmt_cart->execute([':user_id' => $delete_id]);
                $stmt_messages = $pdo->prepare("DELETE FROM ContactMessages WHERE UserID = :user_id");
                $stmt_messages->execute([':user_id' => $delete_id]);
                // Note: Orders might have ON DELETE RESTRICT, preventing user deletion if orders exist.

                // Finally, delete the user
                $stmt_user = $pdo->prepare("DELETE FROM UserTable WHERE User_ID = :user_id");
                $stmt_user->execute([':user_id' => $delete_id]);

                // Log the activity BEFORE committing
                $logDesc = "Admin deleted user '" . htmlspecialchars($deletedUsername) . "' (ID: $delete_id)";
                $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (AdminID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'User Deleted', ?, 'User', ?)");
                $logStmt->execute([$_SESSION['admin_id'], $delete_id, $logDesc]);

                $pdo->commit();
                $_SESSION['flash_message'] = "User ($deletedUsername) deleted successfully.";

            } catch (PDOException $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log("Error deleting user ID $delete_id: " . $e->getMessage());
                if ($e->getCode() == '23000') { // Foreign key constraint likely
                    $_SESSION['flash_error'] = "Cannot delete user (ID: $delete_id). Check associated Orders or other critical dependencies.";
                 }
                else { $_SESSION['flash_error'] = "Error deleting user: " . $e->getMessage(); }
            } catch (Exception $e) { // Catch potential logging errors
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log("Error during user deletion process (ID: $delete_id): " . $e->getMessage());
                $_SESSION['flash_error'] = "An unexpected error occurred during deletion.";
            }
        } else {
            $_SESSION['flash_error'] = "Invalid User ID for deletion.";
        }
        header("Location: adminUser.php"); exit();
    }

    // --- 2) Handle Create & Update (POST request) ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        // ***** If user duplication STILL occurs, add debugging here *****
        // echo '<pre>Raw POST Data: '; var_dump($_POST); echo '</pre>'; // Debug Line 1
        // ****************************************************************

        $userId = filter_input(INPUT_POST, 'User_ID', FILTER_VALIDATE_INT) ?: null;

        // ***** If user duplication STILL occurs, add debugging here *****
        // echo '<pre>Parsed User ID: '; var_dump($userId); echo '</pre>'; // Debug Line 2
        // if ($userId === null) { die("STOPPING: User ID is null during POST."); } // Debug Line 3
        // ****************************************************************


        $firstName = trim(filter_input(INPUT_POST, 'First_name', FILTER_SANITIZE_STRING));
        $lastName = trim(filter_input(INPUT_POST, 'Last_name', FILTER_SANITIZE_STRING));
        $email = trim(filter_input(INPUT_POST, 'Email', FILTER_SANITIZE_EMAIL));
        $username_post = trim(filter_input(INPUT_POST, 'Username', FILTER_SANITIZE_STRING));
        $password_post = $_POST['Password'] ?? '';
        $contactNumber = preg_replace('/[^0-9+\-\s()]/', '', $_POST['Contact_number'] ?? '');
        $dob = trim($_POST['Date_of_birth'] ?? '');
        // Address fields from form
        $street = trim(filter_input(INPUT_POST, 'Street_Address', FILTER_SANITIZE_STRING));
        $barangay = trim(filter_input(INPUT_POST, 'Barangay', FILTER_SANITIZE_STRING));
        $city = trim(filter_input(INPUT_POST, 'City', FILTER_SANITIZE_STRING));
        $province = trim(filter_input(INPUT_POST, 'Province', FILTER_SANITIZE_STRING));
        $zip = trim(filter_input(INPUT_POST, 'Zip_code', FILTER_SANITIZE_STRING));
        $formError = '';

        // Validation (Keep as is)
        if (empty($firstName)) $formError = 'First Name is required.';
        elseif (empty($lastName)) $formError = 'Last Name is required.';
        elseif (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) $formError = 'Valid Email is required.';
        elseif (empty($username_post)) $formError = 'Username is required.';
        // Password required only when ADDING ($userId is null)
        elseif (!$userId && empty($password_post)) $formError = 'Password is required when adding a new user.';
        elseif (!empty($password_post) && strlen($password_post) < 6) $formError = 'Password must be at least 6 characters long.';
        // Allow empty DOB
        elseif (!empty($dob) && !DateTime::createFromFormat('Y-m-d', $dob)) $formError = 'Invalid Date of Birth format (use YYYY-MM-DD).';
        // Basic check if address fields are partially filled (optional, adjust as needed)
        // $addressFields = [$street, $barangay, $city, $province, $zip];
        // $filledAddressFields = count(array_filter($addressFields));
        // if ($filledAddressFields > 0 && $filledAddressFields < 5) {
        //     $formError = 'Please fill all address fields or leave them all blank.';
        // }


        if (empty($formError)) {
            try {
                $pdo->beginTransaction();
                $passwordHash = null;
                $logAction = '';
                $logDescription = '';
                $currentUserId = $userId; // Initialize with existing ID if updating

                // Hash password if provided (for new user or password change)
                if (!empty($password_post)) {
                    $passwordHash = password_hash($password_post, PASSWORD_DEFAULT);
                    if ($passwordHash === false) throw new Exception("Password hashing failed.");
                }

                // --- USER TABLE LOGIC (Update OR Insert) ---
                // This logic remains the same to prevent USER duplication
                if ($currentUserId) { // --- UPDATE EXISTING USER ---
                    $userFields = [
                        ':first_name' => $firstName, ':last_name' => $lastName, ':email' => $email,
                        ':username' => $username_post,
                        // Only include contact/dob if they have values, otherwise set to NULL
                        ':contact' => !empty($contactNumber) ? $contactNumber : null,
                        ':dob' => !empty($dob) ? $dob : null,
                        ':user_id' => $currentUserId // Use currentUserId here
                    ];
                    $sqlUser = "UPDATE UserTable SET
                                    First_name = :first_name,
                                    Last_name = :last_name,
                                    Email = :email,
                                    Username = :username,
                                    Contact_number = :contact,
                                    Date_of_birth = :dob";
                    if ($passwordHash !== null) { // Only update password if a new one was provided
                        $sqlUser .= ", Password = :password";
                        $userFields[':password'] = $passwordHash;
                    }
                    $sqlUser .= " WHERE User_ID = :user_id";
                    $stmtUser = $pdo->prepare($sqlUser);
                    $stmtUser->execute($userFields);

                    $logAction = "User Updated";
                    $logDescription = "Admin updated user details for '" . htmlspecialchars($username_post) . "' (ID: $currentUserId)";
                    $_SESSION['flash_message'] = "User (ID: $currentUserId) details updated successfully.";
                    // **NOTE:** Address fields from THIS form are ignored during user update.

                } else { // --- INSERT NEW USER ---
                    if ($passwordHash === null) {
                         // This should be caught by validation, but defensive check
                        throw new Exception("Password is required for new user creation.");
                    }
                    $userFields = [
                        ':first_name' => $firstName, ':last_name' => $lastName, ':email' => $email,
                        ':username' => $username_post, ':password' => $passwordHash,
                         // Only include contact/dob if they have values, otherwise set to NULL
                        ':contact' => !empty($contactNumber) ? $contactNumber : null,
                        ':dob' => !empty($dob) ? $dob : null
                    ];
                    $sqlUser = "INSERT INTO UserTable (First_name, Last_name, Email, Username, Password, Contact_number, Date_of_birth)
                                VALUES (:first_name, :last_name, :email, :username, :password, :contact, :dob)";
                    $stmtUser = $pdo->prepare($sqlUser);
                    $stmtUser->execute($userFields);
                    $currentUserId = $pdo->lastInsertId(); // Get the ID of the newly inserted user

                    // --- ADDRESS HANDLING: INSERT ONLY FOR NEW USER ---
                    // Only insert address if fields were provided for the new user
                    if (!empty($street) && !empty($barangay) && !empty($city) && !empty($province) && !empty($zip)) {
                        $sqlAddress = "INSERT INTO AddressTable (User_ID, Street_Address, Barangay, City, Province, Zip_code)
                                       VALUES (:user_id, :street, :barangay, :city, :province, :zip)";
                        $stmtAddress = $pdo->prepare($sqlAddress);
                        $stmtAddress->execute([
                            ':user_id' => $currentUserId, // Use the newly created user ID
                            ':street' => $street,
                            ':barangay' => $barangay,
                            ':city' => $city,
                            ':province' => $province,
                            ':zip' => $zip
                        ]);
                         $logDescription = "Admin created user '" . htmlspecialchars($username_post) . "' (ID: $currentUserId) with initial address.";
                    } else {
                         $logDescription = "Admin created user '" . htmlspecialchars($username_post) . "' (ID: $currentUserId) without an initial address.";
                    }

                    $logAction = "User Created";
                    $_SESSION['flash_message'] = "User '$firstName $lastName' added successfully (ID: $currentUserId).";

                } // End if/else for UPDATE vs INSERT User


                // --- Log Admin Activity ---
                if ($logAction && $currentUserId) {
                    $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (AdminID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, ?, ?, ?, ?)");
                    $logStmt->execute([ $_SESSION['admin_id'], $logAction, $currentUserId, 'User', $logDescription ]);
                }

                $pdo->commit();
                header('Location: adminUser.php'); exit; // Redirect after successful operation

            } catch (Exception $e) { // Catch both PDO and general exceptions
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log("Create/Update User Error: " . $e->getMessage());
                // Check for unique constraint violation (Email, Username, Contact)
                if ($e instanceof PDOException && $e->getCode() == '23000') {
                     // Check the error message for more specifics if possible
                     if (strpos($e->getMessage(), 'UserTable.Email') !== false) {
                        $formError = 'Error: Email address already exists.';
                     } elseif (strpos($e->getMessage(), 'UserTable.Username') !== false) {
                        $formError = 'Error: Username already exists.';
                     } elseif (strpos($e->getMessage(), 'UserTable.Contact_number') !== false) {
                        $formError = 'Error: Contact number already exists.';
                     } else {
                        $formError = 'Error: A unique value constraint was violated.'; // Generic
                     }
                }
                else { $formError = "Error saving user data: " . $e->getMessage(); }

                // Repopulate form data on error
                $editUser = $_POST; // Repopulate from POST
                $editUser['User_ID'] = $userId; // Ensure User_ID is retained if it was an update attempt
                $editing = !empty($userId);
            }
        } else {
            // Validation failed, repopulate form
            $editUser = $_POST; // Repopulate from POST
            $editUser['User_ID'] = $userId; // Ensure User_ID is retained if it was an update attempt
            $editing = !empty($userId);
        }
    } // End POST handling

    // --- 3) Handle Edit Request (GET) ---
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['edit_id'])) {
        $edit_id = filter_input(INPUT_GET, 'edit_id', FILTER_VALIDATE_INT);
        if ($edit_id) {
            try {
                // Fetch user details AND the *first* address added for that user (lowest Address_ID)
                // This makes the pre-filled address predictable, but doesn't allow editing others via this form.
                $sql = "SELECT u.*, a.Address_ID, a.Street_Address, a.Barangay, a.City, a.Province, a.Zip_code
                        FROM UserTable u
                        LEFT JOIN AddressTable a ON u.User_ID = a.User_ID
                                                AND a.Address_ID = (SELECT MIN(a_inner.Address_ID)
                                                                    FROM AddressTable a_inner
                                                                    WHERE a_inner.User_ID = u.User_ID)
                        WHERE u.User_ID = ?";
                /* // Alternative simpler JOIN - fetches an arbitrary address if multiple exist
                $sql = "SELECT u.*, a.Address_ID, a.Street_Address, a.Barangay, a.City, a.Province, a.Zip_code
                        FROM UserTable u
                        LEFT JOIN AddressTable a ON u.User_ID = a.User_ID
                        WHERE u.User_ID = ?
                        LIMIT 1"; // Limit added for safety, but still arbitrary without ORDER BY
                */
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$edit_id]);
                $fetchedUser = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($fetchedUser) {
                    $editing = true;
                    // Pre-fill form, including the (first) address fields if found
                    $editUser = $fetchedUser;
                    // Ensure fields potentially null in DB are initialized if needed by form
                    $editUser['Street_Address'] = $editUser['Street_Address'] ?? '';
                    $editUser['Barangay'] = $editUser['Barangay'] ?? '';
                    $editUser['City'] = $editUser['City'] ?? '';
                    $editUser['Province'] = $editUser['Province'] ?? '';
                    $editUser['Zip_code'] = $editUser['Zip_code'] ?? '';

                } else {
                    $_SESSION['flash_error'] = "User with ID $edit_id not found.";
                    // Don't redirect, let the page load and show the error message
                }
            } catch (PDOException $e) {
                $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching user for edit: " . $e->getMessage();
                $editing = false; // Can't edit if fetch failed
            }
        }
    } // End GET Edit handling

    // --- 4) Fetch Data for Display Table ---
    try {
         // Fetch users and *one* representative address (e.g., the first one added) for display
         // This prevents user rows from duplicating in the list if they have multiple addresses
         $sqlUsers = "SELECT u.User_ID, u.First_name, u.Last_name, u.Email, u.Username, u.Contact_number, u.Date_of_birth,
                           a.Street_Address, a.Barangay, a.City, a.Province, a.Zip_code
                    FROM UserTable u
                    LEFT JOIN AddressTable a ON u.User_ID = a.User_ID
                                             AND a.Address_ID = (SELECT MIN(a_inner.Address_ID)
                                                                 FROM AddressTable a_inner
                                                                 WHERE a_inner.User_ID = u.User_ID)
                    ORDER BY u.Last_name ASC, u.First_name ASC";
        /* // Alternative simpler JOIN - will show multiple rows per user if they have multiple addresses
        $sqlUsers = "SELECT u.User_ID, u.First_name, u.Last_name, u.Email, u.Username, u.Contact_number, u.Date_of_birth,
                          a.Street_Address, a.Barangay, a.City, a.Province, a.Zip_code
                   FROM UserTable u
                   LEFT JOIN AddressTable a ON u.User_ID = a.User_ID
                   ORDER BY u.Last_name ASC, u.First_name ASC";
        */
        $users = $pdo->query($sqlUsers)->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching user data: " . $e->getMessage();
        $users = []; // Ensure users is empty on error
    }

} else if (!$pdo && empty($dbError)) {
    $dbError = "Database connection is not available."; // Set error if initial connection failed
    $users = [];
}

$currentPage = basename($_SERVER['PHP_SELF']); // Get the current script's filename
$admin_username = htmlspecialchars($_SESSION['admin_username'] ?? 'Admin', ENT_QUOTES, 'UTF-8'); // Ensure admin username is set for the header

?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $editing ? 'Edit User' : 'Manage Users' ?> - Admin ABC|DB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <style>
        /* --- Base Admin Layout Styles (Copied from previous version) --- */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        html { box-sizing: border-box; }
        *, *:before, *:after { box-sizing: inherit; }
        body { display: flex; flex-direction: column; min-height: 100vh; padding-top: 60px; /* Body padding for fixed header */ }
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
        .main { margin-left: 190px; /* Sidenav width */ padding: 20px 30px; box-sizing: border-box; flex: 1; width: calc(100% - 190px); /* Adjust width */ }
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; z-index: 1000; position: relative; margin-top: auto; /* Pushes footer down */ font-size: 14px; margin-left: 190px; /* Sidenav width */ width: calc(100% - 190px); /* Adjust width */ box-sizing: border-box; }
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
        /* --- Responsive Styles (Copied from previous version) --- */
        @media (max-width: 992px) {
             .sidenav { width: 60px; } .sidenav .logo-container { display: none; } .sidenav a span { display: none; } .sidenav .logout-section span { display: none; }
             .sidenav a { padding: 10px 0; justify-content: center; gap: 0; } .sidenav a i { margin-right: 0; font-size: 1.5em; }
            .main { margin-left: 60px; width: calc(100% - 60px); padding: 20px; }
            footer { margin-left: 60px; width: calc(100% - 60px); } /* Adjusted */
        }
        @media (max-width: 768px) {
            body { padding-top: 0; } /* Remove padding when header is static */
            header { position: static; height: auto; flex-direction: column; align-items: stretch; }
            .header-right { margin-top: 10px; width: 100%; justify-content: space-between;}
            .sidenav { display: none; }
            .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; }
            .main h2 { font-size: 1.6em; }
            footer { margin-left: 0; width: 100%; } /* Corrected */
        }
        @media (max-width: 480px) {
            .main h2 { font-size: 1.4em; }
            .table th, .table td { font-size: 0.85em; }
        }
    </style>
</head>
<body>

<header>
    <div class="header-left">ABC|DB Admin</div>
    <div class="header-right">
        <span>Logged in as: <?php echo $admin_username; // Already HTML-escaped in PHP part ?></span>
    </div>
</header>

<div class="sidenav">
    <div class="logo-container"><a href="adminHome.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a></div>
    <div class="sidenav-links">
        <?php
        // Main Admin Links - Loop defined in PHP section above
        foreach ($admin_links as $name => $link) {
            $isActive = ($link === $currentPage) ? 'active' : '';
            $icon = ''; // Determine icon based on name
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
</div>

<div class="main">
    <div style="text-align: center;"><h2>Manage Users</h2></div>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?><div class='alert alert-danger' role='alert'><?= nl2br(htmlspecialchars($dbError)) ?></div><?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php // Show form-specific error only when adding if it happened during add
              if (!empty($formError) && !$editing): ?>
            <div class='alert alert-warning alert-dismissible fade show' role='alert'><?= htmlspecialchars($formError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>
        <?php endif; ?>
    </div>

    <?php // --- Logic for Collapse ---
        // Show form if editing, or if adding and there was an error during add
        $formCollapseClass = ($editing || (!empty($formError) && !$editing)) ? 'show' : '';
        $showAddButton = !$editing && empty($formError); // Show Add button only if not editing and no error from previous add attempt
    ?>

    <?php if ($showAddButton): ?>
        <div class="mb-3 text-start">
            <button class="btn btn-success" type="button" data-bs-toggle="collapse" data-bs-target="#addEditUserForm" aria-expanded="false" aria-controls="addEditUserForm">
                <i class="bi bi-plus-circle-fill"></i> Add New User
            </button>
        </div>
    <?php endif; ?>

    <div class="collapse <?= $formCollapseClass ?> mb-4" id="addEditUserForm">
        <div class="card">
            <div class="card-header <?= $editing ? 'bg-warning text-dark' : 'bg-success text-white' ?>">
                <i class="bi <?= $editing ? 'bi-person-fill-gear' : 'bi-person-plus-fill' ?>"></i>
                <?= $editing ? 'Edit User Details (ID: ' . htmlspecialchars($editUser['User_ID'] ?? '') . ')' : 'Add New User Details' ?>
                 <?= $editing ? '<br><small class="fst-italic">Note: Address shown is representational. Manage addresses separately using the "Addresses" button in the table.</small>' : '' ?>
            </div>
            <div class="card-body">
                <?php // Show form-specific error here ONLY if editing
                if (!empty($formError) && $editing): ?>
                    <div class='alert alert-warning' role='alert'><?= htmlspecialchars($formError) ?></div>
                <?php endif; ?>

                <form method="post" action="adminUser.php" class="row g-3">
                    <input type="hidden" name="User_ID" value="<?= htmlspecialchars($editUser['User_ID'] ?? '') ?>">

                    <h6 class="form-section-title col-12">User Information</h6>
                    <div class="col-md-4">
                        <label for="firstName" class="form-label">First Name</label>
                        <input type="text" id="firstName" name="First_name" class="form-control" required maxlength="50" value="<?= htmlspecialchars($editUser['First_name'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label for="lastName" class="form-label">Last Name</label>
                        <input type="text" id="lastName" name="Last_name" class="form-control" required maxlength="50" value="<?= htmlspecialchars($editUser['Last_name'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label for="dob" class="form-label">Date of Birth</label>
                        <input type="date" id="dob" name="Date_of_birth" class="form-control" value="<?= htmlspecialchars($editUser['Date_of_birth'] ?? '') ?>">
                    </div>

                    <h6 class="form-section-title col-12">Account Details</h6>
                    <div class="col-md-4">
                        <label for="username" class="form-label">Username</label>
                        <input type="text" id="username" name="Username" class="form-control" required maxlength="50" value="<?= htmlspecialchars($editUser['Username'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" id="email" name="Email" class="form-control" required maxlength="100" value="<?= htmlspecialchars($editUser['Email'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label for="password" class="form-label">Password</label>
                        <input type="password" id="password" name="Password" class="form-control"
                               placeholder="<?= $editing ? 'Leave blank to keep current' : 'Required' ?>"
                               <?= !$editing ? 'required' : '' ?> minlength="6">
                        <div class="form-text"><?= $editing ? 'Enter new password to change (min 6 chars).' : 'Minimum 6 characters.' ?></div>
                    </div>
                     <div class="col-md-4">
                        <label for="contact" class="form-label">Contact Number</label>
                        <input type="tel" id="contact" name="Contact_number" class="form-control" maxlength="20" value="<?= htmlspecialchars($editUser['Contact_number'] ?? '') ?>">
                    </div>


                    <h6 class="form-section-title col-12">Address (<?= $editing ? 'Representative - Not saved on update' : 'Enter initial address if desired' ?>)</h6>
                     <div class="col-12">
                        <label for="street" class="form-label">Street Address</label>
                        <input type="text" id="street" name="Street_Address" class="form-control" maxlength="255" value="<?= htmlspecialchars($editUser['Street_Address'] ?? '') ?>" <?= $editing ? 'readonly' : '' ?>>
                         <?php if ($editing): ?><div class="form-text fst-italic">Address is read-only in this form during update. Use the "Addresses" button in the table to manage.</div><?php endif; ?>
                    </div>
                    <div class="col-md-4">
                        <label for="barangay" class="form-label">Barangay</label>
                        <input type="text" id="barangay" name="Barangay" class="form-control" maxlength="100" value="<?= htmlspecialchars($editUser['Barangay'] ?? '') ?>" <?= $editing ? 'readonly' : '' ?>>
                    </div>
                    <div class="col-md-4">
                        <label for="city" class="form-label">City / Municipality</label>
                        <input type="text" id="city" name="City" class="form-control" maxlength="100" value="<?= htmlspecialchars($editUser['City'] ?? '') ?>" <?= $editing ? 'readonly' : '' ?>>
                    </div>
                    <div class="col-md-4">
                        <label for="province" class="form-label">Province</label>
                        <input type="text" id="province" name="Province" class="form-control" maxlength="100" value="<?= htmlspecialchars($editUser['Province'] ?? '') ?>" <?= $editing ? 'readonly' : '' ?>>
                    </div>
                    <div class="col-md-4">
                        <label for="zip" class="form-label">Zip Code</label>
                        <input type="text" id="zip" name="Zip_code" class="form-control" maxlength="10" value="<?= htmlspecialchars($editUser['Zip_code'] ?? '') ?>" <?= $editing ? 'readonly' : '' ?>>
                    </div>

                    <div class="col-12 text-end mt-3">
                        <?php if ($editing): ?>
                            <a href="adminUser.php" class="btn btn-outline-secondary me-2">Cancel Edit</a>
                        <?php else: ?>
                             <button type="button" class="btn btn-outline-secondary me-2" data-bs-toggle="collapse" data-bs-target="#addEditUserForm" aria-expanded="true" aria-controls="addEditUserForm">Cancel Add</button>
                        <?php endif; ?>
                        <button type="submit" class="btn <?= $editing ? 'btn-primary' : 'btn-success' ?>">
                            <i class="bi <?= $editing ? 'bi-check-lg' : 'bi-plus-lg' ?>"></i> <?= $editing ? 'Update User Details' : 'Add User' ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="table-container">
        <h4 class="mb-3">Existing Users</h4>
        <p class="text-muted small fst-italic">Note: Address column shows one representative address if available. Use the <i class="bi bi-geo-alt-fill"></i> Addresses button to manage all addresses for a user.</p>
        <div class="table-responsive">
            <table id="userTable" class="table table-striped table-bordered" style="width:100%;">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Full Name</th>
                        <th>Email</th>
                        <th>Username</th>
                        <th>Contact</th>
                        <th>DOB</th>
                        <th>Address (Representative)</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($users)): ?>
                        <?php foreach ($users as $user): ?>
                            <tr>
                                <td><?= htmlspecialchars($user['User_ID']) ?></td>
                                <td><?= htmlspecialchars($user['First_name'] . " " . $user['Last_name']) ?></td>
                                <td><?= htmlspecialchars($user['Email']) ?></td>
                                <td><?= htmlspecialchars($user['Username']) ?></td>
                                <td><?= htmlspecialchars($user['Contact_number'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($user['Date_of_birth'] ?? 'N/A') ?></td>
                                <td>
                                    <?php
                                        // Combine address parts only if they exist (Representative Address)
                                        $addressParts = array_filter([
                                            $user['Street_Address'] ?? null,
                                            $user['Barangay'] ?? null,
                                            $user['City'] ?? null,
                                            $user['Province'] ?? null,
                                            $user['Zip_code'] ?? null
                                        ]);
                                        echo !empty($addressParts) ? htmlspecialchars(implode(", ", $addressParts)) : "<span class='text-muted'>No Address</span>";
                                    ?>
                                </td>
                                <td>
                                    <a href="?edit_id=<?= htmlspecialchars($user['User_ID']) ?>#addEditUserForm" class="btn btn-warning btn-sm mb-1" title="Edit User Details">
                                        <i class="bi bi-pencil-fill"></i> Edit
                                    </a>
                                    <a href="?delete_id=<?= htmlspecialchars($user['User_ID']) ?>" class="btn btn-danger btn-sm mb-1"
                                       onclick="return confirm('Delete user \'<?= htmlspecialchars(addslashes($user['Username']), ENT_QUOTES) ?>\' (ID: <?= $user['User_ID'] ?>) AND ALL associated data (addresses, carts, etc)? This cannot be undone.')"
                                       title="Delete User">
                                        <i class="bi bi-trash-fill"></i> Delete
                                    </a>
                                    <a href="manageAddresses.php?user_id=<?= htmlspecialchars($user['User_ID']) ?>" class="btn btn-info btn-sm mb-1" title="Manage Addresses">
                                        <i class="bi bi-geo-alt-fill"></i> Addresses
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php elseif (empty($dbError)): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted" style="font-style: italic;">
                                No users found. Add one using the button above.
                            </td>
                        </tr>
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
        $('#userTable').DataTable({
            "pageLength": 10,
            "order": [[1, 'asc']], // Sort by Full Name
            "columnDefs": [
                { "orderable": false, "targets": -1 } // Disable sorting on Actions column
             ],
            "language": { "search": "Filter users:" }
        });

        // Auto-hide flash messages
        setTimeout(function() { $('#messageArea .alert').fadeOut('slow'); }, 5000); // Increased duration slightly

         // If URL has #addEditUserForm, ensure the collapse is shown and scroll to it
         if(window.location.hash === '#addEditUserForm') {
             var collapseElement = document.getElementById('addEditUserForm');
             if (collapseElement && !collapseElement.classList.contains('show')) {
                 var bsCollapse = new bootstrap.Collapse(collapseElement, {
                     toggle: true // Ensure it toggles to 'show' state
                 });
             }
             // Smooth scroll to the form after a short delay to allow collapse animation
             setTimeout(function() {
                 $('html, body').animate({
                    scrollTop: $("#addEditUserForm").offset().top - 70 // Adjust offset for fixed header
                }, 500);
             }, 150); // Small delay
         }

         // Handle cancel button for add form to ensure button reappears cleanly
         $('button[data-bs-target="#addEditUserForm"]').on('click', function(e) {
             // Check if the button clicked is the one that hides the form ('Cancel Add')
             var buttonText = $(this).text().trim();
             if (buttonText.includes('Cancel Add')) {
                 // Use Bootstrap's collapse method to hide
                 var collapseElement = document.getElementById('addEditUserForm');
                 var bsCollapse = bootstrap.Collapse.getInstance(collapseElement);
                 if (bsCollapse) {
                     bsCollapse.hide();
                 }
                 // Instead of redirecting, just ensure the Add button is visible if needed
                 // This logic depends on your showAddButton PHP variable state, might need refinement
                 // For simplicity, a redirect is often easier:
                 // window.location.href = 'adminUser.php';
             }
         });
    });
</script>

</body>
</html>
<?php
// Close connection if opened
if ($pdo) { $pdo = null; }
?>