<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ***************************************************************

session_start();

// 1. Check User Authentication
if (!isset($_SESSION['user_id'])) {
    header("Location: signIn.php"); // Redirect if not logged in
    exit();
}

// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root"; // Use your actual DB username
$password = "";     // Use your actual DB password
$database = "ABC_DB"; // Make sure this matches your DB name
$pdo = null;
$dbError = '';

// --- Define statuses ---
// Statuses considered "Current" for the user view
$currentStatuses = ['Pending', 'Processing', 'Shipped'];
// Statuses considered "History" for the user view
$historyStatuses = ['Delivered', 'Cancelled'];

// Initialize data arrays
$currentOrders = [];
$historyOrders = [];

$user_id = $_SESSION['user_id']; // Get logged-in user ID

// --- Connect to Database & Fetch User's Orders ---
try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    // --- Fetch Current Orders ---
    // Select necessary columns directly from the Orders table
    $inPlaceholdersCurrent = implode(',', array_fill(0, count($currentStatuses), '?'));
    $sqlCurrent = "
        SELECT OrderID, OrderDate, TotalAmount, OrderStatus, PaymentMethod
        FROM Orders
        WHERE User_ID = ? AND OrderStatus IN ($inPlaceholdersCurrent)
        ORDER BY OrderDate DESC";
    $stmtCurrent = $pdo->prepare($sqlCurrent);
    // Bind User_ID first, then spread the statuses array
    $paramsCurrent = array_merge([$user_id], $currentStatuses);
    $stmtCurrent->execute($paramsCurrent);
    $currentOrders = $stmtCurrent->fetchAll();

    // --- Fetch Order History ---
    $inPlaceholdersHistory = implode(',', array_fill(0, count($historyStatuses), '?'));
    $sqlHistory = "
        SELECT OrderID, OrderDate, TotalAmount, OrderStatus, PaymentMethod
        FROM Orders
        WHERE User_ID = ? AND OrderStatus IN ($inPlaceholdersHistory)
        ORDER BY OrderDate DESC";
    $stmtHistory = $pdo->prepare($sqlHistory);
    // Bind User_ID first, then spread the statuses array
    $paramsHistory = array_merge([$user_id], $historyStatuses);
    $stmtHistory->execute($paramsHistory);
    $historyOrders = $stmtHistory->fetchAll();


} catch (PDOException $e) {
    $dbError = "Database Connection or Query Failed: " . $e->getMessage();
    error_log("User Orders Page DB Error (User ID: $user_id): " . $e->getMessage());
    $currentOrders = []; // Ensure arrays are empty on error
    $historyOrders = [];
}

// --- Sidenav Data ---
$categories = [ "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php", "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php" ];
$category_icons = [ "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film", "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill", "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill" ];
$currentPage = basename($_SERVER['PHP_SELF']); // Should be userOrders.php

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Orders - ABC|DB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet"> <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link rel="stylesheet" href="css/userOrders.css">
</head>
<body>

<header>
    <div class="header-left"></div> <div class="header-right">
        <a href="userCart.php" class="nav-button <?= ($currentPage === 'userCart.php') ? 'active' : '' ?>" aria-label="View Cart"><i class="bi bi-cart"></i> Cart</a>
        <a href="userOrders.php" class="nav-button active" aria-label="My Orders"><i class="bi bi-box-seam"></i> Orders</a>
        <a href="userAcc.php" class="nav-button <?= ($currentPage === 'userAcc.php') ? 'active' : '' ?>" aria-label="My Account"><i class="bi bi-person-fill"></i> Account</a>
    </div>
</header>

<div class="sidenav">
    <div class="logo-container"><a href="Home2.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a></div>
    <div class="sidenav-links">
        <?php
        // Category Links
        foreach ($categories as $name => $link) {
            $isActive = ''; // No category active on orders page
            $iconClass = $category_icons[$name] ?? $category_icons['Default'];
            echo "<a href='$link' class='$isActive' title='" . htmlspecialchars($name) . "'>";
            echo "<i class='$iconClass'></i>";
            echo "<span>" . htmlspecialchars($name) . "</span>";
            echo "</a>";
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
</div><div class="main">
    <div style="text-align: center;"><h2>My Orders</h2></div>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?><div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError) ?></div><?php endif; ?>
        <?php // Add flash message display if needed from other actions ?>
    </div>

    <?php if (!$pdo && empty($dbError)): ?>
        <div class='alert alert-warning text-center' role='alert'>Cannot load order history due to a database connection issue.</div>
    <?php else: ?>

        <h3><i class="bi bi-truck"></i> Current Orders</h3>
        <div class="table-container mb-5">
            <div class="table-responsive">
                <table id="currentOrdersTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                    <thead class="table-dark">
                        <tr>
                            <th>Order ID</th>
                            <th>Date Placed</th>
                            <th class="text-end">Total Amount</th>
                            <th>Payment Method</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($currentOrders)): ?>
                            <?php foreach ($currentOrders as $order):
                                // ... (PHP logic to set $statusClass etc.) ...
                                $statusClass = 'status-unknown'; $statusText = strtolower($order['OrderStatus'] ?? 'unknown'); if ($statusText === 'pending') $statusClass = 'status-pending'; elseif ($statusText === 'processing') $statusClass = 'status-processing'; elseif ($statusText === 'shipped') $statusClass = 'status-shipped';
                            ?>
                                <tr>
                                    <td><?= htmlspecialchars($order['OrderID']) ?></td>
                                    <td><?= htmlspecialchars(date("M d, Y H:i", strtotime($order['OrderDate']))) ?></td>
                                    <td class="text-end">₱<?= number_format($order['TotalAmount'], 2) ?></td>
                                    <td><?= htmlspecialchars($order['PaymentMethod']) ?></td>
                                    <td><span class="<?= $statusClass ?>"><?= htmlspecialchars($order['OrderStatus']) ?></span></td>
                                    <td><a href="userOrderDetails.php?order_id=<?= htmlspecialchars($order['OrderID']) ?>" class="btn btn-outline-info btn-sm" title="View Order Details"><i class="bi bi-eye-fill"></i> Details</a></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php elseif (empty($dbError)): ?>
                             <tr>
                                 <td class="text-center text-muted" style="font-style: italic;">You have no current orders (Pending, Processing, or Shipped).</td>
                                 <td></td> <td></td> <td></td> <td></td> <td></td> </tr>
                        <?php endif; ?>
                    </tbody>                </table>
            </div>
        </div>

        <h3><i class="bi bi-check-circle-fill"></i> Order History</h3>
         <div class="table-container">
            <div class="table-responsive">
                <table id="historyOrdersTable" class="table table-striped table-bordered table-hover" style="width:100%;">
                    <thead class="table-dark">
                        <tr>
                            <th>Order ID</th>
                            <th>Date Placed</th>
                            <th class="text-end">Total Amount</th>
                            <th>Payment Method</th>
                            <th>Final Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($historyOrders)): ?>
                            <?php foreach ($historyOrders as $order):
                                $statusClass = 'status-unknown'; $statusText = strtolower($order['OrderStatus'] ?? 'unknown');
                                if ($statusText === 'delivered') $statusClass = 'status-delivered';
                                elseif ($statusText === 'cancelled') $statusClass = 'status-cancelled';
                            ?>
                                <tr>
                                    <td><?= htmlspecialchars($order['OrderID']) ?></td>
                                    <td><?= htmlspecialchars(date("M d, Y H:i", strtotime($order['OrderDate']))) ?></td>
                                    <td class="text-end">₱<?= number_format($order['TotalAmount'], 2) ?></td>
                                    <td><?= htmlspecialchars($order['PaymentMethod']) ?></td>
                                    <td><span class="<?= $statusClass ?>"><?= htmlspecialchars($order['OrderStatus']) ?></span></td>
                                    <td>
                                        <a href="userOrderDetails.php?order_id=<?= htmlspecialchars($order['OrderID']) ?>" class="btn btn-outline-info btn-sm" title="View Order Details">
                                           <i class="bi bi-eye-fill"></i> Details
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                             <tr>
                                 <td class="text-center text-muted" style="font-style: italic;">You have no past orders (Delivered or Cancelled).</td>
                                 <td></td> <td></td> <td></td> <td></td> <td></td> </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <?php endif; // End outer if($pdo) check ?>

</div><footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved.</p>
</footer>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

<script>
    $(document).ready(function() {
        // Auto-hide flash messages if needed from other actions
        setTimeout(function() {
            $('#messageArea .alert').fadeOut('slow');
        }, 4000);

        // Initialize DataTables
        $('#currentOrdersTable').DataTable({
             "pageLength": 10,
             "order": [[ 1, 'desc' ]], // Sort by Order Date desc
             "columnDefs": [ { "orderable": false, "targets": 5 } ], // Disable sorting on Actions
             "language": { "search": "Filter current orders:" }
        });

        $('#historyOrdersTable').DataTable({
             "pageLength": 10,
             "order": [[ 1, 'desc' ]], // Sort by Order Date desc
             "columnDefs": [ { "orderable": false, "targets": 5 } ], // Disable sorting on Actions
              "language": { "search": "Filter order history:" }
        });
    });
</script>

</body>
</html>
<?php
// Close connection if opened
if ($pdo) { $pdo = null; }
?>