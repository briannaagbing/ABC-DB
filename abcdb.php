<?php
session_start(); // Start session to check login status for links if needed

// --- Page Specific Configuration ---
$pageTitle = "About Us - ABC|DB"; // Title for this page

// --- Define Page Categories and Icons for Sidenav (Needed before including nav) ---
$categories = [
    "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php",
    "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php"
];
$category_icons = [
    "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film",
    "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill",
    "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill"
];
$currentPage = basename($_SERVER['PHP_SELF']); // Should be abcdb.php

// --- Define User Name for Header Greeting (No DB needed for this static page) ---
// Get from session if available, otherwise default to 'Guest'
$userFirstName = isset($_SESSION['user_id']) ? htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8') : 'Guest';

// --- No DB connection needed here ---
$dbError = ''; // Initialize just in case nav file expects it (it shouldn't)

// --- Include Navigation ---
// This outputs: <!DOCTYPE>, <head>, <body>, <header>, <sidenav>
// It requires $pageTitle, $currentPage, $categories, $category_icons, $userFirstName
require 'userNav.php'; // Make sure this filename is correct

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>About Us - ABC|DB</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
<style>
    /* --- About Page Specific Styles --- */
    .main h1, .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }
    .main > h1 { font-size: 2.2em; margin-bottom: 40px; display: block; /* Make main h1 block for centering */ } /* Style for main page title */
    .content-section { background-color: #fff; padding: 25px 30px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 2rem; }
    .content-section h2 { font-size: 1.75em; text-align: left; margin-bottom: 1.5rem; border-bottom: 1px solid #dee2e6; padding-bottom: 0.75rem; display: flex; align-items: center; gap: 10px; }
    .content-section p { line-height: 1.7; margin-bottom: 1rem; color: #495057; }
    .content-section p:last-child { margin-bottom: 0; }
    .mission-vision-grid { display: grid; grid-template-columns: 1fr; gap: 2rem; margin-bottom: 2rem; }
    @media (min-width: 768px) { .mission-vision-grid { grid-template-columns: repeat(2, 1fr); } }
    .owners-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 2rem; margin-top: 1rem; }
    .owner-card { background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); text-align: center; transition: transform 0.3s ease-in-out, box-shadow 0.3s ease-in-out; }
    .owner-card:hover { transform: translateY(-5px); box-shadow: 0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1); }
    .owner-card img { width: 130px; height: 130px; border-radius: 50%; margin: 0 auto 1rem auto; object-fit: cover; border: 4px solid #e9ecef; }
    .owner-card h3 { font-size: 1.25em; font-weight: 600; margin-bottom: 0.25rem; color: #212529; }
    .owner-card .owner-title { font-size: 0.95em; font-weight: 500; color: #0d6efd; margin-bottom: 0.75rem; }
    .owner-card p { font-size: 0.9em; color: #6c757d; line-height: 1.6; }
    .alert { margin-bottom: 20px; } /* Add alert style if needed */

     /* Responsive adjustments if needed specifically for this page's content */
     @media (max-width: 768px) {
        .main h1 { font-size: 1.8em; }
        .main h2 { font-size: 1.5em; }
        .content-section h2 { font-size: 1.4em; }
     }
     @media (max-width: 480px) {
        .main h1 { font-size: 1.6em; }
        .main h2 { font-size: 1.3em; }
        .content-section { padding: 20px; }
        .content-section h2 { font-size: 1.25em; }
     }
</style>
</head><body>
<div class="main">
    <div style="text-align: center;"> <h1>About ABC|DB Company</h1></div>

    <?php if (!empty($dbError)): // Display DB error if somehow set ?>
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

</div> <?php
// Footer is now included via customerNav.php
?>

</body>
</html>
<?php
// Close connection if opened (No DB connection used directly on this page)
// if ($pdo) { $pdo = null; }
?>