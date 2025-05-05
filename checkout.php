<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL); // Keep commented out for production
// ini_set('display_errors', 1); // Keep commented out for production
// ***************************************************************

session_start();

// 1. Check User Authentication (Using user_id set by signIn.php)
if (!isset($_SESSION['user_id'])) {
    header("Location: signIn.php");
    exit();
}

// --- Page Specific Configuration ---
$pageTitle = "Checkout - ABC|DB"; // Title for this page

// --- Configuration & DB Connection ---
$host = "localhost";
$username = "root"; // !!! REPLACE with your DB username !!!
$password = "";     // !!! REPLACE with your DB password !!!
$database = "ABC_DB"; // Your DB name
$pdo = null;
$dbError = '';
$userFirstName = 'Guest'; // Default greeting

// --- Define Page Categories and Icons for Sidenav ---
// Ensure these are defined correctly if userNav.php uses them
$categories = [ "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php", "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php" ];
$category_icons = [ "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film", "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill", "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill" ];
$currentPage = basename($_SERVER['PHP_SELF']); // checkout.php
// --- End Sidenav Data ---

$totalAmount = 0.00;
$detailedCartItems = []; // Holds items VALID for display/order summary
$message = '';             // User feedback message
$messageType = 'error';    // Type of message ('success' or 'error')
$userId = $_SESSION['user_id'];
$cartIsEmptyOrInvalid = true; // Assume cart is initially empty or invalid
$shippingFee = 0.00; // Define shipping fee

try {
    // Establish PDO connection
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, $username, $password, $options);

    // --- Fetch User's First Name for Greeting (Needed for Nav) ---
    try {
        // Use correct Users table
        $stmtName = $pdo->prepare("SELECT First_name FROM Users WHERE UserID = :userId LIMIT 1");
        $stmtName->bindParam(':userId', $userId, PDO::PARAM_INT);
        $stmtName->execute();
        $fetchedName = $stmtName->fetchColumn();
        $userFirstName = $fetchedName ? htmlspecialchars($fetchedName, ENT_QUOTES, 'UTF-8') : htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');
    } catch (PDOException $nameError) {
        error_log("Error fetching user first name (Checkout Page - UserID: {$userId}): " . $nameError->getMessage());
        $userFirstName = htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8'); // Fallback
    }

    // --- Fetch Cart Items and Product Details (Initial Load Check) ---
    $stmtCartCheck = $pdo->prepare("
        SELECT
            c.Product_ID, c.Quantity, pt.Product_name AS ProductName,
            pt.Price AS ProductPrice, pt.StockQuantity
        FROM CartTable c
        JOIN ProductTable pt ON c.Product_ID = pt.Product_ID
        WHERE c.UserID = ? AND pt.IsActive = TRUE
    ");
    $stmtCartCheck->execute([$userId]);
    $initialCartItems = $stmtCartCheck->fetchAll();

    // --- Calculate Subtotal Amount & Check Stock (Initial Load) ---
    $subTotalAmount = 0.00; // Use subtotal for items
    if (!empty($initialCartItems)) {
        $validItems = [];
        foreach ($initialCartItems as $item) {
            $stock = $item['StockQuantity'] ?? 0;
            $quantityInCart = $item['Quantity'] ?? 0;
            if ($stock > 0 && $quantityInCart > 0) {
                $quantityToCalculate = min($quantityInCart, $stock);
                if (isset($item['ProductPrice']) && is_numeric($item['ProductPrice'])) {
                    $subTotalAmount += $item['ProductPrice'] * $quantityToCalculate; // Calculate item subtotal
                    $item['QuantityForOrder'] = $quantityToCalculate;
                    $validItems[] = $item;
                    $cartIsEmptyOrInvalid = false;
                } else { error_log("Invalid price User {$userId}, Product " . ($item['Product_ID'] ?? 'N/A')); }
            } else { error_log("OOS/Invalid qty User {$userId}, Product " . ($item['Product_ID'] ?? 'N/A')); }
        }
        $detailedCartItems = $validItems;
        if(empty($detailedCartItems) && !empty($initialCartItems)) {
             $cartIsEmptyOrInvalid = true;
             if ($_SERVER["REQUEST_METHOD"] !== "POST") {
                $message = "Your cart contains items that are currently out of stock or unavailable. Please update your cart.";
                $messageType = 'error';
             }
        }
    }
    // Calculate final total including shipping
    $totalAmount = $subTotalAmount + $shippingFee;


    // --- Handle Checkout Form Submission ---
    if ($_SERVER["REQUEST_METHOD"] == "POST") {

        // --- Re-fetch cart items inside POST to prevent race conditions ---
        $stmtCartCheck->execute([$userId]);
        $currentCartItems = $stmtCartCheck->fetchAll();
        $postSubTotalAmount = 0; // Recalculate post subtotal
        $validItemsForOrder = [];
        $postCartIsEmptyOrInvalid = true;

        if (!empty($currentCartItems)) {
             foreach ($currentCartItems as $item) {
                 $stock = $item['StockQuantity'] ?? 0;
                 $quantityInCart = $item['Quantity'] ?? 0;
                 if ($stock > 0 && $quantityInCart > 0) {
                     $quantityToCalculate = min($quantityInCart, $stock);
                     if (isset($item['ProductPrice']) && is_numeric($item['ProductPrice'])) {
                         $postSubTotalAmount += $item['ProductPrice'] * $quantityToCalculate; // Recalculate subtotal
                         $item['QuantityForOrder'] = $quantityToCalculate;
                         $validItemsForOrder[] = $item;
                         $postCartIsEmptyOrInvalid = false;
                     }
                 }
             }
             if(empty($validItemsForOrder)) $postCartIsEmptyOrInvalid = true;
        }
        // Recalculate final total for POST
        $postTotalAmount = $postSubTotalAmount + $shippingFee;
        // --- End re-fetch and recalculation ---

        // Get form data
        $name = trim($_POST['name'] ?? '');
        $street_address = trim($_POST['street_address'] ?? '');
        $barangay = trim($_POST['barangay'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $province = trim($_POST['province'] ?? '');
        $zip = trim($_POST['zip'] ?? '');
        $paymentMethod = trim($_POST['payment-method'] ?? '');

        // Validate required fields AND check if cart is still valid
        if ($name && $street_address && $barangay && $city && $province && $zip && $paymentMethod && !$postCartIsEmptyOrInvalid) {

            $paymentSuccessful = true; // <<< Payment Gateway Placeholder

            if ($paymentSuccessful) {
                $pdo->beginTransaction();
                $newOrderId = null;
                try {
                    // Create Order Record (using correct column names & POST total)
                    $sqlOrderInsert = "INSERT INTO Orders (
                                            UserID, OrderDate, TotalAmount, ShipName, ShipStreetAddress, ShipBarangay,
                                            ShipCity, ShipProvince, ShipZipCode, OrderStatus,
                                            PaymentMethod, PaymentStatus
                                            -- Add ShippingFee column here if you add it to DB
                                        ) VALUES (
                                            :userId, NOW(), :totalAmount, :shipName, :shipStreetAddress, :shipBarangay,
                                            :shipCity, :shipProvince, :shipZipCode, 'Processing',
                                            :paymentMethod, 'Paid'
                                            -- Add :shippingFee here if added to DB
                                        )";

                    $orderStmt = $pdo->prepare($sqlOrderInsert);
                    $orderStmt->execute([
                        ':userId' => $userId,
                        ':totalAmount' => $postTotalAmount, // Use recalculated total
                        ':shipName' => $name,
                        ':shipStreetAddress' => $street_address,
                        ':shipBarangay' => $barangay,
                        ':shipCity' => $city,
                        ':shipProvince' => $province,
                        ':shipZipCode' => $zip,
                        ':paymentMethod' => $paymentMethod
                        // ':shippingFee => $shippingFee // Add if column exists
                    ]);
                    $newOrderId = $pdo->lastInsertId();

                    // Create OrderItems Records
                    $orderItemsStmt = $pdo->prepare("INSERT INTO OrderItems (OrderID, ProductID, Quantity, PricePerItem) VALUES (?, ?, ?, ?)");
                    // Update Product Stock
                    $stockUpdateStmt = $pdo->prepare("UPDATE ProductTable SET StockQuantity = GREATEST(0, StockQuantity - :quantity) WHERE Product_ID = :productId");

                    foreach ($validItemsForOrder as $item) {
                        $productId = $item['Product_ID'] ?? null;
                        $quantityForOrder = $item['QuantityForOrder'] ?? 0;
                        $price = $item['ProductPrice'] ?? 0;

                        if ($productId && $quantityForOrder > 0 && is_numeric($price)) {
                            $orderItemsStmt->execute([$newOrderId, $productId, $quantityForOrder, $price]);
                            $stockUpdateStmt->execute([':quantity' => $quantityForOrder, ':productId' => $productId]);
                            if ($stockUpdateStmt->rowCount() == 0) { error_log("Stock update issue: Prod={$productId} Ord={$newOrderId}."); }
                        } else { error_log("Skipping invalid item: Order #{$newOrderId}: Prod={$productId}, Qty={$quantityForOrder}, Price={$price}"); }
                    }

                    // Clear User's Cart
                    $clearCartStmt = $pdo->prepare("DELETE FROM CartTable WHERE UserID = ?");
                    $clearCartStmt->execute([$userId]);

                    $pdo->commit();

                    $message = "Thank you, " . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . "! Your Order #{$newOrderId} has been placed successfully.";
                    $messageType = 'success';
                    $detailedCartItems = [];
                    $totalAmount = 0.00; // Reset display total
                    $subTotalAmount = 0.00; // Reset display subtotal
                    $cartIsEmptyOrInvalid = true;

                } catch (Exception $orderError) {
                    if($pdo->inTransaction()) { $pdo->rollBack(); }
                    $detailedError = $orderError->getMessage();
                    error_log("Order Processing Error User {$userId}, OrderID attempt " . ($newOrderId ?? 'N/A') . ": " . $detailedError);
                    $message = "There was an error processing your order (Code: DB-PROC). Please review your cart and details, then try again or contact support.";
                    $messageType = 'error';
                    // Keep items/totals for redisplay on error
                    $detailedCartItems = $validItemsForOrder;
                    $subTotalAmount = $postSubTotalAmount; // Keep calculated subtotal
                    $totalAmount = $postTotalAmount; // Keep calculated total
                    $cartIsEmptyOrInvalid = $postCartIsEmptyOrInvalid;
                }
            } else { // Payment Failed
                $message = "Payment failed. Please check payment details.";
                $messageType = 'error';
                $detailedCartItems = $validItemsForOrder;
                $subTotalAmount = $postSubTotalAmount;
                $totalAmount = $postTotalAmount;
                $cartIsEmptyOrInvalid = $postCartIsEmptyOrInvalid;
            }

        } elseif ($postCartIsEmptyOrInvalid && $_SERVER["REQUEST_METHOD"] == "POST") {
            $message = "Your cart seems to be empty or contains only out-of-stock items. Cannot place the order. Please review your cart.";
            $messageType = 'error';
            $detailedCartItems = [];
            $totalAmount = 0.00;
            $subTotalAmount = 0.00;
            $cartIsEmptyOrInvalid = true;
        } else if ($_SERVER["REQUEST_METHOD"] == "POST") { // Required form fields were missing
            $message = "Please fill in all required shipping and payment fields.";
            $messageType = 'error';
            $detailedCartItems = $validItemsForOrder ?? $detailedCartItems;
            $subTotalAmount = $postSubTotalAmount ?? $subTotalAmount;
            $totalAmount = $postTotalAmount ?? $totalAmount;
            $cartIsEmptyOrInvalid = $postCartIsEmptyOrInvalid ?? $cartIsEmptyOrInvalid;
        }
    } // End of POST handling

} catch (PDOException $e) {
    $dbError = "Database error encountered: " . $e->getMessage();
    error_log("Checkout Page DB Error: " . $e->getMessage());
    $detailedCartItems = [];
    $totalAmount = 0.00;
    $subTotalAmount = 0.00;
    $cartIsEmptyOrInvalid = true;
    $pdo = null; // Ensure PDO is null
}

// --- Include Navigation ---
// *** Assumes userNav.php outputs DOCTYPE, head, body start, header, sidenav ***
require 'userNav.php';
// *****************************************************************************
?>

<?php // --- Main Page Content Starts Here --- ?>

<div class="main"> <?php /* Assuming .main container is started in userNav.php */ ?>
     <div class="container-fluid mt-4">
         <div class="row g-4"> <?php // Add gutter between columns ?>

            <div class="col-lg-7 col-md-6 order-md-first"> <?php // Form takes more space on large screens ?>
                 <div class="checkout-form-card card"> <?php // Wrap form in a card ?>
                    <div class="card-header bg-light">
                        <h2 class="h4 mb-0"><i class="bi bi-person-lines-fill"></i> Shipping & Payment Details</h2>
                    </div>
                    <div class="card-body p-4">
                        <?php if (!empty($dbError)): ?>
                            <div class='alert alert-danger'><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></div>
                        <?php endif; ?>
                        <?php if ($message): ?>
                            <div class="message alert alert-dismissible fade show <?= $messageType === 'success' ? 'alert-success' : 'alert-danger' ?>" role="alert">
                                <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
                                 <?php if ($messageType === 'success'): ?>
                                     <hr><a href="userOrders.php" class="alert-link fw-bold">View My Orders</a>
                                 <?php endif; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        <?php endif; ?>

                        <?php
                        // Determine if the form should be shown
                        $isSuccessPost = ($_SERVER["REQUEST_METHOD"] === "POST" && $messageType === 'success');
                        $showForm = !$isSuccessPost && !$cartIsEmptyOrInvalid;

                        if ($showForm) {
                        ?>
                            <form action="checkout.php" method="POST" id="checkoutForm" class="needs-validation" novalidate>
                                <h4 class="mb-3">Shipping Address</h4>
                                <div class="row g-3">
                                    <div class="col-12">
                                        <label for="name" class="form-label">Full Name</label>
                                        <input type="text" id="name" name="name" class="form-control" required value="<?= htmlspecialchars($_POST['name'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                        <div class="invalid-feedback">Full name is required.</div>
                                    </div>

                                    <div class="col-12">
                                        <label for="street_address" class="form-label">Street Address</label>
                                        <input type="text" id="street_address" name="street_address" class="form-control" required placeholder="House No., Street Name" value="<?= htmlspecialchars($_POST['street_address'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                        <div class="invalid-feedback">Street address is required.</div>
                                    </div>

                                    <div class="col-md-6">
                                        <label for="barangay" class="form-label">Barangay</label>
                                        <input type="text" id="barangay" name="barangay" class="form-control" required value="<?= htmlspecialchars($_POST['barangay'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                        <div class="invalid-feedback">Barangay is required.</div>
                                    </div>

                                    <div class="col-md-6">
                                        <label for="city" class="form-label">City / Municipality</label>
                                        <input type="text" id="city" name="city" class="form-control" required value="<?= htmlspecialchars($_POST['city'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                        <div class="invalid-feedback">City / Municipality is required.</div>
                                    </div>

                                    <div class="col-md-6">
                                        <label for="province" class="form-label">Province</label>
                                        <input type="text" id="province" name="province" class="form-control" required value="<?= htmlspecialchars($_POST['province'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                        <div class="invalid-feedback">Province is required.</div>
                                    </div>

                                    <div class="col-md-6">
                                        <label for="zip" class="form-label">ZIP Code</label>
                                        <input type="text" id="zip" name="zip" class="form-control" required pattern="\d{4,10}" maxlength="10" value="<?= htmlspecialchars($_POST['zip'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                        <div class="invalid-feedback">Valid ZIP Code required.</div>
                                    </div>
                                    </div> <hr class="my-4">

                                <h4 class="mb-3">Payment</h4>
                                <div class="mb-4">
                                     <label for="payment-method" class="form-label">Payment Method</label>
                                     <select id="payment-method" name="payment-method" class="form-select" required>
                                         <option value="" <?= (!isset($_POST['payment-method']) || $_POST['payment-method'] == '') ? 'selected' : ''; ?>>-- Select Method --</option>
                                         <option value="CashOnDelivery" <?= (isset($_POST['payment-method']) && $_POST['payment-method'] == 'CashOnDelivery') ? 'selected' : ''; ?>>Cash on Delivery (COD)</option>
                                         <option value="GCash" <?= (isset($_POST['payment-method']) && $_POST['payment-method'] == 'GCash') ? 'selected' : ''; ?>>GCash (Placeholder)</option>
                                     </select>
                                     <div class="invalid-feedback">Please select a payment method.</div>
                                 </div>

                                <hr class="my-4">

                                <div class="d-grid">
                                    <button type="submit" class="btn btn-primary btn-lg" <?php if ($cartIsEmptyOrInvalid) echo 'disabled'; ?> >
                                        <i class="bi bi-lock-fill"></i> Place Order (₱<?= number_format($totalAmount, 2) ?>)
                                    </button>
                                     <?php if ($cartIsEmptyOrInvalid): ?>
                                        <small class="text-center text-danger mt-2">Cannot place order, cart is empty or invalid.</small>
                                     <?php endif; ?>
                                </div>
                            </form>
                        <?php
                        } elseif ($cartIsEmptyOrInvalid && !$isSuccessPost) {
                             // Cart is empty/invalid on page load or after failed POST
                             echo '<div class="alert alert-warning text-center">Your cart is empty or contains only out-of-stock items. <a href="userCart.php" class="alert-link">Return to Cart</a> to make changes.</div>';
                             echo '<div class="text-center mt-3"><a href="page1.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Continue Shopping</a></div>';
                        } elseif ($isSuccessPost) {
                             // Order was successful, message shown above
                             echo '<div class="text-center mt-3"><a href="page1.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Continue Shopping</a></div>';
                        }
                        ?>
                    </div></div></div><div class="col-lg-5 col-md-6">
                 <div class="order-summary-card card"> <?php // Wrap summary in a card ?>
                    <div class="card-header bg-light">
                         <h3 class="h5 mb-0"><i class="bi bi-basket3-fill"></i> Order Summary</h3>
                    </div>
                    <div class="card-body p-4">
                        <?php if (!empty($detailedCartItems)): ?>
                             <ul class="list-unstyled mb-3">
                                <?php foreach ($detailedCartItems as $item): ?>
                                    <li class="d-flex justify-content-between py-2 border-bottom">
                                        <div>
                                            <span class="d-block"><?= htmlspecialchars($item['ProductName'] ?? 'N/A'); ?></span>
                                            <small class="text-muted">Qty: <?= (int)($item['QuantityForOrder'] ?? 0); ?></small>
                                        </div>
                                        <span class="text-muted">
                                            ₱<?php
                                                $qtyForSubtotal = $item['QuantityForOrder'] ?? 0;
                                                $price = $item['ProductPrice'] ?? 0;
                                                $subtotal = is_numeric($price) ? $price * $qtyForSubtotal : 0;
                                                echo number_format($subtotal, 2);
                                            ?>
                                        </span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <hr>
                            <div class="summary-line d-flex justify-content-between mb-2">
                                <span>Subtotal:</span>
                                <span>₱<?= number_format($subTotalAmount, 2); ?></span>
                            </div>
                            <div class="summary-line d-flex justify-content-between mb-2">
                                <span>Shipping Fee:</span>
                                <span>₱<?= number_format($shippingFee, 2); ?></span>
                            </div>
                            <div class="total d-flex justify-content-between fw-bold mt-3 pt-2 border-top fs-5">
                                <span>Total Amount:</span>
                                <span>₱<?= number_format($totalAmount, 2); ?></span>
                            </div>
                        <?php else: ?>
                            <?php if (!$isSuccessPost): // Don't show empty message after success ?>
                                <p class="text-center text-muted p-3 fst-italic">Your cart is currently empty.</p>
                                <div class="text-center"><a href="page1.php">Continue shopping?</a></div>
                            <?php else: ?>
                                 <p class="text-center text-muted p-3 fst-italic">Order placed.</p>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div></div></div></div> </div> </div> <?php // Footer is assumed to be included in userNav.php ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Standard Bootstrap validation script (IIFE)
    (() => {
      'use strict'
      const forms = document.querySelectorAll('.needs-validation')
      Array.from(forms).forEach(form => {
        form.addEventListener('submit', event => {
          if (!form.checkValidity()) {
            event.preventDefault()
            event.stopPropagation()
          }
          form.classList.add('was-validated')
        }, false)
      })
    })();

    // Optional: Auto-hide messages after a few seconds
    document.addEventListener('DOMContentLoaded', function() {
        const messageAlerts = document.querySelectorAll('.checkout-form-card .alert-dismissible'); // Target alerts within the form card
        messageAlerts.forEach(alert => {
            const alertInstance = bootstrap.Alert.getOrCreateInstance(alert);
            setTimeout(() => {
                if (alertInstance && document.body.contains(alert)) alertInstance.close();
            }, 7000); // 7 seconds
        });
    });
</script>

<?php // Ensure closing tags are handled by userNav.php or included here ?>
<?php // echo "</body></html>"; ?>

<?php
// Close connection if opened
if ($pdo) {
    $pdo = null;
}
?>