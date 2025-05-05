<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL); // Keep commented out for production
// ini_set('display_errors', 1); // Keep commented out for production
// ***************************************************************

session_start();

// 1. Check Admin Authentication & Authorization
// =============================================
$isAdmin = false;
$adminTypeId = 1; // Define the Admin UserTypeID (matches INSERT statements)

// Check if user is logged in and if their type ID is set in the session
if (isset($_SESSION['user_id']) && isset($_SESSION['user_type_id'])) {
    // Check if the user type ID matches the Admin type ID
    if ($_SESSION['user_type_id'] == $adminTypeId) {
        $isAdmin = true; // User is logged in and is an admin
    }
}

// If the user is NOT an admin, handle accordingly
if (!$isAdmin) {
    // For AJAX requests, send JSON error (Forbidden)
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        http_response_code(403); // 403 Forbidden is appropriate
        header('Content-Type: application/json');
        // Provide a more specific message if they are logged in but not admin
        $message = isset($_SESSION['user_id']) ? 'Access denied. Admin privileges required.' : 'Authentication required.';
        echo json_encode(['success' => false, 'message' => $message]);
        exit;
    } else {
        // Standard browser request
        if (isset($_SESSION['user_id'])) {
            // User is logged in, but NOT an admin
             die("<!DOCTYPE html><html><head><title>Access Denied</title><link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' rel='stylesheet'></head><body class='p-5'><div class='alert alert-danger'><h2>Access Denied</h2><p>You do not have permission to access this administrative page.</p><a href='page1.php' class='btn btn-primary'>Go to Homepage</a></div></body></html>"); // Change page1.php if needed
        } else {
            // User is not logged in at all
            header("Location: signIn.php");
            exit();
        }
    }
}
// --- If execution continues past this point, the user IS an authenticated Admin ---
// =============================================


// --- Helper Function for JSON responses (Define or include if needed elsewhere) ---
function send_json_response($success, $message, $httpCode = 200, $data = []) {
    http_response_code($httpCode);
    if (PHP_SAPI !== 'cli' && !headers_sent()) { header('Content-Type: application/json'); }
    $response = ['success' => (bool)$success, 'message' => $message];
    if (!empty($data)) { $response = array_merge($response, $data); }
    echo json_encode($response); exit();
}

// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root";
$password = "";
$database = "ABC_DB"; // Ensure this matches your DB name
$pdo = null;
$dbError = '';

// --- Define Message Statuses ---
$messageStatuses = ['New', 'Read', 'Responded', 'Closed']; // Possible statuses

// Initialize data arrays
$messages = [];

// --- Connect to Database ---
try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ]);
} catch (PDOException $e) {
    $dbError = "Database Connection failed: " . $e->getMessage();
    error_log("Admin Messages Page DB Error: " . $e->getMessage());
    // If AJAX request, send error (although connection should happen before AJAX normally)
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
         // Use helper function if defined, otherwise direct JSON
         send_json_response(false, 'Database connection error.', 500);
    }
    // Allow regular page load but show error
}

// ======================================================
// --- PROCESS AJAX MESSAGE STATUS UPDATE ---
// ======================================================
if ($pdo && !$dbError && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_message_status') {
    // Authentication check already performed at the top
    header('Content-Type: application/json');
    $response = ['success' => false, 'message' => 'An unknown error occurred.'];

     // Belt-and-suspenders check inside AJAX block
     if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type_id']) || $_SESSION['user_type_id'] != $adminTypeId) {
         send_json_response(false, 'Admin privileges required.', 403);
     }

    $messageId = filter_input(INPUT_POST, 'MessageID', FILTER_VALIDATE_INT);
    $newStatus = $_POST['new_status'] ?? null;

    if (!$messageId) {
        send_json_response(false, 'Invalid Message ID.', 400);
    }
    if (empty($newStatus) || !in_array($newStatus, $messageStatuses)) {
        send_json_response(false, 'Invalid Message Status selected.', 400);
    }

    try {
        $pdo->beginTransaction(); // Start transaction

        // *** UPDATED: Log using UserID column and $_SESSION['user_id'] ***
        $logDesc = "Admin (ID: {$_SESSION['user_id']}) updated status for Message #" . $messageId . " to '" . htmlspecialchars($newStatus) . "'";
        $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'Message Status Update', ?, 'Message', ?)");
        $logStmt->execute([$_SESSION['user_id'], $messageId, $logDesc]);

        // Update the ContactMessages table
        $sql = "UPDATE ContactMessages SET Status = :newStatus WHERE MessageID = :messageId";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':newStatus' => $newStatus, ':messageId' => $messageId]);
        $updatedCount = $stmt->rowCount();

        $pdo->commit(); // Commit transaction

        if ($updatedCount > 0) {
            $_SESSION['flash_message'] = "Message #$messageId status updated to '$newStatus'.";
            send_json_response(true, "Message #$messageId status updated to '$newStatus'.", 200);
        } else {
             // Check if status was already the same
             $checkStmt = $pdo->prepare("SELECT Status FROM ContactMessages WHERE MessageID = ?");
             $checkStmt->execute([$messageId]);
             $currentDbStatus = $checkStmt->fetchColumn();
             if($currentDbStatus == $newStatus) {
                 // It's okay if status was already set, consider it success but no change made
                 send_json_response(true, "Message #$messageId status already set to '$newStatus'.", 200);
             } else {
                 // If rowCount was 0 and status is different, message probably doesn't exist
                 send_json_response(false, "Message #$messageId not found.", 404);
             }
        }
    } catch (Exception $e) { // Catch PDO or other exceptions
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $errorMessage = 'Error updating message status.';
        $errorCode = 500;
         if ($e instanceof PDOException) {
             error_log("AJAX Message Status Update PDO Error (MessageID $messageId): " . $e->getMessage());
             $errorMessage = 'Database error during status update.';
         } else {
              error_log("Error during message status update process (ID: $messageId): " . $e->getMessage());
              $errorMessage = 'An unexpected error occurred.';
         }
        send_json_response(false, $errorMessage, $errorCode);
    }
    // exit; // exit is handled by send_json_response
}


// ==============================================
// --- REGULAR PAGE LOAD DATA FETCHING ---
// ==============================================
if ($pdo && !$dbError) {
    try {
        // *** UPDATED: Join Users table instead of UserTable ***
        $sqlMessages = "
            SELECT
                cm.MessageID, cm.UserID, cm.SenderName, cm.SenderEmail, cm.Subject, cm.Message, -- Added SenderName/Email back if needed for non-logged-in users
                cm.SubmittedAt, cm.Status,
                u.Username AS CustomerUsername,
                CONCAT(u.First_name, ' ', u.Last_name) AS CustomerName
            FROM ContactMessages cm
            LEFT JOIN Users u ON cm.UserID = u.UserID -- Correct JOIN
            ORDER BY cm.SubmittedAt DESC";
        $stmtMessages = $pdo->query($sqlMessages); // Simple query, no user input
        $messages = $stmtMessages->fetchAll();
    } catch (PDOException $e) {
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching messages: " . $e->getMessage();
        error_log("Admin Messages DB Fetch Error: " . $e->getMessage());
        $messages = [];
    }
} else {
    // If DB connection failed earlier
    $messages = [];
}

// --- Define Admin Links ---
$admin_links = [
    "Dashboard" => "adminHome.php",
    "Users" => "adminUser.php",
    "Products" => "adminProduct.php",
    "Orders" => "adminOrders.php",
    "Purchasing" => "adminPurchaseOrder.php",
    "Suppliers" => "adminSuppliers.php",
    "Messages" => "adminMessages.php",
    "Reports" => "adminReports.php"
];
$currentPage = basename($_SERVER['PHP_SELF']);

// Prepare admin username for header
$admin_username = htmlspecialchars($_SESSION['username'] ?? 'Admin', ENT_QUOTES, 'UTF-8'); // Use 'username' set by signIn.php
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Messages - Admin ABC|DB</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png"> <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link href="https://cdn.datatables.net/2.0.7/css/dataTables.bootstrap5.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        /* --- Base Admin Layout Styles (Keep consistent) --- */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        html { box-sizing: border-box; }
        *, *:before, *:after { box-sizing: inherit; }
        body { display: flex; flex-direction: column; min-height: 100vh; padding-top: 60px; } /* Padding for fixed header */
        header { background-color: #2e2e2e; color: white; padding: 10px 20px; position: fixed; top: 0; left: 0; width: 100%; z-index: 1030; display: flex; justify-content: space-between; align-items: center; box-sizing: border-box; height: 60px; }
        .header-left { font-weight: bold; font-size: 1.2em; }
        .header-right { display: flex; align-items: center; gap: 15px; }
        .sidenav { position: fixed; top: 60px; left: 0; height: calc(100vh - 60px); width: 190px; background-color: #2e2e2e; display: flex; flex-direction: column; overflow-y: hidden; overflow-x: hidden; z-index: 1000; border-right: 1px solid #444; box-sizing: border-box; transition: width 0.3s ease; }
        .sidenav:hover { overflow-y: auto; }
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
        .main { margin-left: 190px; padding: 20px 30px; box-sizing: border-box; flex: 1; width: calc(100% - 190px); transition: margin-left 0.3s ease, width 0.3s ease; }
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; margin-left: 190px; width: calc(100% - 190px); box-sizing: border-box; transition: margin-left 0.3s ease, width 0.3s ease; }
        /* --- Specific Styles --- */
        .table-container { background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-top: 1.5rem; overflow-x: auto; }
        .table th, .table td { vertical-align: middle; font-size: 0.95em; }
        .table thead th { background-color: #343a40; color: #fff; white-space: nowrap;}
        .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; margin-right: 5px; }
        .alert { margin-bottom: 20px; }
        .message-snippet { max-width: 300px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; display: inline-block; vertical-align: middle; }
        .status-select { min-width: 120px; max-width: 140px; display: inline-block; height: calc(1.5em + 0.5rem + 2px); padding: .25rem .5rem; font-size: .875rem; }
        .status-spinner { vertical-align: middle; margin-left: 5px; width: 1rem; height: 1rem; }
        /* Status text colors */
        .status-new { color: #dc3545; font-weight: bold; }
        .status-read { color: #0d6efd; } /* Less prominent than new */
        .status-responded { color: #198754; }
        .status-closed { color: #6c757d; font-style: italic; }
        .status-unknown { color: #6c757d; font-style: italic; }
         /* --- Responsive Styles --- */
        @media (max-width: 992px) {
             .sidenav { width: 60px; } .sidenav .logo-container { display: none; } .sidenav a span { display: none; } .sidenav .logout-section span { display: none; }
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
             body { padding-top: 0; } header { position: static; height: auto; flex-direction: column; align-items: stretch; } .header-right { margin-top: 10px; width: 100%; justify-content: space-between;}
             .sidenav { display: none; }
             .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; } .main h2 { font-size: 1.6em; }
             footer { margin-left: 0; width: 100%; }
             .table th, .table td { white-space: normal; } /* Allow wrapping */
             .message-snippet { max-width: 150px; white-space: normal;} /* Allow wrapping on small screens */
        }
        @media (max-width: 480px) { .main h2 { font-size: 1.4em; } .table th, .table td { font-size: 0.85em; } }
    </style>
</head>
<body>

<header>
    <div class="header-left">ABC|DB Admin - Messages</div>
    <div class="header-right"><span>Logged in as: <?php echo $admin_username; ?></span></div>
</header>

<div class="sidenav">
    <div class="logo-container"><a href="adminHome.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a></div>
    <div class="sidenav-links">
        <?php
        // Sidenav Loop
        if (isset($admin_links) && is_array($admin_links)) {
            foreach ($admin_links as $name => $link) {
                $linkFile = basename($link);
                $isActive = ($linkFile === $currentPage) ? 'active' : '';
                $icon = '';
                if ($name === 'Dashboard') $icon = '<i class="bi bi-grid-1x2-fill"></i> ';
                if ($name === 'Users') $icon = '<i class="bi bi-people-fill"></i> ';
                if ($name === 'Products') $icon = '<i class="bi bi-box-seam-fill"></i> ';
                if ($name === 'Purchasing') $icon = '<i class="bi bi-receipt"></i> ';
                if ($name === 'Suppliers') $icon = '<i class="bi bi-truck"></i> ';
                if ($name === 'Orders') $icon = '<i class="bi bi-clipboard-check-fill"></i> ';
                if ($name === 'Messages') $icon = '<i class="bi bi-envelope-fill"></i> '; // Active icon
                if ($name === 'Reports') $icon = '<i class="bi bi-file-earmark-bar-graph-fill"></i> ';
                echo "<a href='$link' class='$isActive' title='$name'>$icon<span>$name</span></a>";
            }
        } else {
             echo "<p style='color: #ffc107; padding: 10px;'>Error: Admin links not defined.</p>";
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
    <div style="text-align: center;"><h2>User Messages</h2></div>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?><div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError) ?></div><?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show status-update-alert' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show status-update-alert' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
    </div>

    <?php if ($pdo && !$dbError): // Only show table if DB connection OK ?>
        <div class="card table-container">
             <div class="card-header"><i class="bi bi-envelope-paper"></i> Received Messages</div>
             <div class="card-body">
                <div class="table-responsive">
                    <table id="messagesTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                        <thead class="table-dark">
                            <tr>
                                <th>ID</th>
                                <th>Date</th>
                                <th>From User</th> <th>Contact Email</th>
                                <th>Subject</th>
                                <th>Message Snippet</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($messages)): ?>
                                <?php foreach ($messages as $msg):
                                    // Determine status class
                                    $statusClass = 'status-unknown';
                                    $statusText = strtolower($msg['Status'] ?? 'unknown');
                                    if ($statusText === 'new') $statusClass = 'status-new';
                                    elseif ($statusText === 'read') $statusClass = 'status-read';
                                    elseif ($statusText === 'responded') $statusClass = 'status-responded';
                                    elseif ($statusText === 'closed') $statusClass = 'status-closed';

                                    // Determine display name (User or Guest)
                                    $displayName = 'Guest'; // Default
                                    $displaySubtext = htmlspecialchars($msg['SenderName'] ?? 'N/A'); // Use SenderName if no user linked
                                    if (!empty($msg['UserID'])) {
                                        $displayName = htmlspecialchars($msg['CustomerName'] ?? 'Registered User');
                                        $displaySubtext = htmlspecialchars($msg['CustomerUsername'] ? '@'.$msg['CustomerUsername'] : '(User ID: '.$msg['UserID'].')');
                                    }
                                ?>
                                    <tr id="message-row-<?= $msg['MessageID'] ?>">
                                        <td><?= htmlspecialchars($msg['MessageID']) ?></td>
                                        <td><?= htmlspecialchars(date("Y-m-d H:i", strtotime($msg['SubmittedAt']))) ?></td>
                                        <td><?= $displayName ?> <small class="d-block text-muted"><?= $displaySubtext ?></small></td>
                                        <td><a href="mailto:<?= htmlspecialchars($msg['SenderEmail']) ?>"><?= htmlspecialchars($msg['SenderEmail']) ?></a></td>
                                        <td><?= htmlspecialchars($msg['Subject']) ?></td>
                                        <td><span class="message-snippet" title="<?= htmlspecialchars($msg['Message']) ?>"><?= htmlspecialchars(substr($msg['Message'], 0, 50)) . (strlen($msg['Message']) > 50 ? '...' : '') ?></span></td>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <select class="form-select form-select-sm status-select" data-message-id="<?= htmlspecialchars($msg['MessageID']) ?>" onchange="updateMessageStatus(this)">
                                                    <?php foreach ($messageStatuses as $status): ?>
                                                         <option value="<?= htmlspecialchars($status) ?>" <?= ($msg['Status'] == $status) ? 'selected' : '' ?>><?= htmlspecialchars($status) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <span class="spinner-border spinner-border-sm status-spinner ms-2" role="status" aria-hidden="true" style="display: none;"></span>
                                            </div>
                                        </td>
                                        <td class="text-center">
                                            <button type="button" class="btn btn-outline-info btn-sm view-message-btn" data-bs-toggle="modal" data-bs-target="#messageModal" data-message-details="<?= htmlspecialchars(json_encode($msg), ENT_QUOTES, 'UTF-8') ?>" title="View Full Message">
                                                <i class="bi bi-eye-fill"></i> View
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            <?php
                                // *** REMOVED the manual "No messages found" row with colspan ***
                                // DataTables will use the 'language.emptyTable' setting if the loop generates no rows.
                            ?>
                        </tbody>
                    </table>
                </div>
            </div> </div> <?php elseif (!$pdo && !empty($dbError)): ?>
        <div class='alert alert-danger text-center' role='alert'>Cannot display messages: <?= htmlspecialchars($dbError) ?></div>
    <?php endif; ?>

</div> <div class="modal fade" id="messageModal" tabindex="-1" aria-labelledby="messageModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
         <div class="modal-header bg-dark text-white">
             <h5 class="modal-title" id="messageModalLabel"><i class="bi bi-envelope-open-fill"></i> Message Details</h5>
             <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
         </div>
         <div class="modal-body">
             <p><strong>From:</strong> <span id="modalFromName"></span> (<a href="#" id="modalFromEmailLink"></a>)</p>
             <p><strong>Date Received:</strong> <span id="modalDate"></span></p>
             <p><strong>Subject:</strong> <span id="modalSubject"></span></p>
             <hr>
             <p><strong>Message:</strong></p>
             <div id="modalMessageBody" style="white-space: pre-wrap; background-color: #f8f9fa; padding: 15px; border-radius: 5px; max-height: 400px; overflow-y: auto; border: 1px solid #dee2e6;"></div>
             <hr>
             <p><strong>Current Status:</strong> <span id="modalCurrentStatus" class="fw-bold"></span></p>
             <?php /* Optional: Add Admin Notes field if you implement it
             <div class="mb-3">
                 <label for="adminNotes" class="form-label"><strong>Admin Notes:</strong></label>
                 <textarea class="form-control" id="adminNotes" rows="3" placeholder="(Optional notes about this message)"></textarea>
             </div>
             */ ?>
         </div>
         <div class="modal-footer">
             <a href="#" id="modalReplyLink" class="btn btn-primary"><i class="bi bi-reply-fill"></i> Reply via Email</a>
             <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
         </div>
     </div>
  </div>
</div>
<footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved. Admin Panel.</p>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.bootstrap5.js"></script>

<script>
    // Function to handle status update via AJAX
    function updateMessageStatus(selectElement) {
        const select = $(selectElement);
        const messageId = select.data('message-id');
        const newStatus = select.val();
        const originalOption = select.find('option').filter(function() { return this.defaultSelected; });
        const originalStatusValue = originalOption.val();
        const spinner = select.siblings('.status-spinner');

        if (!newStatus || newStatus === originalStatusValue) { return; } // No change

        // Optional: Confirmation, especially for 'Closed' status?
        // const confirmation = confirm(`Update message #${messageId} status to "${newStatus}"?`);
        // if (!confirmation) { select.val(originalStatusValue); return; }

        select.prop('disabled', true);
        spinner.show();
        $('#messageArea .status-update-alert').remove();

        const formData = new FormData();
        formData.append('action', 'update_message_status');
        formData.append('MessageID', messageId);
        formData.append('new_status', newStatus);

        fetch('adminMessages.php', { // Post back to self
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' } // Identify as AJAX
        })
        .then(response => {
             if (response.status === 401 || response.status === 403) { // Auth errors
                 return response.json().then(data => { throw new Error(data.message || `Server error ${response.status}`); });
             }
             if (!response.ok) { // Other errors
                return response.text().then(text => { throw new Error(text || `Server error ${response.status}`) });
            }
            const contentType = response.headers.get("content-type");
             if (contentType && contentType.indexOf("application/json") !== -1) { return response.json(); }
             else { throw new Error("Received non-JSON response: " + text) }
        })
        .then(data => {
            if (data.success) {
                 // Reload page to show flash message and potentially re-sort table
                 window.location.reload();
                 // Alternative (if not reloading): Update visual status, show temporary success alert
                 // originalOption.removeAttr('selected'); // Remove old selected attribute
                 // select.find(`option[value="${newStatus}"]`).attr('selected', true); // Set new selected attribute
                 // originalOption.prop('defaultSelected', false); // Update underlying property for future checks
                 // select.find(`option[value="${newStatus}"]`).prop('defaultSelected', true); // Update underlying property
                 // $('#messageArea').prepend(`<div class='alert alert-success alert-dismissible fade show status-update-alert'>${data.message}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
            } else {
                throw new Error(data.message || 'Update failed on server.');
            }
        })
        .catch(error => {
            console.error('Message Status Update Error:', error);
            $('#messageArea').prepend(`<div class='alert alert-danger alert-dismissible fade show status-update-alert'>Update failed for Message #${messageId}: ${error.message || 'Unknown error'}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
            select.val(originalStatusValue); // Revert dropdown on error
        })
        .finally(() => {
            // Re-enable only if error shown for this specific update
             if ($(`#messageArea .status-update-alert:contains('Message #${messageId}')`).hasClass('alert-danger')) {
                 select.prop('disabled', false);
            }
            spinner.hide();
            // Auto-hide the new alert after a delay
            setTimeout(() => {
                $('#messageArea .status-update-alert').fadeOut('slow', function(){ $(this).remove(); });
            }, 7000);
        });
    }

    // Handle Modal Popup Population
    const messageModal = document.getElementById('messageModal');
    if (messageModal) {
        messageModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const messageDetails = JSON.parse(button.getAttribute('data-message-details'));

            // Get modal elements
            const modalTitle = messageModal.querySelector('.modal-title');
            const modalFromName = messageModal.querySelector('#modalFromName');
            const modalFromEmailLink = messageModal.querySelector('#modalFromEmailLink');
            const modalDate = messageModal.querySelector('#modalDate');
            const modalSubject = messageModal.querySelector('#modalSubject');
            const modalMessageBody = messageModal.querySelector('#modalMessageBody');
            const modalCurrentStatus = messageModal.querySelector('#modalCurrentStatus');
            const modalReplyLink = messageModal.querySelector('#modalReplyLink');

            // Determine From Name / Info
            let fromText = 'Guest (' + (messageDetails.SenderName || 'N/A') + ')'; // Default to Guest + SenderName
             if(messageDetails.UserID && messageDetails.CustomerName) { // If linked to a User with a fetched name
                 fromText = messageDetails.CustomerName + ' (' + (messageDetails.CustomerUsername ? '@' + messageDetails.CustomerUsername : 'User ID: '+messageDetails.UserID) + ')';
             } else if (messageDetails.UserID) { // If linked to a user but name wasn't fetched/available
                 fromText = 'Registered User (ID: ' + messageDetails.UserID + ')';
             }

            // Populate modal
            modalTitle.textContent = 'Message Details (ID: ' + messageDetails.MessageID + ')';
            modalFromName.textContent = fromText;
            modalFromEmailLink.textContent = messageDetails.SenderEmail; // Use SenderEmail from message table
            modalFromEmailLink.href = 'mailto:' + messageDetails.SenderEmail;
            modalDate.textContent = new Date(messageDetails.SubmittedAt.replace(' ', 'T')).toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' }); // Nicer date format
            modalSubject.textContent = messageDetails.Subject;
            modalMessageBody.textContent = messageDetails.Message; // Display message text
            modalCurrentStatus.textContent = messageDetails.Status;

            // Set reply link
             if (modalReplyLink) {
                 modalReplyLink.href = 'mailto:' + messageDetails.SenderEmail + '?subject=Re: ' + encodeURIComponent(messageDetails.Subject);
             }
        });
    }

    // Initialize DataTables and handle initial flash messages
    $(document).ready(function() {
        // Auto-hide session flash messages / initial DB error
        setTimeout(function() {
            $('#messageArea .alert:not(.status-update-alert)').fadeOut('slow');
        }, 5000);

        // Initialize DataTable
        if (document.getElementById('messagesTable')) {
             try {
                new DataTable('#messagesTable', {
                    "pageLength": 15,
                    "order": [[ 1, 'desc' ]], // Sort by Date Received desc (column index 1)
                    "columnDefs": [
                        // Target columns by index (0-based)
                        { "orderable": false, "targets": [5, 6, 7] }, // Disable sort on snippet, status dropdown, action button
                        { "width": "18%", "targets": [2, 4] }, // Width for From User, Subject
                        { "width": "15%", "targets": 3 },     // Width for Email
                        { "width": "22%", "targets": 5 }      // Width for Snippet
                    ],
                    "language": {
                         "search": "Filter messages:",
                         "emptyTable": "No messages found.", // Custom message for empty table
                         // Add other language options if needed
                         "lengthMenu": "Show _MENU_ messages",
                         "info": "Showing _START_ to _END_ of _TOTAL_ messages",
                         "infoEmpty": "Showing 0 messages",
                         "infoFiltered": "(filtered from _MAX_ total messages)"
                     }
                });
            } catch (e) {
                console.error("Error initializing DataTable:", e);
                 $('#messageArea').prepend("<div class='alert alert-warning alert-dismissible fade show' role='alert'>Could not initialize table sorting/filtering features.<button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div>");
            }
        }
    });
</script>

</body>
</html>
<?php
// Close connection if opened
if ($pdo) {
    $pdo = null;
}
?>