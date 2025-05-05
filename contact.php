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

// --- Page Specific Configuration ---
$pageTitle = "Ask Us & History - ABC|DB"; // Updated Title

// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root"; // Use env vars/config in production
$password = "";     // Use env vars/config in production
$database = "ABC_DB";
$pdo = null;
$dbError = '';
$userFirstName = 'Guest';

// --- Sidenav Data (presumably used by userNav.php) ---
$categories = [ "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php", "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php" ];
$category_icons = [ "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film", "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill", "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill" ];
$currentPage = basename($_SERVER['PHP_SELF']);

$formMessage = '';
$formMessageType = 'danger';
$userEmail = '';
$userId = $_SESSION['user_id']; // Get current user's ID

// *** Initialize user messages array ***
$userMessages = [];
$historyError = ''; // Separate error message for history fetch

// --- Connect to Database & Fetch User Info ---
try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $options = [ PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false ];
    $pdo = new PDO($dsn, $username, $password, $options);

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
        $userEmail = '';
        $dbError .= (empty($dbError) ? '' : '<br>') . "Could not retrieve your email address from your profile.";
        error_log("Could not find Email for UserID: " . $userId . " in contact.php");
    }

    // *** ADDED: Fetch User's Message History ***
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
    $userFirstName = htmlspecialchars($_SESSION['username'] ?? 'Guest', ENT_QUOTES, 'UTF-8'); // Fallback
}

// ==============================================
// --- PROCESS FORM SUBMISSION (No changes needed here) ---
// ==============================================
if ($pdo && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_message'])) {
    $subject = isset($_POST['subject']) ? trim(filter_var($_POST['subject'], FILTER_SANITIZE_STRING)) : '';
    $message_body = isset($_POST['message']) ? trim(filter_var($_POST['message'], FILTER_SANITIZE_STRING)) : '';
    $submitted_email = isset($_POST['email']) ? trim(filter_var($_POST['email'], FILTER_VALIDATE_EMAIL)) : '';

    // Validation
    if (empty($subject)) { $formMessage = 'Please enter a subject.'; $formMessageType = 'warning'; }
    elseif (empty($message_body)) { $formMessage = 'Please enter your message.'; $formMessageType = 'warning'; }
    elseif (empty($userEmail) || empty($submitted_email)) { $formMessage = 'Could not verify your email address.'; error_log("Contact form error: Missing email. Fetched: '{$userEmail}', Submitted: '{$submitted_email}'. UserID: {$userId}"); $formMessageType = 'danger'; }
    elseif ($submitted_email !== $userEmail) { $formMessage = 'Email verification failed. Please do not change the email field.'; error_log("Contact form email mismatch. DB Email: $userEmail, Submitted: $submitted_email. UserID: {$userId}"); $formMessageType = 'danger'; }
    else {
        // Insertion
        try {
            $sender_name_to_insert = $userFirstName;
            $sql = "INSERT INTO ContactMessages (UserID, SenderName, SenderEmail, Subject, Message, Status)
                    VALUES (:user_id, :sender_name, :sender_email, :subject, :message, 'New')";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':user_id' => $userId, ':sender_name' => $sender_name_to_insert, ':sender_email' => $submitted_email,
                ':subject' => $subject, ':message' => $message_body
            ]);
            $formMessage = "Thank you! Your message has been received.";
            $formMessageType = 'success';
            $_POST = array(); // Clear POST

            // *** Refresh history after submission (simplest way without AJAX reload) ***
            if ($pdo) { // Re-fetch history if connection still valid
                 try {
                    $stmtUserMessages = $pdo->prepare("SELECT MessageID, SubmittedAt, Subject, Message, Status FROM ContactMessages WHERE UserID = :userId ORDER BY SubmittedAt DESC");
                    $stmtUserMessages->bindParam(':userId', $userId, PDO::PARAM_INT);
                    $stmtUserMessages->execute();
                    $userMessages = $stmtUserMessages->fetchAll();
                 } catch (PDOException $e) { $historyError = "Error refreshing message history."; error_log("History refresh error: ".$e->getMessage()); }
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/2.0.7/css/dataTables.bootstrap5.css">
    <link rel="stylesheet" href="css/base_design.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">

    <style>
        .status-badge { padding: 0.3em 0.6em; font-size: 0.85em; border-radius: 0.25rem; }
        .status-new { background-color: #dc3545; color: white; } /* Red */
        .status-read { background-color: #0d6efd; color: white; } /* Blue */
        .status-responded { background-color: #198754; color: white; } /* Green */
        .status-closed { background-color: #6c757d; color: white; } /* Gray */
        .table th, .table td { vertical-align: middle; } /* Align content vertically */
    </style>
</head>
<body>

<?php
require 'userNav.php'; // Include Header and Sidenav
?>

<div class="main">
    <div class="container-fluid">
         <div style="text-align: center; margin-bottom: 30px;">
             <h2>Ask Us Anything</h2>
         </div>

        <div class="contact-form-container">
            <p class="lead text-center mb-4">Have a question? Fill out the form below.</p>

            <div id="messageArea" class="mb-3">
                <?php if (!empty($dbError)): ?><div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
                <?php if (!empty($formMessage)): ?><div class='alert alert-<?= htmlspecialchars($formMessageType, ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show' role='alert'><?= htmlspecialchars($formMessage, ENT_QUOTES, 'UTF-8') ?><button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
                <?php if (isset($_GET['status']) && $_GET['status'] === 'success' && empty($formMessage)): ?><div class='alert alert-success alert-dismissible fade show' role='alert'>Thank you! Your message has been received.<button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button></div><?php endif; ?>
            </div>

            <?php if ($pdo && empty($dbError)): ?>
                <form method="POST" action="<?= htmlspecialchars($_SERVER['PHP_SELF']); ?>" class="needs-validation" novalidate>
                    <div class="mb-3"><label for="email" class="form-label">Your Email</label><input type="email" id="email" name="email" class="form-control" value="<?= htmlspecialchars($userEmail, ENT_QUOTES, 'UTF-8') ?>" readonly required title="This is the email associated with your account."></div>
                    <div class="mb-3"><label for="subject" class="form-label">Subject</label><input type="text" id="subject" name="subject" class="form-control" required maxlength="255" placeholder="e.g., Question about Order #123" value="<?= ($formMessageType !== 'success' && isset($_POST['subject'])) ? htmlspecialchars($_POST['subject'], ENT_QUOTES, 'UTF-8') : '' ?>"><div class="invalid-feedback">Please provide a subject.</div></div>
                    <div class="mb-4"><label for="message" class="form-label">Your Message / Question</label><textarea id="message" name="message" class="form-control" rows="6" required placeholder="Please type your message here..."><?= ($formMessageType !== 'success' && isset($_POST['message'])) ? htmlspecialchars($_POST['message'], ENT_QUOTES, 'UTF-8') : '' ?></textarea><div class="invalid-feedback">Please enter your message.</div></div>
                    <div class="text-center"><button type="submit" name="submit_message" class="btn btn-submit btn-lg"><i class="bi bi-send-fill"></i> Send Message</button></div>
                </form>
            <?php elseif (!$pdo): ?>
                 <div class="alert alert-warning text-center">Cannot display contact form due to a database connection issue. Please try again later.</div>
            <?php endif; ?>
        </div><div class="card table-container mt-5"> <div class="card-header">
                 <i class="bi bi-history"></i> Your Message History
             </div>
             <div class="card-body">
                <?php if (!empty($historyError)): ?>
                    <div class='alert alert-warning'><?= htmlspecialchars($historyError) ?></div>
                <?php endif; ?>

                <div class="table-responsive">
                    <table id="userMessagesTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                        <thead class="table-dark">
                            <tr>
                                <th>Date Sent</th>
                                <th>Subject</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($userMessages)): ?>
                                <?php foreach ($userMessages as $msg):
                                    // Determine status class for badge
                                    $statusClass = 'status-unknown'; // Default fallback
                                    $statusText = strtolower($msg['Status'] ?? 'unknown');
                                    if ($statusText === 'new') $statusClass = 'status-new';
                                    elseif ($statusText === 'read') $statusClass = 'status-read';
                                    elseif ($statusText === 'responded') $statusClass = 'status-responded';
                                    elseif ($statusText === 'closed') $statusClass = 'status-closed';
                                ?>
                                    <tr>
                                        <td><?= htmlspecialchars(date("Y-m-d H:i", strtotime($msg['SubmittedAt']))) ?></td>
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
                            <?php else: ?>
                                <?php if (empty($historyError)): // Only show "no messages" if there wasn't a fetch error ?>
                                    <tr>
                                        <td colspan="4" class="text-center">You haven't sent any messages yet.</td>
                                    </tr>
                                <?php endif; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div></div></div></div> </div> <div class="modal fade" id="messageDetailsModal" tabindex="-1" aria-labelledby="messageDetailsModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
         <div class="modal-header bg-secondary text-white">
             <h5 class="modal-title" id="messageDetailsModalLabel">Message Details</h5>
             <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
         </div>
         <div class="modal-body">
             <p><strong>Date Sent:</strong> <span id="modalDetailDate"></span></p>
             <p><strong>Subject:</strong> <span id="modalDetailSubject"></span></p>
             <p><strong>Status:</strong> <span id="modalDetailStatus" class="fw-bold"></span></p>
             <hr>
             <p><strong>Your Message:</strong></p>
             <div id="modalDetailBody" style="white-space: pre-wrap; background-color: #f8f9fa; padding: 15px; border-radius: 5px; max-height: 400px; overflow-y: auto; border: 1px solid #dee2e6;"></div>
         </div>
         <div class="modal-footer">
             <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
         </div>
     </div>
  </div>
</div>


<footer class="mt-auto"> &copy; <?= date("Y") ?> ABC|DB. All rights reserved. </footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.js"></script>
<script src="https://cdn.datatables.net/2.0.7/js/dataTables.bootstrap5.js"></script>


<script>
    // Auto-hide feedback alerts (Keep as is)
    document.addEventListener('DOMContentLoaded', function() {
        const messageArea = document.getElementById('messageArea');
        if (messageArea) {
             const alertElements = messageArea.querySelectorAll('.alert-dismissible');
             alertElements.forEach(alertElement => {
                 if (alertElement) {
                    setTimeout(() => {
                        const alertInstance = bootstrap.Alert.getOrCreateInstance(alertElement);
                        if (alertInstance) alertInstance.close();
                    }, 7000);
                 }
             });
        }
    });

    // Bootstrap Form Validation Initializer (Keep as is)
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

     // *** ADDED: DataTables Initialization for User History ***
     $(document).ready(function() {
         if (document.getElementById('userMessagesTable')) {
             try {
                 new DataTable('#userMessagesTable', {
                     "pageLength": 5, // Show fewer items per page for user history
                     "order": [[ 0, 'desc' ]], // Sort by Date Sent desc (column index 0)
                     "language": {
                         "search": "Filter history:",
                         "lengthMenu": "Show _MENU_ messages",
                         "info": "Showing _START_ to _END_ of _TOTAL_ messages",
                         "infoEmpty": "Showing 0 messages",
                         "infoFiltered": "(filtered from _MAX_ total messages)",
                         "emptyTable": "You haven't sent any messages yet.",
                         "paginate": {
                             "previous": "&laquo;",
                             "next": "&raquo;"
                         }
                     },
                     "columnDefs": [
                        // Target columns by index (0-based)
                        { "orderable": false, "targets": [3] } // Disable sort on action button
                     ]
                 });
             } catch (e) {
                 console.error("Error initializing DataTable for user history:", e);
                 // Optionally display a user-friendly message if DataTables fails
             }
         }
     });

     // *** ADDED: Modal Population Logic ***
     const detailsModal = document.getElementById('messageDetailsModal');
     if (detailsModal) {
         detailsModal.addEventListener('show.bs.modal', function (event) {
             const button = event.relatedTarget; // Button that triggered the modal

             // Extract data from data-* attributes
             const subject = button.getAttribute('data-message-subject');
             const dateStr = button.getAttribute('data-message-date');
             const status = button.getAttribute('data-message-status');
             const body = button.getAttribute('data-message-body');

             // Format Date nicely
             const dateObj = new Date(dateStr.replace(' ', 'T')); // Ensure correct parsing
             const formattedDate = dateObj.toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' });

             // Update Modal Content
             const modalTitle = detailsModal.querySelector('.modal-title');
             const modalDateEl = detailsModal.querySelector('#modalDetailDate');
             const modalSubjectEl = detailsModal.querySelector('#modalDetailSubject');
             const modalStatusEl = detailsModal.querySelector('#modalDetailStatus');
             const modalBodyEl = detailsModal.querySelector('#modalDetailBody');

             modalTitle.textContent = 'Message Details: ' + subject.substring(0, 30) + (subject.length > 30 ? '...' : '');
             modalDateEl.textContent = formattedDate;
             modalSubjectEl.textContent = subject;
             modalStatusEl.textContent = status;
             modalBodyEl.textContent = body; // Display raw message text (pre-wrap handles spacing)
         });
     }

</script>

</body>
</html>
<?php
// Close PDO connection
if ($pdo) {
    $pdo = null;
}
?>