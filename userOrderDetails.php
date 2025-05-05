<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL); // Keep commented out for production
// ini_set('display_errors', 1); // Keep commented out for production
// ***************************************************************

session_start();

// 1. Check User Authentication (Must be logged in)
if (!isset($_SESSION['user_id'])) {
    header("Location: signIn.php"); // Redirect if not logged in
    exit();
}

// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root"; // Your DB username
$password = "";     // Your DB password
$database = "ABC_DB"; // Your DB name
$pdo = null;
$dbError = '';
$pageTitle = "Order Details"; // Default Title
$userFirstName = 'Guest'; // Default greeting

// Initialize data arrays
$orderDetails = null;
$orderItems = [];

$user_id = $_SESSION['user_id']; // Get logged-in user ID

// --- Get Order ID from URL ---
$order_id_from_url = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT);

// --- Define Page Categories and Icons for Sidenav (Needed before including nav) ---
// Ensure these are defined correctly if userNav.php uses them
$categories = [ "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php", "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php" ];
$category_icons = [ "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film", "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill", "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill" ];
$currentPage = basename($_SERVER['PHP_SELF']); // userOrderDetails.php

// --- Connect to Database & Fetch Order Details ---
if (!$order_id_from_url) {
    $dbError = "Invalid Order ID specified.";
} else {
    try {
        // Establish PDO Connection
        $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];
        $pdo = new PDO($dsn, $username, $password, $options);

        // --- Fetch User's First Name for Greeting (Needed for Nav) ---
        try {
            // Use correct Users table
            $stmtName = $pdo->prepare("SELECT First_name FROM Users WHERE UserID = :userId LIMIT 1");
            $stmtName->bindParam(':userId', $user_id, PDO::PARAM_INT); // Use logged-in user ID
            $stmtName->execute();
            $fetchedName = $stmtName->fetchColumn();
            $userFirstName = $fetchedName ? htmlspecialchars($fetchedName, ENT_QUOTES, 'UTF-8') : htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');
        } catch (PDOException $nameError) {
            error_log("Error fetching user first name (Order Details Page - UserID: {$user_id}): " . $nameError->getMessage());
            $userFirstName = htmlspecialchars($_SESSION['username'] ?? 'Guest', ENT_QUOTES, 'UTF-8'); // Fallback
        }

        // --- Fetch Main Order Details (Verify User ID matches session user_id) ---
        $sqlOrder = "
            SELECT *
            FROM Orders
            WHERE OrderID = :order_id AND UserID = :user_id -- Ensures user owns this order
            LIMIT 1";
        $stmtOrder = $pdo->prepare($sqlOrder);
        $stmtOrder->execute([':order_id' => $order_id_from_url, ':user_id' => $user_id]);
        $orderDetails = $stmtOrder->fetch();

        if ($orderDetails) {
            // Order found and belongs to the user, now fetch items
            $pageTitle = "Order Details #" . htmlspecialchars($orderDetails['OrderID']); // Update page title

            // Fetch Order Items
            $sqlItems = "
                SELECT
                    oi.Quantity, oi.PricePerItem, oi.LineTotal, -- Include LineTotal
                    pt.Product_name, pt.Product_ID -- Include Product_ID
                FROM OrderItems oi
                JOIN ProductTable pt ON oi.ProductID = pt.Product_ID
                WHERE oi.OrderID = :order_id
                ORDER BY pt.Product_name ASC";
            $stmtItems = $pdo->prepare($sqlItems);
            $stmtItems->execute([':order_id' => $order_id_from_url]);
            $orderItems = $stmtItems->fetchAll();

        } else {
            // Order not found OR does not belong to this user
            $dbError = "Order not found or you do not have permission to view it.";
            $orderDetails = null; // Ensure orderDetails is null
        }

    } catch (PDOException $e) {
        $dbError = "Database Connection or Query Failed: " . $e->getMessage();
        error_log("User Order Details DB Error (User: $user_id, Order: $order_id_from_url): " . $e->getMessage());
        $orderDetails = null; // Reset on error
        $orderItems = [];
        $pdo = null; // Nullify PDO object on connection error
    }
}

// --- Include Navigation ---
// *** UPDATED: Corrected potential typo in filename ***
// *** CRITICAL: Assumes userNav.php outputs DOCTYPE, head, opening body, header, sidenav ***
// *** Verify the filename is correct (userNav.php or customerNav.php?) ***
require 'userNav.php';
// *****************************************************************************

// --- Main Page Content Starts Here ---
// Removed duplicate <!DOCTYPE>, <html>, <head>, <body> tags
?>

<div class="main"> <?php /* Assuming .main container is started in userNav.php */ ?>
    <div style="text-align: center;"><h2 class="mb-4"><?= htmlspecialchars($pageTitle) ?></h2></div>

    <div class="container-fluid">
        <div class="row justify-content-center">
            <div class="col-lg-10 col-xl-9">
                <div id="messageArea" class="mb-3">
                    <?php if (!empty($dbError)): ?>
                        <div class='alert alert-danger text-center' role='alert'>
                            <?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?>
                            <br><a href="userOrders.php" class="btn btn-sm btn-secondary mt-2">Back to My Orders</a>
                        </div>
                    <?php endif; ?>
                    <?php // Add flash message display if needed (e.g., for order cancellation feature) ?>
                </div>

                <?php if ($orderDetails && !$dbError): // Display details only if order was found and belongs to user ?>
                    <div class="order-details-card card shadow-sm bg-white rounded p-4">
                         <div class="card-header bg-light mb-4">
                             <h4 class="mb-0">Order Summary</h4>
                         </div>
                        <div class="card-body">
                            <div class="row mb-4 pb-3 border-bottom">
                                <div class="col-md-6">
                                    <p><span class="detail-label">Order ID:</span> <span class="detail-value fw-bold"><?= htmlspecialchars($orderDetails['OrderID']) ?></span></p>
                                    <p class="mb-md-0"><span class="detail-label">Order Date:</span> <span class="detail-value"><?= htmlspecialchars(date('F j, Y, g:i a', strtotime($orderDetails['OrderDate']))) ?></span></p>
                                </div>
                                <div class="col-md-6 text-md-end">
                                    <?php
                                        // Status class logic (ensure CSS exists for these classes)
                                        $statusClass = 'status-unknown';
                                        $statusText = strtolower($orderDetails['OrderStatus'] ?? 'unknown');
                                        if ($statusText === 'pending') $statusClass = 'status-pending';
                                        elseif ($statusText === 'processing') $statusClass = 'status-processing';
                                        elseif ($statusText === 'shipped') $statusClass = 'status-shipped';
                                        elseif ($statusText === 'delivered') $statusClass = 'status-delivered';
                                        elseif ($statusText === 'cancelled') $statusClass = 'status-cancelled';
                                    ?>
                                    <p><span class="detail-label">Status:</span> <span class="detail-value badge rounded-pill p-2 fs-6 <?= $statusClass ?>"><?= htmlspecialchars($orderDetails['OrderStatus']) ?></span></p>
                                    <p class="mb-0"><span class="detail-label">Payment Method:</span> <span class="detail-value"><?= htmlspecialchars($orderDetails['PaymentMethod'] ?? 'N/A') ?></span></p>
                                </div>
                            </div>

                            <div class="address-block mb-4">
                                <h5 class="mb-3"><i class="bi bi-truck"></i> Shipping Address</h5>
                                <p class="mb-1"><strong>Recipient:</strong> <?= htmlspecialchars($orderDetails['ShipName']) ?></p>
                                <p class="mb-1"><?= htmlspecialchars($orderDetails['ShipStreetAddress'] ?? 'N/A') ?></p>
                                <p class="mb-1"><?= htmlspecialchars($orderDetails['ShipBarangay'] ?? 'N/A') ?>, <?= htmlspecialchars($orderDetails['ShipCity'] ?? 'N/A') ?></p>
                                <p class="mb-1"><?= htmlspecialchars($orderDetails['ShipProvince'] ?? 'N/A') ?>, <?= htmlspecialchars($orderDetails['ShipZipCode'] ?? 'N/A') ?></p>
                                </div>

                            <h5 class="mt-4 mb-3"><i class="bi bi-box-seam"></i> Order Items</h5>
                            <div class="table-responsive">
                                <table class="table items-table table-bordered table-hover align-middle">
                                    <thead class="table-light">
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
                                                // Use LineTotal from DB if available (it's GENERATED), otherwise calculate
                                                $subtotal = $item['LineTotal'] ?? (($item['Quantity'] ?? 0) * ($item['PricePerItem'] ?? 0));
                                            ?>
                                            <tr>
                                                <td><?= htmlspecialchars($item['Product_name'] ?? 'N/A') ?></td>
                                                <td class="text-center"><?= htmlspecialchars($item['Quantity'] ?? 0) ?></td>
                                                <td class="text-end">₱<?= number_format((float)($item['PricePerItem'] ?? 0), 2) ?></td>
                                                <td class="text-end">₱<?= number_format((float)$subtotal, 2) ?></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                             <tr><td colspan="4" class="text-center text-muted p-3 fst-italic">No items found for this order record.</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                    <tfoot>
                                        <tr class="table-dark fw-bold">
                                            <td colspan="3" class="text-end">Grand Total:</td>
                                            <td class="text-end fs-5">₱<?= number_format((float)($orderDetails['TotalAmount'] ?? 0), 2) ?></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>

                            <div class="text-center mt-4 pt-3 border-top">
                                <a href="userOrders.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left-circle"></i> Back to My Orders</a>
                                <?php /* Optional: Add Reorder or Print button */ ?>
                            </div>
                        </div> </div> <?php elseif(empty($dbError)): // Order ID was valid but order wasn't found / allowed ?>
                    <div class='alert alert-warning text-center' role='alert'>
                        The requested order could not be found or accessed.
                        <br><a href="userOrders.php" class="btn btn-sm btn-secondary mt-2">Back to My Orders</a>
                    </div>
                <?php endif; ?>

            </div> </div> </div> </div> <?php // Footer should be included in userNav.php ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Auto-hide flash messages if added via session
    document.addEventListener('DOMContentLoaded', function() {
        const messageArea = document.getElementById('messageArea');
        if (messageArea) {
             const alerts = messageArea.querySelectorAll('.alert-dismissible');
             alerts.forEach(function(alert) {
                 setTimeout(() => {
                    if (document.body.contains(alert)) { // Check if still exists
                        const alertInstance = bootstrap.Alert.getOrCreateInstance(alert);
                        if (alertInstance) {
                            alertInstance.close();
                        }
                    }
                 }, 5000); // 5 seconds
             });
        }
    });
</script>

<?php // Ensure closing body/html tags are handled by userNav.php ?>

<?php
// Close connection if opened
if ($pdo) {
    $pdo = null;
}
?>