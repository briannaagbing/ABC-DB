<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL); // Uncomment during development
// ini_set('display_errors', 1); // Uncomment during development
// ***************************************************************

session_start();

// 1. Check Admin Authentication
if (!isset($_SESSION['admin_id'])) {
    // For AJAX requests, send JSON error, otherwise redirect
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        // Send JSON response function needs to be defined or included if used here
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Authentication required.']);
        exit;
    } else {
        header("Location: signIn.php");
        exit();
    }
}

// --- Helper Function for JSON responses (if needed for AJAX) ---
// function send_json_response($success, $message, $httpCode = 200, $data = []) { ... } // Define if using AJAX heavily

// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root";
$password = "";
$database = "ABC_DB";
$pdo = null;
$dbError = '';

// --- Define Message Statuses ---
$messageStatuses = ['New', 'Read', 'Responded', 'Closed']; // Possible statuses

// Initialize data arrays
$messages = [];

// --- Connect to Database ---
try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [ PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false ]);
} catch (PDOException $e) {
    $dbError = "Database Connection failed: " . $e->getMessage();
    error_log("Admin Messages Page DB Error: " . $e->getMessage());
    // If AJAX request, send error
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
         http_response_code(500); header('Content-Type: application/json'); echo json_encode(['success' => false, 'message' => 'Database connection error.']); exit;
    }
    // Allow regular page load but show error
}

// ======================================================
// --- PROCESS AJAX MESSAGE STATUS UPDATE ---
// ======================================================
if ($pdo && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_message_status') {
    header('Content-Type: application/json'); // Ensure JSON header for AJAX response
    $response = ['success' => false, 'message' => 'An unknown error occurred.']; // Default response

    if (!isset($_SESSION['admin_id'])) {
        http_response_code(401); $response['message'] = 'Authentication required.'; echo json_encode($response); exit;
    }

    $messageId = filter_input(INPUT_POST, 'MessageID', FILTER_VALIDATE_INT);
    $newStatus = $_POST['new_status'] ?? null;

    if (!$messageId) {
        http_response_code(400); $response['message'] = 'Invalid Message ID.'; echo json_encode($response); exit;
    }
    if (empty($newStatus) || !in_array($newStatus, $messageStatuses)) {
        http_response_code(400); $response['message'] = 'Invalid Message Status selected.'; echo json_encode($response); exit;
    }

    try {
        $pdo->beginTransaction(); // Start transaction for logging + update

        // Log the status change activity
        $logDesc = "Admin updated status for Message #" . $messageId . " to '" . htmlspecialchars($newStatus) . "'";
        $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (AdminID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'Message Status Update', ?, 'Message', ?)");
        $logStmt->execute([$_SESSION['admin_id'], $messageId, $logDesc]);

        // Update the ContactMessages table
        $sql = "UPDATE ContactMessages SET Status = :newStatus WHERE MessageID = :messageId";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':newStatus' => $newStatus, ':messageId' => $messageId]);
        $updatedCount = $stmt->rowCount();

        $pdo->commit(); // Commit transaction

        if ($updatedCount > 0) {
            $_SESSION['flash_message'] = "Message #$messageId status updated to '$newStatus'."; // Set flash message for potential page reload
            $response = ['success' => true, 'message' => "Message #$messageId status updated to '$newStatus'."];
            http_response_code(200);
        } else {
            // Check if status was already the same
             $checkStmt = $pdo->prepare("SELECT Status FROM ContactMessages WHERE MessageID = ?");
             $checkStmt->execute([$messageId]);
             $currentDbStatus = $checkStmt->fetchColumn();
             if($currentDbStatus == $newStatus) {
                 $response = ['success' => true, 'message' => "Message #$messageId status already set to '$newStatus'."]; // Still success, just no change needed
                 http_response_code(200);
             } else {
                 $response['message'] = "Message #$messageId not found or status not updated.";
                 http_response_code(404);
             }
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log("AJAX Message Status Update PDO Error (MessageID $messageId): " . $e->getMessage());
        $response['message'] = 'Database error updating status.';
        http_response_code(500);
    } catch (Exception $e) { // Catch potential logging errors
         if ($pdo->inTransaction()) { $pdo->rollBack(); }
         error_log("Error during message status update process (ID: $messageId): " . $e->getMessage());
         $response['message'] = 'An unexpected error occurred during status update.';
         http_response_code(500);
     }
    echo json_encode($response);
    exit; // Crucial: Stop script after AJAX response
}


// ==============================================
// --- REGULAR PAGE LOAD DATA FETCHING ---
// ==============================================
if ($pdo && !$dbError) {
    try {
        // Fetch messages joined with user details
        $sqlMessages = "
            SELECT
                cm.MessageID, cm.UserID, cm.UserEmail, cm.Subject, cm.Message,
                cm.SubmittedAt, cm.Status,
                u.Username AS CustomerUsername,
                CONCAT(u.First_name, ' ', u.Last_name) AS CustomerName
            FROM ContactMessages cm
            LEFT JOIN UserTable u ON cm.UserID = u.User_ID -- LEFT JOIN in case user was deleted
            ORDER BY cm.SubmittedAt DESC";
        $stmtMessages = $pdo->query($sqlMessages);
        $messages = $stmtMessages->fetchAll();
    } catch (PDOException $e) {
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching messages: " . $e->getMessage();
        error_log("Admin Messages DB Fetch Error: " . $e->getMessage());
        $messages = [];
    }
} else {
    $messages = []; // Ensure empty if no DB connection
}

// --- Define Admin Links ---
// *** This array should be consistent across admin pages ***
$admin_links = [
    "Dashboard" => "adminHome.php",
    "Users" => "adminUser.php",
    "Products" => "adminProduct.php",
    "Orders" => "adminOrders.php",
    "Purchasing" => "adminPurchaseOrder.php", // Added
    "Suppliers" => "adminSuppliers.php",         // Added
    "Messages" => "adminMessages.php",
    "Reports" => "adminReports.php"
];
$currentPage = basename($_SERVER['PHP_SELF']); // Should be adminMessages.php

// Prepare admin username for header
$admin_username = htmlspecialchars($_SESSION['admin_username'] ?? 'Admin', ENT_QUOTES, 'UTF-8');
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']); // Get flash message if redirected

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Messages - Admin ABC|DB</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link href="https://cdn.datatables.net/2.0.7/css/dataTables.bootstrap5.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        /* --- Base Admin Layout Styles (Consistent) --- */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        html { box-sizing: border-box; }
        *, *:before, *:after { box-sizing: inherit; }
        body { display: flex; flex-direction: column; min-height: 100vh; padding-top: 60px; } /* Body padding */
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
        .table thead th { background-color: #343a40; color: #fff; }
        .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; margin-right: 5px; }
        .alert { margin-bottom: 20px; }
        .message-snippet { max-width: 300px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; display: inline-block; vertical-align: middle; } /* Adjusted alignment */
        .status-select { min-width: 120px; max-width: 140px; display: inline-block; height: calc(1.5em + 0.5rem + 2px); padding: .25rem .5rem; font-size: .875rem; } /* Smaller select */
        .status-spinner { vertical-align: middle; margin-left: 5px; width: 1rem; height: 1rem; }
        /* Status text colors */
        .status-new { color: #dc3545; font-weight: bold; }
        .status-read { color: #0d6efd; font-weight: bold; }
        .status-responded { color: #198754; font-weight: bold; }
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
             .message-snippet { max-width: 150px; } /* Reduce snippet width */
        }
        @media (max-width: 480px) { .main h2 { font-size: 1.4em; } .table th, .table td { font-size: 0.85em; } }
    </style>
</head>
<body>

<header>
    <div class="header-left">ABC|DB Admin - Messages</div> <div class="header-right"><span>Logged in as: <?php echo $admin_username; ?></span></div>
</header>

<div class="sidenav">
    <div class="logo-container"><a href="adminHome.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a></div>
    <div class="sidenav-links">
        <?php
        // Main Admin Links - Loop using $admin_links and $currentPage defined above
        if (isset($admin_links) && is_array($admin_links)) {
            foreach ($admin_links as $name => $link) {
                $linkFile = basename($link); // Get the filename part of the link
                $isActive = ($linkFile === $currentPage) ? 'active' : '';

                $icon = ''; // Determine icon based on name
                if ($name === 'Dashboard') $icon = '<i class="bi bi-grid-1x2-fill"></i> ';
                if ($name === 'Users') $icon = '<i class="bi bi-people-fill"></i> ';
                if ($name === 'Products') $icon = '<i class="bi bi-box-seam-fill"></i> ';
                if ($name === 'Purchasing') $icon = '<i class="bi bi-receipt"></i> ';
                if ($name === 'Suppliers') $icon = '<i class="bi bi-truck"></i> ';
                if ($name === 'Orders') $icon = '<i class="bi bi-clipboard-check-fill"></i> ';
                if ($name === 'Messages') $icon = '<i class="bi bi-envelope-fill"></i> '; // Icon for Messages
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

<div class="main"> <div style="text-align: center;"><h2>User Messages</h2></div>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?><div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError) ?></div><?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show status-update-alert' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php // Add flashError display if needed ?>
    </div>

    <?php if ($pdo && !$dbError): // Only show table if DB connection OK ?>
        <div class="card table-container">
             <div class="card-header"><i class="bi bi-table"></i> Received Messages</div>
             <div class="card-body">
                <div class="table-responsive">
                    <table id="messagesTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                        <thead class="table-dark">
                            <tr>
                                <th>ID</th>
                                <th>Date</th>
                                <th>From User</th>
                                <th>Email</th>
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
                                    $statusClass = 'status-unknown'; $statusText = strtolower($msg['Status'] ?? 'unknown');
                                    if ($statusText === 'new') $statusClass = 'status-new'; elseif ($statusText === 'read') $statusClass = 'status-read'; elseif ($statusText === 'responded') $statusClass = 'status-responded'; elseif ($statusText === 'closed') $statusClass = 'status-closed';
                                ?>
                                    <tr id="message-row-<?= $msg['MessageID'] ?>">
                                        <td><?= htmlspecialchars($msg['MessageID']) ?></td>
                                        <td><?= htmlspecialchars(date("Y-m-d H:i", strtotime($msg['SubmittedAt']))) ?></td>
                                        <td><?= htmlspecialchars($msg['CustomerName'] ?? 'N/A') ?> <small class="d-block text-muted"><?= htmlspecialchars($msg['CustomerUsername'] ? '@'.$msg['CustomerUsername'] : '(User ID: '.$msg['UserID'].')') ?></small> </td>
                                        <td><a href="mailto:<?= htmlspecialchars($msg['UserEmail']) ?>"><?= htmlspecialchars($msg['UserEmail']) ?></a></td>
                                        <td><?= htmlspecialchars($msg['Subject']) ?></td>
                                        <td><span class="message-snippet" title="<?= htmlspecialchars($msg['Message']) ?>"><?= htmlspecialchars(substr($msg['Message'], 0, 50)) . (strlen($msg['Message']) > 50 ? '...' : '') ?></span></td>
                                        <td>
                                            <div class="d-flex align-items-center"> <select class="form-select form-select-sm status-select" data-message-id="<?= htmlspecialchars($msg['MessageID']) ?>" onchange="updateMessageStatus(this)">
                                                     <?php foreach ($messageStatuses as $status): ?>
                                                         <option value="<?= htmlspecialchars($status) ?>" <?= ($msg['Status'] == $status) ? 'selected' : '' ?>><?= htmlspecialchars($status) ?></option>
                                                     <?php endforeach; ?>
                                                 </select>
                                                 <span class="spinner-border spinner-border-sm status-spinner ms-2" role="status" aria-hidden="true" style="display: none;"></span> </div>
                                        </td>
                                        <td><button type="button" class="btn btn-outline-info btn-sm view-message-btn" data-bs-toggle="modal" data-bs-target="#messageModal" data-message-details="<?= htmlspecialchars(json_encode($msg), ENT_QUOTES, 'UTF-8') ?>" title="View Full Message"><i class="bi bi-eye-fill"></i> View</button></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                 <tr>
                                     <td class="text-center text-muted" style="font-style: italic;">No messages found.</td>
                                     <td></td><td></td><td></td><td></td><td></td><td></td><td></td>
                                 </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div></div><?php elseif (!$pdo && !empty($dbError)): ?>
         <div class='alert alert-warning text-center' role='alert'>Cannot display messages due to a database connection issue.</div>
    <?php endif; ?>

</div><div class="modal fade" id="messageModal" tabindex="-1" aria-labelledby="messageModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable"> <div class="modal-content">
         <div class="modal-header">
             <h5 class="modal-title" id="messageModalLabel">Message Details</h5>
             <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
         </div>
         <div class="modal-body">
             <p><strong>From:</strong> <span id="modalUserName"></span> (<a href="#" id="modalUserEmailLink"></a>)</p>
             <p><strong>Date:</strong> <span id="modalDate"></span></p>
             <p><strong>Subject:</strong> <span id="modalSubject"></span></p>
             <hr>
             <p><strong>Message:</strong></p>
             <div id="modalMessageBody" style="white-space: pre-wrap; background-color: #f8f9fa; padding: 10px; border-radius: 4px; max-height: 400px; overflow-y: auto;"></div>
             <hr>
             <p><strong>Current Status:</strong> <span id="modalCurrentStatus"></span></p>
         </div>
         <div class="modal-footer">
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
        const row = select.closest('tr'); // Get the table row
        const currentStatusCell = row.find('select'); // Find the select within the row
        const originalStatus = currentStatusCell.find('option[selected]').val(); // Store original status in case of error
        const spinner = select.siblings('.status-spinner');

        // Find the option element that was originally selected
        const originalOption = select.find('option').filter(function() {
             return this.defaultSelected;
        });
        const originalStatusValue = originalOption.val();

        if (!newStatus || newStatus === originalStatusValue) {
             // If the status hasn't actually changed, do nothing
             return;
        }

        select.prop('disabled', true);
        spinner.show();
        $('#messageArea .status-update-alert').remove(); // Clear previous alerts

        const formData = new FormData();
        formData.append('action', 'update_message_status');
        formData.append('MessageID', messageId);
        formData.append('new_status', newStatus);

        fetch('adminMessages.php', { // Post back to the same page
            method: 'POST',
            body: formData
        })
        .then(response => {
            // Check if response is ok and is JSON
            if (!response.ok) {
                return response.text().then(text => { throw new Error(text || `Server error ${response.status}`) });
            }
            const contentType = response.headers.get("content-type");
             if (contentType && contentType.indexOf("application/json") !== -1) {
                 return response.json();
             } else {
                  return response.text().then(text => { throw new Error("Received non-JSON response: " + text) });
             }
        })
        .then(data => {
            if (data.success) {
                // Update the 'selected' attribute on the option elements
                select.find('option').removeAttr('selected');
                select.find(`option[value="${newStatus}"]`).attr('selected', true);
                // Optionally update a visual status indicator if you have one
                $('#messageArea').prepend(`<div class='alert alert-success alert-dismissible fade show status-update-alert'>${data.message || 'Status updated.'}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
            } else {
                throw new Error(data.message || 'Update failed on server.');
            }
        })
        .catch(error => {
            console.error('Message Status Update Error:', error);
            $('#messageArea').prepend(`<div class='alert alert-danger alert-dismissible fade show status-update-alert'>Update failed for Message #${messageId}: ${error.message || 'Unknown error'}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
            // Revert dropdown to original value on error
            select.val(originalStatusValue);
        })
        .finally(() => {
            select.prop('disabled', false);
            spinner.hide();
            // Auto-hide the new alert after a delay
            setTimeout(() => {
                $('#messageArea .status-update-alert').fadeOut('slow', function(){ $(this).remove(); });
            }, 6000);
        });
    }

    // Handle Modal Popup
    const messageModal = document.getElementById('messageModal');
    if (messageModal) {
        messageModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const messageDetails = JSON.parse(button.getAttribute('data-message-details'));

            // Get modal elements
            const modalTitle = messageModal.querySelector('.modal-title');
            const modalUserName = messageModal.querySelector('#modalUserName');
            const modalUserEmailLink = messageModal.querySelector('#modalUserEmailLink');
            const modalDate = messageModal.querySelector('#modalDate');
            const modalSubject = messageModal.querySelector('#modalSubject');
            const modalMessageBody = messageModal.querySelector('#modalMessageBody');
            const modalCurrentStatus = messageModal.querySelector('#modalCurrentStatus');
            // const modalReplyLink = messageModal.querySelector('#modalReplyLink'); // If using reply button

            // Populate modal
            modalTitle.textContent = 'Message Details (ID: ' + messageDetails.MessageID + ')';
            modalUserName.textContent = messageDetails.CustomerName ? messageDetails.CustomerName + ' (@' + (messageDetails.CustomerUsername || 'N/A') + ')' : 'User ID: ' + messageDetails.UserID;
            modalUserEmailLink.textContent = messageDetails.UserEmail;
            modalUserEmailLink.href = 'mailto:' + messageDetails.UserEmail;
            modalDate.textContent = new Date(messageDetails.SubmittedAt.replace(' ', 'T')).toLocaleString(); // Format date nicely
            modalSubject.textContent = messageDetails.Subject;
            modalMessageBody.textContent = messageDetails.Message; // Display message text
            modalCurrentStatus.textContent = messageDetails.Status;

            // Optional: Set reply link
            // if (modalReplyLink) {
            //     modalReplyLink.href = 'mailto:' + messageDetails.UserEmail + '?subject=Re: ' + encodeURIComponent(messageDetails.Subject);
            // }
        });
    }

    // Initialize DataTables and handle initial flash messages
    $(document).ready(function() {
        // Auto-hide non-AJAX alerts
        setTimeout(function() {
            $('#messageArea .alert:not(.status-update-alert)').fadeOut('slow');
        }, 4000);

        // Initialize DataTable
        if (document.getElementById('messagesTable')) {
             try {
                new DataTable('#messagesTable', {
                    "pageLength": 15,
                    "order": [[ 1, 'desc' ]], // Sort by Date desc
                    "columnDefs": [
                        { "orderable": false, "targets": [5, 6, 7] }, // Disable sort on snippet, status, action
                        { "width": "15%", "targets": [2, 3] }, // Adjust widths
                        { "width": "25%", "targets": 5 }
                    ],
                    "language": { "search": "Filter messages:" }
                });
            } catch (e) {
                console.error("Error initializing DataTable:", e);
            }
        }
    });
</script>

</body>
</html>
<?php
// Close connection if opened
if ($pdo) { $pdo = null; }