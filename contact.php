<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ***************************************************************

session_start();

// 1. Check User Authentication
if (!isset($_SESSION['user_id'])) {
    $_SESSION['redirect_message'] = "Please log in to contact us.";
    header("Location: signIn.php");
    exit();
}

// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root";
$password = "";
$database = "ABC_DB";
$pdo = null;
$dbError = '';
$formMessage = '';
$formMessageType = 'danger'; // Default to error for messages

$user_id = $_SESSION['user_id']; // Get logged-in user ID

// --- Define Page Categories and Icons for Sidenav ---
$categories = [ "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php", "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php" ];
$category_icons = [ "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film", "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill", "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill" ];
$currentPage = basename($_SERVER['PHP_SELF']); // contact.php

// --- Connect to Database ---
try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [ PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false ]);
} catch (PDOException $e) {
    $dbError = "Database Connection failed: " . $e->getMessage();
    error_log("Contact Page DB Error: " . $e->getMessage());
}

// --- Fetch User Email ---
$userEmail = '';
if ($pdo && !$dbError) {
    try {
        $stmtEmail = $pdo->prepare("SELECT Email FROM UserTable WHERE User_ID = :userId LIMIT 1");
        $stmtEmail->bindParam(':userId', $user_id, PDO::PARAM_INT);
        $stmtEmail->execute();
        $userEmail = $stmtEmail->fetchColumn();
        if (!$userEmail) { $userEmail = 'Email not found'; error_log("Could not find Email for User_ID: " . $user_id); }
    } catch (PDOException $e) { $dbError .= (empty($dbError) ? '' : '<br>') . "Error fetching user email: " . $e->getMessage(); error_log("Contact Page User Email Fetch Error: " . $e->getMessage()); }
}

// ==============================================
// --- PROCESS FORM SUBMISSION ---
// ==============================================
if ($pdo && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_message'])) {
    // (Form Processing Logic - Remains the same)
    $subject = trim(filter_input(INPUT_POST, 'subject', FILTER_SANITIZE_STRING)); $message_body = trim(filter_input(INPUT_POST, 'message', FILTER_SANITIZE_STRING)); $submitted_email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
    if (empty($subject)) { $formMessage = 'Please enter a subject for your message.'; } elseif (empty($message_body)) { $formMessage = 'Please enter your message.'; } elseif (!$submitted_email || $submitted_email !== $userEmail) { $formMessage = 'There was an issue verifying your email. Please try again.'; error_log("Contact form email mismatch. Session Email: $userEmail, Submitted Email: " . ($_POST['email'] ?? 'Not Set')); }
    else { try { $sql = "INSERT INTO ContactMessages (UserID, UserEmail, Subject, Message, Status) VALUES (:user_id, :user_email, :subject, :message, 'New')"; $stmt = $pdo->prepare($sql); $stmt->execute([':user_id' => $user_id, ':user_email' => $submitted_email, ':subject' => $subject, ':message' => $message_body]); $formMessage = "Thank you for your message! We have received it and will get back to you if necessary."; $formMessageType = 'success'; /* Optional Email Notification */ } catch (PDOException $e) { $formMessage = "Database error: Could not submit your message. Please try again later."; error_log("Contact Form DB Insert Error (User ID: $user_id): " . $e->getMessage()); } catch (Exception $e) { $formMessage = "An error occurred: " . $e->getMessage(); } }
}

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
    <style>
        /* --- Base Layout Styles (Consistent User Layout) --- */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        html { box-sizing: border-box; }
        *, *:before, *:after { box-sizing: inherit; }
        body { display: flex; flex-direction: column; min-height: 100vh; padding-top: 60px; } /* Body padding */
        header { background-color: #2e2e2e; color: white; padding: 10px 20px; position: fixed; top: 0; left: 0; width: 100%; z-index: 1020; display: flex; justify-content: space-between; align-items: center; box-sizing: border-box; height: 60px; }
        .header-left { min-width: 50px; /* Keep empty for layout */ }
        .header-right { display: flex; align-items: center; gap: 10px; }
        /* Removed search bar styles */
        .nav-button { background-color: transparent; color: white; border: none; padding: 8px 12px; border-radius: 5px; cursor: pointer; font-size: 16px; text-decoration: none; display: inline-flex; align-items: center; gap: 5px; transition: background-color 0.2s ease; }
        .nav-button i { font-size: 1.2em; }
        .nav-button:hover, .nav-button.active { background-color: rgba(255, 255, 255, 0.1); }

        /* Sidenav */
        .sidenav { position: fixed; top: 60px; left: 0; height: calc(100vh - 60px); width: 190px; background-color: #2e2e2e; display: flex; flex-direction: column; overflow-y: hidden; overflow-x: hidden; z-index: 1000; border-right: 1px solid #444; box-sizing: border-box; }
        .sidenav .logo-container { padding: 15px 15px 15px 15px; text-align: center; border-bottom: 1px solid #444; margin-bottom: 10px; flex-shrink: 0; }
        .sidenav .logo { max-width: 70%; height: auto; }
        .sidenav-links { flex-grow: 1; overflow-y: auto; }
        .sidenav a { padding: 12px 20px; text-decoration: none; font-size: 16px; color: #e0e0e0; display: flex; align-items: flex-start; gap: 10px; transition: background-color 0.2s ease, color 0.2s ease; white-space: normal; word-wrap: break-word; overflow-wrap: break-word; border-left: 3px solid transparent; }
        .sidenav a span{ display: inline-block; line-height: 1.3; }
        .sidenav a i { width: 1.2em; text-align: center; flex-shrink: 0; font-size: 1.1em; margin-top: 0.15em; }
        .sidenav a:hover { background-color: rgba(255, 255, 255, 0.1); color: #fff; border-left-color: #555; }
        .sidenav a.active { background-color: rgba(0, 0, 0, 0.3); color: #fff; font-weight: bold; border-left-color: #4a90e2; }
        /* Added section styles */
        .sidenav .ask-us-section,
        .sidenav .about-section,
        .sidenav .logout-section { padding-top: 10px; margin-top: 10px; border-top: 1px solid #444; flex-shrink: 0; }
        .sidenav .ask-us-section a,
        .sidenav .about-section a { color: #adb5bd; }
        .sidenav .ask-us-section a:hover,
        .sidenav .about-section a:hover { color: #fff; background-color: rgba(255, 255, 255, 0.05); border-left-color: #6c757d; }
        /* Style active state for Ask Us link */
        .sidenav .ask-us-section a.active { color: #fff; background-color: rgba(0, 0, 0, 0.3); border-left-color: #4a90e2; font-weight: bold; }
        /* Style active state for About link */
        .sidenav .about-section a.active { color: #fff; background-color: rgba(0, 0, 0, 0.3); border-left-color: #4a90e2; font-weight: bold; }
        .sidenav .logout-section a { color: #ffc107; }
        .sidenav .logout-section a:hover { color: #fff; background-color: rgba(255, 193, 7, 0.2); border-left-color: #ffc107; }

        /* Footer (like userAcc - with margin) */
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; margin-left: 190px; width: calc(100% - 190px); box-sizing: border-box; }

        /* Main Content Area */
        .main { margin-left: 190px; padding: 20px 30px; box-sizing: border-box; flex: 1; width: calc(100% - 190px); }
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }

        /* --- Specific Contact Page Styles --- */
        .contact-form-container { max-width: 700px; margin: 2rem auto; background-color: #fff; padding: 30px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .form-label { font-weight: 600; color: #495057; }
        .form-control:disabled, .form-control[readonly] { background-color: #e9ecef; opacity: 1; }
        textarea.form-control { min-height: 150px; }
        .btn-submit { background-color: #2e2e2e; color: white; padding: 10px 25px; }
        .btn-submit:hover { background-color: #1a1a1a; }
        .alert { margin-top: 1.5rem; }

        /* --- Responsive Styles (Consistent) --- */
         @media (max-width: 992px) {
             .sidenav { width: 60px; } .sidenav .logo-container { display: none; } .sidenav a span { display: none; } .sidenav .logout-section span { display: none; } .sidenav .about-section span { display: none; } .sidenav .ask-us-section span { display: none; }
             .sidenav a { padding: 10px 0; justify-content: center; gap: 0; } .sidenav a i { margin-right: 0; font-size: 1.5em; }
             .main { margin-left: 60px; width: calc(100% - 60px); padding: 20px; }
             footer { margin-left: 60px; width: calc(100% - 60px); }
         }
         @media (max-width: 768px) {
             body { padding-top: 0; } header { position: static; height: auto; flex-direction: column; align-items: stretch; } .header-right { margin-top: 10px; width: 100%; justify-content: space-between;}
             .sidenav { display: none; }
             .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; } .main h2 { font-size: 1.6em; }
             footer { margin-left: 0; width: 100%; }
             .contact-form-container { max-width: 100%; padding: 20px; }
         }
         @media (max-width: 480px) { .main h2 { font-size: 1.4em; } }
    </style>
    </head>
<body>

<header>
    <div class="header-left"></div> <div class="header-right">
        <a href="userCart.php" class="nav-button <?= ($currentPage === 'userCart.php') ? 'active' : '' ?>" aria-label="View Cart"><i class="bi bi-cart"></i> Cart</a>
        <a href="userOrders.php" class="nav-button <?= ($currentPage === 'userOrders.php') ? 'active' : '' ?>" aria-label="My Orders"><i class="bi bi-box-seam"></i> Orders</a>
        <a href="userAcc.php" class="nav-button <?= ($currentPage === 'userAcc.php') ? 'active' : '' ?>" aria-label="My Account"><i class="bi bi-person-fill"></i> Account</a>
    </div>
</header>

<div class="sidenav">
    <div class="logo-container"><a href="Home2.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a></div>
    <div class="sidenav-links">
        <?php
        // Category Links
        foreach ($categories as $name => $link) {
            $isActive = ''; // No category active on contact page
            $iconClass = $category_icons[$name] ?? $category_icons['Default'];
            echo "<a href='$link' class='$isActive' title='" . htmlspecialchars($name) . "'><i class='$iconClass'></i><span>" . htmlspecialchars($name) . "</span></a>";
        }
        ?>
    </div>
    <div class="ask-us-section">
         <a href="contact.php" title="Ask Us" class="<?= ($currentPage === 'contact.php') ? 'active' : '' ?>"> <i class="bi bi-question-circle-fill"></i>
             <span>Ask Us</span>
        </a>
    </div>
    <div class="about-section">
         <a href="abcdb.php" title="About Us" class="<?= ($currentPage === 'abcdb.php') ? 'active' : '' ?>">
             <i class="bi bi-info-circle-fill"></i>
             <span>About Us</span>
        </a>
    </div>
    <div class="logout-section">
        <a href="logout.php" title="Logout">
             <i class="bi bi-box-arrow-right"></i>
             <span>Logout</span>
        </a>
    </div>
</div><div class="main">
    <div style="text-align: center;"><h2 class="mb-4">Ask Us Anything</h2></div>

    <div class="contact-form-container">

        <p class="lead text-center mb-4">Have a question about our products, services, or your order? Fill out the form below and we'll get back to you.</p>

        <div id="messageArea">
            <?php if (!empty($dbError)): ?><div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError) ?></div><?php endif; ?>
            <?php if (!empty($formMessage)): ?>
                <div class='alert alert-<?= $formMessageType ?> alert-dismissible fade show' role='alert'>
                    <?= htmlspecialchars($formMessage) ?>
                    <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($pdo && !$dbError): // Only show form if DB connection is OK ?>
            <form method="POST" action="contact.php" class="needs-validation" novalidate>
                <div class="mb-3">
                    <label for="email" class="form-label">Your Email</label>
                    <input type="email" id="email" name="email" class="form-control" value="<?= htmlspecialchars($userEmail) ?>" readonly required>
                    <div class="form-text">This is the email associated with your account.</div>
                </div>

                <div class="mb-3">
                    <label for="subject" class="form-label">Subject</label>
                    <input type="text" id="subject" name="subject" class="form-control" required maxlength="255" placeholder="e.g., Question about Order #123, Product Inquiry for A101">
                    <div class="invalid-feedback">Please provide a subject.</div>
                </div>

                <div class="mb-4">
                    <label for="message" class="form-label">Your Message / Question</label>
                    <textarea id="message" name="message" class="form-control" rows="6" required placeholder="Please type your question or message here..."></textarea>
                    <div class="invalid-feedback">Please enter your message.</div>
                </div>

                <div class="text-center">
                    <button type="submit" name="submit_message" class="btn btn-submit btn-lg">
                        <i class="bi bi-send-fill"></i> Send Message
                    </button>
                </div>
            </form>
        <?php else: ?>
            <div class="alert alert-warning text-center">Cannot display contact form due to a database connection issue.</div>
        <?php endif; ?>

    </div> </div><footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved.</p>
</footer>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Auto-hide feedback messages
    $(document).ready(function() {
        setTimeout(function() {
            $('#messageArea .alert').fadeOut('slow');
        }, 5000); // Keep messages visible a bit longer
    });

    // Optional: Add Bootstrap validation script enable if needed
    /*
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
    */
</script>

</body>
</html>
<?php
// Close connection if opened
if ($pdo) { $pdo = null; }
?>
