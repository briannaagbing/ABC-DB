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

// --- BEGIN USER TYPE ACCESS CONTROL ---
$requiredUserTypeId = 2; // Only UserTypeID 2 can access this page
$adminUserTypeId = 1;    // Assuming admin UserTypeID is 1, for specific redirection

// 2. Check if user_type_id is set in session (it should be if login process is correct)
if (!isset($_SESSION['user_type_id'])) {
    // This indicates an incomplete session. Log out and redirect.
    error_log("CRITICAL: UserTypeID not set in session for UserID: " . $_SESSION['user_id'] . " on userAcc.php. Forcing logout.");
    session_unset();    // Clear all session variables
    session_destroy();  // Destroy the session
    header("Location: signIn.php?error=SessionCorrupted"); // Redirect to login
    exit();
}

// 3. Check if the logged-in user has the correct UserTypeID
if ((int)$_SESSION['user_type_id'] !== $requiredUserTypeId) {
    // User is logged in, but does not have the required UserTypeID for this page.
    // Redirect based on their actual role.
    if ((int)$_SESSION['user_type_id'] === $adminUserTypeId) {
        // If the user is an admin, redirect them to their dashboard.
        header("Location: adminHome.php?error=AccessDeniedToUserSpecificPage");
        exit();
    } else {
        // For any other authenticated but unauthorized user type,
        // redirect to the login page with an access denied error.
        // Consider logging them out as well if this is a security concern.
        error_log("Unauthorized access attempt to userAcc.php by UserID: " . $_SESSION['user_id'] . " with UserTypeID: " . $_SESSION['user_type_id']);
        // Example: Forcing logout for non-admin, non-type2 users trying to access this page
        // session_unset();
        // session_destroy();
        header("Location: signIn.php?error=AccessDeniedRoleForPage");
        exit();
    }
}
// --- END USER TYPE ACCESS CONTROL ---

// If the script reaches this point, the user is logged in AND has UserTypeID = 2.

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
$user_id = $_SESSION['user_id']; // Get user ID from session - now confirmed to be UserTypeID 2
$addressToEdit = null; // Variable to hold address being edited

// --- Define Page Categories & Icons for Sidenav (Needed before including nav) ---
$categories = [ "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php", "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php" ];
$category_icons = [ "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film", "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill", "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill" ];
$currentPage = basename($_SERVER['PHP_SELF']); // Define for nav active state

// --- Connect to Database & Fetch User Name ---
$userFirstName = 'User'; // Default greeting - will be updated
try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, $db_user, $db_pass, $options);

    // --- Fetch User's First Name for Greeting ---
    // $user_id is already confirmed to be the ID of a UserTypeID 2 user.
    try {
        $stmtName = $pdo->prepare("SELECT First_name FROM Users WHERE UserID = :userId LIMIT 1");
        $stmtName->bindParam(':userId', $user_id, PDO::PARAM_INT);
        $stmtName->execute();
        $fetchedName = $stmtName->fetchColumn();
        if ($fetchedName) {
            $userFirstName = htmlspecialchars($fetchedName, ENT_QUOTES, 'UTF-8');
        } else {
             $userFirstName = htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');
             error_log("Could not find First_name for UserID: " . $user_id . " (UserTypeID: 2) - using username fallback.");
        }
    } catch (PDOException $nameError) {
        error_log("Error fetching user first name (userAcc.php): " . $nameError->getMessage());
         $userFirstName = htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8'); // Fallback on error
    }

} catch (PDOException $e) {
    $dbError = "Database Connection failed. Please check configuration or contact support.";
    error_log("User Account DB Connection Error (userAcc.php): " . $e->getMessage());
    $pdo = null;
}

// ======================================================
// --- PROCESS GET ACTIONS (Edit Prep, Delete Address) ---
// ======================================================
if ($pdo && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $getAction = $_GET['action'] ?? null;
    $addrId = filter_input(INPUT_GET, 'addr_id', FILTER_VALIDATE_INT);

    if ($getAction === 'edit_address_prep' && $addrId) {
        try {
            $stmt = $pdo->prepare("SELECT * FROM AddressTable WHERE Address_ID = ? AND UserID = ?");
            $stmt->execute([$addrId, $user_id]);
            $addressToEdit = $stmt->fetch();
            if (!$addressToEdit) {
                $addressMessage = "Address not found or does not belong to you.";
                $addressMessageType = "warning";
                $addressToEdit = null;
            }
        } catch (PDOException $e) {
            $dbError .= "<br>Error preparing address for edit: " . $e->getMessage();
            error_log("Prepare Address Edit Error (User ID $user_id, Addr ID $addrId): " . $e->getMessage());
        }
    }
    elseif ($getAction === 'delete_address' && $addrId) {
         try {
             $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM AddressTable WHERE Address_ID = ? AND UserID = ?");
             $stmtCheck->execute([$addrId, $user_id]);
             if ($stmtCheck->fetchColumn() > 0) {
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
         header("Location: userAcc.php#address_management"); // Redirect to show flash message and stay on address section
         exit();
    }
}

if (isset($_SESSION['address_flash_message'])) {
    $addressMessage = $_SESSION['address_flash_message'];
    $addressMessageType = $_SESSION['address_flash_type'] ?? 'danger';
    unset($_SESSION['address_flash_message'], $_SESSION['address_flash_type']);
}

// ==============================================
// --- PROCESS POST FORM SUBMISSIONS ---
// ==============================================
if ($pdo && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? null;

    if ($action === 'update_profile') {
        try {
            $pdo->beginTransaction();

            $first = trim(filter_input(INPUT_POST, 'first_name', FILTER_SANITIZE_STRING));
            $last = trim(filter_input(INPUT_POST, 'last_name', FILTER_SANITIZE_STRING));
            $email = trim(filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL));
            $username = trim(filter_input(INPUT_POST, 'username', FILTER_SANITIZE_STRING));
            $contact = preg_replace('/[^0-9+\-\s()]/', '', $_POST['contact_number'] ?? '');
            $dob = trim($_POST['dob'] ?? '');
            $oldProfilePic = filter_input(INPUT_POST, 'existing_profile_pic', FILTER_SANITIZE_STRING);

            if (empty($first) || empty($last) || empty($email) || empty($username)) {
                throw new Exception("First name, last name, email, and username are required.");
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Invalid Email format.");
            }
            if (!empty($dob)) {
                $d = DateTime::createFromFormat('Y-m-d', $dob);
                if (!$d || $d->format('Y-m-d') !== $dob) {
                    throw new Exception("Invalid Date of Birth format (use YYYY-MM-DD).");
                }
            }

            $profile_path_sql = $oldProfilePic ?: null; // Initialize with old path or null
            $newProfilePicPath = null; // Path of newly uploaded file
            $oldPicToDelete = null; // Old path to delete if new one succeeds

            if (isset($_FILES['profile_pic']) && $_FILES['profile_pic']['error'] === UPLOAD_ERR_OK) {
                 $fileTmpPath = $_FILES['profile_pic']['tmp_name'];
                 $fileName = basename($_FILES['profile_pic']['name']);
                 $fileSize = $_FILES['profile_pic']['size'];
                 $fileType = mime_content_type($fileTmpPath);
                 $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
                 $maxSize = 2 * 1024 * 1024; // 2MB

                 if (!in_array($fileType, $allowedTypes)) { throw new Exception("Invalid profile picture file type (JPG, PNG, GIF, WEBP only)."); }
                 if ($fileSize > $maxSize) { throw new Exception("Profile picture size exceeds limit (2MB)."); }

                 if (!is_dir($uploadDir)) { if (!mkdir($uploadDir, 0755, true)) { throw new Exception("Failed to create upload directory: " . $uploadDir); } }

                 $file_ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
                 $new_filename = "user_" . $user_id . "_" . uniqid() . '.' . $file_ext;
                 $targetFilePath = rtrim($uploadDir, '/') . '/' . $new_filename;

                 if (move_uploaded_file($fileTmpPath, $targetFilePath)) {
                     $profile_path_sql = $targetFilePath; // Path to store in DB
                     $newProfilePicPath = $targetFilePath; // Keep track of new path for potential old file deletion
                     if ($oldProfilePic && $oldProfilePic !== $profile_path_sql) {
                        $oldPicToDelete = $oldProfilePic; // Mark old picture for deletion
                     }
                 } else {
                     throw new Exception("Failed to move uploaded profile picture to " . $targetFilePath);
                 }
            } elseif (isset($_FILES['profile_pic']) && $_FILES['profile_pic']['error'] !== UPLOAD_ERR_NO_FILE) {
                throw new Exception("Error uploading profile picture: error code " . $_FILES['profile_pic']['error']);
            }
            // If no new file uploaded, $profile_path_sql remains $oldProfilePic or null

            $update_user_sql = "UPDATE Users SET First_name = :first, Last_name = :last, Email = :email, Username = :username, Contact_number = :contact, Date_of_birth = :dob";
            $params_user = [
                ':first' => $first, ':last' => $last, ':email' => $email, ':username' => $username,
                ':contact' => $contact ?: null, ':dob' => $dob ?: null,
                ':user_id' => $user_id
            ];
            // Only add profile picture to SQL if it has changed or is being set
            if ($profile_path_sql !== $oldProfilePic || ($profile_path_sql && !$oldProfilePic)) {
                $update_user_sql .= ", Profile_Picture = :profile_pic";
                $params_user[':profile_pic'] = $profile_path_sql; // This can be new path or null if user removed it
            }
            $update_user_sql .= " WHERE UserID = :user_id";
            $stmt_user = $pdo->prepare($update_user_sql);
            $stmt_user->execute($params_user);

            // Delete old profile picture file if a new one was successfully uploaded and different
            if ($newProfilePicPath && $oldPicToDelete && file_exists($oldPicToDelete)) {
                @unlink($oldPicToDelete);
            }


            $current_password = $_POST['current_password'] ?? '';
            $new_password = $_POST['new_password'] ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';

            if (!empty($current_password) || !empty($new_password) || !empty($confirm_password)) {
                if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
                    throw new Exception("Please fill all three password fields to change password, or leave all three blank.");
                }

                $stmt_pass_check = $pdo->prepare("SELECT Password_hash FROM Users WHERE UserID = ?");
                $stmt_pass_check->execute([$user_id]);
                $pass_row = $stmt_pass_check->fetch();
                $currentHashedPassword = $pass_row['Password_hash'] ?? '';

                if (!$pass_row || !password_verify($current_password, $currentHashedPassword)) {
                    throw new Exception("Current password provided is incorrect.");
                }
                if ($new_password !== $confirm_password) {
                    throw new Exception("New passwords do not match.");
                }
                if (strlen($new_password) < 6) {
                    throw new Exception("New password must be at least 6 characters long.");
                }

                $new_hashed = password_hash($new_password, PASSWORD_DEFAULT);
                $update_pass = $pdo->prepare("UPDATE Users SET Password_hash = ? WHERE UserID = ?");
                $update_pass->execute([$new_hashed, $user_id]);
                $formMessage .= ($formMessage ? "<br>" : "") . "Password successfully changed.";
            }

            $pdo->commit();
            $formMessage = ($formMessage ?: "Profile updated successfully.");
            $formMessageType = 'success';
             // Update session username if it changed
            if ($_SESSION['username'] !== $username) {
                $_SESSION['username'] = $username;
            }
            // Update userFirstName for immediate display if it changed
            if ($userFirstName !== $first) {
                $userFirstName = htmlspecialchars($first, ENT_QUOTES, 'UTF-8');
            }


        } catch (Exception $e) {
            if ($pdo && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $formMessage = "Profile update failed: " . $e->getMessage();
            $formMessageType = 'danger';
            error_log("User Account Update Error (UserID $user_id): " . $e->getMessage());
        }
    }
    elseif ($action === 'add_address') {
        try {
            $street = trim(filter_input(INPUT_POST, 'street', FILTER_SANITIZE_STRING));
            $barangay = trim(filter_input(INPUT_POST, 'barangay', FILTER_SANITIZE_STRING));
            $city = trim(filter_input(INPUT_POST, 'city', FILTER_SANITIZE_STRING));
            $province = trim(filter_input(INPUT_POST, 'province', FILTER_SANITIZE_STRING));
            $zipcode = trim(filter_input(INPUT_POST, 'zipcode', FILTER_SANITIZE_STRING));

            if (empty($street) || empty($barangay) || empty($city) || empty($province) || empty($zipcode)) {
                throw new Exception("All address fields are required to add a new address.");
            }

            $sql = "INSERT INTO AddressTable (UserID, Street_Address, Barangay, City, Province, Zip_code)
                    VALUES (:user_id, :street, :barangay, :city, :province, :zipcode)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':user_id' => $user_id,
                ':street' => $street,
                ':barangay' => $barangay,
                ':city' => $city,
                ':province' => $province,
                ':zipcode' => $zipcode
            ]);

            $_SESSION['address_flash_message'] = "New address added successfully.";
            $_SESSION['address_flash_type'] = 'success';
            header("Location: userAcc.php#address_management");
            exit();

        } catch (Exception $e) {
            $addressMessage = "Failed to add address: " . $e->getMessage();
            $addressMessageType = 'danger';
            error_log("Add Address Error (UserID $user_id): " . $e->getMessage());
        }
    }
    elseif ($action === 'update_address') {
        $addressIdToUpdate = filter_input(INPUT_POST, 'address_id', FILTER_VALIDATE_INT);
        if (!$addressIdToUpdate) {
             $addressMessage = "Invalid Address ID for update.";
             $addressMessageType = 'danger';
        } else {
            try {
                 $street = trim(filter_input(INPUT_POST, 'street', FILTER_SANITIZE_STRING));
                 $barangay = trim(filter_input(INPUT_POST, 'barangay', FILTER_SANITIZE_STRING));
                 $city = trim(filter_input(INPUT_POST, 'city', FILTER_SANITIZE_STRING));
                 $province = trim(filter_input(INPUT_POST, 'province', FILTER_SANITIZE_STRING));
                 $zipcode = trim(filter_input(INPUT_POST, 'zipcode', FILTER_SANITIZE_STRING));

                 if (empty($street) || empty($barangay) || empty($city) || empty($province) || empty($zipcode)) {
                    throw new Exception("All address fields are required to update an address.");
                 }

                 $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM AddressTable WHERE Address_ID = ? AND UserID = ?");
                 $stmtCheck->execute([$addressIdToUpdate, $user_id]);
                 if ($stmtCheck->fetchColumn() > 0) {
                     $sql = "UPDATE AddressTable SET
                                Street_Address = :street, Barangay = :barangay, City = :city,
                                Province = :province, Zip_code = :zipcode
                             WHERE Address_ID = :address_id AND UserID = :user_id";
                     $stmt = $pdo->prepare($sql);
                     $stmt->execute([
                        ':street' => $street, ':barangay' => $barangay, ':city' => $city,
                        ':province' => $province, ':zipcode' => $zipcode,
                        ':address_id' => $addressIdToUpdate,
                        ':user_id' => $user_id
                     ]);

                     $_SESSION['address_flash_message'] = "Address (ID: $addressIdToUpdate) updated successfully.";
                     $_SESSION['address_flash_type'] = 'success';
                     header("Location: userAcc.php#address_management");
                     exit();
                 } else {
                    throw new Exception("Address not found or does not belong to you for update.");
                 }

            } catch (Exception $e) {
                 $addressMessage = "Failed to update address: " . $e->getMessage();
                 $addressMessageType = 'danger';
                 error_log("Update Address Error (UserID $user_id, Addr ID $addressIdToUpdate): " . $e->getMessage());
                 $addressToEdit = $_POST; // Repopulate form fields
                 $addressToEdit['Address_ID'] = $addressIdToUpdate; // Ensure ID is set for the form
            }
        }
    }
}


// ==============================================
// --- Fetch User & Address Info for Display ---
// ==============================================
$userInfo = null;
$addresses = [];

if ($pdo && !$dbError) {
    try {
        $user_stmt = $pdo->prepare("SELECT * FROM Users WHERE UserID=?");
        $user_stmt->execute([$user_id]);
        $userInfo = $user_stmt->fetch();

        if (!$userInfo) {
            error_log("CRITICAL: User not found in DB for UserID in session: $user_id on userAcc.php. Forcing logout.");
            session_unset(); session_destroy();
            header("Location: signIn.php?error=account_not_found_critical");
            exit();
        }

        $addr_stmt = $pdo->prepare("SELECT * FROM AddressTable WHERE UserID=? ORDER BY Address_ID ASC");
        $addr_stmt->execute([$user_id]);
        $addresses = $addr_stmt->fetchAll();

    } catch (PDOException $e) {
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching account details: " . $e->getMessage();
        error_log("User Account Fetch Error (UserID $user_id): " . $e->getMessage());
        $userInfo = $userInfo ?? ['UserID'=> $user_id, 'First_name'=>'Error Loading Name', 'Username' => $_SESSION['username'] ?? 'N/A'];
        $addresses = [];
    }
} elseif (!$pdo && empty($dbError)) { // If $pdo is null but no $dbError was explicitly set (e.g. initial connection fail)
    $dbError = "Database connection is not available. Account details cannot be loaded.";
    $userInfo = ['UserID'=> $user_id, 'First_name'=>'Error', 'Username' => $_SESSION['username'] ?? 'N/A'];
    $addresses = [];
} elseif ($dbError) { // If dbError was set (e.g. initial connection failed and set $dbError)
     $userInfo = ['UserID'=> $user_id, 'First_name'=>'Error', 'Username' => $_SESSION['username'] ?? 'N/A'];
     $addresses = [];
}


$display_username = htmlspecialchars($userInfo['Username'] ?? $_SESSION['username'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
$display_first_name = htmlspecialchars($userInfo['First_name'] ?? '', ENT_QUOTES, 'UTF-8');
$display_last_name = htmlspecialchars($userInfo['Last_name'] ?? '', ENT_QUOTES, 'UTF-8');
$display_email = htmlspecialchars($userInfo['Email'] ?? '', ENT_QUOTES, 'UTF-8');
$display_dob = htmlspecialchars($userInfo['Date_of_birth'] ?? '', ENT_QUOTES, 'UTF-8');
$display_contact = htmlspecialchars($userInfo['Contact_number'] ?? '', ENT_QUOTES, 'UTF-8');
$display_profile_pic = htmlspecialchars($userInfo['Profile_Picture'] ?? '', ENT_QUOTES, 'UTF-8');


// --- Include Navigation ---
require 'userNav.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) // Use dynamic page title ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <style>
    /* Base Layout Styles & Specific Account Page Styles from previous response */
    html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
    html { box-sizing: border-box; }
    *, *:before, *:after { box-sizing: inherit; }
    body { display: flex; flex-direction: column; min-height: 100vh; padding-top: 60px; /* For fixed header */ }
    /* Header, Sidenav, Main, Footer styles from your provided CSS block */
    header { background-color: #2e2e2e; color: white; padding: 10px 20px; position: fixed; top: 0; left: 0; width: 100%; z-index: 1020; display: flex; justify-content: space-between; align-items: center; box-sizing: border-box; height: 60px; }
    .header-left { min-width: 150px; }
    .header-right { display: flex; align-items: center; gap: 15px; }
    .nav-button { background-color: transparent; color: white; border: none; padding: 8px 12px; border-radius: 5px; cursor: pointer; font-size: 16px; text-decoration: none; display: inline-flex; align-items: center; gap: 5px; transition: background-color 0.2s ease; }
    .nav-button i { font-size: 1.2em; }
    .nav-button:hover, .nav-button.active { background-color: rgba(255, 255, 255, 0.1); }

    .sidenav { position: fixed; top: 60px; left: 0; height: calc(100vh - 60px); width: 190px; background-color: #2e2e2e; display: flex; flex-direction: column; overflow-y: hidden; z-index: 1000; border-right: 1px solid #444; box-sizing: border-box; transition: width 0.3s ease; }
    .sidenav:hover { overflow-y: auto; }
    .sidenav .logo-container { padding: 15px; text-align: center; border-bottom: 1px solid #444; margin-bottom: 10px; flex-shrink: 0; }
    .sidenav .logo { max-width: 70%; height: auto; }
    .sidenav-links { flex-grow: 1; overflow-y: auto; }
    .sidenav a { padding: 12px 20px; text-decoration: none; font-size: 16px; color: #e0e0e0; display: flex; align-items: flex-start; gap: 10px; transition: background-color 0.2s ease, color 0.2s ease, border-left-color 0.2s ease; white-space: normal; word-wrap: break-word; border-left: 3px solid transparent; }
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

    footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; margin-left: 190px; width: calc(100% - 190px); box-sizing: border-box; transition: margin-left 0.3s ease, width 0.3s ease; }
    .main { margin-left: 190px; padding: 20px 30px; box-sizing: border-box; flex: 1; width: calc(100% - 190px); transition: margin-left 0.3s ease, width 0.3s ease; }
    .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }

    .account-card { max-width: 900px; margin: 1rem auto; background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
    .profile-pic-display { width: 120px; height: 120px; object-fit: cover; border-radius: 50%; display: block; margin: 0 auto 1.5rem auto; border: 3px solid #eee; }
    .profile-pic-placeholder { width: 120px; height: 120px; background-color: #e9ecef; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 1.5rem auto; border: 3px solid #eee; }
    .profile-pic-placeholder i { font-size: 3rem; color: #adb5bd;}
    #password-section { margin-top: 1.5rem; padding-top: 1.5rem; border-top: 1px solid #eee; } /* Keep display: none in JS toggle */
    .form-section-title { margin-top: 1.5rem; margin-bottom: 1rem; font-weight: bold; color: #444; border-bottom: 1px solid #eee; padding-bottom: 0.5rem; }
    .form-text { font-size: 0.875em; }
    .alert { margin-bottom: 20px; }
    .btn-save-changes { background-color: #0d6efd; border-color: #0d6efd; color: white; padding: 0.5rem 1rem; font-size: 1rem; }
    .btn-save-changes:hover { background-color: #0b5ed7; border-color: #0a58ca; }
    .btn-logout { padding: 0.375rem 0.75rem; font-size: 1rem; }
    .address-list-group { margin-top: 2rem; }
    .address-item { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 0.5rem; padding: 1rem; border: 1px solid #dee2e6; border-radius: .375rem; background-color: #fff; }
    .address-details p { margin-bottom: 0.25rem; font-size: 0.95em; }
    .address-details strong { font-size: 0.9em; color: #6c757d; }
    .address-actions .btn-sm { margin-left: 5px; }
    .card#address-form-card { margin-top: 2rem; } /* This ID is not on the card, but keeping style if you add it */

    @media (max-width: 992px) {
    .sidenav { width: 60px; } .sidenav .logo-container { display: none; } .sidenav a span { display: none; }
    .sidenav .logout-section span, .sidenav .ask-us-section span, .sidenav .about-section span { display: none; }
    .sidenav a { padding: 10px 0; justify-content: center; gap: 0; border-left-width: 0; border-right: 3px solid transparent; transition: background-color 0.2s ease, color 0.2s ease, border-right-color 0.2s ease; }
    .sidenav a:hover { border-left-color: transparent; border-right-color: #555; }
    .sidenav a.active { border-left-color: transparent; border-right-color: #4a90e2; }
    .sidenav .ask-us-section a, .sidenav .about-section a { border-right-color: transparent !important;}
    .sidenav .ask-us-section a:hover, .sidenav .about-section a:hover { border-right-color: #6c757d !important; }
    .sidenav .ask-us-section a.active, .sidenav .about-section a.active { border-right-color: #4a90e2 !important; }
    .sidenav .logout-section a { border-right-color: transparent !important; }
    .sidenav .logout-section a:hover { border-right-color: #ffc107 !important; }
    .sidenav a i { margin-right: 0; font-size: 1.5em; }
    .main { margin-left: 60px; width: calc(100% - 60px); padding: 20px; }
    footer { margin-left: 60px; width: calc(100% - 60px); }
    }
    @media (max-width: 768px) {
    body { padding-top: 0; } header { position: static; height: auto; flex-direction: column; align-items: stretch; }
    .header-right { margin-top: 10px; width: 100%; justify-content: space-between;}
    .sidenav { display: none; }
    .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; }
    .main h2 { font-size: 1.6em; } .account-card { max-width: 100%; padding: 15px; }
    footer { margin-left: 0; width: 100%; }
    .address-item { flex-direction: column; align-items: stretch; }
    .address-actions { margin-top: 0.5rem; text-align: right; }
    }
    @media (max-width: 480px) { .main h2 { font-size: 1.4em; } }
    </style>
</head>
<body> <div class="main"> <div class="container-fluid">
        <div class="row justify-content-center">
            <div class="col-lg-10 col-xl-9">

                <div style="text-align: center;"><h2 class="mb-4">My Account</h2></div>

                <div id="messageAreaProfile">
                    <?php if (!empty($dbError) && !$pdo): // Show critical DB error if $pdo is null (connection failed) ?>
                        <div class='alert alert-danger fw-bold' role='alert'>
                            <i class="bi bi-exclamation-octagon-fill"></i> Database Connection Error: <?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?><br>
                            Account features are currently unavailable. Please try again later.
                        </div>
                    <?php elseif (!empty($dbError)): // Show non-critical DB errors (e.g., query failed but connection was okay) ?>
                        <div class='alert alert-warning' role='alert'><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></div>
                    <?php endif; ?>
                    <?php if (!empty($formMessage)): ?>
                        <div class='alert alert-<?= $formMessageType ?> alert-dismissible fade show' role='alert'>
                            <?= htmlspecialchars($formMessage, ENT_QUOTES, 'UTF-8') ?>
                            <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if ($pdo && $userInfo && !isset($userInfo['error'])): // Only display forms if DB connection is OK and user info loaded ?>
                <div class="card account-card mb-4">
                    <div class="card-body p-4 p-md-5">
                        <div class="text-center mb-4">
                             <?php if (!empty($display_profile_pic) && file_exists($display_profile_pic)): ?>
                                <img src="<?= $display_profile_pic ?>?t=<?= time() // Cache buster ?>" class="profile-pic-display" alt="Profile Picture">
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
                                <div class="col-md-6 mb-3"><label for="dob" class="form-label">Date of Birth</label><input type="date" id="dob" name="dob" class="form-control" value="<?= $display_dob ?>" max="<?= date('Y-m-d') ?>"></div>
                                <div class="col-md-6 mb-3"><label for="contact_number" class="form-label">Contact Number</label><input type="tel" id="contact_number" name="contact_number" class="form-control" pattern="^(09|\+639)\d{9}$" title="e.g., 09xxxxxxxxx or +639xxxxxxxxx" maxlength="20" value="<?= $display_contact ?>"></div>

                                <h5 class="form-section-title col-12 mt-4">Account Details</h5>
                                <div class="col-md-6 mb-3"><label for="email" class="form-label">Email Address</label><input type="email" id="email" name="email" class="form-control" required maxlength="100" value="<?= $display_email ?>"></div>
                                <div class="col-md-6 mb-3"><label for="username" class="form-label">Username</label><input type="text" id="username" name="username" class="form-control" required maxlength="50" pattern="^[a-zA-Z0-9_]{3,30}$" title="3-30 characters, letters, numbers, underscore" value="<?= $display_username ?>"></div>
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
                            </div></form> </div> </div>

                <div class="card account-card mb-4" id="address_management">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="bi bi-geo-alt-fill"></i> My Addresses</h5>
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
                            <h6 class="form-section-title small">Saved Addresses</h6>
                            <?php if (!$pdo && !$dbError): // If $pdo is null and no specific connection error was set yet (should be caught by $dbError display above now)?>
                               <p class="text-danger">Cannot load addresses - database connection is unavailable.</p>
                            <?php elseif (empty($addresses) && $pdo): ?>
                                <p class="text-muted">You haven't added any addresses yet.</p>
                            <?php elseif (!empty($addresses)): ?>
                                <?php foreach ($addresses as $address): ?>
                                    <div class="address-item">
                                        <div class="address-details">
                                            <p><?= htmlspecialchars($address['Street_Address']) ?></p>
                                            <p><?= htmlspecialchars($address['Barangay']) ?>, <?= htmlspecialchars($address['City']) ?></p>
                                            <p><?= htmlspecialchars($address['Province']) ?>, <?= htmlspecialchars($address['Zip_code']) ?></p>
                                        </div>
                                        <div class="address-actions">
                                            <a href="userAcc.php?action=edit_address_prep&addr_id=<?= $address['Address_ID'] ?>#address_form_anchor" class="btn btn-warning btn-sm" title="Edit Address">
                                                <i class="bi bi-pencil-fill"></i> Edit
                                            </a>
                                            <a href="userAcc.php?action=delete_address&addr_id=<?= $address['Address_ID'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Are you sure you want to delete this address? This action cannot be undone.')" title="Delete Address">
                                                <i class="bi bi-trash-fill"></i> Delete
                                            </a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <hr>
                        <a id="address_form_anchor"></a> <h5 class="form-section-title">
                             <?= $addressToEdit ? 'Edit Address' : 'Add a New Address' ?>
                        </h5>
                        <form method="POST" action="userAcc.php#address_form_anchor" class="needs-validation" novalidate>
                            <input type="hidden" name="action" value="<?= $addressToEdit ? 'update_address' : 'add_address' ?>">
                            <?php if ($addressToEdit): ?>
                                <input type="hidden" name="address_id" value="<?= htmlspecialchars($addressToEdit['Address_ID']) ?>">
                            <?php endif; ?>

                            <div class="row g-3">
                                <div class="col-12 mb-3"> <label for="addr_street" class="form-label">Street Address</label> <input type="text" id="addr_street" name="street" class="form-control" required maxlength="150" value="<?= htmlspecialchars($addressToEdit['Street_Address'] ?? '', ENT_QUOTES, 'UTF-8') ?>"> <div class="invalid-feedback">Street address is required.</div> </div>
                                <div class="col-md-6 mb-3"> <label for="addr_barangay" class="form-label">Barangay</label> <input type="text" id="addr_barangay" name="barangay" class="form-control" required maxlength="50" value="<?= htmlspecialchars($addressToEdit['Barangay'] ?? '', ENT_QUOTES, 'UTF-8') ?>"> <div class="invalid-feedback">Barangay is required.</div> </div>
                                <div class="col-md-6 mb-3"> <label for="addr_city" class="form-label">City / Municipality</label> <input type="text" id="addr_city" name="city" class="form-control" required maxlength="50" value="<?= htmlspecialchars($addressToEdit['City'] ?? '', ENT_QUOTES, 'UTF-8') ?>"> <div class="invalid-feedback">City / Municipality is required.</div> </div>
                                <div class="col-md-6 mb-3"> <label for="addr_province" class="form-label">Province</label> <input type="text" id="addr_province" name="province" class="form-control" required maxlength="50" value="<?= htmlspecialchars($addressToEdit['Province'] ?? '', ENT_QUOTES, 'UTF-8') ?>"> <div class="invalid-feedback">Province is required.</div> </div>
                                <div class="col-md-6 mb-3"> <label for="addr_zipcode" class="form-label">Zip Code</label> <input type="text" id="addr_zipcode" name="zipcode" class="form-control" required pattern="\d{4,10}" maxlength="10" value="<?= htmlspecialchars($addressToEdit['Zip_code'] ?? '', ENT_QUOTES, 'UTF-8') ?>"> <div class="invalid-feedback">Valid Zip Code (4-10 digits) is required.</div> </div>

                                <div class="col-12 text-end">
                                     <?php if ($addressToEdit): ?>
                                        <a href="userAcc.php#address_management" class="btn btn-outline-secondary me-2">Cancel Edit</a>
                                     <?php endif; ?>
                                    <button type="submit" class="btn <?= $addressToEdit ? 'btn-primary' : 'btn-success' ?>">
                                        <i class="bi <?= $addressToEdit ? 'bi-save-fill' : 'bi-plus-circle-fill' ?>"></i>
                                        <?= $addressToEdit ? 'Update Address' : 'Add Address' ?>
                                    </button>
                                </div>
                            </div></form>
                    </div>
                </div>

                <?php else: // If $pdo is null (DB connection failed) or $userInfo failed to load ?>
                    <div class="alert alert-warning text-center mt-4">
                        Account information cannot be displayed at this time.
                        <?php if (!$pdo) echo "The database connection is currently unavailable."; ?>
                        Please try again later or contact support if the issue persists.
                    </div>
                <?php endif; ?>

            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function togglePasswordForm() {
        const section = document.getElementById('password-section');
        if (section) {
            const isHidden = section.style.display === 'none' || section.style.display === '';
            section.style.display = isHidden ? 'block' : 'none';
            if (isHidden) {
                document.getElementById('current_password')?.focus();
            }
        }
    }

    (function () {
        'use strict'
        const hideAlerts = (containerId) => {
            const alertList = document.querySelectorAll(`#${containerId} .alert-dismissible`);
            alertList.forEach(function (alert) {
                setTimeout(() => {
                    const alertInstance = bootstrap.Alert.getOrCreateInstance(alert);
                    if (alertInstance) {
                        alertInstance.close();
                    }
                }, 7000); // Increased to 7 seconds
            });
        };
        hideAlerts('messageAreaProfile');
        hideAlerts('messageAreaAddress');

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

         if(window.location.hash === '#address_form_anchor') { // Changed hash to match anchor
             const formElement = document.getElementById('address_form_anchor');
             if (formElement) {
                setTimeout(() => {
                    formElement.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    const firstInput = formElement.closest('form').querySelector('input:not([type=hidden])');
                     if (firstInput) firstInput.focus(); else document.getElementById('addr_street')?.focus(); // Fallback focus
                }, 150);
             }
         }
    })();
</script>

</body>
</html>
<?php
if ($pdo) { $pdo = null; }
?>