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
$pageTitle = "Order Details"; // Default Title

// Initialize data arrays
$orderDetails = null;
$orderItems = [];

$user_id = $_SESSION['user_id']; // Get logged-in user ID

// --- Get Order ID from URL ---
$order_id_from_url = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT);

// --- Define Page Categories and Icons for Sidenav ---
$categories = [ "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php", "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php" ];
$category_icons = [ "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film", "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill", "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill" ];
$currentPage = basename($_SERVER['PHP_SELF']); // userOrderDetails.php

// --- Connect to Database & Fetch Order Details ---
if (!$order_id_from_url) {
    $dbError = "Invalid Order ID specified.";
} else {
    try {
        $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
        $pdo = new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        // --- Fetch Main Order Details (Verify User ID) ---
        $sqlOrder = "
            SELECT *
            FROM Orders
            WHERE OrderID = :order_id AND User_ID = :user_id
            LIMIT 1"; // Ensure only one order is fetched
        $stmtOrder = $pdo->prepare($sqlOrder);
        $stmtOrder->execute([':order_id' => $order_id_from_url, ':user_id' => $user_id]);
        $orderDetails = $stmtOrder->fetch();

        if ($orderDetails) {
            // Order found and belongs to the user, now fetch items
            $pageTitle = "Order Details #" . htmlspecialchars($orderDetails['OrderID']); // Update page title

            $sqlItems = "
                SELECT
                    oi.Quantity, oi.PricePerItem,
                    pt.Product_name
                FROM OrderItems oi
                JOIN ProductTable pt ON oi.ProductID = pt.Product_ID
                WHERE oi.OrderID = :order_id
                ORDER BY pt.Product_name ASC"; // Order items alphabetically
            $stmtItems = $pdo->prepare($sqlItems);
            $stmtItems->execute([':order_id' => $order_id_from_url]);
            $orderItems = $stmtItems->fetchAll();

        } else {
            // Order not found OR does not belong to this user
            $dbError = "Order not found or you do not have permission to view it.";
            $orderDetails = null; // Ensure orderDetails is null if not found/allowed
        }

    } catch (PDOException $e) {
        $dbError = "Database Connection or Query Failed: " . $e->getMessage();
        error_log("User Order Details DB Error (User: $user_id, Order: $order_id_from_url): " . $e->getMessage());
        $orderDetails = null; // Reset on error
        $orderItems = [];
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?> - ABC|DB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    M<link rel="stylesheet" href="css/userOrderDetails.css">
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
        foreach ($categories as $name => $link) {
            $isActive = ''; // No category active on order details page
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
         <a href="abcdb.php" title="About Us" class="<?= ($currentPage === 'abcdb.php') ? 'active' : '' ?>">
             <i class="bi bi-info-circle-fill"></i>
             <span>About Us</span>
        </a>
    </div>
    <div class="logout-section">
        <a href="logout.php" title="Logout"><i class="bi bi-box-arrow-right"></i><span>Logout</span></a>
    </div>
</div><div class="main">
    <div style="text-align: center;"><h2 class="mb-4"><?= $pageTitle ?></h2></div>

    <div id="messageArea">
        <?php if (!empty($dbError)): ?>
            <div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError) ?></div>
            <div class="text-center"><a href="userOrders.php" class="btn btn-secondary">Back to My Orders</a></div>
        <?php endif; ?>
        <?php // Add flash message display if needed ?>
    </div>

    <?php if ($orderDetails): // Only display details if order was found and belongs to user ?>
        <div class="order-details-card">
            <div class="row mb-3">
                <div class="col-md-6">
                    <p><span class="detail-label">Order ID:</span> <span class="detail-value"><?= htmlspecialchars($orderDetails['OrderID']) ?></span></p>
                    <p><span class="detail-label">Order Date:</span> <span class="detail-value"><?= htmlspecialchars(date('F j, Y, g:i a', strtotime($orderDetails['OrderDate']))) ?></span></p>
                </div>
                <div class="col-md-6">
                    <?php
                        // Status class logic
                        $statusClass = 'status-unknown'; $statusText = strtolower($orderDetails['OrderStatus'] ?? 'unknown');
                        if ($statusText === 'pending') $statusClass = 'status-pending'; elseif ($statusText === 'processing') $statusClass = 'status-processing'; elseif ($statusText === 'shipped') $statusClass = 'status-shipped'; elseif ($statusText === 'delivered') $statusClass = 'status-delivered'; elseif ($statusText === 'cancelled') $statusClass = 'status-cancelled';
                    ?>
                    <p><span class="detail-label">Status:</span> <span class="detail-value <?= $statusClass ?>"><?= htmlspecialchars($orderDetails['OrderStatus']) ?></span></p>
                    <p><span class="detail-label">Payment Method:</span> <span class="detail-value"><?= htmlspecialchars($orderDetails['PaymentMethod']) ?></span></p>
                </div>
            </div>

            <div class="address-block mb-4">
                <h5 class="mb-3">Shipping Address</h5>
                <p class="mb-1"><strong><?= htmlspecialchars($orderDetails['ShipName']) ?></strong></p>
                <p class="mb-1"><?= htmlspecialchars($orderDetails['ShipAddress']) ?></p>
                <p class="mb-1"><?= htmlspecialchars($orderDetails['ShipCity']) ?>, <?= htmlspecialchars($orderDetails['ShipState']) ?> <?= htmlspecialchars($orderDetails['ShipZip']) ?></p>
                <p class="mb-0"><?= htmlspecialchars($orderDetails['ShipCountry']) ?></p>
            </div>

            <h5 class="mt-4 mb-3">Order Items</h5>
            <div class="table-responsive">
                <table class="table items-table table-bordered">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th class="text-center">Quantity</th>
                            <th class="text-end">Price Paid</th>
                            <th class="text-end">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($orderItems)): ?>
                            <?php foreach($orderItems as $item):
                                $subtotal = ($item['Quantity'] ?? 0) * ($item['PricePerItem'] ?? 0);
                            ?>
                            <tr>
                                <td><?= htmlspecialchars($item['Product_name'] ?? 'N/A') ?></td>
                                <td class="text-center"><?= htmlspecialchars($item['Quantity'] ?? 0) ?></td>
                                <td class="text-end">₱<?= number_format((float)($item['PricePerItem'] ?? 0), 2) ?></td>
                                <td class="text-end">₱<?= number_format($subtotal, 2) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                             <tr><td colspan="4" class="text-center text-muted">No items found for this order.</td></tr>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr class="table-light fw-bold">
                            <td colspan="3" class="text-end">Grand Total:</td>
                            <td class="text-end">₱<?= number_format((float)($orderDetails['TotalAmount'] ?? 0), 2) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

             <div class="text-center mt-4">
                <a href="userOrders.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Back to My Orders</a>
                <?php /* Optional: Add Reorder or Print button */ ?>
            </div>

        </div> <?php elseif(empty($dbError)): // Order ID was valid but order wasn't found/allowed ?>
         <div class='alert alert-warning text-center' role='alert'>The requested order could not be found or accessed.</div>
         <div class="text-center"><a href="userOrders.php" class="btn btn-secondary">Back to My Orders</a></div>
    <?php endif; ?>

</div><footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved.</p>
</footer>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Auto-hide flash messages if they are ever added
    $(document).ready(function() {
        setTimeout(function() {
            $('#messageArea .alert').fadeOut('slow');
        }, 4000);
    });
</script>

</body>
</html>
<?php
// Close connection if opened
if ($pdo) { $pdo = null; }
?>
