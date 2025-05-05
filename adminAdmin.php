<?php
// adminAdmins.php - View Administrators List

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
    // Redirect non-admins
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        http_response_code(403); header('Content-Type: application/json');
        $message = isset($_SESSION['user_id']) ? 'Access denied. Admin privileges required.' : 'Authentication required.';
        echo json_encode(['success' => false, 'message' => $message]); exit;
    } else {
        header("Location: signIn.php"); // Redirect to login
        exit();
    }
}
$loggedInUserId = $_SESSION['user_id']; // Get logged-in admin's ID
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
    error_log("Admin Admins Page DB Connection Error: " . $e->getMessage());
    $pdo = null; // Prevent further DB operations
}

// --- Initialize Variables ---
// No need for editUser, editing flag, or formError here anymore
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']); // For messages redirected from edit page
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);     // For messages redirected from edit page
$users = []; // Initialize users array (will hold only admins)


// --- Define Page Info for Navigation ---
$pageTitle = "Manage Administrators";
$currentPage = basename($_SERVER['PHP_SELF']); // adminAdmins.php
$admin_username = htmlspecialchars($_SESSION['username'] ?? 'Admin', ENT_QUOTES, 'UTF-8');


// ==============================================
// --- PROCESS ACTIONS (Fetch Admin List) ---
// ==============================================
if ($pdo && !$dbError) {

    // --- Fetch ALL Admins for Display Table ---
    try {
         $sqlAdmins = "SELECT u.UserID, u.First_name, u.Last_name, u.Email, u.Username, u.Contact_number, u.Date_of_birth
                       FROM Users u
                       WHERE u.UserTypeID = ? -- Filter specifically for Admins
                       ORDER BY u.Last_name ASC, u.First_name ASC";
         $stmtDisplay = $pdo->prepare($sqlAdmins);
         $stmtDisplay->execute([$adminTypeId]);
         $users = $stmtDisplay->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {
        error_log("Error fetching administrator data for table display: " . $e->getMessage());
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching administrator data for display.";
        $users = []; // Ensure users array is empty on error
    }

} // End of check for $pdo && !$dbError
else {
    // No DB connection or initial setup failed
    $users = [];
}


// --- Include Admin Navigation ---
$admin_links = [ // Ensure this list is accurate and includes this page
    "Dashboard" => "adminHome.php",
    "Manage Customers" => "adminUser.php",
    "Manage Admins" => "adminAdmins.php", // This page should be marked active
    "Products" => "adminProduct.php",
    "Product Images" => "adminProductImages.php",
    "Orders" => "adminOrders.php",
    "Purchasing" => "adminPurchaseOrder.php",
    "Suppliers" => "adminSuppliers.php",
    "Messages" => "adminMessages.php",
    "Reports" => "adminReports.php",
    "Activity Log" => "adminActivity.php"
];
// Assumes adminNav.php exists and includes the necessary HTML <head>,<body> start, header, and sidebar structure
require 'adminNav.php'; // MAKE SURE THE PATH IS CORRECT

?>
    <style>
        /* --- Paste the same CSS from the previous version here if needed --- */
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
        .table-container { margin-top: 30px; background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); overflow-x: auto; }
        .table th, .table td { vertical-align: middle; font-size: 0.95em; white-space: nowrap; }
        .table thead th { background-color: #343a40; color: #fff; border-color: #454d55; }
        .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; margin-right: 5px; margin-bottom: 5px; white-space: nowrap; }
        .alert { margin-bottom: 20px; }
        .fst-italic { font-style: italic !important; }
        .badge.bg-info { font-size: 0.75em; vertical-align: middle; } /* Style the 'You' badge */

        /* Responsive Adjustments */
        @media (max-width: 992px) {
            .sidenav { width: 60px; }
            .sidenav .logo-container { display: none; }
            .sidenav a span { display: none; }
            .sidenav .logout-section span { display: none; }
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
            body { padding-top: 0; } /* Remove top padding as header becomes static */
            header { position: static; height: auto; flex-direction: column; align-items: stretch; }
            .header-right { margin-top: 10px; width: 100%; justify-content: space-between;}
            .sidenav { display: none; /* Hide sidenav completely on smaller screens */ }
            .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; }
            .main h2 { font-size: 1.6em; }
            footer { margin-left: 0; width: 100%; }
            .table th, .table td { white-space: normal; } /* Allow text wrap in table cells */
        }
        @media (max-width: 480px) {
            .main h2 { font-size: 1.4em; }
            .table th, .table td { font-size: 0.85em; }
        }
    </style>
    <div class="main">
    <div style="text-align: center;"><h2><?php echo htmlspecialchars($pageTitle); ?></h2></div>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?>
            <div class='alert alert-danger fw-bold' role='alert'><?php echo nl2br(htmlspecialchars($dbError)); ?></div>
        <?php endif; ?>
        <?php if (!empty($flashMessage)): ?>
            <div class='alert alert-success alert-dismissible fade show' role='alert'>
                <?php echo htmlspecialchars($flashMessage); ?>
                <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
            </div>
        <?php endif; ?>
        <?php if (!empty($flashError)): ?>
            <div class='alert alert-danger alert-dismissible fade show' role='alert'>
                <?php echo htmlspecialchars($flashError); ?>
                <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
            </div>
        <?php endif; ?>
    </div>

    <div class="card table-container mt-4">
         <div class="card-header bg-light d-flex justify-content-between align-items-center">
             <span><i class="bi bi-person-badge-fill"></i> Administrators List</span>
         </div>
         <div class="card-body">
             <p class="text-muted small fst-italic">
                 This table lists all registered administrators. Use the 'Edit My Details' button to modify your own profile information.
             </p>
            <div class="table-responsive">
                <table id="adminUserTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Full Name</th>
                            <th>Email</th>
                            <th>Username</th>
                            <th>Contact</th>
                            <th>DOB</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($users)): // Loop through the fetched administrator data ?>
                            <?php foreach ($users as $user): ?>
                                <?php $isCurrentUser = ($loggedInUserId == $user['UserID']); // Check if this row is the currently logged-in user ?>
                                <tr class="<?= $isCurrentUser ? 'table-active' : '' ?>">
                                    <td><?= htmlspecialchars($user['UserID']) ?></td>
                                    <td>
                                        <?= htmlspecialchars($user['First_name'] . " " . $user['Last_name']) ?>
                                        <?php if ($isCurrentUser): ?>
                                            <span class="badge bg-info text-dark ms-1">You</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($user['Email']) ?></td>
                                    <td><?= htmlspecialchars($user['Username']) ?></td>
                                    <td><?= htmlspecialchars($user['Contact_number'] ?? 'N/A') ?></td>
                                    <td><?= !empty($user['Date_of_birth']) ? htmlspecialchars(date('M d, Y', strtotime($user['Date_of_birth']))) : 'N/A' ?></td>
                                    <td class="text-center text-nowrap">
                                        <?php if ($isCurrentUser): // Show Edit button ONLY for the logged-in user's own row ?>
                                            <a href="editAdminProfile.php?user_id=<?= htmlspecialchars($user['UserID']) ?>" class="btn btn-warning btn-sm" title="Edit My Profile">
                                                <i class="bi bi-pencil-fill"></i> Edit My Details
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted fst-italic small">No actions available</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                         <?php elseif (empty($dbError)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted">No administrator accounts found.</td>
                            </tr>
                        <?php else: ?>
                             <tr>
                                <td colspan="7" class="text-center text-danger">Could not retrieve administrator list due to a database error.</td>
                            </tr>
                         <?php endif; ?>
                    </tbody>
                </table>
            </div> </div> </div> </div> <?php
// Assumes adminFooter.php exists and includes closing </body>, </html> tags
require 'adminFooter.php'; // MAKE SURE THE PATH IS CORRECT
?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.bootstrap5.js"></script>

<script>
    (function () {
        'use strict';

        // Initialize DataTables for the administrator list
        try {
             if ($.fn.dataTable && document.getElementById('adminUserTable')) {
                 new DataTable('#adminUserTable', {
                     pageLength: 10,
                     order: [[1, 'asc']],
                     columnDefs: [
                         { orderable: false, targets: 6 }, // Actions column
                         { type: 'num', targets: 0 }      // ID column
                     ],
                     language: {
                         search: "Filter administrators:",
                         lengthMenu: "Show _MENU_ administrators per page",
                         emptyTable: "No administrator accounts found.",
                         zeroRecords: "No matching administrators found",
                         info: "Showing _START_ to _END_ of _TOTAL_ administrators",
                         infoEmpty: "Showing 0 administrators",
                         infoFiltered: "(filtered from _MAX_ total administrators)"
                     }
                 });
             }
        } catch (e) {
            console.error("Error initializing DataTables:", e);
             const tableElement = document.getElementById('adminUserTable');
            if(tableElement) {
                 tableElement.insertAdjacentHTML('beforebegin', '<p class="text-danger small">Error: Could not initialize table features.</p>');
            }
        }

        // Auto-dismiss alerts (for messages redirected here)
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
// Close the database connection explicitly if it was opened
if ($pdo) {
    $pdo = null;
}
?>