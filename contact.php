<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ***************************************************************

session_start();

// 1. Check User Authentication
if (!isset($_SESSION['user_id'])) {
    // Store message and redirect to sign-in
    $_SESSION['redirect_message'] = "Please log in to contact us.";
    $_SESSION['redirect_message_type'] = 'warning'; // Optional: set message type
    header("Location: signIn.php");
    exit();
}

// --- Page Specific Configuration ---
$pageTitle = "Ask Us - ABC|DB"; // Title for this page

// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root"; // !!! REPLACE with your DB username !!!
$password = "";     // !!! REPLACE with your DB password !!!
$database = "ABC_DB"; // Your DB name
$pdo = null;
$dbError = '';
$userFirstName = 'Guest'; // Default greeting

// --- Define Page Categories and Icons for Sidenav ---
$categories = [ "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php", "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php" ];
$category_icons = [ "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film", "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill", "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill" ];
$currentPage = basename($_SERVER['PHP_SELF']); // contact.php
// --- End Sidenav Data ---

$formMessage = '';         // User feedback message
$formMessageType = 'danger'; // Default message type ('success' or 'danger'/'warning')
$userEmail = '';           // Initialize user email
$userId = $_SESSION['user_id']; // Get logged-in user ID

// --- Connect to Database ---
try {
    // Establish PDO Connection
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, $username, $password, $options);

    // --- Fetch User's First Name for Greeting (Needed for Nav) ---
    $userIdForGreeting = $_SESSION['user_id'];
    try {
        // Use updated Users table and UserID column
        $stmtName = $pdo->prepare("SELECT First_name FROM Users WHERE UserID = :userId LIMIT 1"); // FIXED
        $stmtName->bindParam(':userId', $userIdForGreeting, PDO::PARAM_INT);
        $stmtName->execute();
        $fetchedName = $stmtName->fetchColumn();
        $userFirstName = $fetchedName ? htmlspecialchars($fetchedName, ENT_QUOTES, 'UTF-8') : htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');
    } catch (PDOException $nameError) {
        error_log("Error fetching user first name (Contact Page - UserID: {$userIdForGreeting}): " . $nameError->getMessage());
        $userFirstName = htmlspecialchars($_SESSION['username'] ?? 'Guest', ENT_QUOTES, 'UTF-8'); // Fallback
    }

    // --- Fetch User Email (Needed for Form) ---
    try {
        // Use updated Users table and UserID column
        $stmtEmail = $pdo->prepare("SELECT Email FROM Users WHERE UserID = :userId LIMIT 1"); // FIXED
        $stmtEmail->bindParam(':userId', $userId, PDO::PARAM_INT); // Use $userId here
        $stmtEmail->execute();
        $userEmailResult = $stmtEmail->fetchColumn();
        if ($userEmailResult) {
             $userEmail = $userEmailResult;
        } else {
            $userEmail = ''; // Keep empty if not found, form validation will handle it later if needed
            error_log("Could not find Email for UserID: " . $userId);
            // Consider if this should be a blocking error
            // $dbError .= (empty($dbError) ? '' : '<br>') . "Could not retrieve your email address.";
        }
    } catch (PDOException $e) {
        $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching user email: " . $e->getMessage();
        error_log("Contact Page User Email Fetch Error: " . $e->getMessage());
    }

} catch (PDOException $e) {
    $dbError = "Database Connection failed: " . $e->getMessage();
    error_log("Contact Page DB Connection Error: " . $e->getMessage());
    $pdo = null; // Ensure PDO is null if connection failed
}


// ==============================================
// --- PROCESS FORM SUBMISSION ---
// ==============================================
if ($pdo && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_message'])) {

    // Get and sanitize inputs
    $subject = trim(filter_input(INPUT_POST, 'subject', FILTER_SANITIZE_STRING));
    $message_body = trim(filter_input(INPUT_POST, 'message', FILTER_SANITIZE_STRING));
    // Get email from hidden input or re-fetch to be sure? Re-fetching is safer if readonly can be bypassed.
    // For now, trust the fetched $userEmail if available.
    $submitted_email = trim(filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL)); // Validate submitted email too

    // Basic Validation
    if (empty($subject)) {
        $formMessage = 'Please enter a subject for your message.';
    } elseif (empty($message_body)) {
        $formMessage = 'Please enter your message.';
    } elseif (empty($userEmail) || empty($submitted_email)) {
         // Should not happen if user is logged in and email fetch worked, but check anyway
         $formMessage = 'Could not verify your email address. Please ensure your profile is complete.';
         error_log("Contact form error: Missing email. Fetched: '{$userEmail}', Submitted: '{$submitted_email}'. UserID: {$userId}");
    } elseif ($submitted_email !== $userEmail) {
        // Security check: ensure the email submitted matches the logged-in user's email
        $formMessage = 'There was an issue verifying your email identity. Please do not change the email field.';
        error_log("Contact form email mismatch. Session Email: $userEmail, Submitted Email: " . $submitted_email . " UserID: {$userId}");
    } else {
        // Proceed with insertion
        try {
            // Use correct UserID column name for insert
            $sql = "INSERT INTO ContactMessages (UserID, UserEmail, Subject, Message, Status)
                    VALUES (:user_id, :user_email, :subject, :message, 'New')"; // UserID is correct here
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':user_id' => $userId,
                ':user_email' => $submitted_email, // Use the validated submitted email
                ':subject' => $subject,
                ':message' => $message_body
            ]);

            $formMessage = "Thank you for your message! We have received it and will get back to you if necessary.";
            $formMessageType = 'success';
            // Optional: Clear form values on success by resetting $_POST or using redirect
            // header("Location: contact.php?success=1"); exit;

        } catch (PDOException $e) {
            $formMessage = "Database error: Could not submit your message. Please try again later.";
            error_log("Contact Form DB Insert Error (UserID: $userId): " . $e->getMessage());
            $messageType = 'danger'; // Ensure type is error
        } catch (Exception $e) { // Catch general exceptions too
            $formMessage = "An error occurred: " . $e->getMessage();
             error_log("Contact Form General Error (UserID: $userId): " . $e->getMessage());
            $messageType = 'danger';
        }
    } // End validation checks
} // End POST processing

// --- Include Navigation ---
require 'userNav.php'; // Includes doctype, head, header, sidenav

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ask Us - ABC|DB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link rel="stylesheet" href="css/contact.css">
    </head>
<body>
<div class="main">
    <div style="text-align: center;"><h2 class="mb-4">Ask Us Anything</h2></div>

    <div class="contact-form-container"> <p class="lead text-center mb-4">Have a question about our products, services, or your order? Fill out the form below and we'll get back to you.</p>

        <div id="messageArea">
            <?php if (!empty($dbError)): ?>
                <div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
            <?php if (!empty($formMessage)): ?>
                <div class='alert alert-<?= htmlspecialchars($formMessageType, ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show' role='alert'>
                    <?= htmlspecialchars($formMessage, ENT_QUOTES, 'UTF-8') ?>
                    <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($pdo && !$dbError): // Only show form if DB connection is OK ?>
            <form method="POST" action="contact.php" class="needs-validation" novalidate>
                <div class="mb-3">
                    <label for="email" class="form-label">Your Email</label>
                    <input type="email" id="email" name="email" class="form-control"
                           value="<?= htmlspecialchars($userEmail, ENT_QUOTES, 'UTF-8') ?>" readonly required
                           title="This email is linked to your account.">
                    <div class="form-text">This is the email associated with your account.</div>
                </div>

                <div class="mb-3">
                    <label for="subject" class="form-label">Subject</label>
                    <input type="text" id="subject" name="subject" class="form-control" required maxlength="255"
                           placeholder="e.g., Question about Order #123, Product Inquiry for A101"
                           value="<?= ($formMessageType !== 'success' && isset($_POST['subject'])) ? htmlspecialchars($_POST['subject'], ENT_QUOTES, 'UTF-8') : '' ?>">
                           <div class="invalid-feedback">Please provide a subject.</div>
                </div>

                <div class="mb-4">
                    <label for="message" class="form-label">Your Message / Question</label>
                    <textarea id="message" name="message" class="form-control" rows="6" required
                              placeholder="Please type your question or message here..."><?= ($formMessageType !== 'success' && isset($_POST['message'])) ? htmlspecialchars($_POST['message'], ENT_QUOTES, 'UTF-8') : '' ?></textarea>
                              <div class="invalid-feedback">Please enter your message.</div>
                </div>

                <div class="text-center">
                    <button type="submit" name="submit_message" class="btn btn-primary btn-lg"> <i class="bi bi-send-fill"></i> Send Message
                    </button>
                </div>
            </form>
        <?php elseif (!$pdo): ?>
             <div class="alert alert-warning text-center">Cannot display contact form due to a database connection issue. Please try again later.</div>
        <?php endif; ?>

    </div> </div> <?php
// Footer is now included via customerNav.php
?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Auto-hide feedback messages
    document.addEventListener('DOMContentLoaded', function() {
        const messageArea = document.getElementById('messageArea');
        if (messageArea) {
             const alertElement = messageArea.querySelector('.alert-dismissible');
             if(alertElement) {
                setTimeout(() => {
                    const alertInstance = bootstrap.Alert.getOrCreateInstance(alertElement);
                    if (alertInstance) alertInstance.close();
                }, 5000); // 5 seconds
             }
        }
    });

    // Standard Bootstrap validation script (IIFE)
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
     })()
</script>

</body>
</html>
<?php
// Close connection if opened
if ($pdo) { $pdo = null; }
?>