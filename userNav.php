<?php
// customerNav.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Assume these variables are DEFINED BEFORE including this file:
// $pageTitle (string)
// $currentPage (string)
// $userFirstName (string)
// $categories (array) - Needed for sidenav
// $category_icons (array) - Needed for sidenav
// $category_name (string) - Needed for search placeholder (specific pages only)
// $category_id (int|string) - Needed for search data attribute (specific pages only)

// --- Provide defaults if category variables aren't set (for non-category pages) ---
$searchPlaceholder = isset($category_name) ? "Search " . htmlspecialchars($category_name, ENT_QUOTES, 'UTF-8') : "Search Products";
$searchCategoryId = isset($category_id) ? htmlspecialchars($category_id, ENT_QUOTES, 'UTF-8') : "";
$showSearch = isset($category_name); // Only show search if category name is provided? Or always show generic? Let's show always for now.

// --- Sidenav Data ---
// Defined here as fallback, better defined in including file or config
if (!isset($categories)) { $categories = [ "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php", "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php" ]; }
if (!isset($category_icons)) { $category_icons = [ "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film", "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill", "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill" ]; }
$currentPage = $currentPage ?? basename($_SERVER['PHP_SELF']);
$userFirstName = $userFirstName ?? 'Guest';
$pageTitle = $pageTitle ?? 'ABC|DB';

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="css/pages.css">
    <link rel="stylesheet" href="css/userOrders.css">
    <link rel="stylesheet" href="css/contact.css">
    <link rel="stylesheet" href="css/userCart.css"> 
    <link rel="stylesheet" href="css/checkout.css">
    <link rel="stylesheet" href="css/userOrderDetails.css">
    <style>
        /* Example CSS to make header-right items align nicely */
        .header-right {
            display: flex;
            align-items: center;
            gap: 15px; /* Adjust spacing */
        }
        .header-right #searchForm {
            /* Remove default form margin if any */
            margin: 0;
        }
        .header-right #searchInput {
            /* Style the search input */
            padding: 5px 8px;
            border-radius: 4px;
            border: 1px solid #ccc;
            /* Adjust width as needed */
            min-width: 150px;
        }
        /* Adjustments for smaller screens might be needed via media queries */
    </style>
</head>
<body>

<header>
    <div class="header-left">
        <span class="greeting" style="margin-left: 15px; color: white;">Hello, <?= htmlspecialchars($userFirstName, ENT_QUOTES, 'UTF-8') ?>!</span>
    </div>
    <div class="header-right">
        <form id="searchForm" onsubmit="return false;">
            <input type="text" id="searchInput"
                   placeholder="<?= $searchPlaceholder ?>"
                   aria-label="<?= $searchPlaceholder ?>"
                   data-category-id="<?= $searchCategoryId ?>"/>
            </form>

        <a href="userCart.php" class="nav-button <?= ($currentPage === 'userCart.php') ? 'active' : '' ?>" aria-label="View Cart"><i class="bi bi-cart"></i> Cart</a>
        <a href="userOrders.php" class="nav-button <?= ($currentPage === 'userOrders.php') ? 'active' : '' ?>" aria-label="My Orders"><i class="bi bi-box-seam"></i> Orders</a>
        <a href="userAcc.php" class="nav-button <?= ($currentPage === 'userAcc.php') ? 'active' : '' ?>" aria-label="My Account"><i class="bi bi-person-fill"></i> Account</a>
    </div>
</header>

<div class="sidenav">
    <div class="logo-container">
       <a href="Home2.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a>
    </div>
    <div class="sidenav-links">
        <?php
        // Category Links
        foreach ($categories as $name => $link) {
            $isActive = ($link === $currentPage) ? 'active' : '';
            $iconClass = $category_icons[$name] ?? $category_icons['Default'];
            echo "<a href='$link' class='$isActive' title='" . htmlspecialchars($name) . "'>";
            echo "<i class='$iconClass'></i>";
            echo "<span>" . htmlspecialchars($name) . "</span>";
            echo "</a>";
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
</div>

<?php // customerNav.php ends here ?>