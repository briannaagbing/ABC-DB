<?php
session_start();

// 1. Check if admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header("Location: signIn.php"); // Redirect to sign-in page if not logged in
    exit();
}

// 2. Database Connection (Optional for this specific dashboard page, but good practice to include if needed by headers/footers or future elements)
$host = "localhost";
$username = "root"; // Use a dedicated user in production
$password = "";     // Use a strong password in production
$database = "ABC_DB";

try {
    $pdo = new PDO("mysql:host=$host;dbname=$database;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // $pdo is ready if needed later or by included files
} catch (PDOException $e) {
    // Log error instead of dying for a better user experience if connection fails but page can still render parts
    error_log("Database connection failed: " . $e->getMessage());
    // You might decide to show a specific error message or allow partial rendering
    // For simplicity here, we'll continue, but note the connection failed.
    $pdo = null; // Ensure $pdo is null if connection failed
}

// 3. Prepare admin-specific data
$admin_username = htmlspecialchars($_SESSION['admin_username'] ?? 'Admin', ENT_QUOTES, 'UTF-8'); // Sanitize username display

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - ABC|DB</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

    <style>
        /* --- Copied and adapted styles from page1.php --- */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        body { display: flex; flex-direction: column; min-height: 100vh; }
        header { background-color: #2e2e2e; color: white; padding: 15px 20px; position: sticky; top: 0; width: 100%; z-index: 1000; display: flex; justify-content: space-between; align-items: center; box-sizing: border-box; }
        .header-left { font-weight: bold; font-size: 1.2em; }
        .header-right { display: flex; align-items: center; gap: 15px; }
        /* Remove user-specific header elements like search, cart, account if not needed */

        .sidenav { position: fixed; top: 0; left: 0; height: 100%; width: 180px; background-color: #2e2e2e; padding-top: 20px; overflow-y: auto; overflow-x: hidden; z-index: 1999; border-right: 1px solid #444; }
        .sidenav .logo-container { padding: 10px 15px 20px 15px; text-align: center; }
        .sidenav .logo { max-width: 80%; height: auto; }
        .sidenav a { padding: 12px 15px; text-decoration: none; font-size: 16px; color: white; display: block; transition: background-color 0.2s ease, transform 0.2s ease; }
        .sidenav a:hover { background-color: rgba(255, 255, 255, 0.14); transform: translateX(5px); }
        .sidenav a.active { background-color: rgba(255, 255, 255, 0.2); font-weight: bold; }

        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; width: 100%; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; }

        .main {
            margin-left: 180px; /* Account for sidenav */
            padding: 30px 20px 60px 20px;
            box-sizing: border-box;
            flex: 1;
            margin-top: 60px; /* Account for sticky header */
            text-align: center; /* Center content within main */
        }
        .main h1 {
            margin-bottom: 40px; /* More space below title */
            color: #333;
            border-bottom: 2px solid #eee;
            padding-bottom: 10px;
            display: inline-block; /* Fit border to text */
        }

        /* --- Specific Admin Button Styles --- */
        .admin-actions {
            margin-top: 30px;
        }
        .button { /* Keep original button style */
            margin: 15px; /* Adjusted margin */
            padding: 15px 40px;
            font-size: 18px; /* Slightly smaller font */
            background-color: #2e2e2e;
            color: white;
            border: none;
            border-radius: 8px; /* Slightly less rounded */
            cursor: pointer;
            transition: background-color 0.3s ease, transform 0.2s ease;
            text-decoration: none; /* Ensure links look like buttons */
            display: inline-block; /* Allow margin */
        }
        .button:hover {
            background-color: #4a4a4a; /* Darker hover */
            transform: translateY(-2px); /* Slight lift */
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
         .button:active {
              background-color: #1a1a1a;
              transform: translateY(0);
              box-shadow: none;
         }


        /* --- Responsive Styles (Adapted from page1.php) --- */
         @media (max-width: 768px) {
             .sidenav { width: 100%; height: auto; position: static; border-right: none; border-bottom: 1px solid #444; display: flex; overflow-x: auto; padding-top: 0; }
             .sidenav .logo-container { display: none; }
             .sidenav a { padding: 10px 12px; white-space: nowrap; border-right: 1px solid #444; }
             .sidenav a:last-child { border-right: none; }
             .sidenav a:hover { transform: none; }
             .main { margin-left: 0; padding: 20px 15px 40px 15px; margin-top: 0; }
             header { padding: 10px 15px; position: static; } /* Header not sticky */
             /* Adjust header content alignment if needed */
             .button { font-size: 16px; padding: 12px 30px; }
         }
         @media (max-width: 480px) {
             .main h1 { font-size: 1.5em; margin-bottom: 30px; }
             .button { display: block; width: calc(100% - 30px); /* Full width buttons */ margin-left: 15px; margin-right: 15px; box-sizing: border-box; }
         }

    </style>
</head>
<body>

<header>
    <div class="header-left">ABC|DB Admin</div>
    <div class="header-right">
        <span>Logged in as: <?php echo $admin_username; ?></span>
    </div>
</header>

<div class="sidenav">
    <br><br>
    <div class="logo-container">
       <a href="adminHome.php"> <img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo">
       </a>
    </div>
    <?php
    // Define Admin Navigation Links with Placeholders
    $admin_links = [
        "Dashboard" => "adminHome.php",     // Assuming adminHome.php is the main dashboard
        "Users" => "adminUser.php",
        "Products" => "adminProduct.php",
        "Orders" => "adminOrders.php",       // Placeholder page
        "Reports" => "adminReports.php",     // Placeholder page
        "Logout" => "adminLogout.php"
    ];
    $currentPage = basename($_SERVER['PHP_SELF']); // Get current script name

    foreach ($admin_links as $name => $link) {
        $isActive = ($link === $currentPage) ? 'active' : ''; // Check if it's the current page
        $icon = ''; // Default no icon

        // Assign Icons based on Name
        if ($name === 'Dashboard') $icon = '<i class="bi bi-grid-1x2-fill"></i> ';
        if ($name === 'Users') $icon = '<i class="bi bi-people-fill"></i> ';
        if ($name === 'Products') $icon = '<i class="bi bi-box-seam-fill"></i> ';
        if ($name === 'Orders') $icon = '<i class="bi bi-clipboard-check-fill"></i> '; // Added icon
        if ($name === 'Reports') $icon = '<i class="bi bi-file-earmark-bar-graph-fill"></i> '; // Added icon
        if ($name === 'Logout') $icon = '<i class="bi bi-box-arrow-right"></i> ';

        // Generate the link HTML
        echo "<a href='$link' class='$isActive'>$icon$name</a>";
    }
    ?>
</div>

<div class="main">
    <h1>Welcome, <?php echo $admin_username; ?>!</h1>
</div>

<footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved. Admin Panel.</p>
</footer>

</body>
</html>