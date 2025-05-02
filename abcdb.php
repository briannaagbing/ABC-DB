<?php
session_start(); // Start session to check login status for links if needed

// --- Define Page Categories and Icons for Sidenav (Consistent across user pages) ---
$categories = [
    "Action Camera" => "page1.php",
    "Digital Camera" => "page2.php",
    "Film Camera" => "page3.php",
    "Professional Camera" => "page4.php",
    "Studio and Broadcast" => "page5.php",
    "Accessories" => "page6.php"
];
$category_icons = [
    "Action Camera" => "bi bi-camera-video",
    "Digital Camera" => "bi bi-camera",
    "Film Camera" => "bi bi-film",
    "Professional Camera" => "bi bi-camera-reels",
    "Studio and Broadcast" => "bi bi-camera-video-fill",
    "Accessories" => "bi bi-box",
    "Default" => "bi bi-tag-fill" // Fallback icon
];
// Determine the current page to highlight the active link
$currentPage = basename($_SERVER['PHP_SELF']); // Should be about.php

// --- No DB connection or user name fetch needed for this static page ---
$dbError = ''; // Initialize just in case

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>About Us - ABC|DB</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png"> <style>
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
        /* General Active Style */
        .sidenav a.active { background-color: rgba(0, 0, 0, 0.3); color: #fff; font-weight: bold; border-left-color: #4a90e2; }
        /* Added section styles */
        .sidenav .ask-us-section,
        .sidenav .about-section,
        .sidenav .logout-section { padding-top: 10px; margin-top: 10px; border-top: 1px solid #444; flex-shrink: 0; }
        .sidenav .ask-us-section a,
        .sidenav .about-section a { color: #adb5bd; }
        .sidenav .ask-us-section a:hover,
        .sidenav .about-section a:hover { color: #fff; background-color: rgba(255, 255, 255, 0.05); border-left-color: #6c757d; }
        /* Specific Active Styles for Ask Us / About Us */
        .sidenav .ask-us-section a.active, /* Combined rule */
        .sidenav .about-section a.active {
            color: #fff; /* Ensure text color is white */
            background-color: rgba(0, 0, 0, 0.3); /* Match general active background */
            border-left-color: #4a90e2; /* *** ADDED THIS LINE *** */
            font-weight: bold; /* Ensure bold */
        }
        .sidenav .logout-section a { color: #ffc107; }
        .sidenav .logout-section a:hover { color: #fff; background-color: rgba(255, 193, 7, 0.2); border-left-color: #ffc107; }

        /* Footer (like userAcc - with margin) */
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; margin-left: 190px; width: calc(100% - 190px); box-sizing: border-box; }

        /* Main Content Area */
        .main { margin-left: 190px; padding: 20px 30px; box-sizing: border-box; flex: 1; width: calc(100% - 190px); }
        .main h1, .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }
        .main > h1 { font-size: 2.2em; margin-bottom: 40px; } /* Style for main page title */

        /* --- About Page Specific Styles --- */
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
             .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; }
             .main h1 { font-size: 1.8em; } .main h2 { font-size: 1.5em; }
             footer { margin-left: 0; width: 100%; }
         }
         @media (max-width: 480px) { .main h1 { font-size: 1.6em; } .main h2 { font-size: 1.3em; } }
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
            $isActive = ''; // No category active on about page
            $iconClass = $category_icons[$name] ?? $category_icons['Default'];
            echo "<a href='$link' class='$isActive' title='" . htmlspecialchars($name) . "'><i class='$iconClass'></i><span>" . htmlspecialchars($name) . "</span></a>";
        }
        ?>
    </div>
    <div class="ask-us-section">
         <a href="contact.php" title="Ask Us" class="<?= ($currentPage === 'contact.php') ? 'active' : '' ?>">
             <i class="bi bi-question-circle-fill"></i>
             <span>Ask Us</span>
        </a>
    </div>
    <div class="about-section">
         <a href="abcdb.php" title="About Us" class="<?= ($currentPage === 'abcdb.php') ? 'active' : '' ?>"> <i class="bi bi-info-circle-fill"></i>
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
    <div style="text-align: center;"> <h1>About ABC|DB Company</h1></div>

    <?php if (!empty($dbError)): ?>
        <div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError) ?></div>
    <?php endif; ?>

    <section id="about" class="content-section">
        <h2><i class="bi bi-building"></i>About Our Company</h2>
        <p>
            Founded in [Year], ABC|DB started with a simple idea: [Your Core Idea/Problem Solved]. Located in the heart of Manila, Philippines, we saw a need for [Specific Need in Your Market] and set out to create innovative solutions.
        </p>
        <p>
            From our humble beginnings in [Mention Early Stage/Location], we've grown into a passionate team dedicated to [Your Main Activity/Industry]. We believe in [Core Value 1], [Core Value 2], and fostering a culture of [Core Value 3]. Our commitment to quality and customer satisfaction drives everything we do.
        </p>
        <p>
            Over the years, we've achieved [Mention Milestone 1] and [Mention Milestone 2], constantly striving to push boundaries and deliver exceptional [Products/Services] to our clients and community. We are excited about the future and continuing to [Your Future Goal].
        </p>
    </section>

    <section id="mission-vision" class="mission-vision-grid">
        <div class="content-section">
            <h2><i class="bi bi-bullseye"></i> Our Mission</h2>
            <p>
                To provide [Target Audience] with high-quality, accessible [Products/Services] that [Benefit/Solve Problem], while upholding the highest standards of integrity and innovation. We aim to [Specific Action/Goal].
            </p>
        </div>
        <div class="content-section">
            <h2><i class="bi bi-binoculars-fill"></i> Our Vision</h2>
            <p>
                To be the leading provider of [Your Industry/Niche] in [Your Region/Market], recognized for our commitment to excellence, sustainability, and positive impact on the community we serve. We envision a future where [Your Desired Future State].
            </p>
        </div>
    </section>

    <section id="owners" class="content-section">
        <h2 style="text-align:center; display: block; border-bottom: none;"> <i class="bi bi-people-fill"></i> Meet the Owners
        </h2>
        <div class="owners-grid">
            <div class="owner-card">
                <img src="https://placehold.co/200x200/E2E8F0/4A5568?text=Owner+1" alt="Owner 1 Name" onerror="this.src='https://placehold.co/200x200/cccccc/ffffff?text=Img+Error'; this.alt='Placeholder Image';">
                <h3>Owner 1 Full Name</h3>
                <p class="owner-title">CEO & Co-Founder</p>
                <p>[Owner 1's brief bio or quote...]</p>
            </div>
            <div class="owner-card">
                 <img src="https://placehold.co/200x200/BEE3F8/2A4365?text=Owner+2" alt="Owner 2 Name" onerror="this.src='https://placehold.co/200x200/cccccc/ffffff?text=Img+Error'; this.alt='Placeholder Image';">
                <h3>Owner 2 Full Name</h3>
                <p class="owner-title">CTO & Co-Founder</p>
                <p>[Owner 2's brief bio or quote...]</p>
            </div>
            <div class="owner-card">
                 <img src="https://placehold.co/200x200/C6F6D5/2F855A?text=Owner+3" alt="Owner 3 Name" onerror="this.src='https://placehold.co/200x200/cccccc/ffffff?text=Img+Error'; this.alt='Placeholder Image';">
                <h3>Owner 3 Full Name</h3>
                <p class="owner-title">Head of Operations</p>
                <p>[Owner 3's brief bio or quote...]</p>
            </div>
        </div>
    </section>

</div><footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved.</p>
</footer>

</body>
</html>
<?php
// Close connection if opened (No DB connection used directly on this page)
// if ($pdo) { $pdo = null; }
?>
