<?php
// adminNav.php - Logo in Header, Collapsible Sidenav
if (session_status() === PHP_SESSION_NONE) { session_start(); }

// --- Define Admin links & Icons ---
$admin_links = [
    "Dashboard"      => "adminHome.php",
    "Customers"      => "adminUser.php",
    "Products"       => "adminProduct.php",
    "Orders"         => "adminOrders.php",
    "Purchasing"     => "adminPurchaseOrder.php",
    "Suppliers"      => "adminSuppliers.php",
    "Messages"       => "adminMessages.php",
    "Reports"        => "adminReports.php",
    "Administrators" => "adminAdmin.php",
    "Activity Log"   => "adminActivity.php"
];
// Using array for icons is cleaner, assuming adminLayout.css handles their base size/style
$admin_icons = [
    "Dashboard"      => "bi bi-grid-1x2-fill",
    "Customers"      => "bi bi-people-fill",
    "Products"       => "bi bi-box-seam-fill",
    "Orders"         => "bi bi-clipboard-check-fill",
    "Purchasing"     => "bi bi-receipt",
    "Suppliers"      => "bi bi-truck",
    "Messages"       => "bi bi-envelope-fill",
    "Reports"        => "bi bi-file-earmark-bar-graph-fill",
    "Administrators" => "bi bi-person-badge-fill",
    "Activity Log"   => "bi bi-list-check",
    "Default"        => "bi bi-arrow-right-square-fill" // Fallback icon
];

// --- Get current state ---
$adminUsernameForDisplay = htmlspecialchars($_SESSION['username'] ?? 'Admin', ENT_QUOTES, 'UTF-8');
$pageTitle = $pageTitle ?? 'Admin Panel - ABC|DB';
$currentPage = $currentPage ?? basename($_SERVER['PHP_SELF']);

// Find current page name for header display
$currentPageName = array_search($currentPage, $admin_links) ?: 'Panel';
if ($currentPage === 'adminProductImages.php') $currentPageName = 'Products';
if ($currentPage === 'manageAddresses.php') $currentPageName = 'Customers';

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="css/adminLayout.css"> 
    
    <style>
        /* --- Base Body Padding (Ensure consistent with adminLayout.css) --- */
        body { padding-top: 60px; }

        /* --- Header Logo --- */
         header.admin-header .header-left { display: flex; align-items: center; gap: 0.8rem; }
        .header-logo-link { line-height: 0; margin-right: 10px; /* Space after logo */ }
        #adminHeaderLogo {
             height: 30px; /* Smaller logo height */
             width: auto;
             vertical-align: middle;
             max-height: 70%;
         }
         /* Ensure existing header styles from adminLayout.css are applied */

         /* --- Sidenav Base & Transitions --- */
        /* Ensure adminLayout.css defines base .sidenav width, position, background etc. */
        .sidenav { transition: width 0.3s ease-in-out; overflow-y: hidden;} /* Add transition */
        .main, footer { transition: margin-left 0.3s ease-in-out, width 0.3s ease-in-out; } /* Add transition */
        .sidenav:not(.admin-sidenav-collapsed):hover, body.admin-sidenav-collapsed .sidenav:hover { overflow-y: auto; scrollbar-width: thin; } /* Scroll on hover */
         /* Optional: scrollbar styling */
        .sidenav::-webkit-scrollbar { width: 8px; } .sidenav::-webkit-scrollbar-track { background: #2e2e2e; /* Match background */ } .sidenav::-webkit-scrollbar-thumb { background-color: #555; border-radius: 4px; border: 2px solid #2e2e2e;}


        /* --- Sidenav Toggle Button --- */
        .sidenav-toggle-container { padding: 10px 0; text-align: center; border-bottom: 1px solid #444; /* Adjust border color if needed */ flex-shrink: 0; transition: border-color 0.3s ease-in-out; }
        #adminSidenavToggleBtn { background: none; border: none; color: #e0e0e0; font-size: 1.4em; line-height: 1; padding: 5px; cursor: pointer; transition: color 0.2s ease, background-color 0.2s ease, transform 0.3s ease-in-out; border-radius: 4px; display: inline-flex; align-items: center; justify-content: center; width: 40px; height: 40px; }
        #adminSidenavToggleBtn:hover { color: #fff; background-color: rgba(255, 255, 255, 0.1); }
        #adminSidenavToggleBtn i { transition: transform 0.3s ease-in-out; }

        /* Sidenav Links Area - Adjust top padding */
        .sidenav-links { flex-grow: 1; overflow-y: hidden; overflow-x: hidden; padding-top: 10px; /* Add padding if needed */ }
        /* Ensure link/icon/span styles from adminLayout.css are applied */
        .sidenav-links a span { transition: opacity 0.2s ease; } /* Add transition for text fade */
        .logout-section a span { transition: opacity 0.2s ease; }

        /* --- Styles for Collapsed State --- */
        body.admin-sidenav-collapsed .sidenav { width: 60px; /* Collapsed width */ }
        body.admin-sidenav-collapsed .sidenav .sidenav-toggle-container { border-bottom-width: 0; } /* Hide border */
        body.admin-sidenav-collapsed .sidenav span { /* Styles to hide text */ display: none; opacity: 0; visibility: hidden; pointer-events: none; }
        body.admin-sidenav-collapsed .sidenav a { justify-content: center; padding: 12px 0; } /* Adjust padding for icon only */
        body.admin-sidenav-collapsed .sidenav a i { margin-right: 0; /* Remove margin next to icon */ }
        /* Icon size when collapsed - inherit from default or set specifically if desired */
        /* body.admin-sidenav-collapsed .sidenav a i { font-size: 1.4em; } */
        /* body.admin-sidenav-collapsed .sidenav .logout-section a i { font-size: 1.4em; } */

        /* Adjust main content/footer margins */
        body.admin-sidenav-collapsed .main { margin-left: 60px; width: calc(100% - 60px); }
        body.admin-sidenav-collapsed footer { margin-left: 60px; width: calc(100% - 60px); }

        /* --- Responsive Overrides --- */
        /* Hide toggle button when layout collapses responsively anyway */
        @media (max-width: 992px) {
             #adminSidenavToggleBtn { display: none !important; }
             /* Ensure manually collapsed state doesn't conflict */
             body.admin-sidenav-collapsed .sidenav { width: 60px; }
             body.admin-sidenav-collapsed .main { margin-left: 60px; width: calc(100% - 60px); }
             body.admin-sidenav-collapsed footer { margin-left: 60px; width: calc(100% - 60px); }
        }
        /* Styles for very small screens where sidenav is hidden */
        @media (max-width: 768px) {
             .sidenav { display: none !important; } /* Ensure sidenav hides */
             .main { margin-left: 0 !important; width: 100% !important; }
             footer { margin-left: 0 !important; width: 100% !important; }
             /* Ensure body class doesn't interfere */
              body.admin-sidenav-collapsed .main, body.admin-sidenav-collapsed footer { margin-left: 0 !important; width: 100% !important; }
         }

    </style>
</head>
<body>

<header class="admin-header">
    <div class="header-left">
        <a href="adminHome.php" class="header-logo-link">
            <img src="pics/whitelogo.png" alt="ABC|DB Logo" id="adminHeaderLogo">
        </a>
        <span>ABC|DB Admin - <?= htmlspecialchars($currentPageName) ?></span>
    </div>
    <div class="header-right">
        <span><i class="bi bi-person-circle"></i> Logged in as: <?= $adminUsernameForDisplay ?></span>
    </div>
</header>

<div class="sidenav" id="adminSidenavMenu"> <div class="sidenav-toggle-container">
         <button id="adminSidenavToggleBtn" aria-label="Toggle navigation" title="Collapse navigation" aria-controls="adminSidenavMenu" aria-expanded="true">
             <i id="adminSidenavToggleIcon" class="bi bi-list"></i> </button>
    </div>

    <div class="sidenav-links">
        <?php
        // Using $admin_icons array now
        if (isset($admin_links) && is_array($admin_links)) {
            foreach ($admin_links as $name => $link) {
                $linkFile = basename($link); $currentPageFile = basename($currentPage);
                $isActive = ($linkFile === $currentPageFile) ? 'active' : '';
                // Parent highlighting logic
                if (($linkFile === 'adminProduct.php' && $currentPageFile === 'adminProductImages.php') || ($linkFile === 'adminUser.php' && $currentPageFile === 'manageAddresses.php')) { $isActive = 'active'; }
                $iconClass = $admin_icons[$name] ?? $admin_icons['Default'];
                echo "<a href='" . htmlspecialchars($link) . "' class='$isActive' title='" . htmlspecialchars($name) . "'><i class='" . htmlspecialchars($iconClass) . "'></i><span>" . htmlspecialchars($name) . "</span></a>";
            }
        } else { echo "<p style='color: #ffc107; padding: 10px;'>Error: Admin links not defined.</p>"; }
        ?>
    </div>
    <div class="logout-section">
        <a href="adminLogout.php" title="Logout"><i class="bi bi-box-arrow-right"></i><span>Logout</span></a>
    </div>
</div>

<?php // End of adminNav.php ?>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const adminToggleBtn = document.getElementById('adminSidenavToggleBtn');
        const adminToggleIcon = document.getElementById('adminSidenavToggleIcon');

        // Function to set state based on boolean and window width
        function setAdminSidenavState(isCollapsed) {
            const body = document.body;
            if (!adminToggleBtn || !adminToggleIcon) return;

            if (isCollapsed && window.innerWidth > 992) { // Apply collapsed only on larger screens
                body.classList.add('admin-sidenav-collapsed');
                adminToggleBtn.setAttribute('aria-expanded', 'false');
                adminToggleIcon.classList.remove('bi-list');
                adminToggleIcon.classList.add('bi-arrows-angle-expand'); // Icon when collapsed
                adminToggleBtn.setAttribute('title', 'Expand navigation');
            } else { // Expanded state or small screen
                body.classList.remove('admin-sidenav-collapsed');
                adminToggleBtn.setAttribute('aria-expanded', 'true');
                adminToggleIcon.classList.remove('bi-arrows-angle-expand');
                adminToggleIcon.classList.add('bi-list'); // Icon when expanded
                adminToggleBtn.setAttribute('title', 'Collapse navigation');
                if (window.innerWidth <= 992) { // Clear potentially invalid state if screen is small
                     try { localStorage.removeItem('adminSidenavCollapsed'); } catch(e){}
                }
            }
        }

        if (adminToggleBtn && adminToggleIcon) {
            // Click listener
            adminToggleBtn.addEventListener('click', () => {
                const shouldBeCollapsed = !document.body.classList.contains('admin-sidenav-collapsed');
                setAdminSidenavState(shouldBeCollapsed); // Apply the new state visually
                // Save preference only if screen is large enough
                try {
                   if (window.innerWidth > 992) { localStorage.setItem('adminSidenavCollapsed', shouldBeCollapsed); }
                   else { localStorage.removeItem('adminSidenavCollapsed'); }
                } catch (e) { console.warn("Could not save admin sidenav state", e); }
            });
            // Restore state on load
             try {
                let savedState = localStorage.getItem('adminSidenavCollapsed') === 'true';
                setAdminSidenavState(savedState); // Apply initial state
             } catch (e) { console.warn("Could not read admin sidenav state", e); }
        }
        // Handle resize
         window.addEventListener('resize', () => {
             let shouldBeCollapsed = false;
              try { shouldBeCollapsed = localStorage.getItem('adminSidenavCollapsed') === 'true'; } catch(e) {}
              setAdminSidenavState(shouldBeCollapsed); // Re-evaluate on resize
         });
    });
</script>