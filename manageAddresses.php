<?php
// error_reporting(E_ALL); // Enable for debugging if needed
// ini_set('display_errors', 1); // Enable for debugging if needed

session_start();

// 1. Check Admin Authentication
if (!isset($_SESSION['admin_id'])) {
    header("Location: signIn.php"); // Redirect to your admin login page
    exit();
}

// --- Configuration & DB Connection (Use your actual connection details) ---
$host = "localhost";
$username = "root";
$password = "";
$database = "ABC_DB";
$pdo = null;
$dbError = '';

try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    // In a real app, log this error and show a user-friendly message
    die("Database Connection failed: " . $e->getMessage()); // Simple die for example
}

// --- Initializations ---
$userId = filter_input(INPUT_GET, 'user_id', FILTER_VALIDATE_INT);
$userInfo = null;
$addresses = [];
$editingAddress = null; // Holds address data if editing
$formError = '';
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);

// --- Define Admin Links & Current Page for Sidenav ---
$admin_links = [
    "Dashboard" => "adminHome.php",
    "Users" => "adminUser.php", // Parent page
    "Products" => "adminProduct.php",
    "Orders" => "adminOrders.php",
    "Messages" => "adminMessages.php",
    "Reports" => "adminReports.php"
];
// Set 'Users' as active since this is related to user management
$currentPage = "adminUser.php";
$admin_username = htmlspecialchars($_SESSION['admin_username'] ?? 'Admin', ENT_QUOTES, 'UTF-8');

// --- Validate User ID ---
if (!$userId) {
    $_SESSION['flash_error'] = "Invalid or missing User ID.";
    header("Location: adminUser.php"); // Redirect back to user list
    exit();
}

// --- Fetch User Info (for display) ---
try {
    $stmtUser = $pdo->prepare("SELECT User_ID, First_name, Last_name, Username FROM UserTable WHERE User_ID = ?");
    $stmtUser->execute([$userId]);
    $userInfo = $stmtUser->fetch();
    if (!$userInfo) {
        $_SESSION['flash_error'] = "User with ID $userId not found.";
        header("Location: adminUser.php");
        exit();
    }
} catch (PDOException $e) {
    // Log error
    die("Error fetching user information: " . $e->getMessage());
}


// ==============================================
// --- PROCESS ACTIONS (Add, Update, Delete Address) ---
// ==============================================

// --- Handle POST Requests (Add / Update) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $addressId = filter_input(INPUT_POST, 'Address_ID', FILTER_VALIDATE_INT); // For updates
    $street = trim(filter_input(INPUT_POST, 'Street_Address', FILTER_SANITIZE_STRING));
    $barangay = trim(filter_input(INPUT_POST, 'Barangay', FILTER_SANITIZE_STRING));
    $city = trim(filter_input(INPUT_POST, 'City', FILTER_SANITIZE_STRING));
    $province = trim(filter_input(INPUT_POST, 'Province', FILTER_SANITIZE_STRING));
    $zip = trim(filter_input(INPUT_POST, 'Zip_code', FILTER_SANITIZE_STRING));

    // Basic Validation
    if (empty($street)) $formError = 'Street Address is required.';
    elseif (empty($barangay)) $formError = 'Barangay is required.';
    elseif (empty($city)) $formError = 'City / Municipality is required.';
    elseif (empty($province)) $formError = 'Province is required.';
    elseif (empty($zip)) $formError = 'Zip Code is required.';
    // Add more validation as needed (e.g., zip code format)

    if (empty($formError)) {
        try {
            if ($_POST['action'] === 'add_address' && !$addressId) {
                // --- ADD ADDRESS ---
                $sql = "INSERT INTO AddressTable (User_ID, Street_Address, Barangay, City, Province, Zip_code)
                        VALUES (:user_id, :street, :barangay, :city, :province, :zip)";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    ':user_id' => $userId,
                    ':street' => $street,
                    ':barangay' => $barangay,
                    ':city' => $city,
                    ':province' => $province,
                    ':zip' => $zip
                ]);
                $_SESSION['flash_message'] = "Address added successfully for user " . htmlspecialchars($userInfo['Username']) . ".";

            } elseif ($_POST['action'] === 'update_address' && $addressId) {
                // --- UPDATE ADDRESS ---
                 // Verify address belongs to the user first (Security)
                $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM AddressTable WHERE Address_ID = ? AND User_ID = ?");
                $stmtCheck->execute([$addressId, $userId]);
                if ($stmtCheck->fetchColumn() > 0) {
                    $sql = "UPDATE AddressTable SET
                                Street_Address = :street,
                                Barangay = :barangay,
                                City = :city,
                                Province = :province,
                                Zip_code = :zip
                            WHERE Address_ID = :address_id AND User_ID = :user_id"; // Double check User_ID
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([
                        ':street' => $street,
                        ':barangay' => $barangay,
                        ':city' => $city,
                        ':province' => $province,
                        ':zip' => $zip,
                        ':address_id' => $addressId,
                        ':user_id' => $userId
                    ]);
                    $_SESSION['flash_message'] = "Address (ID: $addressId) updated successfully.";
                } else {
                     $_SESSION['flash_error'] = "Address ID $addressId not found or does not belong to this user.";
                }
            } else {
                 $_SESSION['flash_error'] = "Invalid action specified.";
            }

            // Redirect to clear POST data and show message
            header("Location: manageAddresses.php?user_id=" . $userId);
            exit();

        } catch (PDOException $e) {
            // Log error
            $formError = "Database error saving address: " . $e->getMessage();
            // Repopulate form fields for correction (if needed, more complex for edit)
            $editingAddress = $_POST; // Basic repopulation
            $editingAddress['Address_ID'] = $addressId; // Keep ID if it was an update
        }
    } else {
         // Validation failed - repopulate form for correction
         $editingAddress = $_POST;
         $editingAddress['Address_ID'] = $addressId;
    }
} // End POST handling

// --- Handle GET Requests (Delete / Edit Prep) ---
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (isset($_GET['delete_addr_id'])) {
        // --- DELETE ADDRESS ---
        $deleteAddrId = filter_input(INPUT_GET, 'delete_addr_id', FILTER_VALIDATE_INT);
        if ($deleteAddrId) {
            try {
                // Verify address belongs to the user before deleting (Security)
                 $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM AddressTable WHERE Address_ID = ? AND User_ID = ?");
                 $stmtCheck->execute([$deleteAddrId, $userId]);
                 if ($stmtCheck->fetchColumn() > 0) {
                    $stmtDelete = $pdo->prepare("DELETE FROM AddressTable WHERE Address_ID = ? AND User_ID = ?");
                    $stmtDelete->execute([$deleteAddrId, $userId]);
                    $_SESSION['flash_message'] = "Address (ID: $deleteAddrId) deleted successfully.";
                 } else {
                    $_SESSION['flash_error'] = "Address ID $deleteAddrId not found or does not belong to this user.";
                 }
            } catch (PDOException $e) {
                // Log error
                $_SESSION['flash_error'] = "Error deleting address: " . $e->getMessage();
            }
            // Redirect to clear GET parameters and show message
            header("Location: manageAddresses.php?user_id=" . $userId);
            exit();
        }
    } elseif (isset($_GET['edit_addr_id'])) {
        // --- PREPARE FOR EDIT ---
        $editAddrId = filter_input(INPUT_GET, 'edit_addr_id', FILTER_VALIDATE_INT);
        if ($editAddrId) {
             try {
                // Fetch the specific address to edit, ensuring it belongs to the user
                $stmtEdit = $pdo->prepare("SELECT * FROM AddressTable WHERE Address_ID = ? AND User_ID = ?");
                $stmtEdit->execute([$editAddrId, $userId]);
                $editingAddress = $stmtEdit->fetch();
                if (!$editingAddress) {
                     $_SESSION['flash_error'] = "Address ID $editAddrId not found or does not belong to this user.";
                     // Optionally redirect, or just don't populate the edit form
                     header("Location: manageAddresses.php?user_id=" . $userId);
                     exit();
                }
             } catch (PDOException $e) {
                  // Log error
                  $dbError .= "Error fetching address for editing: " . $e->getMessage();
                  $editingAddress = null; // Don't populate form on error
             }
        }
    }
} // End GET handling


// --- Fetch Existing Addresses for Display ---
// Always fetch after potential POST/GET actions have modified data
try {
    $stmtAddresses = $pdo->prepare("SELECT * FROM AddressTable WHERE User_ID = ? ORDER BY Address_ID ASC");
    $stmtAddresses->execute([$userId]);
    $addresses = $stmtAddresses->fetchAll();
} catch (PDOException $e) {
    // Log error
    $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching addresses: " . $e->getMessage();
    $addresses = []; // Ensure it's an empty array on error
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Addresses for <?= htmlspecialchars($userInfo['Username']) ?> - Admin ABC|DB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <style>
        /* --- Base Admin Layout Styles (Copied from adminUser.php) --- */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        html { box-sizing: border-box; }
        *, *:before, *:after { box-sizing: inherit; }
        body { display: flex; flex-direction: column; min-height: 100vh; padding-top: 60px; /* Body padding for fixed header */ }
        header { background-color: #2e2e2e; color: white; padding: 10px 20px; position: fixed; top: 0; left: 0; width: 100%; z-index: 1020; display: flex; justify-content: space-between; align-items: center; box-sizing: border-box; height: 60px; }
        .header-left { font-weight: bold; font-size: 1.2em; } /* Admin title */
        .header-right { display: flex; align-items: center; gap: 15px; }
        .sidenav { position: fixed; top: 60px; left: 0; height: calc(100vh - 60px); width: 190px; background-color: #2e2e2e; display: flex; flex-direction: column; overflow-y: hidden; overflow-x: hidden; z-index: 1000; border-right: 1px solid #444; box-sizing: border-box; }
        .sidenav .logo-container { padding: 15px; text-align: center; border-bottom: 1px solid #444; margin-bottom: 10px; flex-shrink: 0; }
        .sidenav .logo { max-width: 70%; height: auto; }
        .sidenav-links { flex-grow: 1; overflow-y: auto; }
        .sidenav a { padding: 12px 20px; text-decoration: none; font-size: 16px; color: #e0e0e0; display: flex; align-items: flex-start; gap: 10px; transition: background-color 0.2s ease, color 0.2s ease; white-space: normal; word-wrap: break-word; overflow-wrap: break-word; border-left: 3px solid transparent; }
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
        .card { border: none; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 2rem;} /* Added margin-bottom to card */
        .card-header { font-weight: bold; }
        .table-container { margin-top: 30px; background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); } /* Used for table card */
        .table th, .table td { vertical-align: middle; font-size: 0.95em; }
        .table thead th { background-color: #343a40; color: #fff; }
        .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; margin-right: 5px; }
        .alert { margin-bottom: 20px; }
        .form-section-title { margin-top: 1.5rem; margin-bottom: 0.5rem; font-weight: bold; color: #555; border-bottom: 1px solid #eee; padding-bottom: 5px; }
        .action-buttons form { display: inline-block; margin-left: 5px;}
        .action-buttons .btn-sm { margin-right: 5px; margin-bottom: 5px; } /* Ensure buttons wrap nicely */
        .breadcrumb { background-color: transparent; padding: 0 0 1rem 0; } /* Simple breadcrumb style */
        /* --- Responsive Styles --- */
        @media (max-width: 992px) {
            .sidenav { width: 60px; }
            .sidenav .logo-container { display: none; }
            .sidenav a span { display: none; }
            .sidenav .logout-section span { display: none; }
            .sidenav a { padding: 10px 0; justify-content: center; gap: 0; }
            .sidenav a i { margin-right: 0; font-size: 1.5em; }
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
        <span>Logged in as: <?php echo $admin_username; ?></span>
    </div>
</header>

<div class="sidenav">
    <div class="logo-container"><a href="adminHome.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a></div>
    <div class="sidenav-links">
        <?php
        // Main Admin Links - Loop using $admin_links and $currentPage defined above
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
    <div style="text-align: center;">
        <br><h2>Manage Addresses for <?= htmlspecialchars($userInfo['First_name'] . ' ' . $userInfo['Last_name']) ?> (<?= htmlspecialchars($userInfo['Username']) ?>)</h2>
    </div>
    <p class="text-center"><a href="adminUser.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i> Back to User List</a></p>

    <div id="messageArea" class="container" style="max-width: 800px;"> <?php if (!empty($dbError)): ?><div class='alert alert-danger' role='alert'>Database Error: <?= nl2br(htmlspecialchars($dbError)) ?></div><?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
    </div>

    <div class="card table-container"> <div class="card-header"><i class="bi bi-geo-alt-fill"></i> Existing Addresses</div>
        <div class="card-body">
            <?php if (empty($addresses) && empty($dbError)): ?>
                <p class="text-muted">No addresses found for this user.</p>
            <?php elseif (!empty($addresses)): ?>
                <div class="table-responsive">
                    <table class="table table-striped table-bordered">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Street Address</th>
                                <th>Barangay</th>
                                <th>City / Municipality</th>
                                <th>Province</th>
                                <th>Zip Code</th>
                                <th>Actions</th>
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
                                    <td class="action-buttons">
                                        <a href="manageAddresses.php?user_id=<?= $userId ?>&edit_addr_id=<?= $address['Address_ID'] ?>#addressForm" class="btn btn-warning btn-sm" title="Edit Address">
                                            <i class="bi bi-pencil-fill"></i> Edit
                                        </a>
                                        <a href="manageAddresses.php?user_id=<?= $userId ?>&delete_addr_id=<?= $address['Address_ID'] ?>" class="btn btn-danger btn-sm"
                                           onclick="return confirm('Are you sure you want to delete address ID <?= $address['Address_ID'] ?>? This cannot be undone.')" title="Delete Address">
                                            <i class="bi bi-trash-fill"></i> Delete
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div> <div class="card" id="addressForm">
        <div class="card-header <?= $editingAddress ? 'bg-warning text-dark' : 'bg-success text-white' ?>">
             <i class="bi <?= $editingAddress ? 'bi-pencil-square' : 'bi-plus-circle-fill' ?>"></i>
             <?= $editingAddress ? 'Edit Address (ID: ' . htmlspecialchars($editingAddress['Address_ID']) . ')' : 'Add New Address' ?>
        </div>
        <div class="card-body">
            <?php if (!empty($formError)): ?>
                <div class='alert alert-warning' role='alert'><?= htmlspecialchars($formError) ?></div>
            <?php endif; ?>

            <form method="post" action="manageAddresses.php?user_id=<?= $userId ?>" class="row g-3">
                 <input type="hidden" name="action" value="<?= $editingAddress ? 'update_address' : 'add_address' ?>">
                 <?php if ($editingAddress): ?>
                    <input type="hidden" name="Address_ID" value="<?= htmlspecialchars($editingAddress['Address_ID']) ?>">
                 <?php endif; ?>

                 <div class="col-12">
                    <label for="street" class="form-label">Street Address</label>
                    <input type="text" id="street" name="Street_Address" class="form-control" required maxlength="100" value="<?= htmlspecialchars($editingAddress['Street_Address'] ?? '') ?>">
                 </div>
                 <div class="col-md-6">
                    <label for="barangay" class="form-label">Barangay</label>
                    <input type="text" id="barangay" name="Barangay" class="form-control" required maxlength="50" value="<?= htmlspecialchars($editingAddress['Barangay'] ?? '') ?>">
                 </div>
                 <div class="col-md-6">
                    <label for="city" class="form-label">City / Municipality</label>
                    <input type="text" id="city" name="City" class="form-control" required maxlength="50" value="<?= htmlspecialchars($editingAddress['City'] ?? '') ?>">
                 </div>
                 <div class="col-md-6">
                    <label for="province" class="form-label">Province</label>
                    <input type="text" id="province" name="Province" class="form-control" required maxlength="50" value="<?= htmlspecialchars($editingAddress['Province'] ?? '') ?>">
                 </div>
                 <div class="col-md-6">
                    <label for="zip" class="form-label">Zip Code</label>
                    <input type="text" id="zip" name="Zip_code" class="form-control" required maxlength="10" value="<?= htmlspecialchars($editingAddress['Zip_code'] ?? '') ?>">
                 </div>

                 <div class="col-12 text-end mt-3">
                     <?php if ($editingAddress): ?>
                        <a href="manageAddresses.php?user_id=<?= $userId ?>" class="btn btn-outline-secondary me-2">Cancel Edit</a>
                     <?php endif; ?>
                    <button type="submit" class="btn <?= $editingAddress ? 'btn-primary' : 'btn-success' ?>">
                        <i class="bi <?= $editingAddress ? 'bi-check-lg' : 'bi-plus-lg' ?>"></i> <?= $editingAddress ? 'Update Address' : 'Add Address' ?>
                    </button>
                 </div>
            </form>
        </div>
    </div> </div> <footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved. Admin Panel.</p>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Auto-hide flash messages
    setTimeout(function() {
        // Use Bootstrap 5's method to close alerts
        const alerts = document.querySelectorAll('#messageArea .alert-dismissible');
        alerts.forEach(alert => {
           bootstrap.Alert.getOrCreateInstance(alert).close();
        });
    }, 5000);

     // If URL has #addressForm (from clicking Edit), scroll to it
     if(window.location.hash === '#addressForm') {
         const formElement = document.getElementById('addressForm');
         if (formElement) {
            // Scroll after a short delay to ensure DOM is ready
            setTimeout(() => {
                 formElement.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }, 150);
         }
     }
</script>

</body>
</html>
<?php
// Close connection if opened
if ($pdo) { $pdo = null; }
?>