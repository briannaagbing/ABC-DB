<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// ***************************************************************

session_start();
// Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: signIn.php"); // Redirect to sign-in if not logged in
    exit();
}

// --- Database Connection Configuration ---
$host = "localhost";
$db = "ABC_DB";       // Your database name
$user = "root";       // Your database username
$pass = "";           // Your database password
// --- End Configuration ---

// --- Define Page Categories and Icons for Sidenav (Consistent with other pages) ---
$categories = [
    "Action Camera" => "page1.php",
    "Digital Camera" => "page2.php",
    "Film Camera" => "page3.php",
    "Professional Camera" => "page4.php",
    "Studio and Broadcast" => "page5.php",
    "Accessories" => "page6.php"
];
$category_icons = [
    "Action Camera" => "bi bi-camera-video",
    "Digital Camera" => "bi bi-camera",
    "Film Camera" => "bi bi-film",
    "Professional Camera" => "bi bi-camera-reels",
    "Studio and Broadcast" => "bi bi-camera-video-fill",
    "Accessories" => "bi bi-box",
    "Default" => "bi bi-tag-fill" // Fallback icon
];
$currentPage = basename($_SERVER['PHP_SELF']);
// --- End Sidenav Data ---

// --- Initialize Variables ---
$totalAmount = 0.00;
$shippingFee = 0.00;
$grandTotal = 0.00;
$detailedCartItems = [];
$savedAddresses = [];
$message = '';
$messageType = 'danger';
$dbError = '';
$userId = $_SESSION['user_id'];
$pdo = null;
$canProceedWithCheckout = false; // Flag to control form submission button

try {
    // Establish PDO connection
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

    // --- Fetch Cart Items and Product Details ---
    $stmtCart = $pdo->prepare("
        SELECT
            c.Product_ID, c.Quantity, pt.Product_name AS ProductName, pt.Price AS ProductPrice, pt.StockQuantity AS Stock
        FROM CartTable c
        JOIN ProductTable pt ON c.Product_ID = pt.Product_ID
        WHERE c.UserID = ?
    ");
    $stmtCart->execute([$userId]);
    $detailedCartItems = $stmtCart->fetchAll();

    // --- Calculate Total Amount & Check Stock Availability ---
    $cartIsEmptyOrInvalid = true;
    if (!empty($detailedCartItems)) {
        $validItems = [];
        foreach ($detailedCartItems as $item) {
            $stock = $item['Stock'] ?? 0;
            $quantityInCart = $item['Quantity'] ?? 0;
            if ($stock > 0 && $quantityInCart > 0) {
                $quantityToCalculate = min($quantityInCart, $stock);
                if (isset($item['ProductPrice']) && is_numeric($item['ProductPrice'])) {
                    $totalAmount += $item['ProductPrice'] * $quantityToCalculate;
                    $item['QuantityForOrder'] = $quantityToCalculate;
                    $validItems[] = $item;
                    $cartIsEmptyOrInvalid = false;
                } else {
                    error_log("Invalid price for User {$userId}, Product " . ($item['Product_ID'] ?? 'Unknown'));
                }
            } else {
                error_log("Item out of stock or invalid quantity for User {$userId}, Product " . ($item['Product_ID'] ?? 'Unknown'));
            }
        }
        $detailedCartItems = $validItems;
        if (empty($detailedCartItems)) {
             $cartIsEmptyOrInvalid = true;
             if (!$message) { // Show this message only if no other specific message is set
                $message = "Your cart contains items that are currently out of stock or have invalid quantities. Please update your cart.";
                $messageType = 'warning';
             }
        }
    }
    $grandTotal = $totalAmount + $shippingFee;

    // --- Fetch Saved Addresses for the User ---
    $stmtAddr = $pdo->prepare("
        SELECT Address_ID, UserID, Street_Address, Barangay, City, Province, Zip_code, Is_Default, Address_Type
        FROM AddressTable
        WHERE UserID = ?
        ORDER BY Is_Default DESC, Address_ID ASC
    ");
    $stmtAddr->execute([$userId]);
    $savedAddresses = $stmtAddr->fetchAll();

    // Check if user can proceed: cart must not be empty/invalid AND must have saved addresses
    if (!$cartIsEmptyOrInvalid && !empty($savedAddresses)) {
        $canProceedWithCheckout = true;
    } elseif (empty($savedAddresses) && !$cartIsEmptyOrInvalid) {
        if (!$message) { // Prioritize other messages like cart issues
            $message = "You have no saved shipping addresses. Please add an address to your account before proceeding to checkout.";
            $messageType = 'warning';
        }
        $canProceedWithCheckout = false;
    } else {
        $canProceedWithCheckout = false; // Covers cart empty and no addresses
    }


    // --- Handle Checkout Form Submission ---
    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        // Re-validate cart and addresses before processing
        $stmtCart->execute([$userId]); // Re-fetch cart
        $currentCartItems = $stmtCart->fetchAll();
        $currentTotalAmount = 0;
        $currentValidItems = [];
        $currentCartIsEmptyOrInvalid = true;

        if (!empty($currentCartItems)) {
             foreach ($currentCartItems as $item) {
                 $stock = $item['Stock'] ?? 0;
                 $quantityInCart = $item['Quantity'] ?? 0;
                 if ($stock > 0 && $quantityInCart > 0) {
                     $quantityToCalculate = min($quantityInCart, $stock);
                     if (isset($item['ProductPrice']) && is_numeric($item['ProductPrice'])) {
                         $currentTotalAmount += $item['ProductPrice'] * $quantityToCalculate;
                         $item['QuantityForOrder'] = $quantityToCalculate;
                         $currentValidItems[] = $item;
                         $currentCartIsEmptyOrInvalid = false;
                     }
                 }
             }
             $detailedCartItems = $currentValidItems;
             $totalAmount = $currentTotalAmount;
             $grandTotal = $totalAmount + $shippingFee;
             if(empty($detailedCartItems)) $currentCartIsEmptyOrInvalid = true;
        }

        // Re-check if user can proceed based on current state
        $stmtAddr->execute([$userId]); // Re-fetch addresses
        $savedAddresses = $stmtAddr->fetchAll();
        if (!$currentCartIsEmptyOrInvalid && !empty($savedAddresses)) {
            $canProceedWithCheckout = true;
        } else {
            $canProceedWithCheckout = false;
            if (empty($savedAddresses) && !$currentCartIsEmptyOrInvalid) {
                 $message = "You have no saved shipping addresses. Please add an address to your account.";
                 $messageType = 'warning';
            } else if ($currentCartIsEmptyOrInvalid) {
                 $message = "Your cart is empty or invalid. Please check your cart.";
                 $messageType = 'warning';
            }
        }


        if ($canProceedWithCheckout) { // Only proceed if basic conditions met
            $recipientName = htmlspecialchars(trim($_POST['name'] ?? ''));
            $selectedAddressId = $_POST['selected_address_id'] ?? null; // MUST be a numeric ID now
            $paymentMethod = htmlspecialchars(trim($_POST['payment-method'] ?? ''));

            $shipStreet = null; $shipBarangay = null; $shipCity = null; $shipProvince = null; $shipZip = null;
            $addressSelected = false;

            // --- Determine Shipping Address (Saved Address Only) ---
            if (is_numeric($selectedAddressId) && !empty($savedAddresses)) {
                $stmtSelectedAddr = $pdo->prepare("
                    SELECT Street_Address, Barangay, City, Province, Zip_code
                    FROM AddressTable WHERE Address_ID = ? AND UserID = ?
                ");
                $stmtSelectedAddr->execute([$selectedAddressId, $userId]);
                $selectedAddressDetails = $stmtSelectedAddr->fetch();

                if ($selectedAddressDetails) {
                    $shipStreet = $selectedAddressDetails['Street_Address'];
                    $shipBarangay = $selectedAddressDetails['Barangay'];
                    $shipCity = $selectedAddressDetails['City'];
                    $shipProvince = $selectedAddressDetails['Province'];
                    $shipZip = $selectedAddressDetails['Zip_code'];
                    $addressSelected = true;
                } else {
                    $message = "Selected address not found or does not belong to you."; $messageType = 'danger';
                }
            } else {
                $message = "Please select a valid shipping address from your saved addresses."; $messageType = 'danger';
            }

            // --- Process Order if all validations pass ---
            if ($recipientName && $addressSelected && $paymentMethod && !$currentCartIsEmptyOrInvalid) {
                $paymentSuccessful = true; // Placeholder
                if ($paymentSuccessful) {
                    $pdo->beginTransaction();
                    $newOrderId = null;
                    try {
                        $orderStmt = $pdo->prepare("
                            INSERT INTO Orders
                                (UserID, OrderDate, TotalAmount, ShipName, ShipStreetAddress, ShipBarangay, ShipCity, ShipProvince, ShipZipCode, OrderStatus, PaymentMethod, PaymentStatus)
                            VALUES
                                (?, NOW(), ?, ?, ?, ?, ?, ?, ?, 'Pending', ?, 'Pending')
                        ");
                        $orderStmt->execute([
                            $userId, $grandTotal, $recipientName, $shipStreet, $shipBarangay, $shipCity, $shipProvince, $shipZip, $paymentMethod
                        ]);
                        $newOrderId = $pdo->lastInsertId();

                        $orderItemsStmt = $pdo->prepare("
                            INSERT INTO OrderItems (OrderID, ProductID, Quantity, PricePerItem)
                            VALUES (?, ?, ?, ?)
                        ");
                        $stockUpdateStmt = $pdo->prepare("
                            UPDATE ProductTable SET StockQuantity = GREATEST(0, StockQuantity - :quantity)
                            WHERE Product_ID = :productId AND StockQuantity >= :quantity
                        ");

                        foreach ($detailedCartItems as $item) {
                            $productId = $item['Product_ID'] ?? null;
                            $quantityForOrder = $item['QuantityForOrder'] ?? 0;
                            $pricePerItem = $item['ProductPrice'] ?? 0;
                            if ($productId && $quantityForOrder > 0 && is_numeric($pricePerItem)) {
                                $stockUpdateStmt->execute([':quantity' => $quantityForOrder, ':productId' => $productId]);
                                if ($stockUpdateStmt->rowCount() == 0) {
                                     throw new Exception("Could not reserve stock for product " . htmlspecialchars($item['ProductName'] ?? $productId) . ". Order cancelled.");
                                }
                                $orderItemsStmt->execute([$newOrderId, $productId, $quantityForOrder, $pricePerItem]);
                            } else {
                                error_log("Skipping invalid item during order insertion: Order #{$newOrderId}: Product={$productId}, Qty={$quantityForOrder}, Price={$pricePerItem}");
                            }
                        }

                        $clearCartStmt = $pdo->prepare("DELETE FROM CartTable WHERE UserID = ?");
                        $clearCartStmt->execute([$userId]);

                        $pdo->commit();
                        $message = "Thank you, " . htmlspecialchars($recipientName) . "! Your Order #{$newOrderId} has been placed successfully.";
                        $messageType = 'success';
                        $detailedCartItems = []; $totalAmount = 0.00; $grandTotal = 0.00;
                        $canProceedWithCheckout = false; // Prevent re-submission of form by disabling button implicitly
                    } catch (Exception $orderError) {
                        if($pdo->inTransaction()) { $pdo->rollBack(); }
                        $detailedErrorMessage = "Message: " . $orderError->getMessage() . " | Code: " . $orderError->getCode();
                        if ($orderError instanceof PDOException) {
                            $detailedErrorMessage .= " | SQLSTATE: " . ($orderError->errorInfo[0] ?? 'N/A') . " | Driver Code: " . ($orderError->errorInfo[1] ?? 'N/A') . " | Driver Message: " . ($orderError->errorInfo[2] ?? 'N/A');
                        }
                        $detailedErrorMessage .= " | File: " . $orderError->getFile() . " | Line: " . $orderError->getLine();
                        error_log("Order Processing Error for User {$userId}, OrderID attempt " . ($newOrderId ?? 'N/A') . ". Details: " . $detailedErrorMessage);

                        if (stripos($orderError->getMessage(), 'stock') !== false) {
                             $message = "There was an issue processing your order due to stock availability changes. Please review your cart and try again.";
                        } else {
                             $userFacingErrorCode = $orderError->getCode();
                             if ($orderError instanceof PDOException && isset($orderError->errorInfo[1])) {
                                 $userFacingErrorCode = $orderError->errorInfo[1];
                             }
                             $message = "There was an error processing your order (Ref: " . htmlspecialchars($userFacingErrorCode) . "). Please try again or contact support.";
                             if ($userFacingErrorCode == 'HY093' || ($orderError instanceof PDOException && isset($orderError->errorInfo[0]) && $orderError->errorInfo[0] == 'HY093')) {
                                $message = "A database processing error occurred (Ref: HY093 - Parameter Mismatch). Please contact support.";
                             }
                        }
                        $messageType = 'danger';
                    }
                } else {
                    $message = "Payment failed. Please check your payment details and try again."; $messageType = 'danger';
                }
            } elseif (!$recipientName && $_SERVER["REQUEST_METHOD"] == "POST") {
                 $message = "Please enter the recipient's full name."; $messageType = 'danger';
            } elseif (!$addressSelected && $_SERVER["REQUEST_METHOD"] == "POST") {
                 // Message already set or will be set if $selectedAddressId is invalid
                 if(empty($message)) $message = "Please select a shipping address."; $messageType = 'danger';
            } elseif (!$paymentMethod && $_SERVER["REQUEST_METHOD"] == "POST") {
                 $message = "Please select a payment method."; $messageType = 'danger';
            }
        } // End $canProceedWithCheckout for POST
    } // End POST handling
} catch (PDOException $e) {
    $dbError = "Database error encountered: " . $e->getMessage() . " (Code: " . $e->getCode() . ")";
    error_log("Checkout Page (This Script: " . basename(__FILE__) . ") DB Connection/Setup Error: " . $e->getMessage() . " (Code: " . $e->getCode() . ")");
    $detailedCartItems = []; $totalAmount = 0.00; $grandTotal = 0.00; $savedAddresses = [];
    $canProceedWithCheckout = false; // Cannot proceed if DB error
} finally {
    $pdo = null;
}
require 'userNav.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout - ABC|DB</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <style>
        /* Base Layout Styles */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        html { box-sizing: border-box; }
        *, *:before, *:after { box-sizing: inherit; }
        body { display: flex; flex-direction: column; min-height: 100vh; padding-top: 60px; }
        header { background-color: #2e2e2e; color: white; padding: 10px 20px; position: fixed; top: 0; left: 0; width: 100%; z-index: 1020; display: flex; justify-content: space-between; align-items: center; box-sizing: border-box; height: 60px; }
        .header-left { min-width: 50px; }
        .header-right { display: flex; align-items: center; gap: 10px; }
        .nav-button { background-color: transparent; color: white; border: none; padding: 8px 12px; border-radius: 5px; cursor: pointer; font-size: 16px; text-decoration: none; display: inline-flex; align-items: center; gap: 5px; transition: background-color 0.2s ease; }
        .nav-button i { font-size: 1.2em; }
        .nav-button:hover, .nav-button.active { background-color: rgba(255, 255, 255, 0.1); }
        .sidenav { position: fixed; top: 60px; left: 0; height: calc(100vh - 60px); width: 190px; background-color: #2e2e2e; display: flex; flex-direction: column; overflow-y: hidden; z-index: 1000; border-right: 1px solid #444; box-sizing: border-box; transition: width 0.3s ease; }
        .sidenav:hover { overflow-y: auto; }
        .sidenav .logo-container { padding: 15px; text-align: center; border-bottom: 1px solid #444; margin-bottom: 10px; flex-shrink: 0; }
        .sidenav .logo { max-width: 70%; height: auto; }
        .sidenav-links { flex-grow: 1; overflow-y: auto; }
        .sidenav a { padding: 12px 20px; text-decoration: none; font-size: 16px; color: #e0e0e0; display: flex; align-items: flex-start; gap: 10px; transition: background-color 0.2s ease, color 0.2s ease, border-left-color 0.2s ease; white-space: normal; word-wrap: break-word; border-left: 3px solid transparent; }
        .sidenav a span{ display: inline-block; line-height: 1.3; }
        .sidenav a i { width: 1.2em; text-align: center; flex-shrink: 0; font-size: 1.1em; margin-top: 0.15em; }
        .sidenav a:hover { background-color: rgba(255, 255, 255, 0.1); color: #fff; border-left-color: #555; }
        .sidenav a.active { background-color: rgba(0, 0, 0, 0.3); color: #fff; font-weight: bold; border-left-color: #4a90e2; }
        .sidenav .ask-us-section, .sidenav .about-section, .sidenav .logout-section { padding-top: 10px; margin-top: 10px; border-top: 1px solid #444; flex-shrink: 0; }
        .sidenav .ask-us-section a, .sidenav .about-section a { color: #adb5bd; border-left-color: transparent !important; }
        .sidenav .ask-us-section a:hover, .sidenav .about-section a:hover { color: #fff; background-color: rgba(255, 255, 255, 0.05); border-left-color: #6c757d !important; }
        .sidenav .ask-us-section a.active, .sidenav .about-section a.active { color: #fff; background-color: rgba(0, 0, 0, 0.3); border-left-color: #4a90e2 !important; font-weight: bold; }
        .sidenav .logout-section a { color: #ffc107; border-left-color: transparent !important; }
        .sidenav .logout-section a:hover { color: #fff; background-color: rgba(255, 193, 7, 0.2); border-left-color: #ffc107 !important; }
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; margin-left: 190px; width: calc(100% - 190px); box-sizing: border-box; transition: margin-left 0.3s ease, width 0.3s ease;}
        .main { margin-left: 190px; padding: 20px 30px; box-sizing: border-box; flex: 1; width: calc(100% - 190px); transition: margin-left 0.3s ease, width 0.3s ease; }
        .main h2.page-title { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; }
        .checkout-container { display: flex; flex-wrap: wrap; gap: 30px; max-width: 1200px; margin: 0 auto; background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 0 10px rgba(0,0,0,0.1); }
        .checkout-form-section { flex: 1.5; min-width: 300px; }
        .order-summary-sidebar { flex: 1; min-width: 300px; background-color: #f9f9f9; padding: 20px; border: 1px solid #ddd; border-radius: 5px; height: fit-content; }
        .order-summary-sidebar h3 { margin-top: 0; border-bottom: 1px solid #ccc; padding-bottom: 10px; margin-bottom: 15px; }
        .order-summary-sidebar ul { list-style: none; padding: 0; margin: 0 0 15px 0; }
        .order-summary-sidebar li { display: flex; justify-content: space-between; margin-bottom: 10px; font-size: 1em; }
        .order-summary-sidebar li span:first-child { flex-basis: 70%; margin-right: 10px; word-break: break-word; }
        .order-summary-sidebar li span:last-child { text-align: right; white-space: nowrap; }
        .order-summary-sidebar .subtotal-line, .order-summary-sidebar .shipping-line { display: flex; justify-content: space-between; margin-top:5px; font-size: 1em; }
        .order-summary-sidebar .total { font-weight: bold; font-size: 1.2em; border-top: 1px solid #ccc; padding-top: 10px; margin-top: 15px; display: flex; justify-content: space-between; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: bold; }
        .form-group input, .form-group select, .form-control, .form-select { width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; }
        .alert { padding: 15px; margin-bottom: 20px; border-radius: 5px; word-wrap: break-word; border: 1px solid transparent; }
        .empty-cart-message { text-align: center; color: #666; margin-top: 1rem; }
        button[type="submit"] { background-color: #28a745; color: white; padding: 12px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 1em; transition: background-color 0.2s; }
        button[type="submit"]:hover { background-color: #218838; }
        button[type="submit"]:disabled { background-color: #aaa; cursor: not-allowed; }
        .address-selection-group { margin-bottom: 20px; border: 1px solid #eee; padding: 15px; border-radius: 5px; background-color: #fdfdfd;}
        .address-selection-group h5 { margin-top: 0; margin-bottom: 15px; }
        .address-option { margin-bottom: 10px; padding: 10px; border: 1px solid #ddd; border-radius: 4px; cursor: pointer; transition: background-color 0.2s ease; }
        .address-option:has(input[type="radio"]:checked) { background-color: #e7f1ff; border-color: #9cbbff; }
        .address-option label { display: block; font-weight: normal; margin-bottom: 0; cursor: pointer; }
        .address-option input[type="radio"] { margin-right: 10px; vertical-align: top; }
        .address-option p { margin: 2px 0 2px 25px; font-size: 0.95em; color: #333; }
        /* #new-address-fields-container removed as it's no longer needed */
        @media (max-width: 992px) {
             .sidenav { width: 60px; } .sidenav .logo-container { display: none; } .sidenav a span { display: none; } .sidenav .logout-section span, .sidenav .about-section span, .sidenav .ask-us-section span { display: none; }
             .sidenav a { padding: 10px 0; justify-content: center; gap: 0; border-left-width: 0; border-right: 3px solid transparent; transition: background-color 0.2s ease, color 0.2s ease, border-right-color 0.2s ease; }
             .sidenav a:hover { border-left-color: transparent; border-right-color: #555; }
             .sidenav a.active { border-left-color: transparent; border-right-color: #4a90e2; }
             .sidenav .ask-us-section a, .sidenav .about-section a { border-right-color: transparent !important;}
             .sidenav .ask-us-section a:hover, .sidenav .about-section a:hover { border-right-color: #6c757d !important; }
             .sidenav .ask-us-section a.active, .sidenav .about-section a.active { border-right-color: #4a90e2 !important; }
             .sidenav .logout-section a { border-right-color: transparent !important; }
             .sidenav .logout-section a:hover { border-right-color: #ffc107 !important; }
             .sidenav a i { margin-right: 0; font-size: 1.5em; }
             .main { margin-left: 60px; width: calc(100% - 60px); padding: 20px; }
             footer { margin-left: 60px; width: calc(100% - 60px); }
         }
         @media (max-width: 768px) {
             body { padding-top: 0; } header { position: static; height: auto; flex-direction: column; align-items: stretch; } .header-right { margin-top: 10px; width: 100%; justify-content: space-between;}
             .sidenav { display: none; }
             .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; } .main h2.page-title { font-size: 1.6em; }
             .checkout-container { padding: 15px; gap: 20px; flex-direction: column; }
             .checkout-form-section, .order-summary-sidebar { flex-basis: 100%; min-width: unset; }
             footer { margin-left: 0; width: 100%; }
         }
         @media (max-width: 480px) { .main h2.page-title { font-size: 1.4em; } }
    </style>
</head>
<body>
<div class="main">
    <div class="checkout-container">
        <div class="checkout-form-section">
            <h2 class="page-title mb-4">Shipping & Payment</h2>

            <?php if (!empty($dbError)): ?>
                <div class='alert alert-danger'><?= htmlspecialchars($dbError) ?></div>
            <?php endif; ?>
            <?php if ($message): ?>
                <div class="alert alert-<?php echo htmlspecialchars($messageType); ?>">
                    <?php echo nl2br(htmlspecialchars($message)); ?>
                </div>
            <?php endif; ?>

            <?php
            $isSuccessfulOrderPost = ($_SERVER["REQUEST_METHOD"] === "POST" && $messageType === 'success');
            // $canProceedWithCheckout is now determined earlier based on cart and address availability
            $showCheckoutForm = !$isSuccessfulOrderPost && $canProceedWithCheckout;

            if ($showCheckoutForm) {
            ?>
                <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="POST" id="checkoutForm" class="needs-validation" novalidate>
                    <div class="form-group">
                        <label for="name">Recipient Full Name</label>
                        <input type="text" id="name" name="name" class="form-control" required
                               value="<?php echo isset($_POST['name']) ? htmlspecialchars($_POST['name']) : ''; ?>">
                        <div class="invalid-feedback">Please enter the recipient's full name.</div>
                    </div>

                    <div class="address-selection-group form-group">
                        <h5><i class="bi bi-truck"></i> Select Shipping Address</h5>
                        <?php if (!empty($savedAddresses)): ?>
                            <?php
                            $postedAddressId = $_POST['selected_address_id'] ?? null;
                            $checkedADefaultOrFirst = false;
                            $hasDefaultAddressInLoop = false; 
                            foreach($savedAddresses as $addr) { if ($addr['Is_Default']) $hasDefaultAddressInLoop = true; }
                            ?>
                            <?php foreach($savedAddresses as $index => $addr): ?>
                                <?php
                                $isChecked = false;
                                if ($postedAddressId !== null) {
                                    if ($postedAddressId == $addr['Address_ID']) $isChecked = true;
                                } else {
                                    if ($addr['Is_Default'] && !$checkedADefaultOrFirst) {
                                        $isChecked = true; $checkedADefaultOrFirst = true;
                                    } elseif (!$hasDefaultAddressInLoop && $index === 0 && !$checkedADefaultOrFirst) {
                                        $isChecked = true; $checkedADefaultOrFirst = true;
                                    }
                                }
                                ?>
                                <div class="address-option">
                                    <input type="radio" name="selected_address_id" value="<?= $addr['Address_ID'] ?>"
                                           id="addr_<?= $addr['Address_ID'] ?>" required <?= $isChecked ? 'checked' : '' ?>>
                                    <label for="addr_<?= $addr['Address_ID'] ?>">
                                        <strong>Saved Address <?= $addr['Is_Default'] ? '(Default)' : '#' . ($index + 1) ?>:</strong>
                                        <p><?= htmlspecialchars($addr['Street_Address']) ?><br>
                                           <?= htmlspecialchars($addr['Barangay']) ?>, <?= htmlspecialchars($addr['City']) ?><br>
                                           <?= htmlspecialchars($addr['Province']) ?>, <?= htmlspecialchars($addr['Zip_code']) ?></p>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        <?php else: /* This case should ideally be handled by $canProceedWithCheckout disabling the form */ ?>
                             <p class="text-danger">You have no saved addresses. Please add an address in your account settings.</p>
                        <?php endif; ?>
                        <div class="invalid-feedback d-block" id="address-validation-message" style="display: none;">Please select a shipping address.</div>
                    </div>

                    <div class="form-group mt-3">
                        <label for="payment-method">Payment Method</label>
                        <select id="payment-method" name="payment-method" class="form-select" required>
                            <option value="" <?= (!isset($_POST['payment-method']) || $_POST['payment-method'] == '') ? 'selected' : ''; ?>>-- Select Method --</option>
                            <option value="COD" <?= (isset($_POST['payment-method']) && $_POST['payment-method'] == 'COD') ? 'selected' : ''; ?>>Cash on Delivery (COD)</option>
                            <option value="GCash" <?= (isset($_POST['payment-method']) && $_POST['payment-method'] == 'GCash') ? 'selected' : ''; ?>>GCash (Placeholder)</option>
                        </select>
                         <div class="invalid-feedback">Please select a payment method.</div>
                    </div>

                    <button type="submit" class="btn btn-success btn-lg w-100 mt-4" <?php if (!$canProceedWithCheckout) echo 'disabled'; ?> >
                        <i class="bi bi-lock-fill"></i> Place Order
                    </button>
                </form>
            <?php
            } elseif (!$canProceedWithCheckout && !$isSuccessfulOrderPost && empty($dbError)) {
                 // Message for cart empty or no addresses is now handled by $message variable at the top
                 // This block will show if $message was set for these reasons.
                 // If $dbError is present, it takes precedence.
                 // If $message is still empty here, it means cart became valid but addresses became invalid post-load.
                 if (empty($message)) {
                     if ($cartIsEmptyOrInvalid) {
                        echo '<div class="alert alert-warning text-center">Your cart is empty or contains only out-of-stock items. <a href="userCart.php">Return to Cart</a>.</div>';
                     } elseif (empty($savedAddresses)) {
                        echo '<div class="alert alert-warning text-center">You have no saved shipping addresses. Please <a href="userAcc.php">add an address</a> to your account.</div>';
                     }
                 }
            }
            ?>
        </div>

        <div class="order-summary-sidebar">
            <h3>Order Summary</h3>
            <?php if (!empty($detailedCartItems)): ?>
                <ul>
                    <?php foreach ($detailedCartItems as $item): ?>
                        <li>
                            <span><?= htmlspecialchars($item['ProductName'] ?? 'N/A'); ?> (x<?= (int)($item['QuantityForOrder'] ?? 0); ?>)</span>
                            <span>₱<?php
                                $quantityForSubtotal = $item['QuantityForOrder'] ?? 0;
                                $itemSubtotal = (isset($item['ProductPrice']) && is_numeric($item['ProductPrice'])) ? $item['ProductPrice'] * $quantityForSubtotal : 0;
                                echo number_format($itemSubtotal, 2);
                            ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <div class="subtotal-line">
                    <span>Subtotal:</span>
                    <span>₱<?= number_format($totalAmount, 2); ?></span>
                </div>
                <div class="shipping-line">
                    <span>Shipping Fee:</span>
                    <span>₱<?= number_format($shippingFee, 2); ?></span>
                </div>
                <div class="total">
                    <span>Total:</span>
                    <span>₱<?= number_format($grandTotal, 2); ?></span>
                </div>
            <?php else: ?>
                 <?php if (!$isSuccessfulOrderPost): ?>
                     <p class="empty-cart-message">Your cart is currently empty.<br><a href="page1.php">Continue shopping?</a></p>
                 <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<footer>
    <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved.</p>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    (function () {
        'use strict';

        const checkoutForm = document.getElementById('checkoutForm');
        const addressValidationMessage = document.getElementById('address-validation-message');

        // No need for toggleNewAddressFieldsVisibility function anymore

        if (checkoutForm) {
            checkoutForm.addEventListener('submit', function (event) {
                let isAnAddressOptionSelected = false;
                // Check if any saved address radio is selected
                const currentSelectedRadio = document.querySelector('input[name="selected_address_id"]:checked');

                if (currentSelectedRadio) { // If there's a selection, it must be a saved address
                    isAnAddressOptionSelected = true;
                }

                // If there are saved addresses offered, one must be selected.
                const hasSavedAddressOptions = document.querySelectorAll('input[name="selected_address_id"]').length > 0;

                if (!isAnAddressOptionSelected && hasSavedAddressOptions) {
                    if (addressValidationMessage) addressValidationMessage.style.display = 'block';
                    event.preventDefault();
                    event.stopPropagation();
                } else if (addressValidationMessage) {
                    addressValidationMessage.style.display = 'none';
                }

                if (!checkoutForm.checkValidity()) {
                    event.preventDefault();
                    event.stopPropagation();
                }
                checkoutForm.classList.add('was-validated');
            }, false);
        }

        const allAlerts = document.querySelectorAll('.alert');
        allAlerts.forEach(function (alert) {
            if (!alert.classList.contains('alert-success') &&
                !alert.classList.contains('alert-danger') &&
                !alert.classList.contains('alert-warning')) {
                if (alert.querySelector('[data-bs-dismiss="alert"]')) {
                    setTimeout(() => {
                        const alertInstance = bootstrap.Alert.getOrCreateInstance(alert);
                        if (alertInstance) alertInstance.close();
                    }, 7000);
                }
            }
        });

    })();
</script>

</body>
</html>
<?php
if ($pdo) { $pdo = null; }
?>
