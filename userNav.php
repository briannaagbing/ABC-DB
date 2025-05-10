<?php
// userNav.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Ensure required variables are available ---
$pageTitle = $pageTitle ?? 'ABC|DB';
$currentPage = $currentPage ?? basename($_SERVER['PHP_SELF']);
$userFirstName = $userFirstName ?? 'Guest'; // Default for guest or if fetch fails
$userId = $_SESSION['user_id'] ?? null;
$userTypeId = isset($_SESSION['user_type_id']) ? (int)$_SESSION['user_type_id'] : null;

$customerUserTypeId = 2; // Define the customer user type ID
// $adminUserTypeId = 1; // This is no longer strictly needed here if we remove its specific blocks

// --- Sidenav Category Data (Defaults) ---
$categories = isset($categories) && is_array($categories) ? $categories : [];
$category_icons = isset($category_icons) && is_array($category_icons) ? $category_icons : [];
$defaultIcon = $category_icons['Default'] ?? 'bi bi-tag-fill';

// --- Search Bar Data (Defaults) ---
$searchPlaceholderText = isset($category_name) ? "Search in " . htmlspecialchars($category_name, ENT_QUOTES, 'UTF-8') : "Search Products";
$searchCategoryIdValue = isset($category_id) ? htmlspecialchars($category_id, ENT_QUOTES, 'UTF-8') : "";

// --- Notification logic was removed in the previous step ---

// Function to format time ago (kept in case it's used elsewhere)
function time_ago($timestamp) {
    if (!$timestamp) return 'N/A';
    $time_ago = strtotime($timestamp);
    if ($time_ago === false) return htmlspecialchars($timestamp);

    $current_time = time();
    $time_difference = $current_time - $time_ago;
    $seconds = $time_difference;
    $minutes = round($seconds / 60);
    $hours   = round($seconds / 3600);
    $days    = round($seconds / 86400);
    $weeks   = round($seconds / 604800);
    $months  = round($seconds / 2629440);
    $years   = round($seconds / 31553280);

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
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/base_design.css">
    <link rel="stylesheet" href="css/pages.css">
    <link rel="stylesheet" href="css/checkout.css">
    <link rel="stylesheet" href="css/contact.css">
    <link rel="stylesheet" href="css/userCart.css">
    <link rel="stylesheet" href="css/userOrders.css">
    <link rel="stylesheet" href="css/userOrderDetails.css">
    <?php
        if ($currentPage === 'userOrders.php' || $currentPage === 'adminOrders.php') echo '<link rel="stylesheet" href="css/userOrders.css">';
        if ($currentPage === 'contact.php') echo '<link rel="stylesheet" href="css/contact.css">';
        if ($currentPage === 'userCart.php') echo '<link rel="stylesheet" href="css/userCart.css">';
        if ($currentPage === 'checkout.php') echo '<link rel="stylesheet" href="css/checkout.css">';
        if ($currentPage === 'userOrderDetails.php') echo '<link rel="stylesheet" href="css/userOrderDetails.css">';
    ?>
    <style>
        /* --- Base Header/Nav Styles from your example --- */
        body { padding-top: 60px; background-color: #f8f9fa; }
        header { position: fixed; top: 0; left: 0; width: 100%; z-index: 1030; background-color: #2e2e2e; color: white; padding: 0 20px; display: flex; justify-content: space-between; align-items: center; height: 60px; box-sizing: border-box;}
        .header-left, .header-right { display: flex; align-items: center; gap: 0.8rem; }
        .header-left { flex-grow: 1; }
        .header-right { gap: 1rem; }

        .header-logo-link { line-height: 0; margin-left: 15px; margin-right: 15px; }
        #headerLogo { height: 35px; width: auto; vertical-align: middle; max-height: 75%; }
        .greeting { color: #e0e0e0; font-size: 0.9em; }

        .header-right .nav-button { position: relative; padding: 4px 6px; color: white; text-decoration: none; transition: background-color 0.2s ease; border-radius: 5px; display: flex; flex-direction: column; align-items: center; text-align: center; gap: 1px; background: none; border: none; cursor: pointer; }
        .header-right .nav-button:hover, .header-right .nav-button.active { background-color: rgba(255, 255, 255, 0.1); }
        .header-right .nav-button i { font-size: 1.3em; line-height: 1; }
        .header-right .nav-button .nav-text { font-size: 0.7em; line-height: 1.1; display: block; }
        .header-right #searchForm { margin: 0; }
        .header-right #searchInput { padding: 5px 8px; border-radius: 4px; border: 1px solid #ccc; min-width: 150px; background-color: #fff; color: #333; }

        /* --- Sidenav Base --- */
        .sidenav { position: fixed; top: 60px; left: 0; height: calc(100vh - 60px); width: 190px; background-color: #2e2e2e; display: flex; flex-direction: column; z-index: 1000; border-right: 1px solid #444; box-sizing: border-box; transition: width 0.3s ease-in-out; overflow-y: hidden; }
        .sidenav:not(.sidenav-collapsed):hover,
        body.sidenav-collapsed .sidenav:hover { overflow-y: auto; }

        .sidenav-toggle-container { padding: 10px 0; text-align: center; border-bottom: 1px solid #444; flex-shrink: 0; }
        #sidenavToggleBtn { background: none; border: none; color: #e0e0e0; font-size: 1.5em; line-height: 1; padding: 5px; cursor: pointer; transition: color 0.2s ease, background-color 0.2s ease; border-radius: 4px; display: inline-block; }
        #sidenavToggleBtn:hover { color: #fff; background-color: rgba(255, 255, 255, 0.1); }

        .sidenav-links { flex-grow: 1; overflow-y: hidden; overflow-x: hidden; padding-top: 10px; }
        .sidenav-links a { display: flex; align-items: flex-start; padding: 12px 20px; text-decoration: none; font-size: 16px; color: #e0e0e0; transition: background-color 0.2s ease, color 0.2s ease; border-left: 3px solid transparent;}
        .sidenav-links a:hover { background-color: rgba(255, 255, 255, 0.1); color: #fff; border-left-color: #555;}
        .sidenav-links a.active { background-color: rgba(0, 0, 0, 0.3); color: #fff; font-weight: bold; border-left-color: #0d6efd; }
        .sidenav-links a i { width: 1.2em; text-align: center; margin-top: 0.15em; flex-shrink: 0; margin-right: 10px; }
        .sidenav-links a span { line-height: 1.3; }

        .ask-us-section, .about-section, .logout-section { padding-top: 10px; margin-top: 10px; border-top: 1px solid #444; flex-shrink: 0; }
        .ask-us-section a, .about-section a { color: #adb5bd; border-left-color: transparent !important;}
        .ask-us-section a:hover, .about-section a:hover { color: #fff; background-color: rgba(255, 255, 255, 0.05); border-left-color: #6c757d !important; }
        .logout-section a { color: #ffc107; border-left-color: transparent !important; }
        .logout-section a:hover { color: #fff; background-color: rgba(255, 193, 7, 0.2); border-left-color: #ffc107 !important; }


        .main { margin-left: 190px; padding: 20px; width: calc(100% - 190px); flex-grow: 1; transition: margin-left 0.3s ease-in-out, width 0.3s ease-in-out; }
        footer { margin-left: 190px; padding: 15px 0; background-color: #343a40; color: white; text-align: center; font-size: 0.9em; transition: margin-left 0.3s ease-in-out, width 0.3s ease-in-out; }

        body.sidenav-collapsed .sidenav { width: 60px; }
        body.sidenav-collapsed .sidenav .sidenav-toggle-container { border-bottom-width: 0; }
        body.sidenav-collapsed .sidenav span { display: none; }
        body.sidenav-collapsed .sidenav a { justify-content: center; padding: 10px 0; border-left-width: 0; border-right: 3px solid transparent; }
        body.sidenav-collapsed .sidenav a:hover { border-left-color: transparent; border-right-color: #555; }
        body.sidenav-collapsed .sidenav a.active { border-left-color: transparent; border-right-color: #0d6efd;}
        body.sidenav-collapsed .sidenav a i { margin-right: 0; font-size: 1.6em; }
        body.sidenav-collapsed .sidenav .ask-us-section a i,
        body.sidenav-collapsed .sidenav .about-section a i,
        body.sidenav-collapsed .sidenav .logout-section a i { font-size: 1.6em; margin: 0 auto; }

        body.sidenav-collapsed .main { margin-left: 60px; width: calc(100% - 60px); }
        body.sidenav-collapsed footer { margin-left: 60px; width: calc(100% - 60px); }

        @media (max-width: 768px) {
             body { padding-top: 0; } header {position: static; flex-direction: column; height: auto; padding-bottom: 10px;}
             .header-left { width: 100%; justify-content: space-between; margin-bottom: 10px;}
             .header-right { width: 100%; flex-wrap: wrap; justify-content: space-around;}
             .header-right #searchForm { width: 100%; margin-bottom: 10px; text-align: center; }
             .header-right #searchInput { min-width: unset; width: 80%; }
             .main { margin-left: 0; width: 100%; } footer { margin-left: 0; width: 100%; }
             .sidenav { display: none; }
             body.sidenav-collapsed .main, body.sidenav-collapsed footer { margin-left: 0; width: 100%; }
         }
    </style>
</head>
<body class="<?= (isset($_COOKIE['sidenavCollapsed']) && $_COOKIE['sidenavCollapsed'] === 'true' &&
                ((isset($_SESSION['restoreSidenavState']) && $_SESSION['restoreSidenavState']) || !isset($_SESSION['restoreSidenavState']))
                ) ? 'sidenav-collapsed' : '' ?>">

<header>
    <div class="header-left">
        <a href="<?= (!$userId) ? 'Home2.php' : (($userTypeId === $customerUserTypeId) ? 'page1.php' : 'Home2.php') // Admins default to Home2 if not customer
                     // If you had an admin default page and UserTypeID 1 was still checked, it would be:
                     // ($userTypeId === $customerUserTypeId) ? 'page1.php' : (($userTypeId === 1) ? 'adminHome.php' : 'Home2.php')
                  ?>" class="header-logo-link">
            <img src="pics/whitelogo.png" alt="ABC|DB Logo" id="headerLogo">
        </a>
        <?php if ($userId): ?>
            <span class="greeting">Hello, <?= htmlspecialchars($userFirstName, ENT_QUOTES, 'UTF-8') ?>!</span>
        <?php else: ?>
             <span style="margin-left: 15px;">&nbsp;</span>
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

        <?php if ($userId && $userTypeId === $customerUserTypeId): // Links only for UserTypeID 2 (Customers) ?>
            <a href="userCart.php" class="nav-button <?= ($currentPage === 'userCart.php') ? 'active' : '' ?>" aria-label="View Cart" title="Cart">
                <i class="bi bi-cart-fill"></i> <span class="nav-text">Cart</span>
            </a>
            <a href="userOrders.php" class="nav-button <?= ($currentPage === 'userOrders.php') ? 'active' : '' ?>" aria-label="My Orders" title="My Orders">
                <i class="bi bi-box-seam-fill"></i> <span class="nav-text">Orders</span>
            </a>
            <a href="userAcc.php" class="nav-button <?= ($currentPage === 'userAcc.php') ? 'active' : '' ?>" aria-label="My Account" title="My Account">
                <i class="bi bi-person-circle"></i> <span class="nav-text">Account</span>
            </a>
        <?php endif; // End customer-specific links. Admin (UserTypeID 1) links were removed. ?>

        <?php if (!$userId) : // Links for Guests ?>
            <a href="signIn.php" class="nav-button <?= ($currentPage === 'signIn.php') ? 'active' : '' ?>" aria-label="Sign In" title="Sign In">
                <i class="bi bi-box-arrow-in-right"></i> <span class="nav-text">Sign In</span>
            </a>
            <a href="signUp.php" class="nav-button <?= ($currentPage === 'signUp.php') ? 'active' : '' ?>" aria-label="Sign Up" title="Sign Up">
                <i class="bi bi-person-plus-fill"></i> <span class="nav-text">Sign Up</span>
            </a>
        <?php endif; ?>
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
         // Product categories in sidenav: Show to guests and UserTypeID 2 (customers)
         // Other logged-in users (like Admins, UserTypeID 1) will not see these categories via this nav.
         if (!$userId || $userTypeId === $customerUserTypeId):
             if (!empty($categories) && is_array($categories)) {
                 foreach ($categories as $name => $link) {
                     $link = is_string($link) ? $link : '#';
                     $name = is_string($name) ? $name : 'Unnamed';
                     $isActive = ($link === $currentPage) ? 'active' : '';
                     $iconClass = $category_icons[$name] ?? $defaultIcon;
                     echo "<a href='" . htmlspecialchars($link) . "' class='$isActive' title='" . htmlspecialchars($name) . "'><i class='" . htmlspecialchars($iconClass) . "'></i><span>" . htmlspecialchars($name) . "</span></a>";
                 }
             }
         // The elseif for UserTypeID === 1 was removed here.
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

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const toggleBtn = document.getElementById('sidenavToggleBtn');
        const body = document.body;
        const SIDENAV_COLLAPSED_KEY = 'sidenavCollapsed';

        function applySidenavState() {
            try {
                const isCollapsed = localStorage.getItem(SIDENAV_COLLAPSED_KEY) === 'true';
                if (window.innerWidth <= 992) {
                    body.classList.remove('sidenav-collapsed');
                } else if (isCollapsed) {
                    body.classList.add('sidenav-collapsed');
                } else {
                    body.classList.remove('sidenav-collapsed');
                }
            } catch (e) {
                console.warn("Could not access localStorage for sidenav state.", e);
            }
        }

        if (toggleBtn) {
            toggleBtn.addEventListener('click', () => {
                body.classList.toggle('sidenav-collapsed');
                if (window.innerWidth > 992) {
                    try {
                        localStorage.setItem(SIDENAV_COLLAPSED_KEY, body.classList.contains('sidenav-collapsed'));
                    } catch (e) {
                        console.warn("Could not save sidenav state to localStorage", e);
                    }
                } else {
                     try { localStorage.removeItem(SIDENAV_COLLAPSED_KEY); } catch(e){}
                }
            });
        }

        applySidenavState();
        window.addEventListener('resize', applySidenavState);

        const searchForm = document.getElementById('searchForm');
        // const searchInput = document.getElementById('searchInput'); // Not explicitly used here if form submits normally
        if (searchForm) {
            searchForm.addEventListener('submit', function(event) {
                // This allows the form to submit naturally to its action="searchResults.php"
                // You can add client-side validation here if needed, e.g., to prevent empty search
                // const query = searchInput.value.trim();
                // if (!query) {
                //     event.preventDefault();
                // }
            });
        }
    });
</script>
</body>
</html>