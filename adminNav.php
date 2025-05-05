<?php
// adminNav.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Define Admin Links (can be moved to a config file later)
// *** UPDATED: Added Purchase Orders and Suppliers ***
$admin_links = [
    "Dashboard" => "adminHome.php",
    "Users" => "adminUser.php",
    "Products" => "adminProduct.php",
    "Orders" => "adminOrders.php",
    "Purchasing" => "adminPurchaseOrder.php", // Added
    "Suppliers" => "adminSuppliers.php",         // Added
    "Messages" => "adminMessages.php",
    "Reports" => "adminReports.php"
];

// Prepare admin username for header display (use session variable set during login)
$adminUsernameForDisplay = htmlspecialchars($_SESSION['username'] ?? 'Admin', ENT_QUOTES, 'UTF-8');

// These variables MUST be defined by the file including adminNav.php
$pageTitle = $pageTitle ?? 'Admin Panel - ABC|DB'; // Default title if not set
$currentPage = $currentPage ?? basename($_SERVER['PHP_SELF']); // Determine current page

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="css/adminLayout.css"> </head>
<body>

<header>
    <div class="header-left">ABC|DB Admin</div>
    <div class="header-right">
        <span><i class="bi bi-person-circle"></i> Logged in as: <?= $adminUsernameForDisplay ?></span>
    </div>
</header>

<div class="sidenav">
    <div class="logo-container">
        <a href="adminHome.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a>
    </div>
    <div class="sidenav-links">
        <?php
        // Sidenav Loop
        if (isset($admin_links) && is_array($admin_links)) {
            foreach ($admin_links as $name => $link) {
                $linkFile = basename($link); // Get filename for comparison
                $isActive = ($linkFile === $currentPage) ? 'active' : '';

                // Determine icon (consider storing icons in the $admin_links array itself)
                $icon = '';
                if ($name === 'Dashboard') $icon = '<i class="bi bi-grid-1x2-fill"></i> ';
                elseif ($name === 'Users') $icon = '<i class="bi bi-people-fill"></i> ';
                elseif ($name === 'Products') $icon = '<i class="bi bi-box-seam-fill"></i> ';
                elseif ($name === 'Purchasing') $icon = '<i class="bi bi-receipt"></i> ';
                elseif ($name === 'Suppliers') $icon = '<i class="bi bi-truck"></i> ';
                elseif ($name === 'Orders') $icon = '<i class="bi bi-clipboard-check-fill"></i> ';
                elseif ($name === 'Messages') $icon = '<i class="bi bi-envelope-fill"></i> ';
                elseif ($name === 'Reports') $icon = '<i class="bi bi-file-earmark-bar-graph-fill"></i> ';
                else $icon = '<i class="bi bi-arrow-right-square-fill"></i> '; // Default

                echo "<a href='$link' class='$isActive' title='$name'>$icon<span>$name</span></a>";
            }
        } else {
             echo "<p style='color: #ffc107; padding: 10px;'>Error: Admin links not defined.</p>";
        }
        ?>
    </div>
    <div class="logout-section">
        <a href="adminLogout.php" title="Logout"> <i class="bi bi-box-arrow-right"></i>
             <span>Logout</span>
        </a>
    </div>
</div>

<?php // adminNav.php ends here - including file adds main content and closing tags ?>