<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL); // Keep commented out for production
// ini_set('display_errors', 1); // Keep commented out for production
// ***************************************************************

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
    header("Location: signIn.php"); // Or to an access denied page
    exit();
}
// =============================================


// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root"; // Use a dedicated user in production
$password = "";     // Use a strong password in production
$database = "ABC_DB"; // Make sure this matches your DB name
$pdo = null;
$dbError = '';
$activityLogs = []; // Initialize log array

try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    $dbError = "Database Connection failed: " . $e->getMessage();
    error_log("Admin Activity Log DB Error: " . $e->getMessage());
    $pdo = null; // Ensure PDO is null if connection failed
}

// --- Fetch Activity Log Data ---
if ($pdo && !$dbError) {
    try {
        $sqlLogs = "SELECT al.*, u.Username as AdminUsername
                    FROM AdminActivityLog al
                    LEFT JOIN Users u ON al.UserID = u.UserID -- Join Users table
                    ORDER BY al.Timestamp DESC"; // Show most recent first
        $stmtLogs = $pdo->query($sqlLogs);
        $activityLogs = $stmtLogs->fetchAll();
    } catch (PDOException $e) {
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching activity logs: " . $e->getMessage();
        error_log("Admin Activity Log Fetch Error: " . $e->getMessage());
        $activityLogs = [];
    }
}

// --- Page Setup for Navigation ---
$pageTitle = "Admin Activity Log";
$currentPage = basename($_SERVER['PHP_SELF']); // adminActivity.php
$admin_username = htmlspecialchars($_SESSION['username'] ?? 'Admin', ENT_QUOTES, 'UTF-8');

// --- Include Navigation (Starts HTML structure)---
require 'adminNav.php'; // Assumes adminNav.php exists and starts HTML/HEAD/BODY/HEADER/SIDENAV

?>

<div class="main">
    <div style="text-align: center;"><h2><i class="bi bi-list-check"></i> Admin Activity Log</h2></div>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?><div class='alert alert-danger fw-bold' role='alert'><?= nl2br(htmlspecialchars($dbError)) ?></div><?php endif; ?>
        <?php // Flash messages usually aren't needed here unless you add actions ?>
    </div>

    <?php if ($pdo && !$dbError): ?>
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
                                        <td><?= htmlspecialchars(date("Y-m-d H:i:s", strtotime($log['Timestamp']))) ?></td>
                                        <td><?= htmlspecialchars($log['AdminUsername'] ?? 'System/Unknown') ?> (ID: <?= htmlspecialchars($log['UserID'] ?? 'N/A') ?>)</td>
                                        <td><?= htmlspecialchars($log['ActionType']) ?></td>
                                        <td><?= htmlspecialchars($log['RecordType'] ?? 'N/A') ?></td>
                                        <td><?= htmlspecialchars($log['RelatedRecordID'] ?? 'N/A') ?></td>
                                        <td style="white-space: normal; min-width: 250px;"><?= htmlspecialchars($log['Description'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($log['IP_Address'] ?? 'N/A') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                             <?php endif; // End if !empty($activityLogs) ?>
                             <?php
                                // Removed manual empty row - DataTables handles this
                             ?>
                        </tbody>
                    </table>
                </div></div></div><?php elseif (!$pdo && !empty($dbError)): ?>
         <div class='alert alert-danger text-center'>Cannot display activity log due to a database connection issue.</div>
    <?php endif; ?>

</div> <?php require 'adminFooter.php'; // Assumes adminFooter.php exists and closes tags ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.bootstrap5.js"></script>

<script>
    $(document).ready(function() {
        // Initialize DataTables
        try {
             if ($.fn.dataTable && document.getElementById('activityLogTable')) {
                 new DataTable('#activityLogTable', {
                     pageLength: 25, // Show more entries by default
                     order: [[1, 'desc']], // Default sort by Timestamp descending (index 1)
                     language: {
                         search: "Filter logs:",
                         emptyTable: "No activity log entries found.", // Custom message
                         lengthMenu: "Show _MENU_ entries",
                         info: "Showing _START_ to _END_ of _TOTAL_ entries",
                         infoEmpty: "Showing 0 entries",
                         infoFiltered: "(filtered from _MAX_ total entries)"
                     },
                     // Optional: Disable sorting on certain columns if needed
                      columnDefs: [
                          { orderable: false, targets: [ 6, 7] } // e.g., Description, IP Address
                      ]
                 });
             }
        } catch (e) {
            console.error("Error initializing DataTable:", e);
             $('#messageArea').prepend("<div class='alert alert-warning alert-dismissible fade show' role='alert'>Could not initialize table sorting/filtering features.<button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>");
        }

        // Auto-hide alerts
        const alertList = document.querySelectorAll('#messageArea .alert-dismissible');
        alertList.forEach(function (alert) {
            setTimeout(() => {
                 if (document.body.contains(alert)) {
                     bootstrap.Alert.getOrCreateInstance(alert).close();
                 }
            }, 5000);
        });
    });
</script>

</body>
</html>
<?php
if ($pdo) { $pdo = null; }
?>