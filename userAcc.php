<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ***************************************************************

session_start();
// 1. Check User Authentication
if (!isset($_SESSION['user_id'])) {
    header("Location: signIn.php");
    exit();
}

// --- Configuration & DB Connection ---
$host = "localhost";
$db_user = "root";
$db_pass = "";
$database = "ABC_DB";
$pdo = null;
$dbError = '';
$formMessage = '';
$formMessageType = 'danger';
$uploadDir = 'uploads/';
$user_id = $_SESSION['user_id'];

// --- Define Page Categories for Sidenav ---
$categories = [ "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php", "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php" ];
$category_icons = [ "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film", "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill", "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill" ];

// --- Connect to Database & Fetch User Name ---
$userFirstName = 'Guest'; // Default greeting
try {
    $pdo = new PDO("mysql:host=$host;dbname=$database;charset=utf8mb4", $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

    // Fetch User's First Name if Logged In
    if (isset($_SESSION['user_id'])) {
        $userIdForGreeting = $_SESSION['user_id'];
        try {
            $stmtName = $pdo->prepare("SELECT First_name FROM UserTable WHERE User_ID = :userId LIMIT 1");
            $stmtName->bindParam(':userId', $userIdForGreeting, PDO::PARAM_INT);
            $stmtName->execute();
            $fetchedName = $stmtName->fetchColumn();
            if ($fetchedName) {
                $userFirstName = htmlspecialchars($fetchedName, ENT_QUOTES, 'UTF-8');
            } else {
                 $userFirstName = htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');
                 error_log("Could not find First_name for User_ID: " . $userIdForGreeting);
            }
        } catch (PDOException $nameError) {
            error_log("Error fetching user first name: " . $nameError->getMessage());
             $userFirstName = htmlspecialchars($_SESSION['username'] ?? 'Guest', ENT_QUOTES, 'UTF-8');
        }
    }

} catch (PDOException $e) {
    $dbError = "Database Connection failed: " . $e->getMessage();
    error_log("User Account DB Error: " . $e->getMessage());
    // Allow page load but show error
}

// ==============================================
// --- PROCESS FORM SUBMISSION (Update User) ---
// ==============================================
// (FORM PROCESSING PHP - Keep as is from previous version)
if ($pdo && $_SERVER['REQUEST_METHOD'] === 'POST') { try { $pdo->beginTransaction(); $first = trim(filter_input(INPUT_POST, 'first_name', FILTER_SANITIZE_STRING)); $last = trim(filter_input(INPUT_POST, 'last_name', FILTER_SANITIZE_STRING)); $email = trim(filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL)); $username = trim(filter_input(INPUT_POST, 'username', FILTER_SANITIZE_STRING)); $contact = preg_replace('/[^0-9+\-\s()]/', '', $_POST['contact_number'] ?? ''); $dob = trim($_POST['dob'] ?? ''); $street = trim(filter_input(INPUT_POST, 'street', FILTER_SANITIZE_STRING)); $barangay = trim(filter_input(INPUT_POST, 'barangay', FILTER_SANITIZE_STRING)); $city = trim(filter_input(INPUT_POST, 'city', FILTER_SANITIZE_STRING)); $province = trim(filter_input(INPUT_POST, 'province', FILTER_SANITIZE_STRING)); $zipcode = trim(filter_input(INPUT_POST, 'zipcode', FILTER_SANITIZE_STRING)); $oldProfilePic = filter_input(INPUT_POST, 'existing_profile_pic', FILTER_SANITIZE_STRING); if (empty($first) || empty($last) || empty($email) || empty($username) || empty($contact) || empty($dob) || empty($street) || empty($barangay) || empty($city) || empty($province) || empty($zipcode)) { throw new Exception("All fields except password and profile picture are required."); } if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { throw new Exception("Invalid Email format."); } if (!empty($dob) && !DateTime::createFromFormat('Y-m-d', $dob)) { throw new Exception("Invalid Date of Birth format (use YYYY-MM-DD)."); } $profile_path_sql = null; $newProfilePicPath = null; if (isset($_FILES['profile_pic']) && $_FILES['profile_pic']['error'] === UPLOAD_ERR_OK) { $fileTmpPath = $_FILES['profile_pic']['tmp_name']; $fileName = basename($_FILES['profile_pic']['name']); $fileSize = $_FILES['profile_pic']['size']; $fileType = mime_content_type($fileTmpPath); $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp']; $maxSize = 2 * 1024 * 1024; if (!in_array($fileType, $allowedTypes)) { throw new Exception("Invalid profile picture file type."); } if ($fileSize > $maxSize) { throw new Exception("Profile picture size exceeds limit (2MB)."); } $file_ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION)); if (!is_dir($uploadDir)) { mkdir($uploadDir, 0755, true); } $new_filename = "user_" . $user_id . "_" . uniqid() . '.' . $file_ext; $targetFilePath = rtrim($uploadDir, '/') . '/' . $new_filename; if (move_uploaded_file($fileTmpPath, $targetFilePath)) { $profile_path_sql = $targetFilePath; $newProfilePicPath = $targetFilePath; } else { throw new Exception("Failed to upload profile picture."); } } elseif (isset($_FILES['profile_pic']) && $_FILES['profile_pic']['error'] !== UPLOAD_ERR_NO_FILE) { throw new Exception("Error uploading profile picture: error code " . $_FILES['profile_pic']['error']); } else { $profile_path_sql = $oldProfilePic ?: null; } $update_user_sql = "UPDATE UserTable SET First_name=?, Last_name=?, Email=?, Username=?, Contact_number=?, Date_of_birth=?"; $params_user = [$first, $last, $email, $username, $contact ?: null, $dob ?: null]; if ($profile_path_sql !== null) { $update_user_sql .= ", Profile_Picture=?"; $params_user[] = $profile_path_sql; } $update_user_sql .= " WHERE User_ID=?"; $params_user[] = $user_id; $stmt_user = $pdo->prepare($update_user_sql); $stmt_user->execute($params_user); if ($newProfilePicPath && $oldProfilePic && $oldProfilePic !== $newProfilePicPath && file_exists($oldProfilePic)) { @unlink($oldProfilePic); } $sqlAddress = "INSERT INTO AddressTable (User_ID, Street_Address, Barangay, City, Province, Zip_code) VALUES (:user_id, :street, :barangay, :city, :province, :zipcode) ON DUPLICATE KEY UPDATE Street_Address = VALUES(Street_Address), Barangay = VALUES(Barangay), City = VALUES(City), Province = VALUES(Province), Zip_code = VALUES(Zip_code)"; $stmtAddress = $pdo->prepare($sqlAddress); $stmtAddress->execute([':user_id' => $user_id, ':street' => $street ?: null, ':barangay' => $barangay ?: null, ':city' => $city ?: null, ':province' => $province ?: null, ':zipcode' => $zipcode ?: null ]); $current_password = $_POST['current_password'] ?? ''; $new_password = $_POST['new_password'] ?? ''; $confirm_password = $_POST['confirm_password'] ?? ''; if (!empty($current_password) && !empty($new_password) && !empty($confirm_password)) { $stmt_pass_check = $pdo->prepare("SELECT Password FROM UserTable WHERE User_ID=?"); $stmt_pass_check->execute([$user_id]); $pass_row = $stmt_pass_check->fetch(); $hashed_password = $pass_row['Password'] ?? ''; if ($pass_row && password_verify($current_password, $hashed_password)) { if ($new_password === $confirm_password) { if (strlen($new_password) >= 6) { $new_hashed = password_hash($new_password, PASSWORD_DEFAULT); $update_pass = $pdo->prepare("UPDATE UserTable SET Password=? WHERE User_ID=?"); $update_pass->execute([$new_hashed, $user_id]); $formMessage .= ($formMessage ? "<br>" : "") . "Password successfully changed."; if(empty($formMessage)) $formMessageType = 'success'; } else { throw new Exception("New password must be at least 6 characters long."); } } else { throw new Exception("New passwords do not match."); } } else { throw new Exception("Current password provided is incorrect."); } } elseif (!empty($current_password) || !empty($new_password) || !empty($confirm_password)) { if (empty($current_password) || empty($new_password) || empty($confirm_password)) { throw new Exception("Please fill all three password fields to change password, or leave all three blank."); } } $pdo->commit(); if (empty($formMessage)) { $formMessage = "Profile updated successfully."; $formMessageType = 'success'; } } catch (Exception $e) { if ($pdo && $pdo->inTransaction()) { $pdo->rollBack(); } $formMessage = "Update failed: " . $e->getMessage(); $formMessageType = 'danger'; error_log("User Account Update Error (User ID $user_id): " . $e->getMessage()); } }


// ==============================================
// --- Fetch User Info for Display ---
// ==============================================
// (Fetch logic remains the same)
$userInfo = null; $addrInfo = null;
if($pdo) { try { $user_stmt = $pdo->prepare("SELECT * FROM UserTable WHERE User_ID=?"); $user_stmt->execute([$user_id]); $userInfo = $user_stmt->fetch(); $addr_stmt = $pdo->prepare("SELECT * FROM AddressTable WHERE User_ID=?"); $addr_stmt->execute([$user_id]); $addrInfo = $addr_stmt->fetch(); if (!$userInfo) { session_destroy(); header("Location: signIn.php?error=account_not_found"); exit(); } if (!$addrInfo) { $addrInfo = ['Street_Address' => '', 'Barangay' => '', 'City' => '', 'Province' => '', 'Zip_code' => '']; } } catch (PDOException $e) { $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching account details: " . $e->getMessage(); error_log("User Account Fetch Error (User ID $user_id): " . $e->getMessage()); $userInfo = $userInfo ?? ['User_ID'=> $user_id, 'First_name'=>'Error']; $addrInfo = $addrInfo ?? []; } }
else { $userInfo = ['User_ID'=> $user_id, 'First_name'=>'Error']; $addrInfo = []; }

$display_username = htmlspecialchars($userInfo['Username'] ?? 'User', ENT_QUOTES, 'UTF-8');
$currentPage = basename($_SERVER['PHP_SELF']);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Account - ABC|DB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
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
        .sidenav { position: fixed; top: 60px; left: 0; height: calc(100vh - 60px); width: 190px; background-color: #2e2e2e; display: flex; flex-direction: column; overflow-y: hidden; overflow-x: hidden; z-index: 1000; border-right: 1px solid #444; box-sizing: border-box; }
        .sidenav .logo-container { padding: 15px 15px 15px 15px; text-align: center; border-bottom: 1px solid #444; margin-bottom: 10px; flex-shrink: 0; }
        .sidenav .logo { max-width: 70%; height: auto; }
        .sidenav-links { flex-grow: 1; overflow-y: auto; }
        .sidenav a { padding: 12px 20px; text-decoration: none; font-size: 16px; color: #e0e0e0; display: flex; align-items: flex-start; gap: 10px; transition: background-color 0.2s ease, color 0.2s ease; white-space: normal; word-wrap: break-word; overflow-wrap: break-word; border-left: 3px solid transparent; }
        .sidenav a span{ display: inline-block; line-height: 1.3; }
        .sidenav a i { width: 1.2em; text-align: center; flex-shrink: 0; font-size: 1.1em; margin-top: 0.15em; }
        .sidenav a:hover { background-color: rgba(255, 255, 255, 0.1); color: #fff; border-left-color: #555; }
        .sidenav a.active { background-color: rgba(0, 0, 0, 0.3); color: #fff; font-weight: bold; border-left-color: #4a90e2; }
        .sidenav .ask-us-section, .sidenav .about-section, .sidenav .logout-section { padding-top: 10px; margin-top: 10px; border-top: 1px solid #444; flex-shrink: 0; }
        .sidenav .ask-us-section a, .sidenav .about-section a { color: #adb5bd; }
        .sidenav .ask-us-section a:hover, .sidenav .about-section a:hover { color: #fff; background-color: rgba(255, 255, 255, 0.05); border-left-color: #6c757d; }
        .sidenav .ask-us-section a.active, .sidenav .about-section a.active { color: #fff; background-color: rgba(0, 0, 0, 0.3); border-left-color: #4a90e2; font-weight: bold; }
        .sidenav .logout-section a { color: #ffc107; }
        .sidenav .logout-section a:hover { color: #fff; background-color: rgba(255, 193, 7, 0.2); border-left-color: #ffc107; }

        /* UPDATED: Footer styles */
        footer {
            padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center;
            z-index: 1000; position: relative; margin-top: auto; font-size: 14px;
            margin-left: 190px; /* Match sidenav width */
            width: calc(100% - 190px); /* Calculate remaining width */
            box-sizing: border-box; /* Include padding in width calc if added later */
        }

        .main {
             margin-left: 190px; /* Match reverted sidenav width */
             padding: 20px 30px; box-sizing: border-box; flex: 1;
             width: calc(100% - 190px); /* Match reverted sidenav width */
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

        /* --- Responsive Styles --- */
         @media (max-width: 992px) { /* Collapse sidenav to icons */
             .sidenav { width: 60px; }
             .sidenav .logo-container { display: none; }
             .sidenav a span { display: none; }
             .sidenav .logout-section span { display: none; } /* Hide logout text */
             .sidenav a { padding: 10px 0; justify-content: center; gap: 0; }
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
             .account-card { max-width: 100%; }
             footer { margin-left: 0; width: 100%; } /* Footer takes full width */
         }
         @media (max-width: 480px) {
             .main h2 { font-size: 1.4em; }
         }
    </style>
</head>
<body>

<header>
    <div class="header-left"></div>
    <div class="header-right">
        <a href="userCart.php" class="nav-button <?= ($currentPage === 'userCart.php') ? 'active' : '' ?>" aria-label="View Cart"><i class="bi bi-cart"></i> Cart</a>
        <a href="userOrders.php" class="nav-button <?= ($currentPage === 'userOrders.php') ? 'active' : '' ?>" aria-label="My Orders"><i class="bi bi-box-seam"></i> Orders</a>
        <a href="userAcc.php" class="nav-button <?= ($currentPage === 'userAcc.php') ? 'active' : '' ?>" aria-label="My Account"><i class="bi bi-person-fill"></i> Account</a>
    </div>
</header>

<div class="sidenav">
    <div class="logo-container">
       <a href="Home2.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a>
    </div>
    <div class="sidenav-links">
        <?php
        // Category links
        foreach ($categories as $name => $link) {
            $isActive = ''; // No category active on account page
            $iconClass = $category_icons[$name] ?? $category_icons['Default'];
            echo "<a href='$link' class='$isActive' title='" . htmlspecialchars($name) . "'>";
            echo "<i class='$iconClass'></i>";
            echo "<span>" . htmlspecialchars($name) . "</span>";
            echo "</a>";
        }
        ?>
    </div>
    <div class="ask-us-section">
         <a href="contact.php" title="Ask Us" class="<?= ($currentPage === 'contact.php') ? 'active' : '' ?>">
             <i class="bi bi-question-circle-fill"></i>
             <span>Ask Us</span>
        </a>
    </div>
    <div class="about-section">
         <a href="abcdb.php" title="About Us" class="<?= ($currentPage === 'abcdb.php') ? 'active' : '' ?>">
             <i class="bi bi-info-circle-fill"></i>
             <span>About Us</span>
        </a>
    </div>
<div class="logout-section">
        <a href="logout.php" title="Logout">
             <i class="bi bi-box-arrow-right"></i>
             <span>Logout</span>
        </a>
    </div>
</div>

<div class="main">
    <div class="container-fluid">
        <div class="row justify-content-center">
            <div class="col-lg-10 col-xl-9">

                <div style="text-align: center;"><h2 class="mb-4">My Account</h2></div>

                <div id="messageArea">
                    <?php if (!empty($dbError)): ?><div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError) ?></div><?php endif; ?>
                    <?php if (!empty($formMessage)): ?>
                        <div class='alert alert-<?= $formMessageType ?> alert-dismissible fade show' role='alert'>
                            <?= htmlspecialchars($formMessage) ?>
                            <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if ($userInfo): // Only show card if user info loaded ?>
                <div class="card account-card mb-4">
                    <div class="card-body p-4 p-md-5">
                        <div class="text-center mb-4">
                             <?php if (!empty($userInfo['Profile_Picture']) && file_exists($userInfo['Profile_Picture'])): ?><img src="<?= htmlspecialchars($userInfo['Profile_Picture']) ?>?t=<?= time() ?>" class="profile-pic-display" alt="Profile Picture"><?php else: ?><div class="profile-pic-placeholder"><i class="bi bi-person-circle"></i></div><?php endif; ?>
                            <h4><?= htmlspecialchars($userInfo['First_name'] . ' ' . $userInfo['Last_name']) ?></h4><p class="text-muted mb-0">@<?= htmlspecialchars($userInfo['Username']) ?></p>
                        </div>
                        <form method="POST" action="userAcc.php" enctype="multipart/form-data" class="needs-validation" novalidate><input type="hidden" name="existing_profile_pic" value="<?= htmlspecialchars($userInfo['Profile_Picture'] ?? '') ?>"><div class="row g-3"><h5 class="form-section-title col-12 mt-4">Personal Information</h5><div class="col-md-6 mb-3"><label for="first_name" class="form-label">First Name</label><input type="text" id="first_name" name="first_name" class="form-control" required maxlength="50" value="<?= htmlspecialchars($userInfo['First_name'] ?? '') ?>"></div><div class="col-md-6 mb-3"><label for="last_name" class="form-label">Last Name</label><input type="text" id="last_name" name="last_name" class="form-control" required maxlength="50" value="<?= htmlspecialchars($userInfo['Last_name'] ?? '') ?>"></div><div class="col-md-6 mb-3"><label for="dob" class="form-label">Date of Birth</label><input type="date" id="dob" name="dob" class="form-control" required value="<?= htmlspecialchars($userInfo['Date_of_birth'] ?? '') ?>"></div><div class="col-md-6 mb-3"><label for="contact_number" class="form-label">Contact Number</label><input type="tel" id="contact_number" name="contact_number" class="form-control" required pattern="[0-9\s+\-()]*" maxlength="20" value="<?= htmlspecialchars($userInfo['Contact_number'] ?? '') ?>"></div><h5 class="form-section-title col-12 mt-4">Account Details</h5><div class="col-md-6 mb-3"><label for="email" class="form-label">Email Address</label><input type="email" id="email" name="email" class="form-control" required maxlength="100" value="<?= htmlspecialchars($userInfo['Email'] ?? '') ?>"></div><div class="col-md-6 mb-3"><label for="username" class="form-label">Username</label><input type="text" id="username" name="username" class="form-control" required maxlength="50" value="<?= htmlspecialchars($userInfo['Username'] ?? '') ?>"></div><div class="col-md-6 mb-3"><label for="profile_pic" class="form-label">Change Profile Picture</label><input class="form-control" type="file" id="profile_pic" name="profile_pic" accept="image/jpeg,image/png,image/gif,image/webp"><div class="form-text">Max 2MB. JPG, PNG, GIF, WEBP.</div></div><h5 class="form-section-title col-12 mt-4">Shipping Address</h5><div class="col-12 mb-3"><label for="street" class="form-label">Street Address</label><input type="text" id="street" name="street" class="form-control" required maxlength="100" value="<?= htmlspecialchars($addrInfo['Street_Address'] ?? '') ?>"></div><div class="col-md-6 mb-3"><label for="barangay" class="form-label">Barangay</label><input type="text" id="barangay" name="barangay" class="form-control" required maxlength="50" value="<?= htmlspecialchars($addrInfo['Barangay'] ?? '') ?>"></div><div class="col-md-6 mb-3"><label for="city" class="form-label">City / Municipality</label><input type="text" id="city" name="city" class="form-control" required maxlength="50" value="<?= htmlspecialchars($addrInfo['City'] ?? '') ?>"></div><div class="col-md-6 mb-3"><label for="province" class="form-label">Province</label><input type="text" id="province" name="province" class="form-control" required maxlength="50" value="<?= htmlspecialchars($addrInfo['Province'] ?? '') ?>"></div><div class="col-md-6 mb-3"><label for="zipcode" class="form-label">Zip Code</label><input type="text" id="zipcode" name="zipcode" class="form-control" required pattern="\d{4,10}" maxlength="10" value="<?= htmlspecialchars($addrInfo['Zip_code'] ?? '') ?>"></div> <div class="col-12 mt-3 text-center"><button type="button" class="btn btn-link" onclick="togglePasswordForm()"><i class="bi bi-key-fill"></i> Change Password</button></div> <div id="password-section" class="col-12" style="display: none;"> <hr> <h5 class="form-section-title">Update Password</h5> <div class="row g-3"> <div class="col-md-4 mb-3"><label for="current_password" class="form-label">Current Password</label><input type="password" id="current_password" name="current_password" class="form-control"><div class="form-text">Required to set a new password.</div></div> <div class="col-md-4 mb-3"><label for="new_password" class="form-label">New Password</label><input type="password" id="new_password" name="new_password" class="form-control" minlength="6"><div class="form-text">Minimum 6 characters.</div></div> <div class="col-md-4 mb-3"><label for="confirm_password" class="form-label">Confirm New Password</label><input type="password" id="confirm_password" name="confirm_password" class="form-control" minlength="6"></div> </div> </div> <div class="col-12 mt-4 text-center"><button type="submit" class="btn btn-primary btn-lg btn-save-changes"><i class="bi bi-save-fill"></i> Save Changes</button></div></div></form>
                        </div> </div> <?php else: // If $userInfo is null/false ?>
                 <div class="alert alert-danger text-center">Could not load your account information. Please try again later or contact support.</div>
                <?php endif; ?>
            </div> </div> </div> </div><footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved.</p>
</footer>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script> function togglePasswordForm() { const section = document.getElementById('password-section'); section.style.display = section.style.display === 'none' ? 'block' : 'none'; } $(document).ready(function() { setTimeout(function() { $('#messageArea .alert-success, #messageArea .alert-danger, #messageArea .alert-warning').fadeOut('slow'); }, 5000); }); </script>

</body>
</html>
<?php
if ($pdo) { $pdo = null; } // Close connection
?>