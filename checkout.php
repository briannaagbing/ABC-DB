<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ***************************************************************

session_start();
// Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: signIn.php");
    exit();
}

// --- Database Connection Configuration ---
$host = "localhost";
$db = "ABC_DB";
$user = "root"; // Use a dedicated user in production
$pass = "";    // Use a strong password in production
// --- End Configuration ---

// --- Define Page Categories and Icons for Sidenav ---
$categories = [ "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php", "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php" ];
$category_icons = [ "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film", "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill", "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill" ];
$currentPage = basename($_SERVER['PHP_SELF']); // checkout.php
// --- End Sidenav Data ---

$totalAmount = 0.00;
$detailedCartItems = [];
$message = '';
$dbError = ''; // Initialize DB error message
$userId = $_SESSION['user_id'];
$pdo = null;

try {
    // Establish PDO connection
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

    // --- Fetch Cart Items and Product Details (from CartTable) ---
    $stmt = $pdo->prepare("
        SELECT
            c.Product_ID, c.Quantity, pt.Product_name AS ProductName, pt.Price AS ProductPrice, pt.Stock
        FROM CartTable c
        JOIN ProductTable pt ON c.Product_ID = pt.Product_ID
        WHERE c.User_ID = ?
    ");
    $stmt->execute([$userId]);
    $detailedCartItems = $stmt->fetchAll();

    // --- Calculate Total Amount & Check Stock ---
    $cartIsEmptyOrInvalid = true; // Assume empty/invalid initially
    if (!empty($detailedCartItems)) {
        $validItems = []; // Store items that are actually in stock
        foreach ($detailedCartItems as $item) {
            $stock = $item['Stock'] ?? 0;
            $quantityInCart = $item['Quantity'] ?? 0;

            // Only consider items that are in stock and have a valid quantity
            if ($stock > 0 && $quantityInCart > 0) {
                // Ensure quantity doesn't exceed stock for calculation
                $quantityToCalculate = min($quantityInCart, $stock);
                if (isset($item['ProductPrice']) && is_numeric($item['ProductPrice'])) {
                    $totalAmount += $item['ProductPrice'] * $quantityToCalculate;
                    $validItems[] = $item; // Add to valid items list
                    $cartIsEmptyOrInvalid = false; // Found at least one valid item
                } else {
                    error_log("Invalid price for User {$userId}, Product " . ($item['Product_ID'] ?? 'Unknown'));
                }
            } else {
                 // Item is out of stock or quantity is invalid, don't add to total or valid list
                 error_log("Item out of stock or invalid quantity for User {$userId}, Product " . ($item['Product_ID'] ?? 'Unknown'));
            }
        }
        // Update detailedCartItems to only contain items that were valid for checkout
        $detailedCartItems = $validItems;
        if(empty($detailedCartItems)) {
             $cartIsEmptyOrInvalid = true; // If all items were out of stock
             $message = "Your cart contains items that are currently out of stock. Please update your cart.";
        }

    }

    // If cart is effectively empty after stock check, redirect or show message
    if ($cartIsEmptyOrInvalid && $_SERVER["REQUEST_METHOD"] !== "POST") {
        // Optional: Redirect back to cart if it's empty before POST
        // $_SESSION['cart_message'] = "Your cart is empty or contains only out-of-stock items.";
        // header("Location: userCart.php");
        // exit;
    }


    // --- Handle Checkout Form Submission ---
    if ($_SERVER["REQUEST_METHOD"] == "POST") {

        // Re-fetch cart items inside POST to ensure data is current before processing
        $stmt->execute([$userId]);
        $detailedCartItems = $stmt->fetchAll();
        $totalAmount = 0; // Recalculate total based on current cart state
        $validItems = [];
        $cartIsEmptyOrInvalid = true;
        if (!empty($detailedCartItems)) {
             foreach ($detailedCartItems as $item) {
                 $stock = $item['Stock'] ?? 0;
                 $quantityInCart = $item['Quantity'] ?? 0;
                 if ($stock > 0 && $quantityInCart > 0) {
                     $quantityToCalculate = min($quantityInCart, $stock);
                     if (isset($item['ProductPrice']) && is_numeric($item['ProductPrice'])) {
                         $totalAmount += $item['ProductPrice'] * $quantityToCalculate;
                         // Add quantity used for calculation to the item array for order insertion
                         $item['QuantityForOrder'] = $quantityToCalculate;
                         $validItems[] = $item;
                         $cartIsEmptyOrInvalid = false;
                     }
                 }
             }
             $detailedCartItems = $validItems; // Use only valid items for order
             if(empty($detailedCartItems)) $cartIsEmptyOrInvalid = true;
        }
        // --- End re-fetch and recalculation ---


        $name = htmlspecialchars(trim($_POST['name'] ?? ''));
        $address = htmlspecialchars(trim($_POST['address'] ?? ''));
        $city = htmlspecialchars(trim($_POST['city'] ?? ''));
        $state = htmlspecialchars(trim($_POST['state'] ?? ''));
        $zip = htmlspecialchars(trim($_POST['zip'] ?? ''));
        $country = htmlspecialchars(trim($_POST['country'] ?? ''));
        $paymentMethod = htmlspecialchars(trim($_POST['payment-method'] ?? ''));

        // Check if required fields are filled AND cart is NOT effectively empty
        if ($name && $address && $city && $zip && $country && $paymentMethod && !$cartIsEmptyOrInvalid) {

            $paymentSuccessful = true; // <<< Placeholder for payment gateway integration

            if ($paymentSuccessful) {
                $pdo->beginTransaction();
                $newOrderId = null;
                try {
                    // Create Order Record in Orders table
                    $orderStmt = $pdo->prepare("INSERT INTO Orders (User_ID, OrderDate, TotalAmount, ShipName, ShipAddress, ShipCity, ShipState, ShipZip, ShipCountry, OrderStatus, PaymentMethod) VALUES (?, NOW(), ?, ?, ?, ?, ?, ?, ?, 'Processing', ?)");
                    $orderStmt->execute([$userId, $totalAmount, $name, $address, $city, $state, $zip, $country, $paymentMethod]);
                    $newOrderId = $pdo->lastInsertId();

                    // Create OrderItems Records using the validated quantities
                    $orderItemsStmt = $pdo->prepare("INSERT INTO OrderItems (OrderID, ProductID, Quantity, PricePerItem) VALUES (?, ?, ?, ?)");
                    $stockUpdateStmt = $pdo->prepare("UPDATE ProductTable SET Stock = GREATEST(0, Stock - :quantity) WHERE Product_ID = :productId"); // Prepare stock update

                    foreach ($detailedCartItems as $item) { // Loop through VALID items only
                        $productId = $item['Product_ID'] ?? null;
                        $quantityForOrder = $item['QuantityForOrder'] ?? 0; // Use the quantity validated against stock
                        $price = $item['ProductPrice'] ?? 0;

                        if ($productId && $quantityForOrder > 0 && is_numeric($price)) {
                            // Insert into OrderItems
                            $orderItemsStmt->execute([$newOrderId, $productId, $quantityForOrder, $price]);

                            // Decrease stock right after adding item to order (within transaction)
                            $stockUpdateStmt->execute([':quantity' => $quantityForOrder, ':productId' => $productId]);
                            if ($stockUpdateStmt->rowCount() == 0) {
                                 error_log("Stock update had no effect during order placement: Prod={$productId} Ord={$newOrderId}. Might indicate race condition or missing product.");
                                 // Consider throwing an exception here if strict stock control is needed
                                 // throw new Exception("Stock update failed for product {$productId}.");
                            }
                        } else { error_log("Skipping invalid item during order insertion: Order #{$newOrderId}: Product={$productId}, Qty={$quantityForOrder}, Price={$price}"); }
                    }

                    // Clear User's Cart from CartTable
                    $clearCartStmt = $pdo->prepare("DELETE FROM CartTable WHERE User_ID = ?");
                    $clearCartStmt->execute([$userId]);

                    // Commit transaction
                    $pdo->commit();

                    // Set Success Message & Clear Local Data
                    $message = "Thank you, " . htmlspecialchars($name) . "! Your Order #{$newOrderId} has been placed successfully.";
                    $detailedCartItems = []; // Clear local array for display
                    $totalAmount = 0.00;     // Clear local total for display
                    // Optional: Redirect to a dedicated success page
                    // header("Location: order_success.php?orderId=" . $newOrderId);
                    // exit;

                } catch (Exception $orderError) { // Catch PDOException or general Exception
                    $pdo->rollBack();
                    error_log("Order Processing Error for User {$userId}, OrderID attempt " . ($newOrderId ?? 'N/A') . ": " . $orderError->getMessage());
                    $message = "There was an error processing your order (Code: DB-PROC). Please try again or contact support. Details: " . $orderError->getMessage();
                }
            } else {
                $message = "Payment failed. Please check your payment details and try again.";
            }

        } elseif ($cartIsEmptyOrInvalid && $_SERVER["REQUEST_METHOD"] == "POST") {
            $message = "Your cart is empty or contains only out-of-stock items. Cannot place an order.";
        } else { // Required fields were missing
            $message = "Please fill in all required shipping and payment fields.";
        }
    } // End of POST handling

} catch (PDOException $e) {
    $dbError = "Database error encountered: " . $e->getMessage();
    error_log("Checkout Page DB Error: " . $e->getMessage());
     if (stripos($e->getMessage(), 'Stock') !== false) { $dbError .= "<br><b>Note:</b> Error accessing stock information."; }
    $detailedCartItems = []; // Ensure cart is empty on error
    $totalAmount = 0.00;
} finally {
    // $pdo = null; // Connection closes automatically
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout - ABC|DB</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        /* --- Base Layout Styles (Consistent User Layout) --- */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        html { box-sizing: border-box; }
        *, *:before, *:after { box-sizing: inherit; }
        body { display: flex; flex-direction: column; min-height: 100vh; padding-top: 60px; } /* Body padding */
        header { background-color: #2e2e2e; color: white; padding: 10px 20px; position: fixed; top: 0; left: 0; width: 100%; z-index: 1020; display: flex; justify-content: space-between; align-items: center; box-sizing: border-box; height: 60px; }
        .header-left { min-width: 50px; /* Keep empty for layout */ }
        .header-right { display: flex; align-items: center; gap: 10px; }
        /* Removed search bar styles */
        .nav-button { background-color: transparent; color: white; border: none; padding: 8px 12px; border-radius: 5px; cursor: pointer; font-size: 16px; text-decoration: none; display: inline-flex; align-items: center; gap: 5px; transition: background-color 0.2s ease; }
        .nav-button i { font-size: 1.2em; }
        .nav-button:hover, .nav-button.active { background-color: rgba(255, 255, 255, 0.1); }

        /* Sidenav */
        .sidenav { position: fixed; top: 60px; left: 0; height: calc(100vh - 60px); width: 190px; background-color: #2e2e2e; display: flex; flex-direction: column; overflow-y: hidden; overflow-x: hidden; z-index: 1000; border-right: 1px solid #444; box-sizing: border-box; }
        .sidenav .logo-container { padding: 15px 15px 15px 15px; text-align: center; border-bottom: 1px solid #444; margin-bottom: 10px; flex-shrink: 0; }
        .sidenav .logo { max-width: 70%; height: auto; }
        .sidenav-links { flex-grow: 1; overflow-y: auto; }
        .sidenav a { padding: 12px 20px; text-decoration: none; font-size: 16px; color: #e0e0e0; display: flex; align-items: flex-start; gap: 10px; transition: background-color 0.2s ease, color 0.2s ease; white-space: normal; word-wrap: break-word; overflow-wrap: break-word; border-left: 3px solid transparent; }
        .sidenav a span{ display: inline-block; line-height: 1.3; }
        .sidenav a i { width: 1.2em; text-align: center; flex-shrink: 0; font-size: 1.1em; margin-top: 0.15em; }
        .sidenav a:hover { background-color: rgba(255, 255, 255, 0.1); color: #fff; border-left-color: #555; }
        .sidenav a.active { background-color: rgba(0, 0, 0, 0.3); color: #fff; font-weight: bold; border-left-color: #4a90e2; }
        .sidenav .ask-us-section, .sidenav .about-section, .sidenav .logout-section { padding-top: 10px; margin-top: 10px; border-top: 1px solid #444; flex-shrink: 0; }
        .sidenav .ask-us-section a, .sidenav .about-section a { color: #adb5bd; }
        .sidenav .ask-us-section a:hover, .sidenav .about-section a:hover { color: #fff; background-color: rgba(255, 255, 255, 0.05); border-left-color: #6c757d; }
        .sidenav .ask-us-section a.active, .sidenav .about-section a.active { color: #fff; background-color: rgba(0, 0, 0, 0.3); border-left-color: #4a90e2; font-weight: bold; }
        .sidenav .logout-section a { color: #ffc107; }
        .sidenav .logout-section a:hover { color: #fff; background-color: rgba(255, 193, 7, 0.2); border-left-color: #ffc107; }

        /* Footer (like userAcc - with margin) */
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; margin-left: 190px; width: calc(100% - 190px); box-sizing: border-box; }

        /* Main Content Area */
        .main { margin-left: 190px; padding: 20px 30px; box-sizing: border-box; flex: 1; width: calc(100% - 190px); }
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }

        /* --- Checkout Specific Container Styles --- */
        .checkout-container { display: flex; flex-wrap: wrap; gap: 30px; max-width: 1200px; margin: 0 auto; background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 0 10px rgba(0,0,0,0.1); }
        .checkout-form { flex: 1.5; min-width: 300px; }

        /* --- Order Summary Sidenav Styles (Specific to Checkout) --- */
        .order-summary-sidenav { flex: 1; min-width: 300px; background-color: #f9f9f9; padding: 20px; border: 1px solid #ddd; border-radius: 5px; height: fit-content; }
        .order-summary-sidenav h3 { margin-top: 0; border-bottom: 1px solid #ccc; padding-bottom: 10px; margin-bottom: 15px; }
        .order-summary-sidenav ul { list-style: none; padding: 0; margin: 0 0 15px 0; }
        .order-summary-sidenav li { display: flex; justify-content: space-between; margin-bottom: 10px; font-size: 1em; }
        .order-summary-sidenav li span:first-child { flex-basis: 70%; margin-right: 10px; word-break: break-word; }
        .order-summary-sidenav li span:last-child { text-align: right; white-space: nowrap; }
        .order-summary-sidenav .total { font-weight: bold; font-size: 1.2em; border-top: 1px solid #ccc; padding-top: 10px; margin-top: 15px; display: flex; justify-content: space-between; }

        /* --- Other Form/Message Styles --- */
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: bold; }
        .form-group input, .form-group select { width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; }
        button[type="submit"] { background-color: #28a745; color: white; padding: 12px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 1em; transition: background-color 0.2s; }
        button[type="submit"]:hover { background-color: #218838; }
        button[type="submit"]:disabled { background-color: #aaa; cursor: not-allowed; }
        .message { padding: 15px; margin-bottom: 20px; border-radius: 5px; word-wrap: break-word; }
        .message.success { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .message.error { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .empty-cart { text-align: center; color: #666; margin-top: 1rem; }

        /* --- Responsive Styles (Consistent) --- */
         @media (max-width: 992px) {
             .sidenav { width: 60px; } .sidenav .logo-container { display: none; } .sidenav a span { display: none; } .sidenav .logout-section span { display: none; } .sidenav .about-section span { display: none; } .sidenav .ask-us-section span { display: none; }
             .sidenav a { padding: 10px 0; justify-content: center; gap: 0; } .sidenav a i { margin-right: 0; font-size: 1.5em; }
             .main { margin-left: 60px; width: calc(100% - 60px); padding: 20px; }
             footer { margin-left: 60px; width: calc(100% - 60px); }
         }
         @media (max-width: 768px) {
             body { padding-top: 0; } header { position: static; height: auto; flex-direction: column; align-items: stretch; } .header-right { margin-top: 10px; width: 100%; justify-content: space-between;}
             .sidenav { display: none; }
             .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; } .main h2 { font-size: 1.6em; }
             .checkout-container { padding: 15px; gap: 20px; flex-direction: column; }
             .checkout-form, .order-summary-sidenav { flex-basis: 100%; min-width: unset; }
             footer { margin-left: 0; width: 100%; }
         }
         @media (max-width: 480px) { .main h2 { font-size: 1.4em; } }
    </style>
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
        // Category Links
        foreach ($categories as $name => $link) {
            $isActive = ''; // No category active on checkout page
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
        <a href="logout.php" title="Logout">
             <i class="bi bi-box-arrow-right"></i>
             <span>Logout</span>
        </a>
    </div>
</div><div class="main">
    <div class="checkout-container">

        <div class="checkout-form">
            <h2 class="mb-4">Shipping & Payment Details</h2> <?php if (!empty($dbError)): ?> <div class='alert alert-danger'><?= htmlspecialchars($dbError) ?></div> <?php endif; ?>
            <?php if ($message): ?>
                <div class="message <?php echo (stripos($message, 'success') !== false || stripos($message, 'Thank you') !== false) ? 'success' : 'error'; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <?php
            // Determine if the form should be shown
            $isSuccessPost = ($_SERVER["REQUEST_METHOD"] === "POST" && (stripos($message, 'success') !== false || stripos($message, 'Thank you') !== false));
            $showForm = !$isSuccessPost; // Show form unless success
            // $isCartEmpty check is now done after stock validation ($cartIsEmptyOrInvalid)
             $canProceed = !$cartIsEmptyOrInvalid; // Can proceed if cart is not empty/invalid

            if ($showForm && $canProceed) { // Show form only if not successful and cart has valid items
            ?>
                <form action="checkout.php" method="POST">
                    <div class="form-group"> <label for="name">Full Name</label> <input type="text" id="name" name="name" class="form-control" required value="<?php echo isset($_POST['name']) ? htmlspecialchars($_POST['name']) : ''; ?>"> </div>
                    <div class="form-group"> <label for="address">Street Address</label> <input type="text" id="address" name="address" class="form-control" required value="<?php echo isset($_POST['address']) ? htmlspecialchars($_POST['address']) : ''; ?>"> </div>
                    <div class="form-group"> <label for="city">City</label> <input type="text" id="city" name="city" class="form-control" required value="<?php echo isset($_POST['city']) ? htmlspecialchars($_POST['city']) : ''; ?>"> </div>
                    <div class="form-group"> <label for="state">State/Province</label> <input type="text" id="state" name="state" class="form-control" required value="<?php echo isset($_POST['state']) ? htmlspecialchars($_POST['state']) : ''; ?>"> </div>
                    <div class="form-group"> <label for="zip">ZIP/Postal Code</label> <input type="text" id="zip" name="zip" class="form-control" required value="<?php echo isset($_POST['zip']) ? htmlspecialchars($_POST['zip']) : ''; ?>"> </div>
                    <div class="form-group"> <label for="country">Country</label> <input type="text" id="country" name="country" class="form-control" required value="<?php echo isset($_POST['country']) ? htmlspecialchars($_POST['country']) : ''; ?>"> </div>
                    <div class="form-group"> <label for="payment-method">Payment Method</label> <select id="payment-method" name="payment-method" class="form-select" required> <option value="" <?php echo (!isset($_POST['payment-method']) || $_POST['payment-method'] == '') ? 'selected' : ''; ?>>-- Select Method --</option> <option value="credit_card" <?php echo (isset($_POST['payment-method']) && $_POST['payment-method'] == 'credit_card') ? 'selected' : ''; ?>>Credit Card (Placeholder)</option> <option value="paypal" <?php echo (isset($_POST['payment-method']) && $_POST['payment-method'] == 'paypal') ? 'selected' : ''; ?>>PayPal (Placeholder)</option> <option value="bank_transfer" <?php echo (isset($_POST['payment-method']) && $_POST['payment-method'] == 'bank_transfer') ? 'selected' : ''; ?>>Bank Transfer (Placeholder)</option> </select> </div>
                    <button type="submit" class="btn btn-primary btn-lg w-100" <?php if (!$canProceed) echo 'disabled'; ?> >Place Order</button>
                </form>
            <?php
            } elseif (!$canProceed && !$isSuccessPost) {
                 // If cart is invalid (empty or only out-of-stock items) and not a success page, show message here instead of form
                 echo '<div class="alert alert-warning text-center">Your cart is empty or contains only out-of-stock items. <a href="userCart.php">Return to Cart</a></div>';
            }
            // If it was a successful POST, the success message is shown above.
            ?>

        </div> <div class="order-summary-sidenav">
            <h3>Order Summary</h3>
            <?php if (!empty($detailedCartItems)): // Use the potentially updated $detailedCartItems ?>
                <ul>
                    <?php foreach ($detailedCartItems as $item): ?>
                        <li>
                            <span><?php echo htmlspecialchars($item['ProductName'] ?? 'N/A'); ?> (x<?php echo (int)($item['QuantityForOrder'] ?? $item['Quantity'] ?? 0); ?>)</span> <span>₱<?php
                                $qtyForSubtotal = $item['QuantityForOrder'] ?? $item['Quantity'] ?? 0; // Use quantity being ordered for subtotal
                                $subtotal = (isset($item['ProductPrice']) && is_numeric($item['ProductPrice'])) ? $item['ProductPrice'] * $qtyForSubtotal : 0;
                                echo number_format($subtotal, 2);
                            ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <div class="total">
                    <span>Total:</span>
                    <span>₱<?php echo number_format($totalAmount, 2); // Use potentially updated $totalAmount ?></span>
                </div>
            <?php else: ?>
                 <?php // Show empty message only if cart is empty AND it wasn't a successful order placement
                    if (!$isSuccessPost) {
                         echo '<p class="empty-cart">Your cart is empty.<br><a href="page1.php">Continue shopping?</a></p>';
                    }
                 ?>
            <?php endif; ?>
        </div> </div> </div><footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved.</p>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Auto-hide flash messages if needed
    // $(document).ready(function() { setTimeout(function() { $('#messageArea .alert').fadeOut('slow'); }, 4000); });
</script>

</body>
</html>
<?php
// Close connection if opened
if ($pdo) { $pdo = null; }
?>
