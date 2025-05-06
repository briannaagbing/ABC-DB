<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// Comment out or remove these lines for production
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ***************************************************************

session_start();

// 1. Check User Authentication
if (!isset($_SESSION['user_id'])) {
    $_SESSION['redirect_message'] = "Please log in to contact us.";
    $_SESSION['redirect_message_type'] = 'warning';
    header("Location: signIn.php");
    exit();
}

// --- BEGIN USER TYPE ACCESS CONTROL ---
$requiredUserTypeId = 2; // Only UserTypeID 2 can access this contact/history page
$adminUserTypeId = 1;    // Assuming admin UserTypeID is 1

// 2. Check if user_type_id is set in session (it should be if login process is correct)
if (!isset($_SESSION['user_type_id'])) {
    error_log("CRITICAL: UserTypeID not set in session for UserID: " . $_SESSION['user_id'] . " on contact.php. Forcing logout.");
    session_unset(); // Clear all session variables
    session_destroy(); // Destroy the session
    // Set a flash message for the login page
    if (session_status() === PHP_SESSION_NONE) session_start(); // Ensure session started for flash message
    $_SESSION['redirect_message'] = "Your session is invalid. Please log in again.";
    $_SESSION['redirect_message_type'] = 'danger';
    header("Location: signIn.php?error=SessionInvalidContact");
    exit();
}

// 3. Check if the logged-in user has the correct UserTypeID
if ((int)$_SESSION['user_type_id'] !== $requiredUserTypeId) {
    // User is logged in, but does not have the required UserTypeID for this page.
    if ((int)$_SESSION['user_type_id'] === $adminUserTypeId) {
        // If the user is an admin, redirect them. Admins likely have a different interface for messages.
        $_SESSION['redirect_message'] = "This contact page is for customers. Admins should use the admin panel for messages.";
        $_SESSION['redirect_message_type'] = 'info';
        header("Location: adminHome.php?error=AccessDeniedToUserContactPage");
        exit();
    } else {
        // For any other authenticated but unauthorized user type.
        error_log("Unauthorized access attempt to contact.php by UserID: " . $_SESSION['user_id'] . " with UserTypeID: " . $_SESSION['user_type_id']);
        $_SESSION['redirect_message'] = "You are not authorized to access the contact page.";
        $_SESSION['redirect_message_type'] = 'danger';
        header("Location: signIn.php?error=AccessDeniedRoleContact"); // Or redirect to their specific dashboard
        exit();
    }
}
// --- END USER TYPE ACCESS CONTROL ---

// If the script reaches this point, the user is logged in AND has UserTypeID = 2.

// --- Page Specific Configuration ---
$pageTitle = "Ask Us & Message History - ABC|DB"; // Updated Title

// --- Configuration & DB Connection ---
$host = "localhost";
$db_username = "root"; // Use env vars/config in production (renamed for clarity)
$db_password = "";     // Use env vars/config in production (renamed for clarity)
$database = "ABC_DB";
$pdo = null;
$dbError = '';
$userFirstName = 'User'; // Default greeting

// --- Sidenav Data (presumably used by userNav.php) ---
$categories = [ "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php", "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php" ];
$category_icons = [ "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film", "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill", "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill" ];
$currentPage = basename($_SERVER['PHP_SELF']);

$formMessage = '';
$formMessageType = 'danger';
$userEmail = '';
$userId = $_SESSION['user_id']; // Get current user's ID (confirmed UserTypeID 2)

$userMessages = [];
$historyError = '';

// --- Connect to Database & Fetch User Info ---
try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $options = [ PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false ];
    $pdo = new PDO($dsn, $db_username, $db_password, $options);

    // Fetch User First Name
    $stmtName = $pdo->prepare("SELECT First_name FROM Users WHERE UserID = :userId LIMIT 1");
    $stmtName->bindParam(':userId', $userId, PDO::PARAM_INT);
    $stmtName->execute();
    $fetchedName = $stmtName->fetchColumn();
    $userFirstName = $fetchedName ? htmlspecialchars($fetchedName, ENT_QUOTES, 'UTF-8') : htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');

    // Fetch User Email
    $stmtEmail = $pdo->prepare("SELECT Email FROM Users WHERE UserID = :userId LIMIT 1");
    $stmtEmail->bindParam(':userId', $userId, PDO::PARAM_INT);
    $stmtEmail->execute();
    $userEmailResult = $stmtEmail->fetchColumn();
    if ($userEmailResult) {
        $userEmail = $userEmailResult;
    } else {
        $userEmail = ''; // Should not happen for a valid user
        $dbError .= (empty($dbError) ? '' : '<br>') . "Critical error: Could not retrieve your email address. Please contact support.";
        error_log("Could not find Email for UserID: " . $userId . " in contact.php");
    }

    // Fetch User's Message History
    try {
        $stmtUserMessages = $pdo->prepare("
            SELECT MessageID, SubmittedAt, Subject, Message, Status
            FROM ContactMessages
            WHERE UserID = :userId
            ORDER BY SubmittedAt DESC
        ");
        $stmtUserMessages->bindParam(':userId', $userId, PDO::PARAM_INT);
        $stmtUserMessages->execute();
        $userMessages = $stmtUserMessages->fetchAll();
    } catch (PDOException $e) {
        $historyError = "Error fetching your message history: " . $e->getMessage();
        error_log("Contact Page User History Fetch Error (UserID: $userId): " . $e->getMessage());
    }

} catch (PDOException $e) {
    $dbError = "Database Connection failed: " . $e->getMessage();
    error_log("Contact Page DB Connection Error: " . $e->getMessage());
    $pdo = null;
    $userFirstName = htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8'); // Fallback
}

// Process Form Submission
if ($pdo && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_message'])) {
    $subject = isset($_POST['subject']) ? trim(filter_input(INPUT_POST, 'subject', FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES)) : '';
    $message_body = isset($_POST['message']) ? trim(filter_input(INPUT_POST, 'message', FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES)) : '';
    $submitted_email = isset($_POST['email']) ? trim(filter_var($_POST['email'], FILTER_VALIDATE_EMAIL)) : '';

    if (empty($subject)) { $formMessage = 'Please enter a subject.'; $formMessageType = 'warning'; }
    elseif (empty($message_body)) { $formMessage = 'Please enter your message.'; $formMessageType = 'warning'; }
    elseif (empty($userEmail) || empty($submitted_email)) { $formMessage = 'Could not verify your email address. Ensure your profile email is set.'; error_log("Contact form error: Missing email. Profile Email: '{$userEmail}', Submitted: '{$submitted_email}'. UserID: {$userId}"); $formMessageType = 'danger'; }
    elseif ($submitted_email !== $userEmail) { $formMessage = 'Email verification failed. Please do not change the email field value.'; error_log("Contact form email mismatch. Profile Email: $userEmail, Submitted: $submitted_email. UserID: {$userId}"); $formMessageType = 'danger'; }
    else {
        try {
            $sender_name_to_insert = $userFirstName; // Or combine First_name and Last_name if available
            $sql = "INSERT INTO ContactMessages (UserID, SenderName, SenderEmail, Subject, Message, Status)
                    VALUES (:user_id, :sender_name, :sender_email, :subject, :message, 'New')";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':user_id' => $userId,
                ':sender_name' => $sender_name_to_insert,
                ':sender_email' => $submitted_email, // Use the validated submitted email which matches userEmail
                ':subject' => $subject,
                ':message' => $message_body
            ]);
            $formMessage = "Thank you! Your message has been received. We'll get back to you shortly.";
            $formMessageType = 'success';
            $_POST = array(); // Clear POST to prevent re-submission on refresh

            // Refresh history after submission
            if ($pdo) {
                 try {
                    $stmtUserMessages = $pdo->prepare("SELECT MessageID, SubmittedAt, Subject, Message, Status FROM ContactMessages WHERE UserID = :userId ORDER BY SubmittedAt DESC");
                    $stmtUserMessages->bindParam(':userId', $userId, PDO::PARAM_INT);
                    $stmtUserMessages->execute();
                    $userMessages = $stmtUserMessages->fetchAll();
                 } catch (PDOException $e) { $historyError = "Error refreshing message history after submission."; error_log("History refresh error after submit: ".$e->getMessage()); }
            }

        } catch (PDOException $e) {
            $formMessage = "Database error: Could not submit your message. Please try again later.";
            error_log("Contact Form DB Insert Error (UserID: $userId): " . $e->getMessage() . " SQLSTATE: " . $e->getCode());
            $formMessageType = 'danger';
        } catch (Exception $e) {
            $formMessage = "An unexpected error occurred: " . $e->getMessage();
            error_log("Contact Form General Error (UserID: $userId): " . $e->getMessage());
            $formMessageType = 'danger';
        }
    }
}

// Check for redirect messages from other pages (like login)
if (isset($_SESSION['redirect_message'])) {
    $formMessage = $_SESSION['redirect_message']; // Prioritize this message
    $formMessageType = $_SESSION['redirect_message_type'] ?? 'info';
    unset($_SESSION['redirect_message'], $_SESSION['redirect_message_type']);
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/2.0.7/css/dataTables.bootstrap5.css">
    <link rel="stylesheet" href="css/base_design.css"> <link rel="stylesheet" href="css/contact.css"> <link rel="icon" type="image/png" href="pics/whitelogo.png">

    <style>
        .status-badge { padding: 0.3em 0.6em; font-size: 0.85em; border-radius: 0.25rem; color: white; }
        .status-new { background-color: #0d6efd; } /* Blue - Primary */
        .status-read { background-color: #6c757d; } /* Gray - Secondary */
        .status-responded { background-color: #198754; } /* Green - Success */
        .status-closed { background-color: #adb5bd; color: #333; } /* Light Gray - Info/Light */
        .table th, .table td { vertical-align: middle; }
        .contact-form-container { max-width: 700px; margin: 0 auto; padding: 25px; background-color: #fff; border-radius: 8px; box-shadow: 0 0 15px rgba(0,0,0,0.1); }
        .btn-submit { background-color: #007bff; color: white; }
        .btn-submit:hover { background-color: #0056b3; }
        .table-container { background-color: #fff; border-radius: 8px; box-shadow: 0 0 15px rgba(0,0,0,0.05); }
    </style>
</head>
<body>

<?php
require 'userNav.php'; // Include Header and Sidenav
?>

<div class="main">
    <div class="container-fluid">
         <div style="text-align: center; margin-bottom: 30px;">
             <h2>Ask Us Anything & Message History</h2>
         </div>

        <div class="contact-form-container mb-5">
            <p class="lead text-center mb-4">Have a question or need assistance? Fill out the form below and we'll get back to you.</p>

            <div id="messageArea" class="mb-3">
                <?php if (!empty($dbError) && !$pdo): ?>
                    <div class='alert alert-danger fw-bold' role='alert'><i class="bi bi-exclamation-octagon-fill"></i> Database Connection Error: <?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?><br>The contact form and message history are currently unavailable.</div>
                <?php elseif (!empty($dbError)): ?>
                    <div class='alert alert-warning' role='alert'><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>
                <?php if (!empty($formMessage)): ?>
                    <div class='alert alert-<?= htmlspecialchars($formMessageType, ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show' role='alert'>
                        <?= htmlspecialchars($formMessage, ENT_QUOTES, 'UTF-8') ?>
                        <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($pdo && empty($dbError)): // Only show form if DB connection is okay and no critical errors retrieving email ?>
                <form method="POST" action="<?= htmlspecialchars($_SERVER['PHP_SELF']); ?>" class="needs-validation" novalidate>
                    <div class="mb-3">
                        <label for="email" class="form-label">Your Email (from profile)</label>
                        <input type="email" id="email" name="email" class="form-control" value="<?= htmlspecialchars($userEmail, ENT_QUOTES, 'UTF-8') ?>" readonly required title="This is the email associated with your account and cannot be changed here.">
                        <?php if (empty($userEmail)): ?> <small class="text-danger">Your email is not set in your profile. Please update your account or contact support.</small> <?php endif; ?>
                    </div>
                    <div class="mb-3">
                        <label for="subject" class="form-label">Subject</label>
                        <input type="text" id="subject" name="subject" class="form-control" required maxlength="255" placeholder="e.g., Question about Order #XYZ" value="<?= ($formMessageType !== 'success' && isset($_POST['subject'])) ? htmlspecialchars($_POST['subject'], ENT_QUOTES, 'UTF-8') : '' ?>">
                        <div class="invalid-feedback">Please provide a subject for your message.</div>
                    </div>
                    <div class="mb-4">
                        <label for="message" class="form-label">Your Message / Question</label>
                        <textarea id="message" name="message" class="form-control" rows="6" required placeholder="Please type your detailed message or question here..."><?= ($formMessageType !== 'success' && isset($_POST['message'])) ? htmlspecialchars($_POST['message'], ENT_QUOTES, 'UTF-8') : '' ?></textarea>
                        <div class="invalid-feedback">Please enter your message.</div>
                    </div>
                    <div class="text-center">
                        <button type="submit" name="submit_message" class="btn btn-submit btn-lg" <?= empty($userEmail) ? 'disabled title="Cannot send: Profile email missing"' : '' ?>>
                            <i class="bi bi-send-fill"></i> Send Message
                        </button>
                    </div>
                </form>
            <?php elseif (!$pdo && empty($dbError)): // If $pdo is null but no specific error was set yet (should be caught by $dbError above) ?>
                 <div class="alert alert-danger text-center">The contact form is currently unavailable due to a database connection issue.</div>
            <?php endif; ?>
        </div>

        <div class="card table-container mt-5">
             <div class="card-header">
                 <h4 class="mb-0"><i class="bi bi-history"></i> Your Message History</h4>
             </div>
             <div class="card-body">
                <?php if (!empty($historyError)): ?>
                    <div class='alert alert-warning'><?= htmlspecialchars($historyError) ?></div>
                <?php endif; ?>
                <?php if (!$pdo && empty($historyError) && empty($dbError)): ?>
                     <div class="alert alert-danger text-center">Message history is currently unavailable due to a database connection issue.</div>
                <?php endif; ?>


                <div class="table-responsive">
                    <table id="userMessagesTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                        <thead class="table-dark">
                            <tr>
                                <th>Date Sent</th>
                                <th>Subject</th>
                                <th>Status</th>
                                <th class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($userMessages)): ?>
                                <?php foreach ($userMessages as $msg):
                                    $statusClass = 'status-unknown';
                                    $statusTextLower = strtolower($msg['Status'] ?? 'unknown');
                                    if ($statusTextLower === 'new') $statusClass = 'status-new';
                                    elseif ($statusTextLower === 'read') $statusClass = 'status-read';
                                    elseif ($statusTextLower === 'responded') $statusClass = 'status-responded';
                                    elseif ($statusTextLower === 'closed') $statusClass = 'status-closed';
                                ?>
                                    <tr>
                                        <td data-sort="<?= strtotime($msg['SubmittedAt']) ?>"><?= htmlspecialchars(date("M d, Y H:i", strtotime($msg['SubmittedAt']))) ?></td>
                                        <td><?= htmlspecialchars($msg['Subject']) ?></td>
                                        <td>
                                            <span class="status-badge <?= $statusClass ?>">
                                                <?= htmlspecialchars($msg['Status'] ?? 'N/A') ?>
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <button type="button" class="btn btn-outline-info btn-sm view-message-btn"
                                                    data-bs-toggle="modal" data-bs-target="#messageDetailsModal"
                                                    data-message-subject="<?= htmlspecialchars($msg['Subject'], ENT_QUOTES, 'UTF-8') ?>"
                                                    data-message-date="<?= htmlspecialchars(date("Y-m-d H:i:s", strtotime($msg['SubmittedAt'])), ENT_QUOTES, 'UTF-8') ?>"
                                                    data-message-status="<?= htmlspecialchars($msg['Status'], ENT_QUOTES, 'UTF-8') ?>"
                                                    data-message-body="<?= htmlspecialchars($msg['Message'], ENT_QUOTES, 'UTF-8') ?>"
                                                    title="View Full Message">
                                                <i class="bi bi-eye-fill"></i> View
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; // userMessages not empty check ?>
                        </tbody>
                    </table>
                </div> </div> </div> </div> </div> <div class="modal fade" id="messageDetailsModal" tabindex="-1" aria-labelledby="messageDetailsModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
         <div class="modal-header bg-primary text-white"> <h5 class="modal-title" id="messageDetailsModalLabel">Message Details</h5>
             <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
         </div>
         <div class="modal-body">
             <p><strong>Date Sent:</strong> <span id="modalDetailDate"></span></p>
             <p><strong>Subject:</strong> <span id="modalDetailSubject"></span></p>
             <p><strong>Status:</strong> <span id="modalDetailStatus" class="fw-bold"></span></p>
             <hr>
             <p><strong>Your Message:</strong></p>
             <div id="modalDetailBody" style="white-space: pre-wrap; background-color: #f0f0f0; padding: 15px; border-radius: 5px; max-height: 300px; overflow-y: auto; border: 1px solid #ccc;"></div>
             </div>
         <div class="modal-footer">
             <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
         </div>
     </div>
  </div>
</div>

<?php
// Assuming userNav.php or a site-wide footer includes the closing </footer>
// If not, you would add your footer HTML here.
// Example: require 'footer.php';
?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.bootstrap5.js"></script>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const messageArea = document.getElementById('messageArea');
        if (messageArea) {
             const alertElements = messageArea.querySelectorAll('.alert-dismissible');
             alertElements.forEach(alertElement => {
                 if (alertElement && !alertElement.classList.contains('alert-danger') && !alertElement.classList.contains('alert-warning')) { // Don't auto-hide error/warning
                    setTimeout(() => {
                        const alertInstance = bootstrap.Alert.getOrCreateInstance(alertElement);
                        if (alertInstance) alertInstance.close();
                    }, 7000);
                 }
             });
        }

        // Bootstrap Form Validation
         (() => {
           'use strict'
           const forms = document.querySelectorAll('.needs-validation')
           Array.from(forms).forEach(form => {
             form.addEventListener('submit', event => {
               if (!form.checkValidity()) {
                 event.preventDefault()
                 event.stopPropagation()
               }
               form.classList.add('was-validated')
             }, false)
           })
         })();

        // DataTables Initialization for User Message History
         if (document.getElementById('userMessagesTable')) {
             try {
                 new DataTable('#userMessagesTable', {
                     "pageLength": 5,
                     "order": [[ 0, 'desc' ]], // Sort by Date Sent desc
                     "language": {
                         "search": "Filter history:",
                         "lengthMenu": "Show _MENU_ messages per page",
                         "info": "Showing _START_ to _END_ of _TOTAL_ sent messages",
                         "infoEmpty": "No messages to display",
                         "infoFiltered": "(filtered from _MAX_ total messages)",
                         "emptyTable": "You have not sent any messages yet.",
                         "zeroRecords": "No matching messages found.",
                         "paginate": { "previous": "&laquo; Prev", "next": "Next &raquo;" }
                     },
                     "columnDefs": [
                        { "orderable": false, "targets": [3] } // Disable sorting on 'Action' column
                     ]
                 });
             } catch (e) {
                 console.error("Error initializing DataTable for user history:", e);
                 if(messageArea){
                    const errorDiv = document.createElement('div');
                    errorDiv.className = 'alert alert-warning';
                    errorDiv.textContent = 'Could not initialize message history table features.';
                    messageArea.appendChild(errorDiv);
                 }
             }
         }

        // Modal Population Logic
         const detailsModal = document.getElementById('messageDetailsModal');
         if (detailsModal) {
             detailsModal.addEventListener('show.bs.modal', function (event) {
                 const button = event.relatedTarget;
                 const subject = button.getAttribute('data-message-subject');
                 const dateStr = button.getAttribute('data-message-date');
                 const status = button.getAttribute('data-message-status');
                 const body = button.getAttribute('data-message-body');
                 // const adminReply = button.getAttribute('data-admin-reply'); // If you add admin replies

                 let formattedDate = 'N/A';
                 if (dateStr) {
                    try {
                        const dateObj = new Date(dateStr.replace(' ', 'T')); // Ensure correct ISO parsing for cross-browser
                        if (!isNaN(dateObj)) {
                             formattedDate = dateObj.toLocaleString([], { year: 'numeric', month: 'long', day: 'numeric', hour: '2-digit', minute: '2-digit' });
                        }
                    } catch(e) { console.error("Error formatting date:", e); }
                 }

                 const modalTitle = detailsModal.querySelector('.modal-title');
                 const modalDateEl = detailsModal.querySelector('#modalDetailDate');
                 const modalSubjectEl = detailsModal.querySelector('#modalDetailSubject');
                 const modalStatusEl = detailsModal.querySelector('#modalDetailStatus');
                 const modalBodyEl = detailsModal.querySelector('#modalDetailBody');
                 // const modalAdminReplySection = detailsModal.querySelector('#modalAdminReplySection');
                 // const modalAdminReplyEl = detailsModal.querySelector('#modalDetailAdminReply');


                 modalTitle.textContent = subject ? ('Message: ' + subject.substring(0, 40) + (subject.length > 40 ? '...' : '')) : 'Message Details';
                 modalDateEl.textContent = formattedDate;
                 modalSubjectEl.textContent = subject || 'N/A';
                 modalStatusEl.textContent = status || 'N/A';
                 modalBodyEl.textContent = body || 'No message content.';

                 // if (adminReply && modalAdminReplySection && modalAdminReplyEl) {
                 //    modalAdminReplyEl.textContent = adminReply;
                 //    modalAdminReplySection.style.display = 'block';
                 // } else if(modalAdminReplySection) {
                 //    modalAdminReplySection.style.display = 'none';
                 // }
             });
         }
    });
</script>

</body>
</html>
<?php
// Close PDO connection
if ($pdo) {
    $pdo = null;
}
?>