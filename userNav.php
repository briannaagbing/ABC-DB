<?php
// userNav.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Ensure required variables are available ---
$pageTitle = $pageTitle ?? 'ABC|DB';
$currentPage = $currentPage ?? basename($_SERVER['PHP_SELF']);
$userFirstName = $userFirstName ?? 'Guest';
$userId = $_SESSION['user_id'] ?? null;

// --- Sidenav Category Data (Defaults) ---
$categories = isset($categories) && is_array($categories) ? $categories : [];
$category_icons = isset($category_icons) && is_array($category_icons) ? $category_icons : [];
$defaultIcon = $category_icons['Default'] ?? 'bi bi-tag-fill';

// --- Search Bar Data (Defaults) ---
$searchPlaceholder = isset($category_name) ? "Search " . htmlspecialchars($category_name, ENT_QUOTES, 'UTF-8') : "Search Products";
$searchCategoryId = isset($category_id) ? htmlspecialchars($category_id, ENT_QUOTES, 'UTF-8') : "";

// ==================================================
// --- FETCH NOTIFICATION DETAILS ---
// ==================================================
$notificationCount = 0;
$orderNotifications = [];
$messageNotifications = [];
$MAX_NOTIFICATIONS_PER_TYPE = 5;

if (isset($pdo) && $pdo instanceof PDO && $userId) {
    try {
        // Fetch Order Notifications
        $orderStatusesToNotify = ['Processing', 'Shipped'];
        if (!empty($orderStatusesToNotify)) {
             $inClause = implode(',', array_fill(0, count($orderStatusesToNotify), '?'));
             $sqlOrders = "SELECT OrderID, Status, LastUpdated FROM Orders WHERE UserID = ? AND Status IN ($inClause) ORDER BY LastUpdated DESC LIMIT ?";
             $params = array_merge([$userId], $orderStatusesToNotify, [$MAX_NOTIFICATIONS_PER_TYPE]);
             $stmtOrders = $pdo->prepare($sqlOrders);
             $stmtOrders->execute($params);
             $orderNotifications = $stmtOrders->fetchAll();
        }
        // Fetch Message Notifications
        $messageStatusToNotify = 'Responded';
        $sqlMessages = "SELECT MessageID, Subject, SubmittedAt, Status FROM ContactMessages WHERE UserID = :userId AND Status = :status ORDER BY SubmittedAt DESC LIMIT :limit";
        $stmtMessages = $pdo->prepare($sqlMessages);
        $stmtMessages->bindParam(':userId', $userId, PDO::PARAM_INT);
        $stmtMessages->bindParam(':status', $messageStatusToNotify, PDO::PARAM_STR);
        $stmtMessages->bindValue(':limit', $MAX_NOTIFICATIONS_PER_TYPE, PDO::PARAM_INT);
        $stmtMessages->execute();
        $messageNotifications = $stmtMessages->fetchAll();
        // Calculate Total Count
        $notificationCount = count($orderNotifications) + count($messageNotifications);
    } catch (PDOException $e) { error_log("userNav.php - Error fetching notification details for UserID {$userId}: " . $e->getMessage()); $notificationCount = 0; $orderNotifications = []; $messageNotifications = []; }
    catch (Exception $e) { error_log("userNav.php - General error fetching notification details for UserID {$userId}: " . $e->getMessage()); $notificationCount = 0; $orderNotifications = []; $messageNotifications = []; }
} else { if ($userId && !isset($pdo)) { error_log("userNav.php - PDO connection object not available for UserID {$userId}. Notifications not fetched."); } }
// ==================================================

// Function to format time ago
function time_ago($timestamp) { if (!$timestamp) return 'N/A'; $time_ago = strtotime($timestamp); if ($time_ago === false) return htmlspecialchars($timestamp); $current_time = time(); $time_difference = $current_time - $time_ago; $seconds = $time_difference; $minutes = round($seconds / 60); $hours = round($seconds / 3600); $days = round($seconds / 86400); $weeks = round($seconds / 604800); $months = round($seconds / 2629440); $years = round($seconds / 31553280); if ($seconds <= 60) { return "just now"; } else if ($minutes <= 60) { return ($minutes == 1) ? "1 min ago" : "$minutes mins ago"; } else if ($hours <= 24) { return ($hours == 1) ? "1 hr ago" : "$hours hrs ago"; } else if ($days <= 7) { return ($days == 1) ? "yesterday" : "$days days ago"; } else if ($weeks <= 4.3) { return ($weeks == 1) ? "a week ago" : "$weeks weeks ago"; } else if ($months <= 12) { return ($months == 1) ? "a month ago" : "$months months ago"; } else { return ($years == 1) ? "1 year ago" : "$years years ago"; } }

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
    <link rel="stylesheet" href="css/base_design.css"> <link rel="stylesheet" href="css/pages.css">
    <link rel="stylesheet" href="css/userOrders.css">
    <link rel="stylesheet" href="css/contact.css">
    <link rel="stylesheet" href="css/userCart.css">
    <link rel="stylesheet" href="css/checkout.css">
    <link rel="stylesheet" href="css/userOrderDetails.css">
    <style>
        /* --- Base Header/Nav Styles --- */
        body { padding-top: 60px; }
        header { position: fixed; top: 0; left: 0; width: 100%; z-index: 1030; background-color: #2e2e2e; color: white; padding: 0 20px; display: flex; justify-content: space-between; align-items: center; height: 60px; box-sizing: border-box;}
        .header-left, .header-right { display: flex; align-items: center; gap: 0.8rem; }
        .header-left { flex-grow: 1; }
        .header-right { gap: 1rem; }

        /* Header Logo */
        .header-logo-link { line-height: 0; margin-left: 15px; margin-right: 15px; /* Adjust spacing as needed */ }
        #headerLogo { height: 35px; width: auto; vertical-align: middle; max-height: 75%; }

        /* Right side nav buttons */
        .header-right .nav-button { position: relative; padding: 4px 6px; color: white; text-decoration: none; transition: background-color 0.2s ease; border-radius: 5px; display: flex; flex-direction: column; align-items: center; text-align: center; gap: 1px; background: none; border: none; cursor: pointer; }
        .header-right .nav-button:hover, .header-right .nav-button.active { background-color: rgba(255, 255, 255, 0.1); }
        .header-right .nav-button i { font-size: 1.3em; line-height: 1; }
        .header-right .nav-button .nav-text { font-size: 0.7em; line-height: 1.1; display: block; }
        .notification-badge { position: absolute; top: 2px; right: 2px; transform: translate(50%, -50%); font-size: 0.65em; padding: 0.2em 0.45em; }
        .header-right #searchForm { margin: 0; }
        .header-right #searchInput { padding: 5px 8px; border-radius: 4px; border: 1px solid #ccc; min-width: 150px; }
        .dropdown-menu { max-height: 400px; overflow-y: auto; }
        .dropdown-item { white-space: normal; } .dropdown-item small { color: #6c757d; }

        /* --- Sidenav Base --- */
        .sidenav { position: fixed; top: 60px; left: 0; height: calc(100vh - 60px); width: 190px; background-color: #2e2e2e; display: flex; flex-direction: column; z-index: 1000; border-right: 1px solid #444; box-sizing: border-box; transition: width 0.3s ease-in-out; overflow-y: hidden; }
        .sidenav:not(.sidenav-collapsed):hover,
        body.sidenav-collapsed .sidenav:hover {
             overflow-y: auto; /* Allow scroll only on hover (expanded or collapsed) */
        }

        /* --- NEW: Sidenav Toggle Button Styles --- */
        .sidenav-toggle-container {
            padding: 10px 0;
            text-align: center;
            border-bottom: 1px solid #444;
            flex-shrink: 0; /* Prevent shrinking */
        }
        #sidenavToggleBtn { /* Renamed class */
            background: none; border: none; color: #e0e0e0; font-size: 1.5em;
            line-height: 1; padding: 5px; cursor: pointer; transition: color 0.2s ease, background-color 0.2s ease;
            border-radius: 4px; display: inline-block; /* Allow text-align center */
        }
        #sidenavToggleBtn:hover { color: #fff; background-color: rgba(255, 255, 255, 0.1); }


        /* Sidenav Links Area */
        .sidenav-links { flex-grow: 1; overflow-y: hidden; /* Hide scrollbar unless hovered */ overflow-x: hidden; padding-top: 10px; /* Adjusted padding */ }
        .sidenav-links a { display: flex; align-items: flex-start; padding: 12px 20px; text-decoration: none; font-size: 16px; color: #e0e0e0; transition: background-color 0.2s ease, color 0.2s ease; border-left: 3px solid transparent;}
        .sidenav-links a:hover { background-color: rgba(255, 255, 255, 0.1); color: #fff; border-left-color: #555;}
        .sidenav-links a.active { background-color: rgba(0, 0, 0, 0.3); color: #fff; font-weight: bold; border-left-color: #4a90e2; }
        .sidenav-links a i { width: 1.2em; text-align: center; margin-top: 0.15em; flex-shrink: 0; margin-right: 10px; /* Add back margin for expanded view */ }
        .sidenav-links a span { line-height: 1.3; }

        /* Sidenav Bottom Sections */
        .ask-us-section, .about-section, .logout-section { padding-top: 10px; margin-top: 10px; border-top: 1px solid #444; flex-shrink: 0; }
        /* (Keep existing styles for bottom section links) */


        /* --- Main/Footer Base (No Change) --- */
        .main { margin-left: 190px; /* ... */ transition: margin-left 0.3s ease-in-out, width 0.3s ease-in-out; }
        footer { margin-left: 190px; /* ... */ transition: margin-left 0.3s ease-in-out, width 0.3s ease-in-out; }

        /* --- Styles for Collapsed Sidenav --- */
        body.sidenav-collapsed .sidenav { width: 60px; }
        body.sidenav-collapsed .sidenav .sidenav-toggle-container { border-bottom-width: 0; } /* Hide border */
        body.sidenav-collapsed .sidenav span { display: none; } /* Hide text spans */
        body.sidenav-collapsed .sidenav a { justify-content: center; padding: 10px 0; border-left-width: 0; border-right: 3px solid transparent; /* Maybe switch border side */ }
        body.sidenav-collapsed .sidenav a:hover { border-left-color: transparent; border-right-color: #555; }
        body.sidenav-collapsed .sidenav a.active { border-left-color: transparent; border-right-color: #4a90e2;}
        body.sidenav-collapsed .sidenav a i { margin-right: 0; font-size: 1.6em; /* Larger icon */ }
        /* Ensure bottom sections still work */
        body.sidenav-collapsed .sidenav .ask-us-section a i,
        body.sidenav-collapsed .sidenav .about-section a i,
        body.sidenav-collapsed .sidenav .logout-section a i { font-size: 1.6em; margin: 0 auto; } /* Center bottom icons */


        /* Adjust main/footer for collapsed sidenav */
        body.sidenav-collapsed .main { margin-left: 60px; width: calc(100% - 60px); }
        body.sidenav-collapsed footer { margin-left: 60px; width: calc(100% - 60px); }

        /* --- Responsive Overrides --- */
        /* Keep responsive styles, but toggle button is now part of sidenav */
        @media (max-width: 992px) {
            /* Styles applied by responsive.css or base_design.css likely already handle this width */
            /* Ensure the manual collapse class doesn't interfere if needed */
            body.sidenav-collapsed .sidenav { width: 60px; }
            body.sidenav-collapsed .main { margin-left: 60px; width: calc(100% - 60px); }
            body.sidenav-collapsed footer { margin-left: 60px; width: calc(100% - 60px); }
        }
        @media (max-width: 768px) {
             body { padding-top: 0; } header {position: static;} /* Example adjustment */
             .main { margin-left: 0; width: 100%; } footer { margin-left: 0; width: 100%; }
             .sidenav { display: none; } /* Hide sidenav completely */
             /* Ensure body class doesn't break layout */
             body.sidenav-collapsed .main, body.sidenav-collapsed footer { margin-left: 0; width: 100%; }
         }

    </style>
</head>
<body>

<header>
    <div class="header-left">
        <a href="Home2.php" class="header-logo-link">
            <img src="pics/whitelogo.png" alt="ABC|DB Logo" id="headerLogo">
        </a>
        <?php if ($userId): ?>
            <span class="greeting" style="color: white;">Hello, <?= htmlspecialchars($userFirstName, ENT_QUOTES, 'UTF-8') ?>!</span>
        <?php else: ?> <span style="margin-left: 15px;">&nbsp;</span> <?php endif; ?>
    </div>
    <div class="header-right">
        <form id="searchForm" onsubmit="return false;"> <input type="text" id="searchInput" placeholder="<?= $searchPlaceholder ?>" aria-label="<?= $searchPlaceholder ?>" data-category-id="<?= $searchCategoryId ?>"/> </form>
        <?php if ($userId): ?>
        <div class="dropdown"> <a href="#" class="nav-button dropdown-toggle" id="notificationDropdownToggle" role="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifications" title="Notifications"> <i class="bi <?= ($notificationCount > 0) ? 'bi-bell-fill' : 'bi-bell' ?>"></i> <?php if ($notificationCount > 0): ?> <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger notification-badge"> <?= $notificationCount > 9 ? '9+' : $notificationCount ?> <span class="visually-hidden">unread notifications</span> </span> <?php endif; ?> </a> <ul class="dropdown-menu dropdown-menu-end shadow" aria-labelledby="notificationDropdownToggle"> <?php if ($notificationCount > 0): ?> <?php if (!empty($orderNotifications)): ?><li><h6 class="dropdown-header">Order Updates</h6></li><?php foreach ($orderNotifications as $noti): ?><li><a class="dropdown-item" href="userOrderDetails.php?order_id=<?= htmlspecialchars($noti['OrderID']) ?>"> Order #<?= htmlspecialchars($noti['OrderID']) ?>: <strong class="text-primary"><?= htmlspecialchars($noti['Status']) ?></strong> <small class="d-block"><?= time_ago($noti['LastUpdated']) ?></small> </a></li><?php endforeach; ?><?php if (!empty($messageNotifications)) echo '<li><hr class="dropdown-divider"></li>'; endif; ?> <?php if (!empty($messageNotifications)): ?><li><h6 class="dropdown-header">Message Updates</h6></li><?php foreach ($messageNotifications as $noti): $contactLink = "contact.php"; ?> <li><a class="dropdown-item" href="<?= $contactLink ?>"> Admin replied to: '<?= htmlspecialchars(substr($noti['Subject'], 0, 25)) . (strlen($noti['Subject']) > 25 ? '...' : '') ?>' <small class="d-block"><?= time_ago($noti['SubmittedAt']) ?></small> </a></li> <?php endforeach; endif; ?> <?php $totalDisplayed = count($orderNotifications) + count($messageNotifications); if ($notificationCount > $totalDisplayed) : ?> <li><hr class="dropdown-divider"></li> <li><a class="dropdown-item text-center text-muted" href="userOrders.php">See all...</a></li> <?php endif; ?> <?php else: ?> <li><span class="dropdown-item text-center text-muted">No new notifications</span></li> <?php endif; ?> </ul> </div>
        <?php endif; ?>
        <a href="userCart.php" class="nav-button <?= ($currentPage === 'userCart.php') ? 'active' : '' ?>" aria-label="View Cart" title="Cart"> <i class="bi bi-cart-fill"></i> <span class="nav-text">Cart</span> </a>
        <a href="userOrders.php" class="nav-button <?= ($currentPage === 'userOrders.php') ? 'active' : '' ?>" aria-label="My Orders" title="My Orders"> <i class="bi bi-box-seam-fill"></i> <span class="nav-text">Orders</span> </a>
        <a href="userAcc.php" class="nav-button <?= ($currentPage === 'userAcc.php') ? 'active' : '' ?>" aria-label="My Account" title="My Account"> <i class="bi bi-person-circle"></i> <span class="nav-text">Account</span> </a>
    </div>
</header>

<div class="sidenav">
     <div class="sidenav-toggle-container">
          <button id="sidenavToggleBtn" aria-label="Toggle navigation" title="Toggle Navigation">
              <i class="bi bi-list"></i>
          </button>
     </div>

     <div class="sidenav-links">
         <?php if (!empty($categories) && is_array($categories)) { foreach ($categories as $name => $link) { $link = is_string($link) ? $link : '#'; $name = is_string($name) ? $name : 'Unnamed'; $isActive = ($link === $currentPage) ? 'active' : ''; $iconClass = $category_icons[$name] ?? $defaultIcon; echo "<a href='" . htmlspecialchars($link) . "' class='$isActive' title='" . htmlspecialchars($name) . "'><i class='" . htmlspecialchars($iconClass) . "'></i><span>" . htmlspecialchars($name) . "</span></a>"; } } else { echo "<span class='text-muted p-3 d-block'>No categories available.</span>"; error_log("userNav.php: \$categories array was empty or not an array."); } ?>
     </div>
     <div class="ask-us-section"> <a href="contact.php" title="Ask Us" class="<?= ($currentPage === 'contact.php') ? 'active' : '' ?>"> <i class="bi bi-question-circle-fill"></i> <span>Ask Us</span> </a> </div>
     <div class="about-section"> <a href="abcdb.php" title="About Us" class="<?= ($currentPage === 'abcdb.php') ? 'active' : '' ?>"> <i class="bi bi-info-circle-fill"></i> <span>About Us</span> </a> </div>
     <div class="logout-section"> <a href="logout.php" title="Logout"> <i class="bi bi-box-arrow-right"></i> <span>Logout</span> </a> </div>
</div>

<?php // userNav.php ends here ?>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const toggleBtn = document.getElementById('sidenavToggleBtn');

        if (toggleBtn) {
            toggleBtn.addEventListener('click', () => {
                document.body.classList.toggle('sidenav-collapsed');
                try { localStorage.setItem('sidenavCollapsed', document.body.classList.contains('sidenav-collapsed')); }
                catch (e) { console.warn("Could not save sidenav state to localStorage", e); }
            });

            // Restore state on load
             try {
                if (localStorage.getItem('sidenavCollapsed') === 'true') {
                    if (window.innerWidth > 992) { document.body.classList.add('sidenav-collapsed'); }
                    else { localStorage.removeItem('sidenavCollapsed'); }
                }
             } catch (e) { console.warn("Could not read sidenav state from localStorage", e); }
        }

        // Handle resize
         window.addEventListener('resize', () => {
             if (window.innerWidth <= 992 && document.body.classList.contains('sidenav-collapsed')) {
                  document.body.classList.remove('sidenav-collapsed');
             } else if (window.innerWidth > 992 && localStorage.getItem('sidenavCollapsed') === 'true' && !document.body.classList.contains('sidenav-collapsed')) {
                   document.body.classList.add('sidenav-collapsed');
             }
         });

        // Assume other JS (modal, search, DataTables init) is loaded elsewhere or in this listener
    });
</script>