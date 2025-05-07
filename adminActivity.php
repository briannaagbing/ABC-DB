<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ***************************************************************

session_start();

// Define Admin UserTypeID
define('ADMIN_USER_TYPE_ID', 1);

// 1. Check Admin Authentication & Authorization
// =============================================
$isAdmin = false;
if (isset($_SESSION['user_id']) && isset($_SESSION['user_type_id'])) {
    if ((int)$_SESSION['user_type_id'] === ADMIN_USER_TYPE_ID) { // Ensure integer comparison
        $isAdmin = true;
    }
}

if (!$isAdmin) {
    // For AJAX requests (good practice, though none expected on this specific page typically)
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        http_response_code(403); // Forbidden
        header('Content-Type: application/json');
        $ajaxMessage = isset($_SESSION['user_id']) ? 'Access denied. Admin privileges required.' : 'Authentication required.';
        echo json_encode(['success' => false, 'message' => $ajaxMessage]);
        exit;
    } else {
        // Standard browser request
        if (isset($_SESSION['user_id'])) { // User is logged in but not an admin
            $_SESSION['redirect_message'] = "Access denied. You do not have permission to access this administrative page.";
            $_SESSION['redirect_message_type'] = 'danger';
        } else { // User is not logged in at all
            $_SESSION['redirect_message'] = "Please log in as an administrator to access this page.";
            $_SESSION['redirect_message_type'] = 'warning';
        }
        header("Location: signIn.php"); // Redirect to sign-in, which can display the message
        exit();
    }
}
// --- If execution continues, the user IS an authenticated Admin ---
// =============================================


// --- Configuration & DB Connection ---
$host = "localhost";
$db_username = "root"; // Renamed for clarity. Use a dedicated user in production.
$db_password = "";     // Renamed for clarity. Use a strong password in production.
$database = "ABC_DB";
$pdo = null;
$dbError = '';
$activityLogs = [];

try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $db_username, $db_password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    $dbError = "Database Connection failed: " . $e->getMessage();
    error_log("Admin Activity Log DB Connection Error: " . $e->getMessage());
    $pdo = null;
}

// --- Fetch Activity Log Data ---
if ($pdo && empty($dbError)) { // Proceed only if DB connection was successful
    try {
        $sqlLogs = "SELECT al.LogID, al.Timestamp, al.ActionType, al.RecordType, al.RelatedRecordID, al.Description, al.IP_Address, u.Username as AdminUsername
                    FROM AdminActivityLog al
                    LEFT JOIN Users u ON al.UserID = u.UserID
                    ORDER BY al.Timestamp DESC"; // Show most recent first
        $stmtLogs = $pdo->query($sqlLogs); // No user input, so query() is safe here
        $activityLogs = $stmtLogs->fetchAll();
    } catch (PDOException $e) {
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching activity logs: " . $e->getMessage();
        error_log("Admin Activity Log Fetch Error: " . $e->getMessage());
        $activityLogs = []; // Ensure empty on error
    }
}

// --- Page Setup for Navigation ---
$pageTitle = "Admin Activity Log";
$currentPage = basename($_SERVER['PHP_SELF']); // e.g., adminActivityLogView.php
// $admin_username is typically handled by adminNav.php using $_SESSION['username']

// --- Flash messages from session (if any action on other pages redirects here) ---
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);

// --- Include Navigation (Starts HTML structure)---
require 'adminNav.php'; // Assumes adminNav.php exists and outputs HTML up to <div class="main">
?>

<style>
    /* Styles specific to admin activity log or can be in a shared admin CSS */
    .table-container { margin-top: 1rem; background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
    .table th, .table td { vertical-align: middle; font-size: 0.9em; }
    .table thead th { background-color: #343a40; color: #fff; white-space: nowrap;}
    td[style*="min-width"] { word-break: break-word; } /* Allow long descriptions to wrap */
</style>

<div class="main">
    <div style="text-align: center;"><h2><i class="bi bi-list-check"></i> Admin Activity Log</h2></div>

    <div id="messageArea" class="container-fluid" style="max-width: 1200px; margin: 0 auto;"> <?php if (!empty($dbError) && !$pdo): ?>
            <div class='alert alert-danger fw-bold' role='alert'><i class="bi bi-exclamation-octagon-fill"></i> Database Connection Error: <?= nl2br(htmlspecialchars($dbError)) ?><br>Activity log cannot be displayed.</div>
        <?php elseif (!empty($dbError)): ?>
            <div class='alert alert-warning' role='alert'><?= nl2br(htmlspecialchars($dbError)) ?></div>
        <?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
    </div>

    <?php if ($pdo && empty($dbError)): // Only show table if DB is connected and no major error fetching ?>
        <div class="card table-container mt-4">
            <div class="card-header bg-light"><i class="bi bi-table"></i> Log Entries</div>
            <div class="card-body">
                <div class="table-responsive">
                    <table id="activityLogTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                        <thead class="table-dark">
                            <tr>
                                <th>Log ID</th>
                                <th>Timestamp</th>
                                <th>Admin User</th>
                                <th>Action Type</th>
                                <th>Record Type</th>
                                <th>Record ID</th>
                                <th>Description</th>
                                <th>IP Address</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($activityLogs)): ?>
                                <?php foreach ($activityLogs as $log): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($log['LogID']) ?></td>
                                        <td data-sort="<?= strtotime($log['Timestamp']) ?>"><?= htmlspecialchars(date("Y-m-d H:i:s", strtotime($log['Timestamp']))) ?></td>
                                        <td><?= htmlspecialchars($log['AdminUsername'] ?? 'System/Unknown') ?> (ID: <?= htmlspecialchars($log['UserID'] ?? 'N/A') ?>)</td>
                                        <td><?= htmlspecialchars($log['ActionType']) ?></td>
                                        <td><?= htmlspecialchars($log['RecordType'] ?? 'N/A') ?></td>
                                        <td><?= htmlspecialchars($log['RelatedRecordID'] ?? 'N/A') ?></td>
                                        <td style="white-space: pre-wrap; min-width: 250px; word-break: break-word;"><?= htmlspecialchars($log['Description'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($log['IP_Address'] ?? 'N/A') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                             <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php elseif (!$pdo && !empty($dbError)): // This case is for when $pdo is null due to connection failure ?>
         <div class='alert alert-danger text-center mt-4'>Cannot display activity log due to a database connection issue.</div>
    <?php endif; ?>

</div> <?php // End .main ?>

<?php require 'adminFooter.php'; // Assumes adminFooter.php exists and closes tags like </body> and </html> ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.bootstrap5.js"></script>

<script>
    $(document).ready(function() {
        try {
             if ($.fn.dataTable && document.getElementById('activityLogTable')) {
                 new DataTable('#activityLogTable', {
                     pageLength: 25,
                     order: [[1, 'desc']], // Default sort by Timestamp descending
                     language: {
                         search: "_INPUT_", // Just the input field
                         searchPlaceholder: "Filter logs...", // Placeholder for search
                         emptyTable: "No activity log entries found.",
                         lengthMenu: "Show _MENU_ entries per page",
                         info: "Showing _START_ to _END_ of _TOTAL_ entries",
                         infoEmpty: "Showing 0 to 0 of 0 entries",
                         infoFiltered: "(filtered from _MAX_ total entries)",
                         paginate: { "first": "&laquo;", "last": "&raquo;", "next": "&rsaquo;", "previous": "&lsaquo;" }
                     },
                      columnDefs: [
                          { orderable: false, targets: [ 6, 7] } // Example: Disable sorting on Description and IP
                      ]
                 });
             }
        } catch (e) {
            console.error("Error initializing DataTable for Activity Log:", e);
             let messageArea = document.getElementById('messageArea');
             if(messageArea){
                messageArea.insertAdjacentHTML('beforeend', "<div class='alert alert-warning alert-dismissible fade show' role='alert'>Could not initialize table sorting/filtering features.<button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>");
             }
        }

        const alertList = document.querySelectorAll('#messageArea .alert-dismissible');
        alertList.forEach(function (alert) {
            setTimeout(() => {
                 if (document.body.contains(alert)) { // Check if alert still exists
                     bootstrap.Alert.getOrCreateInstance(alert).close();
                 }
            }, 5000); // Auto-hide after 5 seconds
        });
    });
</script>

<?php
// The </body> and </html> tags are assumed to be in adminFooter.php
if ($pdo) { $pdo = null; }
?>