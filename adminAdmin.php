<?php
// adminAdmins.php - View Administrators List

session_start();

// 1. Check Admin Authentication & Authorization
// =============================================
$isAdmin = false;
$adminTypeId = 1; // Define the Admin UserTypeID

if (isset($_SESSION['user_id']) && isset($_SESSION['user_type_id'])) {
    if ((int)$_SESSION['user_type_id'] === $adminTypeId) { // Strict integer comparison
        $isAdmin = true;
    }
}

if (!$isAdmin) {
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        http_response_code(403); // Forbidden
        header('Content-Type: application/json');
        $ajaxMessage = isset($_SESSION['user_id']) ? 'Access denied. Admin privileges required.' : 'Authentication required.';
        echo json_encode(['success' => false, 'message' => $ajaxMessage]);
        exit;
    } else {
        if (isset($_SESSION['user_id'])) {
            $_SESSION['redirect_message'] = "Access denied. You do not have permission to access this administrative page.";
            $_SESSION['redirect_message_type'] = 'danger';
        } else {
            $_SESSION['redirect_message'] = "Please log in as an administrator to access this page.";
            $_SESSION['redirect_message_type'] = 'warning';
        }
        header("Location: signIn.php");
        exit();
    }
}
$loggedInUserId = $_SESSION['user_id']; // Get logged-in admin's ID
// =============================================


// --- Configuration & DB Connection ---
$host = "localhost";
$db_username = "root"; // Renamed. Use a dedicated user in production
$db_password = "";     // Renamed. Use a strong password in production
$database = "ABC_DB";
$pdo = null;
$dbError = '';

try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, $db_username, $db_password, $options);
} catch (PDOException $e) {
    $dbError = "Database Connection failed: " . $e->getMessage();
    error_log("Admin Admins Page DB Connection Error: " . $e->getMessage());
    $pdo = null;
}

// --- Initialize Variables ---
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);
$users = [];


// --- Define Page Info for Navigation ---
$pageTitle = "Manage Administrators";
$currentPage = basename($_SERVER['PHP_SELF']);

// ==============================================
// --- PROCESS ACTIONS (Fetch Admin List) ---
// ==============================================
if ($pdo && empty($dbError)) {

    try {
         $sqlAdmins = "SELECT u.UserID, u.First_name, u.Last_name, u.Email, u.Username, u.Contact_number, u.Date_of_birth, u.IsActive
                       FROM Users u
                       WHERE u.UserTypeID = ?
                       ORDER BY u.Last_name ASC, u.First_name ASC";
         $stmtDisplay = $pdo->prepare($sqlAdmins);
         $stmtDisplay->execute([$adminTypeId]);
         $users = $stmtDisplay->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {
        error_log("Error fetching administrator data for table display: " . $e->getMessage());
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching administrator data for display.";
        $users = [];
    }

} else if (!$pdo && empty($dbError)) {
    $dbError = "Database connection is not available. Cannot load administrator list.";
}

require 'adminNav.php';
?>

    <style>
        /* Basic Admin Layout Styles (ensure these are consistent or in a shared CSS) */
        body { padding-top: 60px; background-color: #f8f9fa; }
        .main { margin-left: 190px; padding: 20px 30px; width: calc(100% - 190px); flex-grow: 1; transition: margin-left 0.3s ease, width 0.3s ease; }
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }
        .card { border: none; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 1.5rem; }
        .card-header { font-weight: bold; }
        .table-container { margin-top: 30px; background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); overflow-x: auto; }
        .table th, .table td { vertical-align: middle; font-size: 0.95em; white-space: nowrap; }
        .table thead th { background-color: #343a40; color: #fff; border-color: #454d55; }
        .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; margin-right: 5px; margin-bottom: 5px; white-space: nowrap; }
        .alert { margin-bottom: 20px; }
        .badge.bg-primary { font-size: 0.75em; vertical-align: middle; } /* Adjusted 'You' badge */
        .badge.bg-success { color: white !important; }
        .badge.bg-danger { color: white !important; }


        /* Responsive Adjustments - ensure consistency with adminNav.php's responsive behavior */
        @media (max-width: 992px) {
            .main { margin-left: 60px; width: calc(100% - 60px); padding: 20px; }
        }
        @media (max-width: 768px) {
            .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; }
            .main h2 { font-size: 1.6em; }
            .table th, .table td { white-space: normal; }
        }
         @media (max-width: 480px) {
            .main h2 { font-size: 1.4em; }
            .table th, .table td { font-size: 0.85em; }
        }
    </style>

    <div class="main">
        <div style="text-align: center;"><h2><i class="bi bi-person-badge-fill"></i> <?php echo htmlspecialchars($pageTitle); ?></h2></div>

        <div id="messageArea" class="container-fluid" style="max-width: 1140px; margin: 0 auto;">
            <?php if (!empty($dbError) && !$pdo): ?>
                <div class='alert alert-danger fw-bold' role='alert'><i class="bi bi-exclamation-octagon-fill"></i> Database Connection Error: <?= nl2br(htmlspecialchars($dbError)) ?><br>Cannot display administrator list.</div>
            <?php elseif (!empty($dbError)): ?>
                 <div class='alert alert-warning' role='alert'><?= nl2br(htmlspecialchars($dbError)) ?></div>
            <?php endif; ?>
            <?php if (!empty($flashMessage)): ?>
                <div class='alert alert-success alert-dismissible fade show' role='alert'>
                    <?= htmlspecialchars($flashMessage) ?>
                    <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
                </div>
            <?php endif; ?>
            <?php if (!empty($flashError)): ?>
                <div class='alert alert-danger alert-dismissible fade show' role='alert'>
                    <?= htmlspecialchars($flashError) ?>
                    <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
                </div>
            <?php endif; ?>
        </div>

        <div class="card table-container mt-4">
             <div class="card-header bg-light d-flex justify-content-between align-items-center">
                 <span><i class="bi bi-list-ul"></i> Administrators List</span>
             </div>
             <div class="card-body">
                <?php if ($pdo && empty($dbError)): ?>
                    <div class="table-responsive">
                        <table id="adminUserTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                            <thead class="table-dark">
                                <tr>
                                    <th>ID</th>
                                    <th>Full Name</th>
                                    <th>Email</th>
                                    <th>Username</th>
                                    <th>Active</th>
                                    <th>Contact</th>
                                    <th>DOB</th>
                                    <th class="text-center">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($users)): ?>
                                    <?php foreach ($users as $user): ?>
                                        <?php $isCurrentUser = ($loggedInUserId == $user['UserID']); ?>
                                        <tr class="<?= $isCurrentUser ? 'table-info' : '' ?>">
                                            <td><?= htmlspecialchars($user['UserID']) ?></td>
                                            <td>
                                                <?= htmlspecialchars(($user['First_name'] ?? '') . " " . ($user['Last_name'] ?? '')) ?>
                                                <?php if ($isCurrentUser): ?>
                                                    <span class="badge bg-primary text-white ms-1">You</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= htmlspecialchars($user['Email']) ?></td>
                                            <td><?= htmlspecialchars($user['Username']) ?></td>
                                            <td>
                                                <?php if ($user['IsActive']): ?>
                                                    <span class="badge bg-success">Active</span>
                                                <?php else: ?>
                                                    <span class="badge bg-danger">Inactive</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= htmlspecialchars($user['Contact_number'] ?? 'N/A') ?></td>
                                            <td><?= !empty($user['Date_of_birth']) ? htmlspecialchars(date('M d, Y', strtotime($user['Date_of_birth']))) : 'N/A' ?></td>
                                            <td class="text-center text-nowrap">
                                                <?php if ($isCurrentUser): // MODIFIED: Only show Edit for current user ?>
                                                    <a href="editAdminProfile.php?user_id=<?= htmlspecialchars($user['UserID']) ?>" class="btn btn-warning btn-sm" title="Edit My Profile">
                                                        <i class="bi bi-pencil-fill"></i> Edit My Details
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-muted fst-italic small">- No direct actions -</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                 <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                <?php elseif (!$pdo && !empty($dbError)): ?>
                    <?php endif; ?>
            </div>
        </div>
    </div>

<?php
require 'adminFooter.php';
?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.bootstrap5.js"></script>

<script>
    (function () {
        'use strict';

        $(document).ready(function() {
            try {
                if ($.fn.dataTable && document.getElementById('adminUserTable')) {
                    new DataTable('#adminUserTable', {
                        pageLength: 10,
                        order: [[1, 'asc']], // Default sort by Full Name ascending
                        columnDefs: [
                            { orderable: false, targets: 7 }, // Actions column (0-based index)
                            { type: 'num', targets: 0 }      // ID column
                        ],
                        language: {
                            search: "_INPUT_", // Only show the input field for search
                            searchPlaceholder: "Filter administrators...",
                            lengthMenu: "Show _MENU_ administrators",
                            emptyTable: "No administrator accounts found.",
                            zeroRecords: "No matching administrators found.",
                            info: "Showing _START_ to _END_ of _TOTAL_ administrators",
                            infoEmpty: "Showing 0 administrators",
                            infoFiltered: "(filtered from _MAX_ total administrators)",
                            paginate: { "first": "&laquo;", "last": "&raquo;", "next": "&rsaquo;", "previous": "&lsaquo;" }
                        }
                    });
                }
            } catch (e) {
                console.error("Error initializing DataTables:", e);
                const messageArea = document.getElementById('messageArea');
                if(messageArea){
                    messageArea.insertAdjacentHTML('beforeend', '<div class="alert alert-warning alert-dismissible fade show" role="alert">Could not initialize table sorting/filtering features.<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>');
                }
            }

            const alertList = document.querySelectorAll('#messageArea .alert-dismissible');
            alertList.forEach(function (alert) {
                setTimeout(() => {
                    if (document.body.contains(alert)) {
                        bootstrap.Alert.getOrCreateInstance(alert).close();
                    }
                }, 5000);
            });
        });
    })();
</script>

<?php
if ($pdo) {
    $pdo = null;
}
?>