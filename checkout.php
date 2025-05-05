<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
error_reporting(E_ALL);
ini_set('display_errors', 1);
// ***************************************************************

session_start();
// Ensure user is logged in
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
$categories = [ "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php", "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php" ];
$category_icons = [ "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film", "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill", "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill" ];
$currentPage = basename($_SERVER['PHP_SELF']); // checkout.php
// --- End Sidenav Data ---

$totalAmount = 0.00;
$detailedCartItems = []; // Holds items VALID for display/order summary
$message = '';             // User feedback message
$messageType = 'error';    // Type of message ('success' or 'error')
$dbError = '';             // DB connection or critical query errors
$userId = $_SESSION['user_id'];
$pdo = null;
$cartIsEmptyOrInvalid = true; // Assume cart is initially empty or invalid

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
    $userIdForGreeting = $_SESSION['user_id'];
    try {
        $stmtName = $pdo->prepare("SELECT First_name FROM Users WHERE UserID = :userId LIMIT 1");
        $stmtName->bindParam(':userId', $userIdForGreeting, PDO::PARAM_INT);
        $stmtName->execute();
        $fetchedName = $stmtName->fetchColumn();
        $userFirstName = $fetchedName ? htmlspecialchars($fetchedName, ENT_QUOTES, 'UTF-8') : htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');
    } catch (PDOException $nameError) {
        error_log("Error fetching user first name (Checkout Page - UserID: {$userIdForGreeting}): " . $nameError->getMessage());
        $userFirstName = htmlspecialchars($_SESSION['username'] ?? 'Guest', ENT_QUOTES, 'UTF-8'); // Fallback
    }

    // --- Fetch Cart Items and Product Details (Initial Load Check) ---
    // Uses CORRECT schema names (StockQuantity, UserID)
    $stmtCartCheck = $pdo->prepare("
        SELECT
            c.Product_ID, c.Quantity, pt.Product_name AS ProductName,
            pt.Price AS ProductPrice, pt.StockQuantity -- FIXED
        FROM CartTable c
        JOIN ProductTable pt ON c.Product_ID = pt.Product_ID
        WHERE c.UserID = ? AND pt.IsActive = TRUE      -- FIXED
    ");
    $stmtCartCheck->execute([$userId]);
    $initialCartItems = $stmtCartCheck->fetchAll();

    // --- Calculate Total Amount & Check Stock (Initial Load) ---
    if (!empty($initialCartItems)) {
        $validItems = [];
        foreach ($initialCartItems as $item) {
            $stock = $item['StockQuantity'] ?? 0; // FIXED: Use StockQuantity
            $quantityInCart = $item['Quantity'] ?? 0;

            if ($stock > 0 && $quantityInCart > 0) {
                $quantityToCalculate = min($quantityInCart, $stock);
                if (isset($item['ProductPrice']) && is_numeric($item['ProductPrice'])) {
                    $totalAmount += $item['ProductPrice'] * $quantityToCalculate;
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
    } // $cartIsEmptyOrInvalid remains true if $initialCartItems was empty


    // --- Handle Checkout Form Submission ---
    if ($_SERVER["REQUEST_METHOD"] == "POST") {

        // --- Re-fetch cart items inside POST to prevent race conditions ---
        // Uses CORRECT schema names (StockQuantity, UserID)
        $stmtCartCheck->execute([$userId]); // Re-execute the same statement
        $currentCartItems = $stmtCartCheck->fetchAll();
        $postTotalAmount = 0;
        $validItemsForOrder = [];
        $postCartIsEmptyOrInvalid = true;

        if (!empty($currentCartItems)) {
             foreach ($currentCartItems as $item) {
                 $stock = $item['StockQuantity'] ?? 0; // FIXED: Use StockQuantity
                 $quantityInCart = $item['Quantity'] ?? 0;
                 if ($stock > 0 && $quantityInCart > 0) {
                     $quantityToCalculate = min($quantityInCart, $stock);
                     if (isset($item['ProductPrice']) && is_numeric($item['ProductPrice'])) {
                         $postTotalAmount += $item['ProductPrice'] * $quantityToCalculate;
                         $item['QuantityForOrder'] = $quantityToCalculate;
                         $validItemsForOrder[] = $item;
                         $postCartIsEmptyOrInvalid = false;
                     }
                 }
             }
             if(empty($validItemsForOrder)) $postCartIsEmptyOrInvalid = true;
        }
        // --- End re-fetch and recalculation ---

        // Get form data
        $name = trim($_POST['name'] ?? '');
        $address = trim($_POST['address'] ?? ''); // Street Address -> ShipStreetAddress
        $city = trim($_POST['city'] ?? '');         // -> ShipCity
        $state = trim($_POST['state'] ?? '');      // Province -> ShipProvince
        $zip = trim($_POST['zip'] ?? '');        // Zip Code -> ShipZipCode
        $country = trim($_POST['country'] ?? '');   // -> ShipCountry
        $paymentMethod = trim($_POST['payment-method'] ?? '');

        // Validate required fields AND check if cart is still valid based on POST re-fetch
        if ($name && $address && $city && $state && $zip && $country && $paymentMethod && !$postCartIsEmptyOrInvalid) {

            $paymentSuccessful = true; // <<< Payment Gateway Placeholder

            if ($paymentSuccessful) {
                $pdo->beginTransaction();
                $newOrderId = null;
                try {
                    // Create Order Record (using correct column names)
                    // Using Named Placeholders for clarity
                    $sqlOrderInsert = "INSERT INTO Orders (
                                            UserID, OrderDate, TotalAmount, ShipName, ShipStreetAddress,
                                            ShipCity, ShipProvince, ShipZipCode, ShipCountry, OrderStatus,
                                            PaymentMethod, PaymentStatus
                                        ) VALUES (
                                            :userId, NOW(), :totalAmount, :shipName, :shipStreetAddress,
                                            :shipCity, :shipProvince, :shipZipCode, :shipCountry, 'Processing',
                                            :paymentMethod, 'Paid'
                                        )"; // FIXED: Column names

                    $orderStmt = $pdo->prepare($sqlOrderInsert);
                    // Execute with correct mapping
                    $orderStmt->execute([
                        ':userId' => $userId,
                        ':totalAmount' => $postTotalAmount,
                        ':shipName' => $name,
                        ':shipStreetAddress' => $address,  // Map $address to ShipStreetAddress
                        ':shipCity' => $city,
                        ':shipProvince' => $state,      // Map $state to ShipProvince
                        ':shipZipCode' => $zip,        // Map $zip to ShipZipCode
                        ':shipCountry' => $country,
                        ':paymentMethod' => $paymentMethod
                    ]);
                    $newOrderId = $pdo->lastInsertId();

                    // Create OrderItems Records (Schema is correct here)
                    $orderItemsStmt = $pdo->prepare("INSERT INTO OrderItems (OrderID, ProductID, Quantity, PricePerItem) VALUES (?, ?, ?, ?)");
                    // Update Product Stock (using correct column name)
                    $stockUpdateStmt = $pdo->prepare("UPDATE ProductTable SET StockQuantity = GREATEST(0, StockQuantity - :quantity) WHERE Product_ID = :productId"); // FIXED: StockQuantity

                    // Loop through items validated during POST check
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

                    // Clear User's Cart (using correct column name)
                    $clearCartStmt = $pdo->prepare("DELETE FROM CartTable WHERE UserID = ?"); // FIXED: UserID
                    $clearCartStmt->execute([$userId]);

                    $pdo->commit(); // Commit transaction

                    $message = "Thank you, " . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . "! Your Order #{$newOrderId} has been placed successfully.";
                    $messageType = 'success';
                    $detailedCartItems = []; // Clear display array
                    $totalAmount = 0.00;     // Clear display total
                    $cartIsEmptyOrInvalid = true; // Prevent form redisplay

                } catch (Exception $orderError) {
                    $pdo->rollBack();
                    $detailedError = $orderError->getMessage(); // Get specific error
                    error_log("Order Processing Error User {$userId}, OrderID attempt " . ($newOrderId ?? 'N/A') . ": " . $detailedError);
                    // Show more detail during debugging (REMOVE FOR PRODUCTION)
                    // $message = "Order processing failed. Error: " . htmlspecialchars($detailedError, ENT_QUOTES, 'UTF-8');
                    // Generic message for production:
                    $message = "There was an error processing your order (Code: DB-PROC). Please try again or contact support.";
                    $messageType = 'error';
                    $detailedCartItems = $validItemsForOrder; // Keep items for summary redisplay
                    $totalAmount = $postTotalAmount;
                    $cartIsEmptyOrInvalid = $postCartIsEmptyOrInvalid;
                }
            } else { // Payment Failed
                $message = "Payment failed. Please check payment details.";
                $messageType = 'error';
                $detailedCartItems = $validItemsForOrder;
                $totalAmount = $postTotalAmount;
                $cartIsEmptyOrInvalid = $postCartIsEmptyOrInvalid;
            }

        } elseif ($postCartIsEmptyOrInvalid && $_SERVER["REQUEST_METHOD"] == "POST") {
            $message = "Your cart is empty or contains only out-of-stock items. Cannot place an order.";
            $messageType = 'error';
            $detailedCartItems = []; // Ensure summary is empty
            $totalAmount = 0.00;
            $cartIsEmptyOrInvalid = true; // Prevent form display
        } else if ($_SERVER["REQUEST_METHOD"] == "POST") { // Required form fields were missing
            $message = "Please fill in all required shipping and payment fields.";
            $messageType = 'error';
            // Keep cart items for summary redisplay
            $detailedCartItems = $validItemsForOrder ?? $detailedCartItems;
            $totalAmount = $postTotalAmount ?? $totalAmount;
            $cartIsEmptyOrInvalid = $postCartIsEmptyOrInvalid ?? $cartIsEmptyOrInvalid;
        }
    } // End of POST handling

} catch (PDOException $e) {
    $dbError = "Database error encountered: " . $e->getMessage();
    error_log("Checkout Page DB Error: " . $e->getMessage());
     // Update check for relevant columns
     if (preg_match('/Unknown column.*?StockQuantity|Unknown column.*?UserID|Unknown column.*?ShipStreetAddress/i', $e->getMessage())) {
         $dbError .= "<br><b>Note:</b> Possible schema mismatch. Check table/column names.";
     }
    $detailedCartItems = [];
    $totalAmount = 0.00;
    $cartIsEmptyOrInvalid = true;
    $pdo = null;
}

// --- Include Navigation ---
require 'userNav.php'; // Includes doctype, head, header, sidenav

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout - ABC|DB</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link rel="stylesheet" href="css/checkout.css">
</head>
<body>
<div class="main">
    <div class="checkout-container">

        <div class="checkout-form">
            <h2 class="mb-4">Shipping & Payment Details</h2>

            <?php if (!empty($dbError)): ?>
                <div class='alert alert-danger'><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
            <?php if ($message): ?>
                <div class="message alert alert-dismissible fade show <?= $messageType === 'success' ? 'alert-success' : 'alert-danger' ?>" role="alert">
                    <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
                     <?php if ($messageType === 'success'): ?>
                         <a href="userOrders.php" class="alert-link">View My Orders</a>
                     <?php endif; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php
            // Determine if the form should be shown
            $isSuccessPost = ($_SERVER["REQUEST_METHOD"] === "POST" && $messageType === 'success');
            // Show form if NOT success AND cart is valid
            $showForm = !$isSuccessPost && !$cartIsEmptyOrInvalid;

            if ($showForm) {
            ?>
                <form action="checkout.php" method="POST" id="checkoutForm" class="needs-validation" novalidate>
                    <h4 class="mb-3">Shipping Address</h4>
                    <div class="row g-3">
                        <div class="col-12"> <label for="name" class="form-label">Full Name</label> <input type="text" id="name" name="name" class="form-control" required value="<?= htmlspecialchars($_POST['name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"> <div class="invalid-feedback">Full name is required.</div> </div>
                        <div class="col-12"> <label for="address" class="form-label">Street Address</label> <input type="text" id="address" name="address" class="form-control" required value="<?= htmlspecialchars($_POST['address'] ?? '', ENT_QUOTES, 'UTF-8') ?>"> <div class="invalid-feedback">Street address is required.</div> </div>
                        <div class="col-md-6"> <label for="city" class="form-label">City</label> <input type="text" id="city" name="city" class="form-control" required value="<?= htmlspecialchars($_POST['city'] ?? '', ENT_QUOTES, 'UTF-8') ?>"> <div class="invalid-feedback">City is required.</div> </div>
                        <div class="col-md-6"> <label for="state" class="form-label">State/Province</label> <input type="text" id="state" name="state" class="form-control" required value="<?= htmlspecialchars($_POST['state'] ?? '', ENT_QUOTES, 'UTF-8') ?>"> <div class="invalid-feedback">State/Province is required.</div> </div>
                        <div class="col-md-6"> <label for="zip" class="form-label">ZIP/Postal Code</label> <input type="text" id="zip" name="zip" class="form-control" required pattern="\d{4,10}" maxlength="10" value="<?= htmlspecialchars($_POST['zip'] ?? '', ENT_QUOTES, 'UTF-8') ?>"> <div class="invalid-feedback">Valid ZIP/Postal Code required.</div> </div>
                        <div class="col-md-6"> <label for="country" class="form-label">Country</label> <input type="text" id="country" name="country" class="form-control" required value="<?= htmlspecialchars($_POST['country'] ?? 'Philippines', ENT_QUOTES, 'UTF-8') ?>"> <div class="invalid-feedback">Country is required.</div> </div>
                    </div>
                    <hr class="my-4">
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
                    </div>
                </form>
            <?php
            } elseif ($cartIsEmptyOrInvalid && !$isSuccessPost) {
                 echo '<div class="alert alert-warning text-center">Your cart is empty or contains only out-of-stock items. <a href="userCart.php" class="alert-link">Return to Cart</a></div>';
            } elseif ($isSuccessPost) {
                 echo '<div class="text-center"><a href="page1.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Continue Shopping</a></div>'; // Show button after success message
            }
            ?>

        </div><div class="order-summary-sidenav">
            <h3><i class="bi bi-basket3-fill"></i> Order Summary</h3>
            <?php if (!empty($detailedCartItems)): ?>
                <ul>
                    <?php foreach ($detailedCartItems as $item): ?>
                        <li>
                             <span><?= htmlspecialchars($item['ProductName'] ?? 'N/A'); ?> (x<?= (int)($item['QuantityForOrder'] ?? $item['Quantity'] ?? 0); ?>)</span>
                             <span>₱<?php $qtyForSubtotal = $item['QuantityForOrder'] ?? 0; $subtotal = (isset($item['ProductPrice']) && is_numeric($item['ProductPrice'])) ? $item['ProductPrice'] * $qtyForSubtotal : 0; echo number_format($subtotal, 2); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <div class="total">
                    <span>Total:</span>
                    <span>₱<?= number_format($totalAmount, 2); ?></span>
                </div>
            <?php else: ?>
                 <?php if (!$isSuccessPost): ?>
                    <p class="empty-cart">Your cart is empty.<br><a href="page1.php">Continue shopping?</a></p>
                 <?php endif; ?>
            <?php endif; ?>
        </div></div></div><?php
// Footer is now included via customerNav.php
?>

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
        const messageAlert = document.querySelector('.checkout-form .message.alert'); // Target dismissible message alert
        if (messageAlert) {
             const alertInstance = bootstrap.Alert.getOrCreateInstance(messageAlert);
             setTimeout(() => {
                if (alertInstance) alertInstance.close();
             }, 6000); // 6 seconds
        }
        // Hide general DB errors only if no specific message shown above
        const dbErrorAlert = document.querySelector('.checkout-form .alert-danger');
         if (dbErrorAlert && !messageAlert) {
              const alertInstance = bootstrap.Alert.getOrCreateInstance(dbErrorAlert);
              setTimeout(() => {
                 if (alertInstance) alertInstance.close();
              }, 6000);
         }
    });
</script>

</body>
</html>
<?php
// Close connection if opened
if ($pdo) { $pdo = null; }
?>