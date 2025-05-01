<?php
// Start session at the very beginning
session_start();

// 1. Check Admin Authentication (for page view and actions)
if (!isset($_SESSION['admin_id'])) {
    header("Location: signIn.php");
    exit();
}

// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root"; // Use a dedicated user in production
$password = "";     // Use a strong password in production
$database = "ABC_DB";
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
    // We will display this error in the HTML, but allow the page structure to load
}

// Initialize variables for form and page state
$editing = false;
// Default empty user/address for add form
$editUser = [
    'User_ID' => null, 'First_name' => '', 'Last_name' => '', 'Email' => '', 'Username' => '',
    'Contact_number' => '', 'Date_of_birth' => '',
    'Street_Address' => '', 'Barangay' => '', 'City' => '', 'Province' => '', 'Zip_code' => ''
];
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);
$formError = ''; // For form-specific validation errors


// ==============================================
// --- PROCESS ACTIONS (Delete, Create, Update) ---
// ==============================================

// Proceed only if DB connection was successful
if ($pdo) {

    // --- 1) Handle Delete ---
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['delete_id'])) {
        $delete_id = filter_input(INPUT_GET, 'delete_id', FILTER_VALIDATE_INT);

        if ($delete_id) {
            try {
                $pdo->beginTransaction();
                // Delete from AddressTable first
                $stmt_address = $pdo->prepare("DELETE FROM AddressTable WHERE User_ID = :user_id");
                $stmt_address->execute([':user_id' => $delete_id]);
                // Delete from UserTable
                $stmt_user = $pdo->prepare("DELETE FROM UserTable WHERE User_ID = :user_id");
                $stmt_user->execute([':user_id' => $delete_id]);
                $pdo->commit();
                $_SESSION['flash_message'] = "User (ID: $delete_id) deleted successfully.";

            } catch (PDOException $e) {
                $pdo->rollBack();
                error_log("Error deleting user ID $delete_id: " . $e->getMessage());
                if ($e->getCode() == '23000') {
                    $_SESSION['flash_error'] = "Cannot delete user (ID: $delete_id). They might be linked to other records.";
                 } else {
                    $_SESSION['flash_error'] = "Error deleting user: " . $e->getMessage();
                 }
            }
        } else {
            $_SESSION['flash_error'] = "Invalid User ID for deletion.";
        }
        // Redirect back to clear GET parameter and show flash message
        header("Location: adminUser.php");
        exit();
    }

    // --- 2) Handle Create & Update (POST request) ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Sanitize and retrieve POST data
        $userId = filter_input(INPUT_POST, 'User_ID', FILTER_VALIDATE_INT) ?: null;
        $firstName = trim(filter_input(INPUT_POST, 'First_name', FILTER_SANITIZE_STRING));
        $lastName = trim(filter_input(INPUT_POST, 'Last_name', FILTER_SANITIZE_STRING));
        $email = trim(filter_input(INPUT_POST, 'Email', FILTER_SANITIZE_EMAIL));
        $username_post = trim(filter_input(INPUT_POST, 'Username', FILTER_SANITIZE_STRING));
        $password_post = $_POST['Password'] ?? ''; // Get raw password
        $contactNumber = preg_replace('/[^0-9+\-\s()]/', '', $_POST['Contact_number'] ?? ''); // Basic sanitize
        $dob = trim($_POST['Date_of_birth'] ?? '');

        // Address fields
        $street = trim(filter_input(INPUT_POST, 'Street_Address', FILTER_SANITIZE_STRING));
        $barangay = trim(filter_input(INPUT_POST, 'Barangay', FILTER_SANITIZE_STRING));
        $city = trim(filter_input(INPUT_POST, 'City', FILTER_SANITIZE_STRING));
        $province = trim(filter_input(INPUT_POST, 'Province', FILTER_SANITIZE_STRING));
        $zip = trim(filter_input(INPUT_POST, 'Zip_code', FILTER_SANITIZE_STRING));

        // Basic Server-side Validation
        if (empty($firstName)) $formError = 'First Name is required.';
        elseif (empty($lastName)) $formError = 'Last Name is required.';
        elseif (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) $formError = 'Valid Email is required.';
        elseif (empty($username_post)) $formError = 'Username is required.';
        elseif (!$userId && empty($password_post)) $formError = 'Password is required when adding a new user.';
        elseif (!empty($password_post) && strlen($password_post) < 6) $formError = 'Password must be at least 6 characters long.';
        elseif (!empty($dob) && !DateTime::createFromFormat('Y-m-d', $dob)) $formError = 'Invalid Date of Birth format (use YYYY-MM-DD).';
        // Add more validation if needed

        if (empty($formError)) {
            try {
                $pdo->beginTransaction();

                $passwordHash = null;
                // Hash password ONLY if it's provided (and meets criteria)
                if (!empty($password_post)) {
                    $passwordHash = password_hash($password_post, PASSWORD_DEFAULT);
                     if ($passwordHash === false) throw new Exception("Password hashing failed.");
                }

                // --- Update or Insert UserTable ---
                if ($userId) {
                    // UPDATE
                    $userFields = [
                        ':first_name' => $firstName, ':last_name' => $lastName, ':email' => $email,
                        ':username' => $username_post, ':contact' => $contactNumber ?: null, ':dob' => $dob ?: null, ':user_id' => $userId
                    ];
                    $sqlUser = "UPDATE UserTable SET
                                First_name = :first_name, Last_name = :last_name, Email = :email, Username = :username,
                                Contact_number = :contact, Date_of_birth = :dob";
                    // Only include password in UPDATE if a new one was hashed
                    if ($passwordHash !== null) {
                        $sqlUser .= ", Password_hash = :password";
                        $userFields[':password'] = $passwordHash;
                    }
                    $sqlUser .= " WHERE User_ID = :user_id";
                    $stmtUser = $pdo->prepare($sqlUser);
                    $stmtUser->execute($userFields);
                    $currentUserId = $userId; // User ID doesn't change on update
                    $_SESSION['flash_message'] = "User (ID: $currentUserId) updated successfully.";

                } else {
                    // INSERT
                    // Ensure password hash is not null for insert
                    if ($passwordHash === null) throw new Exception("Password is required for new user.");

                    $userFields = [
                        ':first_name' => $firstName, ':last_name' => $lastName, ':email' => $email,
                        ':username' => $username_post, ':password' => $passwordHash,
                        ':contact' => $contactNumber ?: null, ':dob' => $dob ?: null
                    ];
                     $sqlUser = "INSERT INTO UserTable
                                (First_name, Last_name, Email, Username, Password_hash, Contact_number, Date_of_birth)
                                VALUES (:first_name, :last_name, :email, :username, :password, :contact, :dob)";
                    $stmtUser = $pdo->prepare($sqlUser);
                    $stmtUser->execute($userFields);
                    $currentUserId = $pdo->lastInsertId(); // Get the new user ID
                    $_SESSION['flash_message'] = "User '$firstName $lastName' added successfully (ID: $currentUserId).";
                }

                 // --- Insert or Update AddressTable using ON DUPLICATE KEY UPDATE ---
                 $sqlAddress = "INSERT INTO AddressTable
                               (User_ID, Street_Address, Barangay, City, Province, Zip_code)
                               VALUES (:user_id, :street, :barangay, :city, :province, :zip)
                               ON DUPLICATE KEY UPDATE
                               Street_Address = VALUES(Street_Address), Barangay = VALUES(Barangay),
                               City = VALUES(City), Province = VALUES(Province), Zip_code = VALUES(Zip_code)";
                 $stmtAddress = $pdo->prepare($sqlAddress);
                 $stmtAddress->execute([
                     ':user_id' => $currentUserId, ':street' => $street ?: null, ':barangay' => $barangay ?: null,
                     ':city' => $city ?: null, ':province' => $province ?: null, ':zip' => $zip ?: null
                 ]);

                $pdo->commit(); // Commit transaction

                // Redirect after successful operation
                header('Location: adminUser.php');
                exit;

            } catch (Exception $e) { // Catch generic Exception
                 if ($pdo->inTransaction()) { $pdo->rollBack(); } // Rollback if failed
                 error_log("Create/Update User Error: " . $e->getMessage());
                 if ($e instanceof PDOException && $e->getCode() == '23000') { // Check if it's a PDO duplicate error
                    if (stripos($e->getMessage(), 'email') !== false) $formError = 'Error: Email already exists.';
                    elseif (stripos($e->getMessage(), 'username') !== false) $formError = 'Error: Username already exists.';
                    else $formError = 'Error: Duplicate entry violation.';
                 } else { // Other errors (like hashing failed)
                    $formError = "Error saving user: " . $e->getMessage();
                 }
                 // Store submitted data to re-populate form on error
                 $editUser = $_POST; // Use raw POST data
                 $editUser['User_ID'] = $userId; // Keep User_ID if updating
                 $editing = !empty($userId); // Stay in edit mode if it was an update
            }
        } else {
             // If validation error, store submitted data to re-populate form
             $editUser = $_POST;
             $editUser['User_ID'] = $userId;
             $editing = !empty($userId);
        }
        // No redirect if validation/DB error occurred
    }

    // --- 3) Handle Edit Request (GET to load form) ---
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['edit_id'])) {
        $edit_id = filter_input(INPUT_GET, 'edit_id', FILTER_VALIDATE_INT);
        if ($edit_id) {
            $stmt = $pdo->prepare("
                SELECT u.User_ID, u.First_name, u.Last_name, u.Email, u.Username, u.Contact_number, u.Date_of_birth,
                       a.Street_Address, a.Barangay, a.City, a.Province, a.Zip_code
                FROM UserTable u
                LEFT JOIN AddressTable a ON u.User_ID = a.User_ID
                WHERE u.User_ID = ?
            ");
            $stmt->execute([$edit_id]);
            $fetchedUser = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($fetchedUser) {
                 $editing = true;
                 $editUser = $fetchedUser; // Load data into $editUser
                 // Don't load password hash into form variable
            } else {
                 $_SESSION['flash_error'] = "User with ID $edit_id not found.";
                 // Redirecting might be confusing, better to show empty form with error
                 // header('Location: adminUser.php'); exit;
            }
        }
    }

    // --- 4) Fetch Data for Display Table ---
    // Fetch all users for the table (always needed for display)
    $users = $pdo->query("
        SELECT
            u.User_ID, u.First_name, u.Last_name, u.Email, u.Username, u.Contact_number, u.Date_of_birth,
            a.Street_Address, a.Barangay, a.City, a.Province, a.Zip_code
        FROM UserTable u
        LEFT JOIN AddressTable a ON u.User_ID = a.User_ID
        ORDER BY u.Last_name ASC, u.First_name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

} // End of if($pdo) block - DB connection check

// Prepare admin username for header
$admin_username = htmlspecialchars($_SESSION['admin_username'] ?? 'Admin', ENT_QUOTES, 'UTF-8');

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
        /* --- Base Admin Layout Styles --- */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        body { display: flex; flex-direction: column; min-height: 100vh; }
        header { background-color: #2e2e2e; color: white; padding: 15px 20px; position: sticky; top: 0; width: 100%; z-index: 1000; display: flex; justify-content: space-between; align-items: center; box-sizing: border-box; }
        .header-left { font-weight: bold; font-size: 1.2em; }
        .header-right { display: flex; align-items: center; gap: 15px; }
        .sidenav { position: fixed; top: 0; left: 0; height: 100%; width: 180px; background-color: #2e2e2e; padding-top: 20px; overflow-y: auto; overflow-x: hidden; z-index: 1999; border-right: 1px solid #444; }
        .sidenav .logo-container { padding: 10px 15px 20px 15px; text-align: center; }
        .sidenav .logo { max-width: 80%; height: auto; }
        .sidenav a { padding: 12px 15px; text-decoration: none; font-size: 16px; color: white; display: block; transition: background-color 0.2s ease, transform 0.2s ease; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .sidenav a i { margin-right: 8px; }
        .sidenav a:hover { background-color: rgba(255, 255, 255, 0.14); transform: translateX(5px); }
        .sidenav a.active { background-color: rgba(255, 255, 255, 0.2); font-weight: bold; }
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; width: 100%; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; }
        .main { margin-left: 180px; padding: 30px 20px 60px 20px; box-sizing: border-box; flex: 1; margin-top: 60px; }
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; }
        /* --- Specific Styles --- */
        .card-header { font-weight: bold; }
        .table-container { margin-top: 30px; background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .dataTables_wrapper .dataTables_paginate .paginate_button { padding: 0.3em 0.8em; }
        .dataTables_wrapper .dataTables_filter input { margin-left: 0.5em; border-radius: 4px; padding: 0.3rem 0.5rem; border: 1px solid #ccc; }
        .table th, .table td { vertical-align: middle; font-size: 0.95em; }
        .table thead th { background-color: #343a40; color: #fff; }
        .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; margin-right: 5px; }
        .alert { margin-bottom: 20px; }
        .form-section-title { margin-top: 1.5rem; margin-bottom: 0.5rem; font-weight: bold; color: #555; border-bottom: 1px solid #eee; padding-bottom: 5px; }
        /* --- Responsive Styles --- */
         @media (max-width: 768px) {
             .sidenav { width: 100%; height: auto; position: static; border-right: none; border-bottom: 1px solid #444; display: flex; overflow-x: auto; padding-top: 0; z-index: 998; }
             .sidenav .logo-container { display: none; }
             .sidenav a { padding: 10px 12px; white-space: nowrap; border-right: 1px solid #444; }
             .sidenav a:last-child { border-right: none; }
             .sidenav a:hover { transform: none; }
             .main { margin-left: 0; padding: 20px 15px 40px 15px; margin-top: 0; }
             header { padding: 10px 15px; position: static; }
             .main h2 { font-size: 1.6em; }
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
    <div class="header-right"><span>Logged in as: <?php echo $admin_username; ?></span></div>
</header>

<div class="sidenav">
    <div class="logo-container"><a href="adminHome.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a></div>
    <?php
    $admin_links = [
        "Dashboard" => "adminHome.php", "Users" => "adminUser.php", "Products" => "adminProduct.php", 
        "Orders" => "adminOrders.php", "Reports" => "adminReports.php",
        "Logout" => "adminLogout.php"
    ];
    $currentPage = basename($_SERVER['PHP_SELF']);
    foreach ($admin_links as $name => $link) {
        $isActive = ($link === $currentPage) ? 'active' : '';
        $icon = '';
        if ($name === 'Dashboard') $icon = '<i class="bi bi-grid-1x2-fill"></i> ';
        if ($name === 'Users') $icon = '<i class="bi bi-people-fill"></i> ';
        if ($name === 'Products') $icon = '<i class="bi bi-box-seam-fill"></i> ';
        if ($name === 'Orders') $icon = '<i class="bi bi-clipboard-check-fill"></i> ';
        if ($name === 'Reports') $icon = '<i class="bi bi-file-earmark-bar-graph-fill"></i> ';
        if ($name === 'Logout') $icon = '<i class="bi bi-box-arrow-right"></i> ';
        echo "<a href='$link' class='$isActive' title='$name'>$icon$name</a>";
    }
    ?>
</div>

<div class="main">
    <div style="text-align: center;"><h2>Manage Users</h2></div>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?><div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError) ?></div><?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($formError) && !$editing): /* Only show form error if adding failed, edit shows below */ ?>
            <div class='alert alert-warning alert-dismissible fade show' role='alert'><?= htmlspecialchars($formError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>
        <?php endif; ?>
    </div>

    <?php // --- Logic for Collapse ---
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
                 <i class="bi <?= $editing ? 'bi-person-fill-gear' : 'bi-person-plus-fill' ?>"></i> <?= $editing ? 'Edit User (ID: ' . htmlspecialchars($editUser['User_ID'] ?? '') . ')' : 'Add New User Details' ?>
            </div>
            <div class="card-body">
                 <?php if (!empty($formError) && $editing): /* Show form error inside card when editing */ ?>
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
                        <input type="password" id="password" name="Password" class="form-control" placeholder="<?= $editing ? 'Leave blank to keep current' : 'Required' ?>" <?= !$editing ? 'required' : '' ?> minlength="6">
                        <div class="form-text"><?= $editing ? 'Enter new password to change (min 6 chars).' : 'Minimum 6 characters.' ?></div>
                    </div>
                    <div class="col-md-4">
                        <label for="contact" class="form-label">Contact Number</label>
                        <input type="tel" id="contact" name="Contact_number" class="form-control" maxlength="20" value="<?= htmlspecialchars($editUser['Contact_number'] ?? '') ?>">
                    </div>

                    <h6 class="form-section-title col-12">Address</h6>
                    <div class="col-12">
                         <label for="street" class="form-label">Street Address</label>
                         <input type="text" id="street" name="Street_Address" class="form-control" maxlength="255" value="<?= htmlspecialchars($editUser['Street_Address'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                         <label for="barangay" class="form-label">Barangay</label>
                         <input type="text" id="barangay" name="Barangay" class="form-control" maxlength="100" value="<?= htmlspecialchars($editUser['Barangay'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                         <label for="city" class="form-label">City / Municipality</label>
                         <input type="text" id="city" name="City" class="form-control" maxlength="100" value="<?= htmlspecialchars($editUser['City'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                         <label for="province" class="form-label">Province</label>
                         <input type="text" id="province" name="Province" class="form-control" maxlength="100" value="<?= htmlspecialchars($editUser['Province'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                         <label for="zip" class="form-label">Zip Code</label>
                         <input type="text" id="zip" name="Zip_code" class="form-control" maxlength="10" value="<?= htmlspecialchars($editUser['Zip_code'] ?? '') ?>">
                    </div>

                    <div class="col-12 text-end mt-3">
                         <?php if ($editing): ?>
                             <a href="adminUser.php" class="btn btn-outline-secondary me-2">Cancel Edit</a>
                          <?php else: ?>
                             <button type="button" class="btn btn-outline-secondary me-2" data-bs-toggle="collapse" data-bs-target="#addEditUserForm">Cancel Add</button>
                         <?php endif; ?>
                         <button type="submit" class="btn <?= $editing ? 'btn-primary' : 'btn-success' ?>">
                             <i class="bi <?= $editing ? 'bi-check-lg' : 'bi-plus-lg' ?>"></i> <?= $editing ? 'Update User' : 'Add User' ?>
                         </button>
                    </div>
                </form>
            </div>
        </div>
    </div> <div class="table-container">
        <h4 class="mb-3">Existing Users</h4>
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
                         <th>Address</th>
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
                                     $addressParts = array_filter([$user['Street_Address'], $user['Barangay'], $user['City'], $user['Province'], $user['Zip_code']]);
                                     echo !empty($addressParts) ? htmlspecialchars(implode(", ", $addressParts)) : "<span class='text-muted'>No Address</span>";
                                     ?>
                                 </td>
                                 <td>
                                     <a href="?edit_id=<?= htmlspecialchars($user['User_ID']) ?>" class="btn btn-warning btn-sm" title="Edit User">
                                        <i class="bi bi-pencil-fill"></i> Edit
                                     </a>
                                     <a href="?delete_id=<?= htmlspecialchars($user['User_ID']) ?>" class="btn btn-danger btn-sm"
                                        onclick="return confirm('Delete user \'<?= htmlspecialchars(addslashes($user['Username']), ENT_QUOTES) ?>\' (ID: <?= $user['User_ID'] ?>)? This cannot be undone.')"
                                        title="Delete User">
                                        <i class="bi bi-trash-fill"></i> Delete
                                     </a>
                                 </td>
                             </tr>
                         <?php endforeach; ?>
                     <?php elseif (empty($dbError)): ?>
                         <tr><td colspan="8" class="text-center text-muted">No users found. Add one using the button above.</td></tr>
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
            "columnDefs": [
                 { "orderable": false, "targets": -1 } // Disable sorting on Actions column
            ],
             "language": { // Optional: Customize text
                "search": "Filter users:",
             }
        });

        // Auto-hide flash messages
        setTimeout(function() {
            $('#messageArea .alert').fadeOut('slow');
        }, 4000); // 4 seconds
    });
</script>

</body>
</html>
<?php
// Close page load connection if it was opened
if ($pdo) { $pdo = null; }
?>