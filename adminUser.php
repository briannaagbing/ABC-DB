<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL); // Uncomment during development
// ini_set('display_errors', 1); // Uncomment during development
// ***************************************************************

session_start();

// 1. Check Admin Authentication
if (!isset($_SESSION['admin_id'])) {
    header("Location: signIn.php"); // Adjust to your admin login page filename
    exit();
}

// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root"; // Use a dedicated user with specific privileges in production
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
    error_log("Database Connection failed: " . $e->getMessage()); // Log the actual error
    $dbError = "Database connection failed. Please try again later."; // User-friendly message
    // Allow page load but show error, maybe prevent actions if severe
}

// Initialize variables
$editing = false;
// Initialize with Address_ID as well, although not directly used for saving in this form anymore
$editUser = [ 'User_ID' => null, 'First_name' => '', 'Last_name' => '', 'Email' => '', 'Username' => '', 'Contact_number' => '', 'Date_of_birth' => '', 'Address_ID' => null, 'Street_Address' => '', 'Barangay' => '', 'City' => '', 'Province' => '', 'Zip_code' => '' ];
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);
$formError = '';
$users = []; // Initialize users array

// --- Define Admin Links & Current Page Info ---
// *** UPDATED: Consistent links including PO and Suppliers ***
$admin_links = [
    "Dashboard" => "adminHome.php",
    "Users" => "adminUser.php",
    "Products" => "adminProduct.php",
    "Orders" => "adminOrders.php",
    "Purchasing" => "adminPurchaseOrder.php", // Added
    "Suppliers" => "adminSuppliers.php",         // Added
    "Messages" => "adminMessages.php",
    "Reports" => "adminReports.php"
];
$currentPage = basename($_SERVER['PHP_SELF']); // Should evaluate to "adminUser.php"
$admin_username = htmlspecialchars($_SESSION['admin_username'] ?? 'Admin', ENT_QUOTES, 'UTF-8');


// ==============================================
// --- PROCESS ACTIONS (Delete, Create, Update) ---
// ==============================================
// Proceed only if DB connection was successful
if ($pdo && !$dbError) {

    // --- 1) Handle Delete ---
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['delete_id'])) {
        $delete_id = filter_input(INPUT_GET, 'delete_id', FILTER_VALIDATE_INT);
        if ($delete_id) {
            // Prevent deleting own admin account if admins are in UserTable (add check if needed)
            // if ($delete_id === $_SESSION['admin_user_table_id']) {
            //     $_SESSION['flash_error'] = "You cannot delete your own account.";
            //     header("Location: adminUser.php"); exit();
            // }

            try {
                // Fetch user details before deleting for logging
                $stmtFetch = $pdo->prepare("SELECT Username FROM UserTable WHERE User_ID = ?");
                $stmtFetch->execute([$delete_id]);
                $deletedUsername = $stmtFetch->fetchColumn() ?: "ID: $delete_id"; // Get username or use ID

                $pdo->beginTransaction();

                // Delete associated records first (adjust based on your actual related tables)
                $stmt_address = $pdo->prepare("DELETE FROM AddressTable WHERE User_ID = :user_id");
                $stmt_address->execute([':user_id' => $delete_id]);
                $stmt_cart = $pdo->prepare("DELETE FROM CartTable WHERE User_ID = :user_id");
                $stmt_cart->execute([':user_id' => $delete_id]);
                $stmt_messages = $pdo->prepare("DELETE FROM ContactMessages WHERE UserID = :user_id");
                $stmt_messages->execute([':user_id' => $delete_id]);
                // Consider Orders - deleting users with orders might violate constraints or business rules
                // Add similar deletes for OrderItems, Wishlist, etc. if they exist and should be cascaded

                // Finally, delete the user
                $stmt_user = $pdo->prepare("DELETE FROM UserTable WHERE User_ID = :user_id");
                $stmt_user->execute([':user_id' => $delete_id]);
                $rowCount = $stmt_user->rowCount(); // Check if delete was successful

                if ($rowCount > 0) {
                    // Log the activity BEFORE committing
                    $logDesc = "Admin deleted user '" . htmlspecialchars($deletedUsername) . "' (ID: $delete_id)";
                    $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (AdminID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'User Deleted', ?, 'User', ?)");
                    // Use actual AdminID from session if available, otherwise use a placeholder
                    $adminIdForLog = $_SESSION['admin_id'] ?? 0; // Example placeholder
                    $logStmt->execute([$adminIdForLog, $delete_id, $logDesc]);

                    $pdo->commit();
                    $_SESSION['flash_message'] = "User ($deletedUsername) deleted successfully.";
                } else {
                     // User might have been deleted already between page load and click
                    $pdo->rollBack();
                    $_SESSION['flash_error'] = "User (ID: $delete_id) could not be found or deleted.";
                }

            } catch (PDOException $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log("Error deleting user ID $delete_id: " . $e->getMessage());
                // Check for specific foreign key constraint errors (like from Orders)
                if ($e->getCode() == '23000') {
                    $_SESSION['flash_error'] = "Cannot delete user (ID: $delete_id). They may have existing Orders or other important associated records.";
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
        header("Location: adminUser.php"); exit(); // Redirect after action
    }

    // --- 2) Handle Create & Update (POST request) ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Retrieve User_ID for potential update
        $userId = filter_input(INPUT_POST, 'User_ID', FILTER_VALIDATE_INT) ?: null;

        // Sanitize and retrieve other form data
        $firstName = trim(filter_input(INPUT_POST, 'First_name', FILTER_SANITIZE_STRING));
        $lastName = trim(filter_input(INPUT_POST, 'Last_name', FILTER_SANITIZE_STRING));
        $email = trim(filter_input(INPUT_POST, 'Email', FILTER_SANITIZE_EMAIL));
        $username_post = trim(filter_input(INPUT_POST, 'Username', FILTER_SANITIZE_STRING));
        $password_post = $_POST['Password'] ?? ''; // Don't trim passwords directly
        // Basic sanitation for contact number, allows digits, +, -, space, ()
        $contactNumber = preg_replace('/[^0-9+\-\s()]/', '', $_POST['Contact_number'] ?? '');
        $dob = trim($_POST['Date_of_birth'] ?? '');
        // Address fields from form (only used for INSERT)
        $street = trim(filter_input(INPUT_POST, 'Street_Address', FILTER_SANITIZE_STRING));
        $barangay = trim(filter_input(INPUT_POST, 'Barangay', FILTER_SANITIZE_STRING));
        $city = trim(filter_input(INPUT_POST, 'City', FILTER_SANITIZE_STRING));
        $province = trim(filter_input(INPUT_POST, 'Province', FILTER_SANITIZE_STRING));
        $zip = trim(filter_input(INPUT_POST, 'Zip_code', FILTER_SANITIZE_STRING));
        $formError = '';

        // --- Validation ---
        if (empty($firstName)) $formError = 'First Name is required.';
        elseif (empty($lastName)) $formError = 'Last Name is required.';
        elseif (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) $formError = 'Valid Email is required.';
        elseif (empty($username_post)) $formError = 'Username is required.';
        // Password required only when ADDING ($userId is null)
        elseif (!$userId && empty($password_post)) $formError = 'Password is required when adding a new user.';
        elseif (!empty($password_post) && strlen($password_post) < 6) $formError = 'Password must be at least 6 characters long.';
        // Allow empty DOB, but validate format if provided
        elseif (!empty($dob)) {
             $d = DateTime::createFromFormat('Y-m-d', $dob);
             if (!$d || $d->format('Y-m-d') !== $dob) {
                $formError = 'Invalid Date of Birth format (use YYYY-MM-DD).';
             }
        }
        // Add more validation if needed

        // --- Process if Validation Passed ---
        if (empty($formError)) {
            try {
                $pdo->beginTransaction();
                $passwordHash = null;
                $logAction = '';
                $logDescription = '';
                $currentUserId = $userId; // Use existing ID if updating

                // Hash password if a new one was provided
                if (!empty($password_post)) {
                    $passwordHash = password_hash($password_post, PASSWORD_DEFAULT);
                    if ($passwordHash === false) {
                        throw new Exception("Password hashing failed unexpectedly.");
                    }
                }

                // --- USER TABLE LOGIC (Update OR Insert) ---
                if ($currentUserId) { // --- UPDATE EXISTING USER ---
                    $userFields = [
                        ':first_name' => $firstName, ':last_name' => $lastName, ':email' => $email,
                        ':username' => $username_post, ':contact' => $contactNumber ?: null,
                        ':dob' => $dob ?: null, ':user_id' => $currentUserId
                    ];
                    $sqlUser = "UPDATE UserTable SET First_name = :first_name, Last_name = :last_name, Email = :email, Username = :username, Contact_number = :contact, Date_of_birth = :dob";
                    if ($passwordHash !== null) { $sqlUser .= ", Password = :password"; $userFields[':password'] = $passwordHash; }
                    $sqlUser .= " WHERE User_ID = :user_id";
                    $stmtUser = $pdo->prepare($sqlUser); $stmtUser->execute($userFields);
                    $logAction = "User Updated"; $logDescription = "Admin updated user details for '" . htmlspecialchars($username_post) . "' (ID: $currentUserId)";
                    $_SESSION['flash_message'] = "User (ID: $currentUserId) details updated successfully.";

                } else { // --- INSERT NEW USER ---
                    if ($passwordHash === null) { throw new Exception("Password is required for new user creation."); }
                    $userFields = [
                        ':first_name' => $firstName, ':last_name' => $lastName, ':email' => $email,
                        ':username' => $username_post, ':password' => $passwordHash,
                        ':contact' => $contactNumber ?: null, ':dob' => $dob ?: null
                    ];
                    $sqlUser = "INSERT INTO UserTable (First_name, Last_name, Email, Username, Password, Contact_number, Date_of_birth) VALUES (:first_name, :last_name, :email, :username, :password, :contact, :dob)";
                    $stmtUser = $pdo->prepare($sqlUser); $stmtUser->execute($userFields);
                    $currentUserId = $pdo->lastInsertId();

                    // --- ADDRESS HANDLING: INSERT ONLY FOR NEW USER (if provided) ---
                    if (!empty($street) || !empty($barangay) || !empty($city) || !empty($province) || !empty($zip)) {
                        if (empty($street) || empty($barangay) || empty($city) || empty($province) || empty($zip)) {
                             error_log("Partial address provided for new user ID $currentUserId, skipping address insert.");
                             $logDescription = "Admin created user '" . htmlspecialchars($username_post) . "' (ID: $currentUserId) - partial address ignored.";
                        } else {
                             $sqlAddress = "INSERT INTO AddressTable (User_ID, Street_Address, Barangay, City, Province, Zip_code) VALUES (:user_id, :street, :barangay, :city, :province, :zip)";
                             $stmtAddress = $pdo->prepare($sqlAddress);
                             $stmtAddress->execute([':user_id' => $currentUserId, ':street' => $street, ':barangay' => $barangay, ':city' => $city, ':province' => $province, ':zip' => $zip]);
                             $logDescription = "Admin created user '" . htmlspecialchars($username_post) . "' (ID: $currentUserId) with initial address.";
                        }
                    } else { $logDescription = "Admin created user '" . htmlspecialchars($username_post) . "' (ID: $currentUserId) without an initial address."; }
                    $logAction = "User Created"; $_SESSION['flash_message'] = "User '$firstName $lastName' added successfully (ID: $currentUserId).";
                } // End if/else for UPDATE vs INSERT User

                // --- Log Admin Activity ---
                if ($logAction && $currentUserId) {
                    $stmtExists = $pdo->query("SHOW TABLES LIKE 'AdminActivityLog'");
                    if ($stmtExists->rowCount() > 0) {
                        $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (AdminID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, ?, ?, ?, ?)");
                        $adminIdForLog = $_SESSION['admin_id'] ?? 0;
                        $logStmt->execute([$adminIdForLog, $logAction, $currentUserId, 'User', $logDescription]);
                    } else { error_log("AdminActivityLog table not found. Skipping log entry."); }
                }

                $pdo->commit(); header('Location: adminUser.php'); exit();

            } catch (Exception $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log("Create/Update User Error: " . $e->getMessage() . " in " . $e->getFile() . " on line " . $e->getLine());
                if ($e instanceof PDOException && $e->getCode() == '23000') {
                     $errorMessage = $e->getMessage();
                     if (stripos($errorMessage, 'UserTable.Email') !== false) { $formError = 'Error: Email address already exists.'; }
                     elseif (stripos($errorMessage, 'UserTable.Username') !== false) { $formError = 'Error: Username already exists.'; }
                     elseif (stripos($errorMessage, 'UserTable.Contact_number') !== false) { $formError = 'Error: Contact number already exists.'; }
                     else { $formError = 'Error: A unique value constraint was violated.'; }
                } else { $formError = "An error occurred while saving user data. Please try again."; }
                $editUser = $_POST; $editUser['User_ID'] = $userId; $editUser['Password'] = ''; $editing = !empty($userId);
            }
        } else { $editUser = $_POST; $editUser['User_ID'] = $userId; $editUser['Password'] = ''; $editing = !empty($userId); }
    } // End POST handling

    // --- 3) Handle Edit Request (GET) ---
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['edit_id'])) {
        $edit_id = filter_input(INPUT_GET, 'edit_id', FILTER_VALIDATE_INT);
        if ($edit_id) {
            try {
                $sql = "SELECT u.*, a.Address_ID, a.Street_Address, a.Barangay, a.City, a.Province, a.Zip_code FROM UserTable u LEFT JOIN AddressTable a ON u.User_ID = a.User_ID AND a.Address_ID = (SELECT MIN(a_inner.Address_ID) FROM AddressTable a_inner WHERE a_inner.User_ID = u.User_ID) WHERE u.User_ID = ?";
                $stmt = $pdo->prepare($sql); $stmt->execute([$edit_id]); $fetchedUser = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($fetchedUser) {
                    $editing = true; $editUser = $fetchedUser;
                    $editUser['Street_Address'] = $editUser['Street_Address'] ?? ''; $editUser['Barangay'] = $editUser['Barangay'] ?? ''; $editUser['City'] = $editUser['City'] ?? ''; $editUser['Province'] = $editUser['Province'] ?? ''; $editUser['Zip_code'] = $editUser['Zip_code'] ?? ''; $editUser['Password'] = '';
                } else { $_SESSION['flash_error'] = "User with ID $edit_id not found."; }
            } catch (PDOException $e) { error_log("Error fetching user for edit (ID: $edit_id): " . $e->getMessage()); $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching user for edit."; $editing = false; }
        } else { $_SESSION['flash_error'] = "Invalid User ID specified for editing."; }
    } // End GET Edit handling

    // --- 4) Fetch Data for Display Table ---
    try {
         $sqlUsers = "SELECT u.User_ID, u.First_name, u.Last_name, u.Email, u.Username, u.Contact_number, u.Date_of_birth, a.Street_Address, a.Barangay, a.City, a.Province, a.Zip_code FROM UserTable u LEFT JOIN AddressTable a ON u.User_ID = a.User_ID AND a.Address_ID = (SELECT MIN(a_inner.Address_ID) FROM AddressTable a_inner WHERE a_inner.User_ID = u.User_ID) ORDER BY u.Last_name ASC, u.First_name ASC";
         $users = $pdo->query($sqlUsers)->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { error_log("Error fetching user data for table: " . $e->getMessage()); $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching user data."; $users = []; }

} // End of check for $pdo && !$dbError
else { // No DB connection or connection failed earlier
    $users = [];
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= ($editing ? 'Edit User' : (isset($showAddButton) && $showAddButton ? 'Manage Users' : 'Add User')) ?> - Admin ABC|DB</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link href="https://cdn.datatables.net/2.0.7/css/dataTables.bootstrap5.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        /* --- Base Admin Layout Styles (Consistent) --- */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        html { box-sizing: border-box; }
        *, *:before, *:after { box-sizing: inherit; }
        body { display: flex; flex-direction: column; min-height: 100vh; padding-top: 60px; }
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
        .table-container { margin-top: 30px; background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); overflow-x: auto; }
        .table th, .table td { vertical-align: middle; font-size: 0.95em; white-space: nowrap; }
        .table thead th { background-color: #343a40; color: #fff; }
        .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; margin-right: 5px; margin-bottom: 5px; }
        .alert { margin-bottom: 20px; }
        .form-section-title { margin-top: 1.5rem; margin-bottom: 0.5rem; font-weight: bold; color: #555; border-bottom: 1px solid #eee; padding-bottom: 5px; }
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
        }
        @media (max-width: 480px) { .main h2 { font-size: 1.4em; } .table th, .table td { font-size: 0.85em; } }
    </style>
</head>
<body>

<header>
    <div class="header-left">ABC|DB Admin - Users</div> <div class="header-right"><span>Logged in as: <?php echo $admin_username; ?></span></div>
</header>

<div class="sidenav">
    <div class="logo-container"><a href="adminHome.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a></div>
    <div class="sidenav-links">
        <?php
        // --- UPDATED Sidenav Loop ---
        if (isset($admin_links) && is_array($admin_links)) {
            foreach ($admin_links as $name => $link) {
                $linkFile = basename($link); // Get the filename part of the link
                $isActive = ($linkFile === $currentPage) ? 'active' : '';

                $icon = ''; // Determine icon based on name
                if ($name === 'Dashboard') $icon = '<i class="bi bi-grid-1x2-fill"></i> ';
                if ($name === 'Users') $icon = '<i class="bi bi-people-fill"></i> ';
                if ($name === 'Products') $icon = '<i class="bi bi-box-seam-fill"></i> ';
                if ($name === 'Purchasing') $icon = '<i class="bi bi-receipt"></i> '; // Added
                if ($name === 'Suppliers') $icon = '<i class="bi bi-truck"></i> ';         // Added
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

<div class="main"> <div style="text-align: center;"><h2>Manage Users</h2></div>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?><div class='alert alert-danger fw-bold' role='alert'><?= nl2br(htmlspecialchars($dbError)) ?></div><?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php // Show form-specific error only if adding/editing failed
              if (!empty($formError) && !$editing): ?>
            <div class='alert alert-warning alert-dismissible fade show' role='alert'><?= htmlspecialchars($formError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>
        <?php endif; ?>
    </div>

    <?php // --- Logic for Add Button / Form Collapse ---
        $formCollapseClass = ($editing || (!empty($formError) && !$editing)) ? 'show' : '';
        $showAddButton = !$editing && empty($formError);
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
                <?php // Show form-specific error here ONLY if editing resulted in an error
                if (!empty($formError) && $editing): ?>
                    <div class='alert alert-warning' role='alert'><?= htmlspecialchars($formError) ?></div>
                <?php endif; ?>

                <form method="post" action="adminUser.php" class="row g-3 needs-validation" novalidate>
                    <input type="hidden" name="User_ID" value="<?= htmlspecialchars($editUser['User_ID'] ?? '') ?>">

                    <h6 class="form-section-title col-12">User Information</h6>
                    <div class="col-md-4">
                        <label for="firstName" class="form-label">First Name</label>
                        <input type="text" id="firstName" name="First_name" class="form-control" required maxlength="50" value="<?= htmlspecialchars($editUser['First_name'] ?? '') ?>">
                        <div class="invalid-feedback">Please provide a first name.</div>
                    </div>
                    <div class="col-md-4">
                        <label for="lastName" class="form-label">Last Name</label>
                        <input type="text" id="lastName" name="Last_name" class="form-control" required maxlength="50" value="<?= htmlspecialchars($editUser['Last_name'] ?? '') ?>">
                         <div class="invalid-feedback">Please provide a last name.</div>
                    </div>
                    <div class="col-md-4">
                        <label for="dob" class="form-label">Date of Birth</label>
                        <input type="date" id="dob" name="Date_of_birth" class="form-control" value="<?= htmlspecialchars($editUser['Date_of_birth'] ?? '') ?>">
                        </div>

                    <h6 class="form-section-title col-12">Account Details</h6>
                    <div class="col-md-4">
                        <label for="username" class="form-label">Username</label>
                        <input type="text" id="username" name="Username" class="form-control" required maxlength="50" value="<?= htmlspecialchars($editUser['Username'] ?? '') ?>">
                         <div class="invalid-feedback">Please provide a username.</div>
                    </div>
                    <div class="col-md-4">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" id="email" name="Email" class="form-control" required maxlength="100" value="<?= htmlspecialchars($editUser['Email'] ?? '') ?>">
                         <div class="invalid-feedback">Please provide a valid email address.</div>
                    </div>
                    <div class="col-md-4">
                        <label for="password" class="form-label">Password</label>
                        <input type="password" id="password" name="Password" class="form-control"
                               placeholder="<?= $editing ? 'Leave blank to keep current' : 'Required' ?>"
                               <?= !$editing ? 'required' : '' ?> minlength="6" >
                        <div class="form-text"><?= $editing ? 'Enter new password to change (min 6 chars).' : 'Minimum 6 characters.' ?></div>
                        <div class="invalid-feedback">
                            <?= !$editing ? 'Password is required (min 6 characters).' : 'New password must be at least 6 characters.' ?>
                        </div>
                    </div>
                     <div class="col-md-4">
                        <label for="contact" class="form-label">Contact Number</label>
                        <input type="tel" id="contact" name="Contact_number" class="form-control" maxlength="20" pattern="^[0-9+\-\s()]*$" value="<?= htmlspecialchars($editUser['Contact_number'] ?? '') ?>">
                        <div class="invalid-feedback">Please provide a valid contact number (digits, +, -, space, () allowed).</div>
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
            </div></div></div><div class="card table-container">
         <div class="card-header"><i class="bi bi-table"></i> Existing Users</div>
         <div class="card-body">
            <p class="text-muted small fst-italic">Note: Address column shows one representative address if available. Use the <i class="bi bi-geo-alt-fill"></i> Addresses button to manage all addresses for a user.</p>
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
                                        <a href="adminUser.php?edit_id=<?= htmlspecialchars($user['User_ID']) ?>#addEditUserForm" class="btn btn-warning btn-sm mb-1" title="Edit User Details">
                                            <i class="bi bi-pencil-fill"></i> Edit
                                        </a>
                                        <a href="adminUser.php?delete_id=<?= htmlspecialchars($user['User_ID']) ?>" class="btn btn-danger btn-sm mb-1"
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
                                 <td class="text-center text-muted" style="font-style: italic;">No users found. Add one using the button above.</td>
                                 <td></td><td></td><td></td><td></td><td></td><td></td><td></td>
                             </tr>
                         <?php else: ?>
                             <tr>
                                  <td class="text-center text-danger">Error loading users.</td>
                                  <td></td><td></td><td></td><td></td><td></td><td></td><td></td>
                              </tr>
                        <?php endif; ?>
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
        'use strict' // Enable strict mode

        // Initialize DataTables
        if (document.getElementById('userTable')) {
            try {
                new DataTable('#userTable', {
                    pageLength: 10,
                    order: [[1, 'asc']], // Sort by Full Name
                    columnDefs: [
                        { orderable: false, targets: 7 } // Disable sorting on Actions column
                    ],
                    language: { search: "Filter users:" }
                });
            } catch (e) { console.error("Error initializing DataTable:", e); }
        }


        // Auto-hide Bootstrap alerts
        const alertList = document.querySelectorAll('.alert-dismissible');
        alertList.forEach(function (alert) {
            setTimeout(() => {
                const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
                if (bsAlert) {
                    bsAlert.close();
                }
            }, 5000); // 5 seconds
        });

         // Bootstrap Form Validation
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

         // Scroll to form if editing or if there was a form error
         if (window.location.hash === '#addEditUserForm' || document.querySelector('#addEditUserForm.show')) {
             const formElement = document.getElementById('addEditUserForm');
             if (formElement) {
                setTimeout(() => {
                    formElement.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }, 150); // Slight delay
             }
         }

          // Handle cancel button for add form specifically to hide the form
          const cancelAddButton = document.querySelector('button[data-bs-target="#addEditUserForm"]');
          if(cancelAddButton && cancelAddButton.textContent.includes('Cancel Add')) {
                cancelAddButton.addEventListener('click', function() {
                    const collapseElement = document.getElementById('addEditUserForm');
                    const bsCollapse = bootstrap.Collapse.getInstance(collapseElement);
                    if (bsCollapse) {
                        bsCollapse.hide();
                        // Optional: remove 'was-validated' class if you want to reset validation state
                        const addForm = document.querySelector('#addEditUserForm form.needs-validation');
                        if (addForm) {
                             addForm.classList.remove('was-validated');
                        }
                    }
                    // Show the "Add New User" button again if it was hidden by PHP logic initially
                    const addBtnContainer = document.querySelector('.mb-3.text-start');
                    if (addBtnContainer && window.getComputedStyle(addBtnContainer).display === 'none') {
                       addBtnContainer.style.display = 'block'; // Attempt to show it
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
