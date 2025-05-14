<?php
// userNav.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Ensure required variables are available ---
$pageTitle = $pageTitle ?? 'ABC|DB';
$currentPage = $currentPage ?? basename($_SERVER['PHP_SELF']);
$userId = $_SESSION['user_id'] ?? null;
$userTypeId = isset($_SESSION['user_type_id']) ? (int)$_SESSION['user_type_id'] : null;

// If a user is logged in, try to get their first name, default to 'User' if not available
// The previous 'Guest' default is removed as this nav is now for logged-in users.
$userFirstName = $userFirstName ?? ($_SESSION['user_firstname'] ?? 'User'); 

$customerUserTypeId = 2; // Define the customer user type ID
// $adminUserTypeId = 1; // Retained if needed for other logic, but admin-specific nav items were previously removed.

// --- Sidenav Category Data (Defaults) ---
$categories = isset($categories) && is_array($categories) ? $categories : [];
$category_icons = isset($category_icons) && is_array($category_icons) ? $category_icons : [];
$defaultIcon = $category_icons['Default'] ?? 'bi bi-tag-fill';

// --- Search Bar Data (Defaults) ---
$searchPlaceholderText = isset($category_name) ? "Search in " . htmlspecialchars($category_name, ENT_QUOTES, 'UTF-8') : "Search Products";
$searchCategoryIdValue = isset($category_id) ? htmlspecialchars($category_id, ENT_QUOTES, 'UTF-8') : "";

// Function to format time ago
function time_ago($timestamp) {
    if (!$timestamp) return 'N/A';
    $time_ago = strtotime($timestamp);
    if ($time_ago === false) return htmlspecialchars($timestamp);
    $current_time = time(); $time_difference = $current_time - $time_ago; $seconds = $time_difference;
    $minutes = round($seconds / 60); $hours   = round($seconds / 3600); $days    = round($seconds / 86400);
    $weeks   = round($seconds / 604800); $months  = round($seconds / 2629440); $years   = round($seconds / 31553280);
    if ($seconds <= 60) { return "just now"; }
    else if ($minutes <= 60) { return ($minutes == 1) ? "1 min ago" : "$minutes mins ago"; }
    else if ($hours <= 24) { return ($hours == 1) ? "1 hr ago" : "$hours hrs ago"; }
    else if ($days <= 7) { return ($days == 1) ? "yesterday" : "$days days ago"; }
    else if ($weeks <= 4.3) { return ($weeks == 1) ? "a week ago" : "$weeks weeks ago"; }
    else if ($months <= 12) { return ($months == 1) ? "a month ago" : "$months months ago"; }
    else { return ($years == 1) ? "1 year ago" : "$years years ago"; }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="css/pages.css">
    <link rel="stylesheet" href="css/checkout.css">
    <link rel="stylesheet" href="css/contact.css">
    <link rel="stylesheet" href="css/userCart.css">
    <link rel="stylesheet" href="css/userOrders.css">
    <link rel="stylesheet" href="css/userOrderDetails.css">
    <link rel="stylesheet" href="css/abcdb.css">
    <link rel="stylesheet" href="css/userNav.css">
    <link rel="stylesheet" href="css/userAcc.css">
    <?php
        // These specific CSS includes can remain as they are page-dependent
        if ($currentPage === 'userOrders.php' || $currentPage === 'adminOrders.php') echo '<link rel="stylesheet" href="css/userOrders.css">';
        if ($currentPage === 'contact.php') echo '<link rel="stylesheet" href="css/contact.css">';
        if ($currentPage === 'userCart.php') echo '<link rel="stylesheet" href="css/userCart.css">';
        if ($currentPage === 'checkout.php') echo '<link rel="stylesheet" href="css/checkout.css">';
        if ($currentPage === 'userOrderDetails.php') echo '<link rel="stylesheet" href="css/userOrderDetails.css">';
    ?>
   
</head>
<body class="<?= (isset($_COOKIE['sidenavCollapsed']) && $_COOKIE['sidenavCollapsed'] === 'true' &&
                ((isset($_SESSION['restoreSidenavState']) && $_SESSION['restoreSidenavState']) || !isset($_SESSION['restoreSidenavState']))
                ) ? 'sidenav-collapsed' : '' ?>">

<header>
    <div class="header-left">
        <?php // Assuming $userId will be set if this nav is included for a logged-in user page ?>
        <a href="<?= ($userTypeId === $customerUserTypeId) ? 'page1.php' : 'Home2.php' // Logged-in non-customers go to Home2.php
                     // If you had a specific admin home:
                     // ($userTypeId === $customerUserTypeId) ? 'page1.php' : (($userTypeId === 1 /*ADMIN_TYPE_ID*/) ? 'adminHome.php' : 'page1.php') 
                  ?>" class="header-logo-link">
            <img src="pics/whitelogo.png" alt="ABC|DB Logo" id="headerLogo">
        </a>
        <?php if ($userId): // Greeting only shown if user is logged in ?>
            <span class="greeting">Hello, <?= htmlspecialchars($userFirstName, ENT_QUOTES, 'UTF-8') ?>!</span>
        <?php endif; ?>
    </div>
    <div class="header-right">
        <form id="searchForm" action="searchResults.php" method="GET" role="search">
             <input type="text" id="searchInput" name="q" placeholder="<?= $searchPlaceholderText ?>"
                    aria-label="<?= $searchPlaceholderText ?>"
                    data-category-id="<?= $searchCategoryIdValue ?>"
                    value="<?= htmlspecialchars($_GET['q'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
             <?php if ($searchCategoryIdValue): ?>
                <input type="hidden" name="category_id" value="<?= $searchCategoryIdValue ?>">
             <?php endif; ?>
        </form>

        <?php if ($userId && $userTypeId === $customerUserTypeId): // Links only for logged-in Customers ?>
            <a href="userCart.php" class="nav-button <?= ($currentPage === 'userCart.php') ? 'active' : '' ?>" aria-label="View Cart" title="Cart">
                <i class="bi bi-cart-fill"></i> <span class="nav-text">Cart</span>
            </a>
            <a href="userOrders.php" class="nav-button <?= ($currentPage === 'userOrders.php') ? 'active' : '' ?>" aria-label="My Orders" title="My Orders">
                <i class="bi bi-box-seam-fill"></i> <span class="nav-text">Orders</span>
            </a>
            <a href="userAcc.php" class="nav-button <?= ($currentPage === 'userAcc.php') ? 'active' : '' ?>" aria-label="My Account" title="My Account">
                <i class="bi bi-person-circle"></i> <span class="nav-text">Account</span>
            </a>
        <?php endif; ?>
        
        <?php // Guest-specific Sign In / Sign Up links are REMOVED ?>
    </div>
</header>

<div class="sidenav">
     <div class="sidenav-toggle-container">
          <button id="sidenavToggleBtn" aria-label="Toggle Sidenav" title="Toggle Sidenav">
              <i class="bi bi-list"></i>
          </button>
     </div>

     <div class="sidenav-links">
         <?php
         // Product categories in sidenav: Now only shown to logged-in customers.
         // If other logged-in user types should see them, adjust $userTypeId condition.
         if ($userId && $userTypeId === $customerUserTypeId):
             if (!empty($categories) && is_array($categories)) {
                 foreach ($categories as $name => $link) {
                     $link = is_string($link) ? $link : '#';
                     $name = is_string($name) ? $name : 'Unnamed';
                     $isActive = ($link === $currentPage) ? 'active' : '';
                     $iconClass = $category_icons[$name] ?? $defaultIcon;
                     echo "<a href='" . htmlspecialchars($link) . "' class='$isActive' title='" . htmlspecialchars($name) . "'><i class='" . htmlspecialchars($iconClass) . "'></i><span>" . htmlspecialchars($name) . "</span></a>";
                 }
             }
         endif;
         ?>
     </div>
     <div class="ask-us-section">
        <a href="contact.php" title="Contact Us" class="<?= ($currentPage === 'contact.php') ? 'active' : '' ?>">
            <i class="bi bi-envelope-fill"></i> <span>Contact Us</span>
        </a>
     </div>
     <div class="about-section">
        <a href="abcdb.php" title="About ABC|DB" class="<?= ($currentPage === 'abcdb.php') ? 'active' : '' ?>">
            <i class="bi bi-info-circle-fill"></i> <span>About Us</span>
        </a>
     </div>
     <?php if ($userId): // Logout only if logged in (any type of logged-in user) ?>
     <div class="logout-section">
        <a href="logout.php" title="Logout">
            <i class="bi bi-box-arrow-right"></i> <span>Logout</span>
        </a>
     </div>
    <?php endif; ?>
</div>

<script src="js/userNav.js"></script>
</body>
</html>