<?php
// editAdminProfile.php - Dedicated page for an admin to edit their own profile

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
    // Redirect non-admins immediately
    header("Location: signIn.php"); // Or to an access denied page
    exit();
}
$loggedInUserId = $_SESSION['user_id']; // Get logged-in admin's ID

// Check if a user ID is provided in the URL, otherwise assume editing self
$userIdToEdit = filter_input(INPUT_GET, 'user_id', FILTER_VALIDATE_INT);

// *** CRITICAL SECURITY CHECK: Ensure the ID in URL matches the logged-in user ***
// An admin should ONLY be able to reach this page intending to edit themselves.
// If user_id is missing or doesn't match session, redirect with error.
if (!$userIdToEdit || $userIdToEdit !== $loggedInUserId) {
     $_SESSION['flash_error'] = "Authorization Denied: You can only edit your own profile.";
     error_log("SECURITY ALERT: Admin ID {$loggedInUserId} accessed editAdminProfile.php with invalid/mismatched target ID: " . ($userIdToEdit ?? 'NULL'));
     header("Location: adminAdmin.php"); // Redirect back to the list page
     exit();
}
// If we reach here, $userIdToEdit === $loggedInUserId
// =============================================


// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root";
$password = "";
$database = "ABC_DB"; // Replace with your actual database name
$pdo = null;
$dbError = '';

try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, $username, $password, $options);
} catch (PDOException $e) {
    $dbError = "Database Connection failed: " . $e->getMessage();
    error_log("Edit Admin Profile Page DB Connection Error: " . $e->getMessage());
    $pdo = null;
}

// --- Initialize Variables ---
$editUser = [     // Default structure, will be populated by fetching data
    'UserID' => $loggedInUserId, 'Username' => '', 'Email' => '',
    'First_name' => '', 'Last_name' => '', 'Contact_number' => '', 'Date_of_birth' => '',
    'Password' => ''
];
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']); // For success messages on this page load
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);     // For error messages on this page load
$formError = ''; // Store validation errors for the edit form


// --- Define Page Info for Navigation ---
$pageTitle = "Edit My Profile";
$currentPage = 'adminAdmin.php'; // Keep the 'Manage Admins' nav item active maybe? Or define a unique one if needed.
$admin_username = htmlspecialchars($_SESSION['username'] ?? 'Admin', ENT_QUOTES, 'UTF-8');


// ==============================================
// --- PROCESS ACTIONS (Update POST, Fetch GET) ---
// ==============================================
if ($pdo && !$dbError) {

    // --- Handle Update Profile POST Request ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Double-check the hidden UserID field matches the logged-in user again
        $userIdFromForm = filter_input(INPUT_POST, 'UserID', FILTER_VALIDATE_INT);
        if (!$userIdFromForm || $userIdFromForm !== $loggedInUserId) {
            $_SESSION['flash_error'] = "Authorization Error: Form data mismatch.";
            error_log("SECURITY ALERT: Edit profile POST data mismatch. LoggedInID: {$loggedInUserId}, FormID: {$userIdFromForm}");
            header("Location: adminAdmin.php"); // Redirect away on security issue
            exit();
        }

        // --- Sanitize and Validate (Copied from original adminAdmins.php) ---
        $firstName = trim(filter_input(INPUT_POST, 'First_name', FILTER_SANITIZE_STRING));
        $lastName = trim(filter_input(INPUT_POST, 'Last_name', FILTER_SANITIZE_STRING));
        $email = trim(filter_input(INPUT_POST, 'Email', FILTER_SANITIZE_EMAIL));
        $username_post = trim(filter_input(INPUT_POST, 'Username', FILTER_SANITIZE_STRING));
        $password_post = $_POST['Password'] ?? '';
        $contactNumber = preg_replace('/[^0-9+\-\s()]/', '', $_POST['Contact_number'] ?? '');
        $dob = trim($_POST['Date_of_birth'] ?? '');
        $formError = '';

        if (empty($firstName)) $formError = 'First Name is required.';
        elseif (empty($lastName)) $formError = 'Last Name is required.';
        elseif (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) $formError = 'A valid Email address is required.';
        elseif (empty($username_post)) $formError = 'Username is required.';
        elseif (!empty($password_post) && strlen($password_post) < 6) $formError = 'If setting a new password, it must be at least 6 characters long.';
        elseif (!empty($dob)) { $d = DateTime::createFromFormat('Y-m-d', $dob); if (!$d || $d->format('Y-m-d') !== $dob) { $formError = 'Invalid Date of Birth format (YYYY-MM-DD).'; } }

        // --- Process Update if Validation Passes ---
        if (empty($formError)) {
            try {
                $pdo->beginTransaction();
                $passwordHash = null;
                if (!empty($password_post)) {
                    $passwordHash = password_hash($password_post, PASSWORD_DEFAULT);
                    if ($passwordHash === false) { throw new Exception("Password hashing failed."); }
                }

                $userFields = [
                    ':first_name' => $firstName, ':last_name' => $lastName, ':email' => $email,
                    ':username' => $username_post, ':contact' => $contactNumber ?: null,
                    ':dob' => $dob ?: null, ':user_id' => $loggedInUserId, ':adminTypeId' => $adminTypeId
                ];
                $sqlUser = "UPDATE Users SET First_name = :first_name, Last_name = :last_name, Email = :email, Username = :username, Contact_number = :contact, Date_of_birth = :dob";
                if ($passwordHash !== null) {
                    $sqlUser .= ", Password_hash = :password";
                    $userFields[':password'] = $passwordHash;
                }
                $sqlUser .= " WHERE UserID = :user_id AND UserTypeID = :adminTypeId";

                $stmtUser = $pdo->prepare($sqlUser);
                $stmtUser->execute($userFields);

                // Log the update action
                $logDesc = "Admin (ID: {$loggedInUserId}, Username: " . htmlspecialchars($username_post) . ") updated their own profile details via editAdminProfile.php.";
                if ($passwordHash !== null) { $logDesc .= " Password was changed."; }
                $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'Profile Updated', ?, 'User', ?)");
                $logStmt->execute([$loggedInUserId, $loggedInUserId, $logDesc]);

                $pdo->commit();
                $_SESSION['flash_message'] = "Your profile has been updated successfully.";

                // Update username in session if it changed
                if (isset($_SESSION['username']) && $_SESSION['username'] !== $username_post) {
                    $_SESSION['username'] = $username_post;
                }

                // *** REDIRECT BACK TO THE ADMIN LIST PAGE ON SUCCESS ***
                header('Location: adminAdmin.php');
                exit();

            } catch (Exception $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log("Update Admin Profile Error (UserID: $loggedInUserId): " . $e->getMessage() . " File: " . $e->getFile() . " Line: " . $e->getLine());
                // Handle specific errors like duplicate entry
                if ($e instanceof PDOException && $e->getCode() == '23000') { /* ... (same unique constraint checks as before) ... */
                     $errorMessage = $e->getMessage();
                     if (stripos($errorMessage, 'for key \'Users.Email\'') !== false || stripos($errorMessage, 'Duplicate entry') !== false && stripos($errorMessage, 'Email') !== false) { $formError = 'Error: The email address "' . htmlspecialchars($email) . '" is already registered.'; }
                     elseif (stripos($errorMessage, 'for key \'Users.Username\'') !== false || stripos($errorMessage, 'Duplicate entry') !== false && stripos($errorMessage, 'Username') !== false) { $formError = 'Error: The username "' . htmlspecialchars($username_post) . '" is already taken.'; }
                     elseif (stripos($errorMessage, 'for key \'Users.Contact_number\'') !== false || stripos($errorMessage, 'Duplicate entry') !== false && stripos($errorMessage, 'Contact_number') !== false) { $formError = 'Error: The contact number "' . htmlspecialchars($contactNumber) . '" is already registered.'; }
                     else { $formError = 'Error: A unique value constraint was violated. Please check inputs.'; }
                } else { $formError = "An error occurred while updating profile: " . $e->getMessage(); }

                // Repopulate form data on error - stay on this page
                $editUser = $_POST;
                $editUser['UserID'] = $loggedInUserId; // Ensure UserID is set correctly
                $editUser['Password'] = ''; // Clear password field
                // No need to set $editing = true, we are always in "edit mode" on this page
            }
        } else {
            // Validation failed, repopulate form data - stay on this page
            $editUser = $_POST;
            $editUser['UserID'] = $loggedInUserId; // Ensure UserID is set correctly
            $editUser['Password'] = ''; // Clear password field
        }
    } // End POST handling

    // --- Fetch Current Admin Data for Form Pre-population (Runs on GET request or after POST error) ---
    // We only fetch if $formError is empty (meaning it's a GET request or POST succeeded but redirected)
    // OR if it's a POST request that failed validation ($formError is set, $editUser populated from $_POST)
    // So, fetch only if $editUser hasn't been populated by a failed POST.
    if ($_SERVER['REQUEST_METHOD'] === 'GET' || empty($formError)) { // Fetch on GET or if POST was successful (though redirect happens)
         try {
             // Fetch details for the logged-in admin
             $stmt = $pdo->prepare("SELECT UserID, Username, Email, First_name, Last_name, Contact_number, Date_of_birth
                                    FROM Users
                                    WHERE UserID = ? AND UserTypeID = ?");
             $stmt->execute([$loggedInUserId, $adminTypeId]);
             $fetchedUser = $stmt->fetch(PDO::FETCH_ASSOC);

             if ($fetchedUser) {
                 // Only overwrite $editUser if it wasn't already populated by a failed POST
                 if (empty($formError)) {
                      $editUser = $fetchedUser;
                      $editUser['Password'] = ''; // Clear password field for display
                 }
             } else {
                 // Should not happen if session ID is valid and user exists
                 $dbError .= (empty($dbError) ? '' : '<br>') . "Critical Error: Could not retrieve your profile data.";
                 error_log("CRITICAL: Failed to fetch own profile data for edit form. Admin ID: {$loggedInUserId}");
             }
         } catch (PDOException $e) {
             error_log("Error fetching admin profile for edit form (ID: $loggedInUserId): " . $e->getMessage());
             $dbError .= (empty($dbError) ? '' : '<br>') . "Error loading your profile information.";
         }
    }


} // End of check for $pdo && !$dbError


// --- Include Admin Navigation ---
$admin_links = [ // Define links for the navigation bar
    "Dashboard" => "adminHome.php",
    "Manage Customers" => "adminUser.php",
    "Manage Admins" => "adminAdmin.php", // Link back to the list
    "Products" => "adminProduct.php",
    // ... other links ...
    "Activity Log" => "adminActivity.php"
];
// Set $currentPage specifically for highlighting in nav, might need adjustment in adminNav.php logic
// $currentPage = basename($_SERVER['PHP_SELF']); // editAdminProfile.php
// OR keep highlighting 'Manage Admins'
$currentPage = 'adminAdmin.php';

require 'adminNav.php'; // Assumes adminNav.php starts HTML, includes head, body, header, sidebar

?>
    <style>
        /* --- Paste the same CSS from the previous version here --- */
        /* --- Base Admin Layout Styles (Included from prompt) --- */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        html { box-sizing: border-box; }
        *, *:before, *:after { box-sizing: inherit; }
        body { display: flex; flex-direction: column; min-height: 100vh; padding-top: 60px; /* Adjust if header height changes */ }
        header { background-color: #2e2e2e; color: white; padding: 10px 20px; position: fixed; top: 0; left: 0; width: 100%; z-index: 1030; display: flex; justify-content: space-between; align-items: center; box-sizing: border-box; height: 60px; /* Fixed height */ }
        .header-left { font-weight: bold; font-size: 1.2em; }
        .header-right { display: flex; align-items: center; gap: 15px; }
        .sidenav { position: fixed; top: 60px; /* Below header */ left: 0; height: calc(100vh - 60px); /* Full height minus header */ width: 190px; background-color: #2e2e2e; display: flex; flex-direction: column; overflow-y: hidden; overflow-x: hidden; z-index: 1000; border-right: 1px solid #444; box-sizing: border-box; transition: width 0.3s ease; }
        .sidenav:hover { overflow-y: auto; /* Allow scroll on hover */ }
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
        .main { margin-left: 190px; /* Same as sidenav width */ padding: 20px 30px; box-sizing: border-box; flex: 1; width: calc(100% - 190px); transition: margin-left 0.3s ease, width 0.3s ease; }
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; margin-left: 190px; /* Match main margin */ width: calc(100% - 190px); box-sizing: border-box; transition: margin-left 0.3s ease, width 0.3s ease; }

        /* Specific Styles for this page */
        .card { border: none; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 1.5rem; }
        .card-header { font-weight: bold; }
        .alert { margin-bottom: 20px; }
        .form-section-title { margin-top: 1.5rem; margin-bottom: 0.5rem; font-weight: bold; color: #555; border-bottom: 1px solid #eee; padding-bottom: 5px; font-size: 1.1em; }
        .form-section-title:first-of-type { margin-top: 0; } /* Remove top margin for the first section title */
        .fst-italic { font-style: italic !important; }

        /* Responsive Adjustments */
        @media (max-width: 992px) { /* Styles for collapsed sidenav */
             .sidenav { width: 60px; } .sidenav .logo-container { display: none; } .sidenav a span { display: none; } .sidenav .logout-section span { display: none; } .sidenav a { padding: 10px 0; justify-content: center; gap: 0; border-left-width: 0; border-right: 3px solid transparent; transition: background-color 0.2s ease, color 0.2s ease, border-right-color 0.2s ease; } .sidenav a:hover { border-left-color: transparent; border-right-color: #555; } .sidenav a.active { border-left-color: transparent; border-right-color: #4a90e2; } .sidenav .logout-section a { border-right-color: transparent !important; } .sidenav .logout-section a:hover { border-right-color: #ffc107 !important; } .sidenav a i { margin-right: 0; font-size: 1.5em; } .main { margin-left: 60px; width: calc(100% - 60px); padding: 20px; } footer { margin-left: 60px; width: calc(100% - 60px); }
        }
        @media (max-width: 768px) { /* Styles for mobile (hidden sidenav) */
            body { padding-top: 0; } header { position: static; height: auto; flex-direction: column; align-items: stretch; } .header-right { margin-top: 10px; width: 100%; justify-content: space-between;} .sidenav { display: none; } .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; } .main h2 { font-size: 1.6em; } footer { margin-left: 0; width: 100%; }
        }
        @media (max-width: 480px) { .main h2 { font-size: 1.4em; } }
    </style>
    <div class="main">
    <div style="text-align: center;"><h2><?php echo htmlspecialchars($pageTitle); ?></h2></div>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?>
            <div class='alert alert-danger fw-bold' role='alert'><?php echo nl2br(htmlspecialchars($dbError)); ?></div>
        <?php endif; ?>
        <?php if (!empty($flashMessage)): /* Usually shown on redirect, but useful if staying on page */ ?>
            <div class='alert alert-success alert-dismissible fade show' role='alert'>
                <?php echo htmlspecialchars($flashMessage); ?>
                <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
            </div>
        <?php endif; ?>
         <?php if (!empty($flashError)): /* Usually shown on redirect, but useful if staying on page */ ?>
            <div class='alert alert-danger alert-dismissible fade show' role='alert'>
                <?php echo htmlspecialchars($flashError); ?>
                <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
            </div>
        <?php endif; ?>
        <?php if (!empty($formError)): /* Display validation errors */ ?>
            <div class='alert alert-danger' role='alert'><?php echo htmlspecialchars($formError); ?></div>
        <?php endif; ?>
    </div>

    <?php if ($pdo && empty($dbError) && !empty($editUser['Username'])): // Show form only if DB connected and user data was loaded ?>
    <div class="card border-primary">
        <div class="card-header bg-primary text-white">
            <i class="bi bi-pencil-square"></i> Edit Your Profile Details
        </div>
        <div class="card-body p-4">
            <form method="post" action="editAdminProfile.php?user_id=<?= htmlspecialchars($loggedInUserId) ?>" class="row g-3 needs-validation" novalidate>
                <input type="hidden" name="UserID" value="<?= htmlspecialchars($loggedInUserId) ?>">

                <h6 class="form-section-title col-12 pt-0">My Information</h6>
                <div class="col-md-4">
                    <label for="firstName" class="form-label">First Name <span class="text-danger">*</span></label>
                    <input type="text" id="firstName" name="First_name" class="form-control" required maxlength="50" value="<?= htmlspecialchars($editUser['First_name'] ?? '') ?>">
                    <div class="invalid-feedback">First name is required.</div>
                </div>
                <div class="col-md-4">
                    <label for="lastName" class="form-label">Last Name <span class="text-danger">*</span></label>
                    <input type="text" id="lastName" name="Last_name" class="form-control" required maxlength="50" value="<?= htmlspecialchars($editUser['Last_name'] ?? '') ?>">
                     <div class="invalid-feedback">Last name is required.</div>
                </div>
                 <div class="col-md-4">
                    <label for="dob" class="form-label">Date of Birth</label>
                    <input type="date" id="dob" name="Date_of_birth" class="form-control" max="<?= date('Y-m-d') ?>" value="<?= htmlspecialchars($editUser['Date_of_birth'] ?? '') ?>">
                     <div class="invalid-feedback">Please enter a valid date (YYYY-MM-DD).</div>
                </div>

                <h6 class="form-section-title col-12">My Account Details</h6>
                <div class="col-md-4">
                    <label for="username" class="form-label">Username <span class="text-danger">*</span></label>
                    <input type="text" id="username" name="Username" class="form-control" required maxlength="50" value="<?= htmlspecialchars($editUser['Username'] ?? '') ?>">
                     <div class="invalid-feedback">Username is required.</div>
                </div>
                <div class="col-md-4">
                    <label for="email" class="form-label">Email <span class="text-danger">*</span></label>
                    <input type="email" id="email" name="Email" class="form-control" required maxlength="100" value="<?= htmlspecialchars($editUser['Email'] ?? '') ?>">
                     <div class="invalid-feedback">Please provide a valid email address.</div>
                </div>
                <div class="col-md-4">
                    <label for="password" class="form-label">New Password</label>
                    <input type="password" id="password" name="Password" class="form-control" minlength="6" placeholder="Leave blank to keep current" autocomplete="new-password">
                     <div class="invalid-feedback"> If setting a new password, it must be at least 6 characters. </div>
                     <div class="form-text text-muted small">Leave blank to keep your current password.</div>
                </div>
                <div class="col-md-4">
                    <label for="contact" class="form-label">Contact Number</label>
                    <input type="tel" id="contact" name="Contact_number" class="form-control" maxlength="20" pattern="^[0-9+\-\s()]*$" value="<?= htmlspecialchars($editUser['Contact_number'] ?? '') ?>" placeholder="e.g., +63 917 123 4567">
                    <div class="invalid-feedback">Allows digits, +, -, space, ().</div>
                </div>

                <div class="col-12 text-end mt-3">
                    <a href="adminAdmin.php" class="btn btn-outline-secondary me-2"><i class="bi bi-arrow-left-circle"></i> Back to Admin List</a>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg"></i> Update My Profile
                    </button>
                </div>
            </form>
        </div> </div> <?php elseif (!empty($dbError)): ?>
        <p class="text-danger">Could not load profile form due to a database error.</p>
    <?php else: // Should not happen if auth checks passed, but as a fallback ?>
         <p class="text-warning">Could not load your profile information.</p>
    <?php endif; ?>

</div> <?php
// Assumes adminFooter.php closes body/html tags
require 'adminFooter.php'; // MAKE SURE THE PATH IS CORRECT
?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

<script>
    (function () {
        'use strict';

        // Bootstrap basic form validation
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

        // Auto-dismiss alerts
        const alertList = document.querySelectorAll('#messageArea .alert-dismissible');
        alertList.forEach(function (alert) {
            setTimeout(() => {
                if (document.body.contains(alert)) {
                    bootstrap.Alert.getOrCreateInstance(alert).close();
                }
            }, 5000); // 5 seconds
        });

    })(); // IIFE
</script>

<?php
// Close the database connection
if ($pdo) {
    $pdo = null;
}
?>