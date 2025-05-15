<?php
// userNav.php requires session, so start it if not already active.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. Check User Authentication (Must be logged in to view this page)
// ... (Your existing authentication and access control logic remains here) ...
if (!isset($_SESSION['user_id'])) {
    $_SESSION['redirect_message'] = "Please log in to view this page.";
    $_SESSION['redirect_message_type'] = 'warning';
    header("Location: signIn.php");
    exit();
}
$requiredUserTypeId = 2; 
$adminUserTypeId = 1;  
if (!isset($_SESSION['user_type_id'])) {
    error_log("CRITICAL: UserTypeID not set in session for UserID: " . $_SESSION['user_id'] . " on abcdb.php. Forcing logout.");
    session_unset(); session_destroy();
    if (session_status() === PHP_SESSION_NONE) session_start();
    $_SESSION['redirect_message'] = "Your session is invalid. Please log in again.";
    $_SESSION['redirect_message_type'] = 'danger';
    header("Location: signIn.php?error=SessionInvalidAboutPage");
    exit();
}
if ((int)$_SESSION['user_type_id'] !== $requiredUserTypeId) {
    if ((int)$_SESSION['user_type_id'] === $adminUserTypeId) {
        $_SESSION['redirect_message'] = "This page is restricted. Redirecting to dashboard.";
        $_SESSION['redirect_message_type'] = 'info';
        header("Location: adminHome.php?error=AccessToAboutPageRestrictedForAdmin");
        exit();
    } else {
        error_log("Unauthorized access to abcdb.php by UserID: " . $_SESSION['user_id'] . " UserTypeID: " . $_SESSION['user_type_id']);
        $_SESSION['redirect_message'] = "You are not authorized to view this page.";
        $_SESSION['redirect_message_type'] = 'danger';
        header("Location: signIn.php?error=AccessDeniedRoleAboutPage");
        exit();
    }
}
// --- END USER TYPE ACCESS CONTROL ---


// --- Page Specific Configuration ---
$pageTitle = "About Us - ABC|DB";
$cssFiles = ['abcdb.css']; // <<< --- ADD THIS LINE to define the CSS file for this page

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
// $userFirstName is now handled directly by userNav.php using $_SESSION['user_firstname']

$dbError = ''; 
$pdo = null;   

// --- Include Navigation ---
// userNav.php will use $pageTitle, $currentPage, $categories, $category_icons, and $cssFiles
require 'userNav.php';

// The main content of abcdb.php starts below.
?>

<div class="main">
    <div style="text-align: center;"><h1>About ABC|DB Company</h1></div>

    <?php if (!empty($dbError)): ?>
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

    <section id="mission-vision" class="mission-vision-grid-container"> <div class="content-section mission-block"> <h2><i class="bi bi-bullseye"></i> Our Mission</h2>
            <p>
                To empower Filipino creators by providing a curated selection of high-quality cameras and accessories, backed by expert knowledge and exceptional customer service, making advanced imaging technology accessible to everyone.
            </p>
        </div>
        <div class="content-section vision-block"> <h2><i class="bi bi-binoculars-fill"></i> Our Vision</h2>
            <p>
                To be the most trusted and preferred online destination for camera gear and creative imaging solutions in the Philippines, fostering a vibrant community and inspiring visual storytelling across the archipelago.
            </p>
        </div>
    </section>

    <section id="owners" class="content-section">
        <h2 class="text-center team-heading"> <i class="bi bi-people-fill"></i> Meet the Team
        </h2>
        <div class="owners-grid">
            <div class="owner-card">
                <img src="pics/profile/brianna.jpg" alt="Brianna Paula Agbing" onerror="this.src='https://placehold.co/200x200/E2E8F0/4A5568?text=BPA'; this.alt='Placeholder Image';">
                <h3>Brianna Paula Agbing</h3>
                <p class="owner-title">Founder, Developer</p>
                <p>AAAAAAA.</p>
            </div>
            <div class="owner-card">
                 <img src="pics/profile/jewelynn.jpg" alt="Jewelynn Baldesancho" onerror="this.src='https://placehold.co/200x200/BEE3F8/2A4365?text=JB'; this.alt='Placeholder Image';">
                <h3>Jewelynn Baldesancho</h3>
                <p class="owner-title">Founder, Developer</p>
                <p>AAAAAAA.</p>
            </div>
            <div class="owner-card">
                 <img src="pics/profile/adrienne.jpg" alt="Adrienne Rei Cabristante" onerror="this.src='https://placehold.co/200x200/C6F6D5/2F855A?text=ARC'; this.alt='Placeholder Image';">
                <h3>Adrienne Rei Cabristante</h3>
                <p class="owner-title">Founder, Developer</p>
                <p>AAAAAAAA.</p>
            </div>
        </div>
    </section>

</div> <?php // Closing .main div ?>

<?php
// It's assumed userNav.php or a general footer included AFTER .main handles </body> and </html>
// If you have a separate footer file:
// require 'footer.php'; 
?>