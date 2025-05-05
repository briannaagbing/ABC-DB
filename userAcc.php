<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ***************************************************************

session_start();
// 1. Check User Authentication
if (!isset($_SESSION['user_id'])) {
    header("Location: signIn.php"); // Redirect if not logged in
    exit();
}

// --- Page Specific Configuration ---
$pageTitle = "My Account - ABC|DB"; // Title for this specific page

// --- Configuration & DB Connection ---
$host = "localhost";
$db_user = "root"; // Replace with your DB user
$db_pass = "";     // Replace with your DB password
$database = "ABC_DB"; // Your database name
$pdo = null;
$dbError = '';
$formMessage = '';       // General message (e.g., profile update success)
$formMessageType = 'danger'; // Default message type
$addressMessage = '';    // Specific message for address actions
$addressMessageType = 'danger'; // Default message type
$uploadDir = 'uploads/'; // Make sure this directory exists and is writable by the web server
$user_id = $_SESSION['user_id']; // Get user ID from session
$addressToEdit = null; // Variable to hold address being edited

// --- Define Page Categories & Icons for Sidenav (Needed before including nav) ---
$categories = [ "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php", "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php" ];
$category_icons = [ "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film", "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill", "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill" ];
$currentPage = basename($_SERVER['PHP_SELF']); // Define for nav active state

// --- Connect to Database & Fetch User Name ---
$userFirstName = 'Guest'; // Default greeting - will be updated
try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, $db_user, $db_pass, $options);

    // --- Fetch User's First Name for Greeting (using updated schema) ---
    $userIdForGreeting = $_SESSION['user_id']; // Already checked session exists
    try {
        // Query the updated 'Users' table
        $stmtName = $pdo->prepare("SELECT First_name FROM Users WHERE UserID = :userId LIMIT 1"); // FIXED: Users, UserID
        $stmtName->bindParam(':userId', $userIdForGreeting, PDO::PARAM_INT);
        $stmtName->execute();
        $fetchedName = $stmtName->fetchColumn();
        if ($fetchedName) {
            $userFirstName = htmlspecialchars($fetchedName, ENT_QUOTES, 'UTF-8');
        } else {
             // Use session username as fallback if first name is null/empty
             $userFirstName = htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');
             error_log("Could not find First_name for UserID: " . $userIdForGreeting . " - using username fallback.");
        }
    } catch (PDOException $nameError) {
        error_log("Error fetching user first name: " . $nameError->getMessage());
         $userFirstName = htmlspecialchars($_SESSION['username'] ?? 'Guest', ENT_QUOTES, 'UTF-8'); // Fallback on error
    }

} catch (PDOException $e) {
    // Set error message but allow script to continue to render nav/page structure
    $dbError = "Database Connection failed. Please check configuration or contact support.";
    error_log("User Account DB Connection Error: " . $e->getMessage());
    // Set $pdo to null to prevent further DB operations if connection failed
    $pdo = null;
}

// ======================================================
// --- PROCESS GET ACTIONS (Edit Prep, Delete Address) ---
// ======================================================
if ($pdo && $_SERVER['REQUEST_METHOD'] === 'GET') { // Check $pdo exists
    $getAction = $_GET['action'] ?? null;
    $addrId = filter_input(INPUT_GET, 'addr_id', FILTER_VALIDATE_INT);

    // --- ACTION: Prepare Address Edit ---
    if ($getAction === 'edit_address_prep' && $addrId) {
        try {
            // Query uses correct column name UserID
            $stmt = $pdo->prepare("SELECT * FROM AddressTable WHERE Address_ID = ? AND UserID = ?");
            $stmt->execute([$addrId, $user_id]);
            $addressToEdit = $stmt->fetch(); // Populate the variable
            if (!$addressToEdit) {
                $addressMessage = "Address not found or does not belong to you.";
                $addressMessageType = "warning";
                $addressToEdit = null; // Ensure it's null if not found
            }
        } catch (PDOException $e) {
            $dbError .= "<br>Error preparing address for edit: " . $e->getMessage();
            error_log("Prepare Address Edit Error (User ID $user_id, Addr ID $addrId): " . $e->getMessage());
        }
    }

    // --- ACTION: Delete Address ---
    elseif ($getAction === 'delete_address' && $addrId) {
         try {
             // Verify ownership before delete (uses correct UserID)
             $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM AddressTable WHERE Address_ID = ? AND UserID = ?");
             $stmtCheck->execute([$addrId, $user_id]);
             if ($stmtCheck->fetchColumn() > 0) {
                 // Delete using correct UserID
                 $stmtDelete = $pdo->prepare("DELETE FROM AddressTable WHERE Address_ID = ? AND UserID = ?");
                 $stmtDelete->execute([$addrId, $user_id]);
                 $_SESSION['address_flash_message'] = "Address (ID: $addrId) deleted successfully.";
                 $_SESSION['address_flash_type'] = 'success';
             } else {
                 $_SESSION['address_flash_message'] = "Address ID $addrId not found or does not belong to you.";
                 $_SESSION['address_flash_type'] = 'danger';
             }
         } catch (PDOException $e) {
             $_SESSION['address_flash_message'] = "Error deleting address: " . $e->getMessage();
             $_SESSION['address_flash_type'] = 'danger';
             error_log("Delete Address Error (User ID $user_id, Addr ID $addrId): " . $e->getMessage());
         }
         header("Location: userAcc.php"); // Redirect to show flash message
         exit();
    }
}

// Retrieve flash message for addresses if set by a redirect
if (isset($_SESSION['address_flash_message'])) {
    $addressMessage = $_SESSION['address_flash_message'];
    $addressMessageType = $_SESSION['address_flash_type'] ?? 'danger';
    unset($_SESSION['address_flash_message'], $_SESSION['address_flash_type']);
}

// ==============================================
// --- PROCESS POST FORM SUBMISSIONS ---
// ==============================================
if ($pdo && $_SERVER['REQUEST_METHOD'] === 'POST') { // Check $pdo exists
    $action = $_POST['action'] ?? null;

    // --- ACTION: Update Profile Details ---
    if ($action === 'update_profile') {
        try {
            $pdo->beginTransaction(); // Start transaction

            // Sanitize and validate basic info (same as before)
            $first = trim(filter_input(INPUT_POST, 'first_name', FILTER_SANITIZE_STRING));
            $last = trim(filter_input(INPUT_POST, 'last_name', FILTER_SANITIZE_STRING));
            $email = trim(filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL));
            $username = trim(filter_input(INPUT_POST, 'username', FILTER_SANITIZE_STRING));
            $contact = preg_replace('/[^0-9+\-\s()]/', '', $_POST['contact_number'] ?? ''); // Basic sanitize
            $dob = trim($_POST['dob'] ?? ''); // Date validation below
            $oldProfilePic = filter_input(INPUT_POST, 'existing_profile_pic', FILTER_SANITIZE_STRING);

            // Basic Validation
            if (empty($first) || empty($last) || empty($email) || empty($username)) {
                throw new Exception("First name, last name, email, and username are required.");
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Invalid Email format.");
            }
            if (!empty($dob)) { // Validate date format if provided
                $d = DateTime::createFromFormat('Y-m-d', $dob);
                if (!$d || $d->format('Y-m-d') !== $dob) {
                    throw new Exception("Invalid Date of Birth format (use YYYY-MM-DD).");
                }
            }

            // Profile Picture Upload Handling (same logic as before)
            $profile_path_sql = null;
            $newProfilePicPath = null;
            if (isset($_FILES['profile_pic']) && $_FILES['profile_pic']['error'] === UPLOAD_ERR_OK) {
                // ... (keep file upload validation and move logic here) ...
                 $fileTmpPath = $_FILES['profile_pic']['tmp_name']; $fileName = basename($_FILES['profile_pic']['name']); $fileSize = $_FILES['profile_pic']['size']; $fileType = mime_content_type($fileTmpPath); $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp']; $maxSize = 2 * 1024 * 1024; if (!in_array($fileType, $allowedTypes)) { throw new Exception("Invalid profile picture file type (JPG, PNG, GIF, WEBP only)."); } if ($fileSize > $maxSize) { throw new Exception("Profile picture size exceeds limit (2MB)."); } $file_ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION)); if (!is_dir($uploadDir)) { if (!mkdir($uploadDir, 0755, true)) { throw new Exception("Failed to create upload directory."); } } $new_filename = "user_" . $user_id . "_" . uniqid() . '.' . $file_ext; $targetFilePath = rtrim($uploadDir, '/') . '/' . $new_filename; if (move_uploaded_file($fileTmpPath, $targetFilePath)) { $profile_path_sql = $targetFilePath; $newProfilePicPath = $targetFilePath; } else { throw new Exception("Failed to move uploaded profile picture."); }
            } elseif (isset($_FILES['profile_pic']) && $_FILES['profile_pic']['error'] !== UPLOAD_ERR_NO_FILE) {
                throw new Exception("Error uploading profile picture: error code " . $_FILES['profile_pic']['error']);
            } else {
                // Keep old picture if no new one uploaded
                $profile_path_sql = $oldProfilePic ?: null;
            }

            // Prepare User Update SQL (using correct table/column names)
            $update_user_sql = "UPDATE Users SET First_name = :first, Last_name = :last, Email = :email, Username = :username, Contact_number = :contact, Date_of_birth = :dob"; // FIXED: Users table
            $params_user = [
                ':first' => $first, ':last' => $last, ':email' => $email, ':username' => $username,
                ':contact' => $contact ?: null, ':dob' => $dob ?: null,
                ':user_id' => $user_id // For WHERE clause
            ];
            // Conditionally add profile picture update
            if ($profile_path_sql !== null && $profile_path_sql !== $oldProfilePic) {
                $update_user_sql .= ", Profile_Picture = :profile_pic";
                $params_user[':profile_pic'] = $profile_path_sql;
            }
            $update_user_sql .= " WHERE UserID = :user_id"; // FIXED: UserID
            $stmt_user = $pdo->prepare($update_user_sql);
            $stmt_user->execute($params_user);

            // Delete old profile picture if a new one was uploaded successfully
            if ($newProfilePicPath && $oldProfilePic && $oldProfilePic !== $newProfilePicPath && file_exists($oldProfilePic)) {
                @unlink($oldProfilePic); // Suppress errors if file doesn't exist
            }

            // Password Change Logic (if fields are filled)
            $current_password = $_POST['current_password'] ?? '';
            $new_password = $_POST['new_password'] ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';

            if (!empty($current_password) || !empty($new_password) || !empty($confirm_password)) {
                if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
                    throw new Exception("Please fill all three password fields to change password, or leave all three blank.");
                }

                // Check current password (using correct table/columns)
                $stmt_pass_check = $pdo->prepare("SELECT Password_hash FROM Users WHERE UserID = ?"); // FIXED: Users, Password_hash, UserID
                $stmt_pass_check->execute([$user_id]);
                $pass_row = $stmt_pass_check->fetch();
                $currentHashedPassword = $pass_row['Password_hash'] ?? ''; // FIXED: Password_hash key

                if (!$pass_row || !password_verify($current_password, $currentHashedPassword)) {
                    throw new Exception("Current password provided is incorrect.");
                }
                if ($new_password !== $confirm_password) {
                    throw new Exception("New passwords do not match.");
                }
                if (strlen($new_password) < 6) { // Example minimum length
                    throw new Exception("New password must be at least 6 characters long.");
                }

                // Hash and update new password (using correct table/columns)
                $new_hashed = password_hash($new_password, PASSWORD_DEFAULT);
                $update_pass = $pdo->prepare("UPDATE Users SET Password_hash = ? WHERE UserID = ?"); // FIXED: Users, Password_hash, UserID
                $update_pass->execute([$new_hashed, $user_id]);

                $formMessage .= ($formMessage ? "<br>" : "") . "Password successfully changed."; // Append message
            }

            $pdo->commit(); // Commit transaction
            $formMessage = ($formMessage ?: "Profile updated successfully."); // Set success message if only profile changed
            $formMessageType = 'success';

        } catch (Exception $e) {
            if ($pdo && $pdo->inTransaction()) {
                $pdo->rollBack(); // Roll back changes on error
            }
            $formMessage = "Profile update failed: " . $e->getMessage();
            $formMessageType = 'danger';
            error_log("User Account Update Error (UserID $user_id): " . $e->getMessage());
        }
    }

    // --- ACTION: Add New Address ---
    elseif ($action === 'add_address') {
        try {
            // Sanitize and validate (uses correct form field names)
            $street = trim(filter_input(INPUT_POST, 'street', FILTER_SANITIZE_STRING));
            $barangay = trim(filter_input(INPUT_POST, 'barangay', FILTER_SANITIZE_STRING));
            $city = trim(filter_input(INPUT_POST, 'city', FILTER_SANITIZE_STRING));
            $province = trim(filter_input(INPUT_POST, 'province', FILTER_SANITIZE_STRING));
            $zipcode = trim(filter_input(INPUT_POST, 'zipcode', FILTER_SANITIZE_STRING));

            if (empty($street) || empty($barangay) || empty($city) || empty($province) || empty($zipcode)) {
                throw new Exception("All address fields are required to add a new address.");
            }

            // Insert using correct UserID column name
            $sql = "INSERT INTO AddressTable (UserID, Street_Address, Barangay, City, Province, Zip_code)
                    VALUES (:user_id, :street, :barangay, :city, :province, :zipcode)"; // FIXED: UserID
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':user_id' => $user_id, // The logged-in user's ID
                ':street' => $street,
                ':barangay' => $barangay,
                ':city' => $city,
                ':province' => $province,
                ':zipcode' => $zipcode
            ]);

            $_SESSION['address_flash_message'] = "New address added successfully.";
            $_SESSION['address_flash_type'] = 'success';
            header("Location: userAcc.php"); // Redirect to show message
            exit();

        } catch (Exception $e) {
            $addressMessage = "Failed to add address: " . $e->getMessage();
            $addressMessageType = 'danger';
            error_log("Add Address Error (UserID $user_id): " . $e->getMessage());
        }
    }

    // --- ACTION: Update Existing Address ---
    elseif ($action === 'update_address') {
        $addressIdToUpdate = filter_input(INPUT_POST, 'address_id', FILTER_VALIDATE_INT);
        if (!$addressIdToUpdate) {
             $addressMessage = "Invalid Address ID for update.";
             $addressMessageType = 'danger';
        } else {
            try {
                 // Sanitize and validate (uses correct form field names)
                 $street = trim(filter_input(INPUT_POST, 'street', FILTER_SANITIZE_STRING));
                 $barangay = trim(filter_input(INPUT_POST, 'barangay', FILTER_SANITIZE_STRING));
                 $city = trim(filter_input(INPUT_POST, 'city', FILTER_SANITIZE_STRING));
                 $province = trim(filter_input(INPUT_POST, 'province', FILTER_SANITIZE_STRING));
                 $zipcode = trim(filter_input(INPUT_POST, 'zipcode', FILTER_SANITIZE_STRING));

                 if (empty($street) || empty($barangay) || empty($city) || empty($province) || empty($zipcode)) {
                    throw new Exception("All address fields are required to update an address.");
                 }

                 // Verify ownership before updating (uses correct UserID)
                 $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM AddressTable WHERE Address_ID = ? AND UserID = ?");
                 $stmtCheck->execute([$addressIdToUpdate, $user_id]);
                 if ($stmtCheck->fetchColumn() > 0) {
                     // Perform UPDATE (uses correct UserID)
                     $sql = "UPDATE AddressTable SET
                                Street_Address = :street, Barangay = :barangay, City = :city,
                                Province = :province, Zip_code = :zipcode
                             WHERE Address_ID = :address_id AND UserID = :user_id"; // FIXED: UserID
                     $stmt = $pdo->prepare($sql);
                     $stmt->execute([
                        ':street' => $street, ':barangay' => $barangay, ':city' => $city,
                        ':province' => $province, ':zipcode' => $zipcode,
                        ':address_id' => $addressIdToUpdate,
                        ':user_id' => $user_id // Important security check
                     ]);

                     $_SESSION['address_flash_message'] = "Address (ID: $addressIdToUpdate) updated successfully.";
                     $_SESSION['address_flash_type'] = 'success';
                     header("Location: userAcc.php"); // Redirect after successful update
                     exit();
                 } else {
                    throw new Exception("Address not found or does not belong to you.");
                 }

            } catch (Exception $e) {
                 $addressMessage = "Failed to update address: " . $e->getMessage();
                 $addressMessageType = 'danger';
                 error_log("Update Address Error (UserID $user_id, Addr ID $addressIdToUpdate): " . $e->getMessage());
                 // Repopulate form attempt on error
                 $addressToEdit = $_POST;
                 $addressToEdit['Address_ID'] = $addressIdToUpdate;
            }
        }
    }

} // End POST handling block


// ==============================================
// --- Fetch User & Address Info for Display ---
// ==============================================
// This fetch runs AFTER potential GET/POST actions
$userInfo = null;
$addresses = []; // Initialize as array

if ($pdo && !$dbError) { // Check $pdo exists and no prior critical error
    try {
        // Fetch User Info (using correct table/columns)
        $user_stmt = $pdo->prepare("SELECT * FROM Users WHERE UserID=?"); // FIXED: Users, UserID
        $user_stmt->execute([$user_id]);
        $userInfo = $user_stmt->fetch();

        if (!$userInfo) {
            // Critical error if user from session doesn't exist in DB
            error_log("CRITICAL: User not found in DB for UserID in session: $user_id");
            session_destroy(); // Log out user
            header("Location: signIn.php?error=account_not_found");
            exit();
        }

        // Fetch ALL Addresses (uses correct UserID)
        $addr_stmt = $pdo->prepare("SELECT * FROM AddressTable WHERE UserID=? ORDER BY Address_ID ASC");
        $addr_stmt->execute([$user_id]);
        $addresses = $addr_stmt->fetchAll();

    } catch (PDOException $e) {
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching account details: " . $e->getMessage();
        error_log("User Account Fetch Error (UserID $user_id): " . $e->getMessage());
        // Provide minimal info on fetch error to avoid breaking page structure entirely
        $userInfo = $userInfo ?? ['UserID'=> $user_id, 'First_name'=>'Error Loading Name']; // FIXED: UserID key
        $addresses = [];
    }
} elseif (!$pdo) {
    // Handle case where DB connection failed earlier
    $dbError = $dbError ?: "Database connection could not be established."; // Ensure message exists
    $userInfo = ['UserID'=> $user_id, 'First_name'=>'Error']; // FIXED: UserID key
    $addresses = [];
}

// Prepare display variables (ensure keys match fetched data)
$display_username = htmlspecialchars($userInfo['Username'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
$display_first_name = htmlspecialchars($userInfo['First_name'] ?? '', ENT_QUOTES, 'UTF-8');
$display_last_name = htmlspecialchars($userInfo['Last_name'] ?? '', ENT_QUOTES, 'UTF-8');
$display_email = htmlspecialchars($userInfo['Email'] ?? '', ENT_QUOTES, 'UTF-8');
$display_dob = htmlspecialchars($userInfo['Date_of_birth'] ?? '', ENT_QUOTES, 'UTF-8');
$display_contact = htmlspecialchars($userInfo['Contact_number'] ?? '', ENT_QUOTES, 'UTF-8');
$display_profile_pic = htmlspecialchars($userInfo['Profile_Picture'] ?? '', ENT_QUOTES, 'UTF-8');


// --- Include Navigation ---
// Variables ($pageTitle, $currentPage, $categories, $category_icons, $userFirstName) defined above
require 'userNav.php'; // Includes doctype, head, header, sidenav

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>My Account - ABC|DB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <style>
    /* --- Base Layout Styles (Consistent Admin/User Layout) --- */
    html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
    html { box-sizing: border-box; }
    *, *:before, *:after { box-sizing: inherit; }
    body { display: flex; flex-direction: column; min-height: 100vh; padding-top: 60px; }
    header { background-color: #2e2e2e; color: white; padding: 10px 20px; position: fixed; top: 0; left: 0; width: 100%; z-index: 1020; display: flex; justify-content: space-between; align-items: center; box-sizing: border-box; height: 60px; }
    .header-left { min-width: 150px; } /* Keep for spacing */
    .header-right { display: flex; align-items: center; gap: 15px; }
    .nav-button { background-color: transparent; color: white; border: none; padding: 8px 12px; border-radius: 5px; cursor: pointer; font-size: 16px; text-decoration: none; display: inline-flex; align-items: center; gap: 5px; transition: background-color 0.2s ease; }
    .nav-button i { font-size: 1.2em; }
    .nav-button:hover, .nav-button.active { background-color: rgba(255, 255, 255, 0.1); }

    /* Sidenav */
    .sidenav { position: fixed; top: 60px; left: 0; height: calc(100vh - 60px); width: 190px; background-color: #2e2e2e; display: flex; flex-direction: column; overflow-y: hidden; overflow-x: hidden; z-index: 1000; border-right: 1px solid #444; box-sizing: border-box; transition: width 0.3s ease; }
    .sidenav:hover { overflow-y: auto; }
    .sidenav .logo-container { padding: 15px 15px 15px 15px; text-align: center; border-bottom: 1px solid #444; margin-bottom: 10px; flex-shrink: 0; }
    .sidenav .logo { max-width: 70%; height: auto; }
    .sidenav-links { flex-grow: 1; overflow-y: auto; }
    .sidenav a { padding: 12px 20px; text-decoration: none; font-size: 16px; color: #e0e0e0; display: flex; align-items: flex-start; gap: 10px; transition: background-color 0.2s ease, color 0.2s ease, border-left-color 0.2s ease; white-space: normal; word-wrap: break-word; overflow-wrap: break-word; border-left: 3px solid transparent; }
    .sidenav a span{ display: inline-block; line-height: 1.3; }
    .sidenav a i { width: 1.2em; text-align: center; flex-shrink: 0; font-size: 1.1em; margin-top: 0.15em; }
    .sidenav a:hover { background-color: rgba(255, 255, 255, 0.1); color: #fff; border-left-color: #555; }
    .sidenav a.active { background-color: rgba(0, 0, 0, 0.3); color: #fff; font-weight: bold; border-left-color: #4a90e2; }
    .sidenav .ask-us-section, .sidenav .about-section, .sidenav .logout-section { padding-top: 10px; margin-top: 10px; border-top: 1px solid #444; flex-shrink: 0; }
    .sidenav .ask-us-section a, .sidenav .about-section a { color: #adb5bd; border-left-color: transparent !important;}
    .sidenav .ask-us-section a:hover, .sidenav .about-section a:hover { color: #fff; background-color: rgba(255, 255, 255, 0.05); border-left-color: #6c757d !important; }
    .sidenav .ask-us-section a.active, .sidenav .about-section a.active { color: #fff; background-color: rgba(0, 0, 0, 0.3); border-left-color: #4a90e2 !important; font-weight: bold; }
    .sidenav .logout-section a { color: #ffc107; border-left-color: transparent !important; }
    .sidenav .logout-section a:hover { color: #fff; background-color: rgba(255, 193, 7, 0.2); border-left-color: #ffc107 !important; }

    /* UPDATED: Footer styles */
    footer {
    padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center;
    z-index: 1000; position: relative; margin-top: auto; font-size: 14px;
    margin-left: 190px; /* Match sidenav width */
    width: calc(100% - 190px); /* Calculate remaining width */
    box-sizing: border-box; /* Include padding in width calc if added later */
    transition: margin-left 0.3s ease, width 0.3s ease;
    }

    .main {
    margin-left: 190px; /* Match sidenav width */
    padding: 20px 30px; box-sizing: border-box; flex: 1;
    width: calc(100% - 190px); /* Match sidenav width */
    transition: margin-left 0.3s ease, width 0.3s ease;
    }
    .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }

    /* --- Specific Account Page Styles --- */
    .account-card { max-width: 900px; margin: 1rem auto; background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
    .profile-pic-display { width: 120px; height: 120px; object-fit: cover; border-radius: 50%; display: block; margin: 0 auto 1.5rem auto; border: 3px solid #eee; }
    .profile-pic-placeholder { width: 120px; height: 120px; background-color: #e9ecef; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 1.5rem auto; border: 3px solid #eee; }
    .profile-pic-placeholder i { font-size: 3rem; color: #adb5bd;}
    #password-section { display: none; margin-top: 1.5rem; padding-top: 1.5rem; border-top: 1px solid #eee; }
    .form-section-title { margin-top: 1.5rem; margin-bottom: 1rem; font-weight: bold; color: #444; border-bottom: 1px solid #eee; padding-bottom: 0.5rem; }
    .form-text { font-size: 0.875em; }
    .alert { margin-bottom: 20px; }
    .btn-save-changes { background-color: #0d6efd; border-color: #0d6efd; color: white; padding: 0.5rem 1rem; font-size: 1rem; }
    .btn-save-changes:hover { background-color: #0b5ed7; border-color: #0a58ca; }
    .btn-logout { padding: 0.375rem 0.75rem; font-size: 1rem; }
    /* Address list styling */
    .address-list-group { margin-top: 2rem; }
    .address-item { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 0.5rem; padding: 1rem; border: 1px solid #dee2e6; border-radius: .375rem; background-color: #fff; } /* Add background */
    .address-details p { margin-bottom: 0.25rem; font-size: 0.95em; }
    .address-details strong { font-size: 0.9em; color: #6c757d; }
    .address-actions .btn-sm { margin-left: 5px; }
    .card#address-form-card { margin-top: 2rem; } /* Add margin to form card */


    /* --- Responsive Styles --- */
    @media (max-width: 992px) { /* Collapse sidenav to icons */
    .sidenav { width: 60px; }
    .sidenav .logo-container { display: none; }
    .sidenav a span { display: none; }
    .sidenav .logout-section span, .sidenav .ask-us-section span, .sidenav .about-section span { display: none; }
    /* Switch active border to the right for collapsed view */
    .sidenav a { padding: 10px 0; justify-content: center; gap: 0; border-left-width: 0; border-right: 3px solid transparent; transition: background-color 0.2s ease, color 0.2s ease, border-right-color 0.2s ease; /* Transition right border */ }
    .sidenav a:hover { border-left-color: transparent; border-right-color: #555; } /* Hover on right */
    .sidenav a.active { border-left-color: transparent; border-right-color: #4a90e2; } /* Active on right */
    .sidenav .ask-us-section a, .sidenav .about-section a { border-right-color: transparent !important;}
    .sidenav .ask-us-section a:hover, .sidenav .about-section a:hover { border-right-color: #6c757d !important; }
    .sidenav .ask-us-section a.active, .sidenav .about-section a.active { border-right-color: #4a90e2 !important; }
    .sidenav .logout-section a { border-right-color: transparent !important; } /* Ensure logout doesn't get active right border */
    .sidenav .logout-section a:hover { border-right-color: #ffc107 !important; } /* Hover border for logout on right */
    .sidenav a i { margin-right: 0; font-size: 1.5em; }
    .main { margin-left: 60px; width: calc(100% - 60px); padding: 20px; }
    footer { margin-left: 60px; width: calc(100% - 60px); } /* Adjust footer too */
    }
    @media (max-width: 768px) { /* Hide sidenav */
    body { padding-top: 0; }
    header { position: static; height: auto; flex-direction: column; align-items: stretch; }
    .header-right { margin-top: 10px; width: 100%; justify-content: space-between;}
    .sidenav { display: none; /* Hide completely */ }
    .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; }
    .main h2 { font-size: 1.6em; }
    .account-card { max-width: 100%; padding: 15px; }
    footer { margin-left: 0; width: 100%; } /* Footer takes full width */
    .address-item { flex-direction: column; align-items: stretch; }
    .address-actions { margin-top: 0.5rem; text-align: right; }
    }
    @media (max-width: 480px) {
    .main h2 { font-size: 1.4em; }
    }
    </style>
</head>

<body>
<div class="main">
    <div class="container-fluid">
        <div class="row justify-content-center">
            <div class="col-lg-10 col-xl-9">

                <div style="text-align: center;"><h2 class="mb-4">My Account</h2></div>

                <div id="messageAreaProfile">
                    <?php if (!empty($dbError)): ?>
                        <div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></div>
                    <?php endif; ?>
                    <?php if (!empty($formMessage)): ?>
                        <div class='alert alert-<?= $formMessageType ?> alert-dismissible fade show' role='alert'>
                            <?= htmlspecialchars($formMessage, ENT_QUOTES, 'UTF-8') ?>
                            <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if ($userInfo && !isset($userInfo['error'])): // Check if user info loaded ?>
                <div class="card account-card mb-4">
                    <div class="card-body p-4 p-md-5">
                        <div class="text-center mb-4">
                             <?php if (!empty($display_profile_pic) && file_exists($display_profile_pic)): ?>
                                <img src="<?= $display_profile_pic ?>?t=<?= time() ?>" class="profile-pic-display" alt="Profile Picture">
                             <?php else: ?>
                                <div class="profile-pic-placeholder"><i class="bi bi-person-circle"></i></div>
                             <?php endif; ?>
                             <h4><?= $display_first_name . ' ' . $display_last_name ?></h4>
                            <p class="text-muted mb-0">@<?= $display_username ?></p>
                        </div>

                        <form method="POST" action="userAcc.php" enctype="multipart/form-data" class="needs-validation" novalidate>
                             <input type="hidden" name="action" value="update_profile">
                             <input type="hidden" name="existing_profile_pic" value="<?= $display_profile_pic ?>">

                            <div class="row g-3">
                                <h5 class="form-section-title col-12 mt-4">Personal Information</h5>
                                <div class="col-md-6 mb-3"><label for="first_name" class="form-label">First Name</label><input type="text" id="first_name" name="first_name" class="form-control" required maxlength="50" value="<?= $display_first_name ?>"></div>
                                <div class="col-md-6 mb-3"><label for="last_name" class="form-label">Last Name</label><input type="text" id="last_name" name="last_name" class="form-control" required maxlength="50" value="<?= $display_last_name ?>"></div>
                                <div class="col-md-6 mb-3"><label for="dob" class="form-label">Date of Birth</label><input type="date" id="dob" name="dob" class="form-control" value="<?= $display_dob ?>"></div>
                                <div class="col-md-6 mb-3"><label for="contact_number" class="form-label">Contact Number</label><input type="tel" id="contact_number" name="contact_number" class="form-control" pattern="[0-9\s+\-()]*" maxlength="20" value="<?= $display_contact ?>"></div>

                                <h5 class="form-section-title col-12 mt-4">Account Details</h5>
                                <div class="col-md-6 mb-3"><label for="email" class="form-label">Email Address</label><input type="email" id="email" name="email" class="form-control" required maxlength="100" value="<?= $display_email ?>"></div>
                                <div class="col-md-6 mb-3"><label for="username" class="form-label">Username</label><input type="text" id="username" name="username" class="form-control" required maxlength="50" value="<?= $display_username ?>"></div>
                                <div class="col-md-6 mb-3"><label for="profile_pic" class="form-label">Change Profile Picture</label><input class="form-control" type="file" id="profile_pic" name="profile_pic" accept="image/jpeg,image/png,image/gif,image/webp"><div class="form-text">Max 2MB. JPG, PNG, GIF, WEBP.</div></div>

                                <div class="col-12 mt-3 text-center">
                                    <button type="button" class="btn btn-link" onclick="togglePasswordForm()">
                                        <i class="bi bi-key-fill"></i> Change Password
                                    </button>
                                </div>

                                <div id="password-section" class="col-12" style="display: none;">
                                    <hr>
                                    <h5 class="form-section-title">Update Password</h5>
                                    <div class="row g-3">
                                        <div class="col-md-4 mb-3"><label for="current_password" class="form-label">Current Password</label><input type="password" id="current_password" name="current_password" class="form-control"></div>
                                        <div class="col-md-4 mb-3"><label for="new_password" class="form-label">New Password</label><input type="password" id="new_password" name="new_password" class="form-control" minlength="6"></div>
                                        <div class="col-md-4 mb-3"><label for="confirm_password" class="form-label">Confirm New Password</label><input type="password" id="confirm_password" name="confirm_password" class="form-control" minlength="6"></div>
                                    </div>
                                    <div class="form-text mb-3">Leave all three password fields blank if you do not wish to change your password.</div>
                                </div>

                                <div class="col-12 mt-4 text-center">
                                    <button type="submit" class="btn btn-primary btn-lg btn-save-changes">
                                        <i class="bi bi-save-fill"></i> Save Profile Changes
                                    </button>
                                </div>
                            </div></form> </div> </div> <?php else: // If $userInfo loading failed ?>
                    <div class="alert alert-warning text-center">Could not load your account information. Please try again later or contact support.</div>
                <?php endif; ?>


                <div class="card account-card mb-4" id="address_management">
                    <div class="card-header">
                        <i class="bi bi-geo-alt-fill"></i> My Addresses
                    </div>
                    <div class="card-body p-4">
                        <div id="messageAreaAddress">
                             <?php if (!empty($addressMessage)): ?>
                                <div class='alert alert-<?= $addressMessageType ?> alert-dismissible fade show' role='alert'>
                                    <?= htmlspecialchars($addressMessage, ENT_QUOTES, 'UTF-8') ?>
                                    <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="address-list-group mb-4">
                            <h5 class="form-section-title">Saved Addresses</h5>
                            <?php if (!$pdo): ?>
                               <p class="text-danger">Cannot load addresses - database connection error.</p>
                            <?php elseif (empty($addresses)): ?>
                                <p class="text-muted">You haven't added any addresses yet.</p>
                            <?php else: ?>
                                <?php foreach ($addresses as $address): ?>
                                    <div class="address-item">
                                        <div class="address-details">
                                            <p><?= htmlspecialchars($address['Street_Address']) ?></p>
                                            <p><?= htmlspecialchars($address['Barangay']) ?>, <?= htmlspecialchars($address['City']) ?></p>
                                            <p><?= htmlspecialchars($address['Province']) ?>, <?= htmlspecialchars($address['Zip_code']) ?></p>
                                        </div>
                                        <div class="address-actions">
                                            <a href="userAcc.php?action=edit_address_prep&addr_id=<?= $address['Address_ID'] ?>#address_form" class="btn btn-warning btn-sm" title="Edit Address">
                                                <i class="bi bi-pencil-fill"></i> Edit
                                            </a>
                                            <a href="userAcc.php?action=delete_address&addr_id=<?= $address['Address_ID'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Are you sure you want to delete this address?')" title="Delete Address">
                                                <i class="bi bi-trash-fill"></i> Delete
                                            </a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <hr>

                        <h5 class="form-section-title" id="address_form">
                             <?= $addressToEdit ? 'Edit Address' : 'Add a New Address' ?>
                        </h5>
                        <form method="POST" action="userAcc.php#address_form" class="needs-validation" novalidate>
                            <input type="hidden" name="action" value="<?= $addressToEdit ? 'update_address' : 'add_address' ?>">
                            <?php if ($addressToEdit): ?>
                                <input type="hidden" name="address_id" value="<?= htmlspecialchars($addressToEdit['Address_ID']) ?>">
                            <?php endif; ?>

                            <div class="row g-3">
                                <div class="col-12 mb-3"> <label for="addr_street" class="form-label">Street Address</label> <input type="text" id="addr_street" name="street" class="form-control" required maxlength="150" value="<?= htmlspecialchars($addressToEdit['Street_Address'] ?? '', ENT_QUOTES, 'UTF-8') ?>"> <div class="invalid-feedback">Street address is required.</div> </div>
                                <div class="col-md-6 mb-3"> <label for="addr_barangay" class="form-label">Barangay</label> <input type="text" id="addr_barangay" name="barangay" class="form-control" required maxlength="50" value="<?= htmlspecialchars($addressToEdit['Barangay'] ?? '', ENT_QUOTES, 'UTF-8') ?>"> <div class="invalid-feedback">Barangay is required.</div> </div>
                                <div class="col-md-6 mb-3"> <label for="addr_city" class="form-label">City / Municipality</label> <input type="text" id="addr_city" name="city" class="form-control" required maxlength="50" value="<?= htmlspecialchars($addressToEdit['City'] ?? '', ENT_QUOTES, 'UTF-8') ?>"> <div class="invalid-feedback">City / Municipality is required.</div> </div>
                                <div class="col-md-6 mb-3"> <label for="addr_province" class="form-label">Province</label> <input type="text" id="addr_province" name="province" class="form-control" required maxlength="50" value="<?= htmlspecialchars($addressToEdit['Province'] ?? '', ENT_QUOTES, 'UTF-8') ?>"> <div class="invalid-feedback">Province is required.</div> </div>
                                <div class="col-md-6 mb-3"> <label for="addr_zipcode" class="form-label">Zip Code</label> <input type="text" id="addr_zipcode" name="zipcode" class="form-control" required pattern="\d{4,10}" maxlength="10" value="<?= htmlspecialchars($addressToEdit['Zip_code'] ?? '', ENT_QUOTES, 'UTF-8') ?>"> <div class="invalid-feedback">Valid Zip Code is required.</div> </div>

                                <div class="col-12 text-end">
                                     <?php if ($addressToEdit): ?>
                                        <a href="userAcc.php#address_management" class="btn btn-outline-secondary me-2">Cancel Edit</a>
                                     <?php endif; ?>
                                    <button type="submit" class="btn <?= $addressToEdit ? 'btn-primary' : 'btn-success' ?>">
                                        <i class="bi <?= $addressToEdit ? 'bi-save-fill' : 'bi-plus-circle-fill' ?>"></i>
                                        <?= $addressToEdit ? 'Update Address' : 'Add Address' ?>
                                    </button>
                                </div>
                            </div></form> </div></div></div> </div> </div> </div> <?php
// Footer is now included via customerNav.php, but we need closing body/html tags here
?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Function to toggle password change section
    function togglePasswordForm() {
        const section = document.getElementById('password-section');
        if (section) {
            const isHidden = section.style.display === 'none' || section.style.display === '';
            section.style.display = isHidden ? 'block' : 'none';
            // Optional: Focus first password field when revealed
            if (isHidden) {
                document.getElementById('current_password')?.focus();
            }
        }
    }

    // Immediately Invoked Function Expression (IIFE) to scope variables
    (function () {
        'use strict' // Enable strict mode for better error checking

        // Auto-hide Bootstrap alerts after a delay
        const hideAlerts = (containerId) => {
            // Find alerts only within the specified container
            const alertList = document.querySelectorAll(`#${containerId} .alert-dismissible`);
            alertList.forEach(function (alert) {
                setTimeout(() => {
                    // Use Bootstrap's Alert instance to close it
                    const alertInstance = bootstrap.Alert.getOrCreateInstance(alert);
                    if (alertInstance) {
                        alertInstance.close();
                    }
                }, 5000); // 5 seconds delay
            });
        };
        // Hide alerts in both message areas on page load
        hideAlerts('messageAreaProfile');
        hideAlerts('messageAreaAddress');


         // Standard Bootstrap Form Validation Initialization
         const forms = document.querySelectorAll('.needs-validation');
         // Loop over them and prevent submission if invalid
         Array.from(forms).forEach(form => {
             form.addEventListener('submit', event => {
                 if (!form.checkValidity()) {
                     event.preventDefault(); // Prevent form submission
                     event.stopPropagation(); // Stop event bubbling
                 }
                 form.classList.add('was-validated'); // Add class to show validation styles
             }, false); // Use capture phase = false
         });

         // Smooth scroll to address form if URL hash matches (e.g., after clicking Edit link)
         if(window.location.hash === '#address_form') {
             const formElement = document.getElementById('address_form');
             if (formElement) {
                // Use setTimeout to ensure DOM is fully ready, especially after potential redirects
                setTimeout(() => {
                    formElement.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    // Optional: Focus the first field in the address form
                    const firstInput = formElement.closest('form').querySelector('input:not([type=hidden])');
                    firstInput?.focus();
                }, 150); // Small delay (adjust if needed)
             }
         }
    })(); // End of IIFE

</script>

</body>
</html>
<?php
// Close the database connection at the very end
if ($pdo) { $pdo = null; }
?>