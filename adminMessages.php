<?php
// adminMessages.php - Manage User Contact Messages

// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ***************************************************************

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
    // For AJAX requests
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        http_response_code(403); // Forbidden
        header('Content-Type: application/json');
        $ajaxMessage = isset($_SESSION['user_id']) ? 'Access denied. Admin privileges required.' : 'Authentication required.';
        echo json_encode(['success' => false, 'message' => $ajaxMessage]);
        exit;
    } else {
        // Standard browser request - set flash message and redirect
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
// $loggedInUserId = $_SESSION['user_id']; // Available if needed for specific checks
// =============================================

// --- Helper Function for JSON responses ---
function send_json_response($success, $message, $httpCode = 200, $data = []) {
    // Check if headers already sent, common issue in AJAX responses if there's prior output
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        http_response_code($httpCode);
        header('Content-Type: application/json');
    } else if (PHP_SAPI !== 'cli' && headers_sent()) {
        error_log("send_json_response: Headers already sent, cannot set HTTP code {$httpCode} or Content-Type.");
    }
    $response = ['success' => (bool)$success, 'message' => $message];
    if (!empty($data)) { $response = array_merge($response, $data); }
    echo json_encode($response);
    exit();
}

// --- Configuration & DB Connection ---
$host = "localhost";
$db_username = "root"; // Renamed for clarity
$db_password = "";     // Renamed for clarity
$database = "ABC_DB";
$pdo = null;
$dbError = '';
$messageStatuses = ['New', 'Read', 'Responded', 'Closed'];

$activeMessages = [];
$closedMessages = [];

// --- Connect to Database ---
try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $db_username, $db_password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ]);
} catch (PDOException $e) {
    $dbError = "Database Connection failed: " . $e->getMessage();
    error_log("Admin Messages Page DB Error: " . $e->getMessage());
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
         send_json_response(false, 'Database connection error.', 500); // For AJAX on initial connection fail
    }
    $pdo = null; // Ensure PDO is null so page doesn't try to use it
}

// ======================================================
// --- PROCESS AJAX MESSAGE STATUS UPDATE ---
// ======================================================
if ($pdo && !$dbError && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_message_status') {
    // Admin check already performed at the top of the script for general page access.
    // For AJAX, this specific re-check is good defense in depth.
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type_id']) || (int)$_SESSION['user_type_id'] !== $adminTypeId) {
         send_json_response(false, 'Admin privileges required for this action.', 403);
    }

    $messageId = filter_input(INPUT_POST, 'MessageID', FILTER_VALIDATE_INT);
    $newStatus = $_POST['new_status'] ?? null;

    if (!$messageId) { send_json_response(false, 'Invalid Message ID provided.', 400); }
    if (empty($newStatus) || !in_array($newStatus, $messageStatuses)) { send_json_response(false, 'Invalid or missing Message Status selected.', 400); }

    try {
        $pdo->beginTransaction();
        
        $logDesc = "Admin (ID: {$_SESSION['user_id']}) updated status for Message #" . $messageId . " to '" . htmlspecialchars($newStatus) . "'";
        $logStmt = $pdo->prepare("INSERT INTO AdminActivityLog (UserID, ActionType, RelatedRecordID, RecordType, Description) VALUES (?, 'Message Status Update', ?, 'Message', ?)");
        $logStmt->execute([$_SESSION['user_id'], $messageId, $logDesc]);

        $sql = "UPDATE ContactMessages SET Status = :newStatus WHERE MessageID = :messageId";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':newStatus' => $newStatus, ':messageId' => $messageId]);
        $updatedCount = $stmt->rowCount();

        $pdo->commit();

        if ($updatedCount > 0) {
            $_SESSION['flash_message'] = "Message #$messageId status updated to '$newStatus'."; // For page reload
            send_json_response(true, "Message #$messageId status updated to '$newStatus'.", 200);
        } else {
             $checkStmt = $pdo->prepare("SELECT Status FROM ContactMessages WHERE MessageID = ?");
             $checkStmt->execute([$messageId]);
             $currentDbStatus = $checkStmt->fetchColumn();
             if($currentDbStatus === $newStatus) { // Strict comparison
                 send_json_response(true, "Message #$messageId status already set to '$newStatus'. No change made.", 200);
             } else {
                 send_json_response(false, "Message #$messageId not found, or no update was performed.", 404);
             }
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $errorMessage = 'Error updating message status.'; $errorCode = 500;
         if ($e instanceof PDOException) { 
            error_log("AJAX Message Status Update PDO Error (MessageID $messageId): " . $e->getMessage());
            $errorMessage = 'Database error during status update.'; 
        } else { 
            error_log("Error during message status update process (ID: $messageId): " . $e->getMessage());
            $errorMessage = 'An unexpected error occurred during status update.'; 
        }
        send_json_response(false, $errorMessage, $errorCode);
    }
}


// ==============================================
// --- REGULAR PAGE LOAD DATA FETCHING ---
// ==============================================
if ($pdo && empty($dbError)) { // Proceed only if DB connection okay
    try {
        $sqlMessages = "
            SELECT
                cm.MessageID, cm.UserID, cm.SenderName, cm.SenderEmail, cm.Subject, cm.Message,
                cm.SubmittedAt, cm.Status,
                u.Username AS CustomerUsername, -- Username of the customer if UserID is linked
                CONCAT(u.First_name, ' ', u.Last_name) AS CustomerFullName -- Full name of customer
            FROM ContactMessages cm
            LEFT JOIN Users u ON cm.UserID = u.UserID -- LEFT JOIN to include messages from non-users
            ORDER BY cm.SubmittedAt DESC";
        $stmtMessages = $pdo->query($sqlMessages); // No user input, query() is safe
        $allMessages = $stmtMessages->fetchAll();

        foreach ($allMessages as $msg) {
            if (isset($msg['Status']) && strtolower($msg['Status']) === 'closed') {
                $closedMessages[] = $msg;
            } else {
                $activeMessages[] = $msg;
            }
        }

    } catch (PDOException $e) {
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching messages: " . $e->getMessage();
        error_log("Admin Messages DB Fetch Error: " . $e->getMessage());
        $activeMessages = []; $closedMessages = []; // Ensure empty on error
    }
} else if (!$pdo && empty($dbError)) { // If $pdo is null, but $dbError not set by initial try-catch
    $dbError = "Database connection is not available. Cannot load messages.";
}

// --- Page Setup Variables for Navigation ---
$pageTitle = "Manage User Messages"; // More specific title
$currentPage = basename($_SERVER['PHP_SELF']); // adminMessages.php
// $admin_username for adminNav.php is typically handled by adminNav.php itself

// --- Flash messages from session ---
$flashMessage = $_SESSION['flash_message'] ?? null; unset($_SESSION['flash_message']);
$flashError = $_SESSION['flash_error'] ?? null; unset($_SESSION['flash_error']);

require 'adminNav.php'; // Assumes this includes HTML head, body start, header, sidenav
?>
    <style>
        /* Base Admin Layout Styles should be in a shared CSS file included by adminNav.php */
        /* Styles specific to this adminMessages.php page */
        .table-container { background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-top: 1.5rem; overflow-x: auto; }
        .table th, .table td { vertical-align: middle; font-size: 0.9em; } /* Slightly smaller font */
        .table thead th { background-color: #343a40; color: #fff; white-space: nowrap;}
        .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.8em; }
        .message-snippet { max-width: 250px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; display: inline-block; vertical-align: middle; }
        .status-select { min-width: 120px; max-width: 150px; display: inline-block; height: calc(1.5em + 0.5rem + 2px); padding: .25rem .5rem; font-size: .875rem; }
        .status-spinner { vertical-align: middle; margin-left: 5px; width: 1rem; height: 1rem; }
        /* Status text colors as badges or direct text */
        .status-badge { padding: 0.3em 0.6em; font-size: 0.85em; border-radius: 0.25rem; color: white; }
        .status-new { background-color: #0d6efd; } /* Bootstrap Primary Blue */
        .status-read { background-color: #6c757d; } /* Bootstrap Secondary Gray */
        .status-responded { background-color: #198754; } /* Bootstrap Success Green */
        .status-closed { background-color: #adb5bd; color: #212529;} /* Bootstrap Light Gray with dark text */
        .status-unknown { background-color: #e9ecef; color: #495057; } /* Lighter Gray */
        .modal-header { background-color: #343a40; color:white; }
        .modal-title i { margin-right: 8px; }
    </style>
</head> <body> <div class="main">
    <div style="text-align: center;"><h2><i class="bi bi-envelope-paper-fill"></i> User Messages</h2></div>

    <div id="messageArea" class="container-fluid" style="max-width: 1320px; margin: 0 auto;">
        <?php if (!empty($dbError) && !$pdo): ?>
            <div class='alert alert-danger fw-bold' role='alert'><i class="bi bi-exclamation-octagon-fill"></i> Database Connection Error: <?= nl2br(htmlspecialchars($dbError)) ?><br>Message data cannot be displayed.</div>
        <?php elseif (!empty($dbError)): ?>
             <div class='alert alert-warning' role='alert'><?= nl2br(htmlspecialchars($dbError)) ?></div>
        <?php endif; ?>
        <?php if (!empty($flashMessage)): ?><div class='alert alert-success alert-dismissible fade show status-update-alert' role='alert'><?= htmlspecialchars($flashMessage) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
        <?php if (!empty($flashError)): ?><div class='alert alert-danger alert-dismissible fade show status-update-alert' role='alert'><?= htmlspecialchars($flashError) ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
    </div>

    <?php if ($pdo && empty($dbError)): ?>
        <div class="card table-container">
             <div class="card-header"><i class="bi bi-journals"></i> Active Messages (New, Read, Responded)</div>
             <div class="card-body">
                <div class="table-responsive">
                    <table id="messagesTableActive" class="table table-striped table-bordered table-hover" style="width:100%;">
                        <thead class="table-dark">
                            <tr>
                                <th>ID</th>
                                <th>Date</th>
                                <th>From</th>
                                <th>Contact Email</th>
                                <th>Subject</th>
                                <th>Message Snippet</th>
                                <th style="min-width: 180px;">Status</th> <th class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($activeMessages)): ?>
                                <?php foreach ($activeMessages as $msg):
                                    $displayName = htmlspecialchars($msg['SenderName'] ?? 'Guest');
                                    $displaySubtext = '';
                                    if (!empty($msg['UserID'])) {
                                        $displayName = !empty(trim($msg['CustomerFullName'])) ? htmlspecialchars(trim($msg['CustomerFullName'])) : htmlspecialchars($msg['CustomerUsername'] ?? 'Registered User');
                                        $displaySubtext = htmlspecialchars($msg['CustomerUsername'] ? '@'.$msg['CustomerUsername'] : '(User ID: '.$msg['UserID'].')');
                                    }
                                ?>
                                    <tr id="message-row-<?= $msg['MessageID'] ?>">
                                        <td><?= htmlspecialchars($msg['MessageID']) ?></td>
                                        <td data-sort="<?= strtotime($msg['SubmittedAt']) ?>"><?= htmlspecialchars(date("Y-m-d H:i", strtotime($msg['SubmittedAt']))) ?></td>
                                        <td><?= $displayName ?> <small class="d-block text-muted"><?= $displaySubtext ?></small></td>
                                        <td><a href="mailto:<?= htmlspecialchars($msg['SenderEmail']) ?>"><?= htmlspecialchars($msg['SenderEmail']) ?></a></td>
                                        <td><?= htmlspecialchars($msg['Subject']) ?></td>
                                        <td><span class="message-snippet" title="<?= htmlspecialchars($msg['Message']) ?>"><?= htmlspecialchars(substr($msg['Message'], 0, 50)) . (strlen($msg['Message']) > 50 ? '...' : '') ?></span></td>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <select class="form-select form-select-sm status-select" data-message-id="<?= htmlspecialchars($msg['MessageID']) ?>" onchange="updateMessageStatus(this)">
                                                    <?php foreach ($messageStatuses as $statusOption): ?>
                                                         <option value="<?= htmlspecialchars($statusOption) ?>" <?= ($msg['Status'] == $statusOption) ? 'selected' : '' ?>><?= htmlspecialchars($statusOption) ?></option>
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
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card table-container mt-4">
             <div class="card-header bg-secondary text-white"><i class="bi bi-archive-fill"></i> Closed Messages</div>
             <div class="card-body">
                <div class="table-responsive">
                    <table id="messagesTableClosed" class="table table-striped table-bordered table-hover" style="width:100%;">
                        <thead class="table-dark">
                            <tr>
                                <th>ID</th>
                                <th>Date</th>
                                <th>From</th>
                                <th>Contact Email</th>
                                <th>Subject</th>
                                <th>Message Snippet</th>
                                <th style="min-width: 180px;">Status</th>
                                <th class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($closedMessages)): ?>
                                <?php foreach ($closedMessages as $msg):
                                    $displayName = htmlspecialchars($msg['SenderName'] ?? 'Guest');
                                    $displaySubtext = '';
                                    if (!empty($msg['UserID'])) {
                                        $displayName = !empty(trim($msg['CustomerFullName'])) ? htmlspecialchars(trim($msg['CustomerFullName'])) : htmlspecialchars($msg['CustomerUsername'] ?? 'Registered User');
                                        $displaySubtext = htmlspecialchars($msg['CustomerUsername'] ? '@'.$msg['CustomerUsername'] : '(User ID: '.$msg['UserID'].')');
                                    }
                                ?>
                                    <tr id="closed-message-row-<?= $msg['MessageID'] ?>">
                                        <td><?= htmlspecialchars($msg['MessageID']) ?></td>
                                        <td data-sort="<?= strtotime($msg['SubmittedAt']) ?>"><?= htmlspecialchars(date("Y-m-d H:i", strtotime($msg['SubmittedAt']))) ?></td>
                                        <td><?= $displayName ?> <small class="d-block text-muted"><?= $displaySubtext ?></small></td>
                                        <td><a href="mailto:<?= htmlspecialchars($msg['SenderEmail']) ?>"><?= htmlspecialchars($msg['SenderEmail']) ?></a></td>
                                        <td><?= htmlspecialchars($msg['Subject']) ?></td>
                                        <td><span class="message-snippet" title="<?= htmlspecialchars($msg['Message']) ?>"><?= htmlspecialchars(substr($msg['Message'], 0, 50)) . (strlen($msg['Message']) > 50 ? '...' : '') ?></span></td>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <select class="form-select form-select-sm status-select" data-message-id="<?= htmlspecialchars($msg['MessageID']) ?>" onchange="updateMessageStatus(this)">
                                                    <?php foreach ($messageStatuses as $statusOption): ?>
                                                         <option value="<?= htmlspecialchars($statusOption) ?>" <?= ($msg['Status'] == $statusOption) ? 'selected' : '' ?>><?= htmlspecialchars($statusOption) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <span class="spinner-border spinner-border-sm status-spinner ms-2" role="status" aria-hidden="true" style="display: none;"></span>
                                            </div>
                                        </td>
                                        <td class="text-center">
                                            <button type="button" class="btn btn-outline-secondary btn-sm view-message-btn" data-bs-toggle="modal" data-bs-target="#messageModal" data-message-details="<?= htmlspecialchars(json_encode($msg), ENT_QUOTES, 'UTF-8') ?>" title="View Full Message">
                                                <i class="bi bi-eye-fill"></i> View
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    <?php elseif (!$pdo && !empty($dbError)): ?>
        <?php endif; ?>

</div> <div class="modal fade" id="messageModal" tabindex="-1" aria-labelledby="messageModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
         <div class="modal-header bg-dark text-white">
             <h5 class="modal-title" id="messageModalLabel"><i class="bi bi-envelope-open-fill"></i> Message Details</h5>
             <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
         </div>
         <div class="modal-body">
             <p><strong>From:</strong> <span id="modalFromName"></span> (<a href="#" id="modalFromEmailLink" target="_blank"></a>)</p>
             <p><strong>Date Received:</strong> <span id="modalDate"></span></p>
             <p><strong>Subject:</strong> <span id="modalSubject"></span></p>
             <hr>
             <p><strong>Message:</strong></p>
             <div id="modalMessageBody" style="white-space: pre-wrap; background-color: #f8f9fa; padding: 15px; border-radius: 5px; max-height: 400px; overflow-y: auto; border: 1px solid #dee2e6;"></div>
             <hr>
             <p><strong>Current Status:</strong> <span id="modalCurrentStatus" class="fw-bold"></span></p>
         </div>
         <div class="modal-footer">
             <a href="#" id="modalReplyLink" class="btn btn-primary"><i class="bi bi-reply-fill"></i> Reply via Email</a>
             <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
         </div>
     </div>
  </div>
</div>

<?php require 'adminFooter.php'; // Assumes this handles closing </body> and </html> ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.bootstrap5.js"></script>

<script>
    function updateMessageStatus(selectElement) {
        const select = $(selectElement);
        const messageId = select.data('message-id');
        const newStatus = select.val();
        const originalStatusValue = select.find('option').filter(function() { return this.defaultSelected; }).val() || select.find('option:selected').text(); // Better fallback for original status

        const spinner = select.siblings('.status-spinner');

        if (!newStatus || newStatus === originalStatusValue) { return; }

        select.prop('disabled', true);
        spinner.show();
        $('#messageArea .status-update-alert').remove();

        const formData = new FormData();
        formData.append('action', 'update_message_status');
        formData.append('MessageID', messageId);
        formData.append('new_status', newStatus);

        fetch('adminMessages.php', { // Ensure this PHP file handles the POST action
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' } // Identifies AJAX
        })
        .then(response => {
             if (response.status === 401 || response.status === 403) { // Unauthorized or Forbidden
                 return response.json().then(data => { throw new Error(data.message || `Server error ${response.status}`); });
             }
             if (!response.ok) { // Other HTTP errors
                return response.text().then(text => { throw new Error(text || `Server error ${response.status}`) });
            }
            const contentType = response.headers.get("content-type");
             if (contentType && contentType.indexOf("application/json") !== -1) { return response.json(); }
             else { throw new Error("Received non-JSON response from server.") }
        })
        .then(data => {
            if (data.success) {
                 // Using page reload to reflect changes, especially if item moves between tables
                 // A more sophisticated JS update could be done but reload is simpler here.
                 window.location.reload();
                 // If not reloading, you'd need to update UI and potentially move rows between DataTables
            } else {
                throw new Error(data.message || 'Update failed on server.');
            }
        })
        .catch(error => {
            console.error('Message Status Update Error:', error);
            let friendlyMessage = `Update failed for Message #${messageId}: ${error.message}`;
            if (error.message.includes("non-JSON response")) {
                friendlyMessage = `Update failed for Message #${messageId}: Unexpected response from server. Check server logs.`;
            }
            $('#messageArea').prepend(`<div class='alert alert-danger alert-dismissible fade show status-update-alert'>${friendlyMessage}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
            select.val(originalStatusValue); // Revert dropdown on error
            select.prop('disabled', false); // Re-enable dropdown
        })
        .finally(() => {
            spinner.hide();
            // Auto-hide success/error messages from AJAX
            setTimeout(() => {
                $('#messageArea .status-update-alert').fadeOut('slow', function(){ $(this).remove(); });
            }, 7000);
        });
    }

    const messageModal = document.getElementById('messageModal');
    if (messageModal) {
        messageModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            try {
                const messageDetailsString = button.getAttribute('data-message-details');
                if (!messageDetailsString) {
                    console.error('data-message-details attribute is missing or empty.');
                    // Populate modal with error message or default values
                    messageModal.querySelector('.modal-title').textContent = 'Error';
                    messageModal.querySelector('#modalMessageBody').textContent = 'Could not load message details.';
                    return;
                }
                const messageDetails = JSON.parse(messageDetailsString);

                const modalTitle = messageModal.querySelector('.modal-title');
                const modalFromName = messageModal.querySelector('#modalFromName');
                const modalFromEmailLink = messageModal.querySelector('#modalFromEmailLink');
                const modalDate = messageModal.querySelector('#modalDate');
                const modalSubject = messageModal.querySelector('#modalSubject');
                const modalMessageBody = messageModal.querySelector('#modalMessageBody');
                const modalCurrentStatus = messageModal.querySelector('#modalCurrentStatus');
                const modalReplyLink = messageModal.querySelector('#modalReplyLink');

                let fromText = 'Guest (' + (messageDetails.SenderName || 'N/A') + ')';
                if(messageDetails.UserID) { // If UserID exists, it's a registered user
                    fromText = (messageDetails.CustomerFullName && messageDetails.CustomerFullName.trim() !== '') ?
                                htmlspecialchars(messageDetails.CustomerFullName.trim()) :
                                (messageDetails.CustomerUsername ? htmlspecialchars('@' + messageDetails.CustomerUsername) : 'Registered User');
                    fromText += ` (ID: ${messageDetails.UserID})`;
                }

                modalTitle.textContent = 'Message Details (ID: ' + (messageDetails.MessageID || 'N/A') + ')';
                modalFromName.textContent = fromText;
                modalFromEmailLink.textContent = messageDetails.SenderEmail || 'N/A';
                modalFromEmailLink.href = messageDetails.SenderEmail ? 'mailto:' + messageDetails.SenderEmail : '#';
                modalDate.textContent = messageDetails.SubmittedAt ? new Date(messageDetails.SubmittedAt.replace(' ', 'T')).toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' }) : 'N/A';
                modalSubject.textContent = messageDetails.Subject || 'N/A';
                modalMessageBody.textContent = messageDetails.Message || 'No message body.';
                modalCurrentStatus.textContent = messageDetails.Status || 'N/A';

                if (modalReplyLink && messageDetails.SenderEmail && messageDetails.Subject) {
                     modalReplyLink.href = 'mailto:' + messageDetails.SenderEmail + '?subject=Re: ' + encodeURIComponent(messageDetails.Subject);
                     modalReplyLink.style.display = '';
                } else if (modalReplyLink) {
                    modalReplyLink.style.display = 'none';
                }
            } catch (e) {
                console.error("Error populating modal:", e);
                messageModal.querySelector('.modal-title').textContent = 'Error Loading Details';
                messageModal.querySelector('#modalMessageBody').textContent = 'There was an issue displaying the message details.';
            }
        });
    }

    $(document).ready(function() {
        setTimeout(function() {
            $('#messageArea .alert:not(.status-update-alert)').fadeOut('slow', function() { $(this).remove(); });
        }, 5000);

        const commonDataTableOptions = {
            "pageLength": 10,
            "columnDefs": [
                 { "orderable": false, "targets": [5, 6, 7] }, // Message Snippet, Status (select), Action
                 { "type": "num", "targets": 0 }, // ID
                 { "type": "date", "targets": 1 } // Date
             ],
            "language": {
                 "search": "_INPUT_",
                 searchPlaceholder: "Filter messages...",
                 "emptyTable": "No messages found in this category.",
                 "lengthMenu": "Show _MENU_ messages",
                 "info": "Showing _START_ to _END_ of _TOTAL_ messages",
                 "infoEmpty": "Showing 0 messages",
                 "infoFiltered": "(filtered from _MAX_ total messages)",
                 "paginate": { "first": "&laquo;", "last": "&raquo;", "next": "&rsaquo;", "previous": "&lsaquo;" }
            }
        };

        if ($.fn.dataTable && document.getElementById('messagesTableActive')) {
             try {
                new DataTable('#messagesTableActive', { ...commonDataTableOptions, "order": [[ 1, 'desc' ]] });
            } catch (e) { console.error("Error initializing Active Messages DataTable:", e); $('#messageArea').prepend("<div class='alert alert-warning'>Could not initialize table features for active messages.</div>");}
        }

        if ($.fn.dataTable && document.getElementById('messagesTableClosed')) {
             try {
                 new DataTable('#messagesTableClosed', { ...commonDataTableOptions, "order": [[ 1, 'desc' ]]  });
             } catch (e) { console.error("Error initializing Closed Messages DataTable:", e); $('#messageArea').prepend("<div class='alert alert-warning'>Could not initialize table features for closed messages.</div>");}
         }
    });
</script>

<?php
// Assumed to be in adminFooter.php
// </body>
// </html>
if ($pdo) {
    $pdo = null;
}
?>