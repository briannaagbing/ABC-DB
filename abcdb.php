<?php
// userNav.php requires session, so start it if not already active.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. Check User Authentication (Must be logged in to see this page)
if (!isset($_SESSION['user_id'])) {
    // Store a message for the login page if desired
    $_SESSION['redirect_message'] = "Please log in to view this page.";
    $_SESSION['redirect_message_type'] = 'warning';
    header("Location: signIn.php");
    exit();
}

// --- BEGIN USER TYPE ACCESS CONTROL ---
$requiredUserTypeId = 2; // Only UserTypeID 2 can access this page
$adminUserTypeId = 1;    // Assuming admin UserTypeID is 1 (for specific redirection logic)

// 2. Check if user_type_id is set in session (it should be if login process is correct)
if (!isset($_SESSION['user_type_id'])) {
    error_log("CRITICAL: UserTypeID not set in session for UserID: " . $_SESSION['user_id'] . " on abcdb.php (About Us). Forcing logout.");
    session_unset(); // Clear all session variables
    session_destroy(); // Destroy the session
    // Restart session to store flash message for login page
    if (session_status() === PHP_SESSION_NONE) session_start();
    $_SESSION['redirect_message'] = "Your session is invalid or has expired. Please log in again.";
    $_SESSION['redirect_message_type'] = 'danger';
    header("Location: signIn.php?error=SessionInvalidAboutPage");
    exit();
}

// 3. Check if the logged-in user has the correct UserTypeID
if ((int)$_SESSION['user_type_id'] !== $requiredUserTypeId) {
    // User is logged in, but does not have the required UserTypeID for this specific "About Us" page.
    // This is an unusual restriction for an "About Us" page, but implemented as requested.
    if ((int)$_SESSION['user_type_id'] === $adminUserTypeId) {
        // If the user is an admin, redirect them to their dashboard.
        $_SESSION['redirect_message'] = "This version of the 'About Us' page is restricted. Redirecting to your dashboard.";
        $_SESSION['redirect_message_type'] = 'info';
        header("Location: adminHome.php?error=AccessToAboutPageRestrictedForAdmin");
        exit();
    } else {
        // For any other authenticated but unauthorized user type.
        error_log("Unauthorized access attempt to abcdb.php by UserID: " . $_SESSION['user_id'] . " with UserTypeID: " . $_SESSION['user_type_id']);
        $_SESSION['redirect_message'] = "You are not authorized to view this page.";
        $_SESSION['redirect_message_type'] = 'danger';
        // Redirect to a generic home page or their dashboard if they have one, otherwise sign-in.
        // For simplicity, redirecting to signIn, but could be user's specific landing page.
        header("Location: signIn.php?error=AccessDeniedRoleAboutPage");
        exit();
    }
}
// --- END USER TYPE ACCESS CONTROL ---

// If the script reaches this point, the user is logged in AND has UserTypeID = 2.

// --- Page Specific Configuration ---
$pageTitle = "About Us - ABC|DB";

// --- Define Page Categories and Icons for Sidenav (Needed before including userNav.php) ---
$categories = [
    "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php",
    "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php"
];
$category_icons = [
    "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film",
    "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill",
    "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill"
];
$currentPage = basename($_SERVER['PHP_SELF']); // abcdb.php

// --- Define User Name for Header Greeting ---
// User is confirmed logged in at this point.
$userFirstName = htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');
// If you store First_name separately in session and prefer that:
// $userFirstName = isset($_SESSION['first_name']) ? htmlspecialchars($_SESSION['first_name'], ENT_QUOTES, 'UTF-8') : htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');
// Note: userNav.php might also fetch First_name if $pdo is passed to it and $userId is set.
// For this static page, we don't initialize $pdo, so userNav.php will use the $userFirstName we set here.


// --- No DB connection needed for the content of this static page ---
$dbError = ''; // Initialize, userNav.php might check for it.
$pdo = null;   // Ensure $pdo is null if userNav.php checks its instance.

// --- Include Navigation ---
// userNav.php is assumed to output: <!DOCTYPE>, <head>, opening <body>, <header>, <sidenav>
// It requires $pageTitle, $currentPage, $categories, $category_icons, $userFirstName.
// It also uses $userId and $userTypeId internally for its own conditional logic.
require 'userNav.php';

// The main content of abcdb.php starts below.
// The <!DOCTYPE html>, <html lang="en">, <head>, and opening <body> tags are removed
// as they are assumed to be handled by userNav.php
?>

<div class="main">
    <div style="text-align: center;"><h1>About ABC|DB Company</h1></div>

    <?php if (!empty($dbError)): // Display DB error if somehow set (e.g. by userNav) ?>
        <div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <section id="about" class="content-section">
        <h2><i class="bi bi-building"></i>About Our Company</h2>
        <p>
            Founded in 2024, ABC|DB started with a simple idea: To create a centralized, accessible platform for high-quality cameras and accessories in the Philippines. Located in the heart of Manila, we saw a need for a reliable source combining diverse product ranges with excellent customer support and set out to build it.
        </p>
        <p>
            We are a passionate team dedicated to photography, videography, and the technology that powers visual storytelling. We believe in authenticity, customer focus, and fostering a community of creators. Our commitment to quality products and trustworthy service drives everything we do.
        </p>
        <p>
            From launching our comprehensive online store to partnering with leading brands, we are constantly striving to deliver exceptional value and support to photographers and videographers across the country. We are excited about the future and continuing to be your trusted partner in capturing moments that matter.
        </p>
    </section>

    <section id="mission-vision" class="mission-vision-grid">
        <div class="content-section">
            <h2><i class="bi bi-bullseye"></i> Our Mission</h2>
            <p>
                To empower Filipino creators by providing a curated selection of high-quality cameras and accessories, backed by expert knowledge and exceptional customer service, making advanced imaging technology accessible to everyone.
            </p>
        </div>
        <div class="content-section">
            <h2><i class="bi bi-binoculars-fill"></i> Our Vision</h2>
            <p>
                To be the most trusted and preferred online destination for camera gear and creative imaging solutions in the Philippines, fostering a vibrant community and inspiring visual storytelling across the archipelago.
            </p>
        </div>
    </section>

    <section id="owners" class="content-section">
        <h2 style="text-align:center; display: block; border-bottom: none;">
             <i class="bi bi-people-fill"></i> Meet the Team
        </h2>
        <div class="owners-grid">
            <div class="owner-card">
                <img src="pics/profile/brianna.jpg" alt="Brianna Paula Agbing" onerror="this.src='https://placehold.co/200x200/E2E8F0/4A5568?text=BPA'; this.alt='Placeholder Image';">
                <h3>Brianna Paula Agbing</h3>
                <p class="owner-title">AAAA</p>
                <p>AAAAAAA.</p>
            </div>
            <div class="owner-card">
                 <img src="pics/profile/jewelynn.jpg" alt="Jewelynn Baldesancho" onerror="this.src='https://placehold.co/200x200/BEE3F8/2A4365?text=JB'; this.alt='Placeholder Image';">
                <h3>Jewelynn Baldesancho</h3>
                <p class="owner-title">AAAAA</p>
                <p>AAAAAAA.</p>
            </div>
            <div class="owner-card">
                 <img src="pics/profile/adrienne.jpg" alt="Adrienne Rei Cabristante" onerror="this.src='https://placehold.co/200x200/C6F6D5/2F855A?text=ARC'; this.alt='Placeholder Image';">
                <h3>Adrienne Rei Cabristante</h3>
                <p class="owner-title">AAAAAA</p>
                <p>AAAAAAAA.</p>
            </div>
        </div>
    </section>

</div> <?php // Closing .main div ?>

<?php
// Assuming userNav.php or a general footer include handles the closing </body> and </html> tags.
// If not, you would add them here:
// require 'footer.php'; // or just echo "</body></html>";
?>