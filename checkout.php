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

// --- BEGIN USER AUTHENTICATION AND TYPE ACCESS CONTROL ---
$customerUserTypeId = 2;
$adminUserTypeId = 1;

if (!isset($_SESSION['user_type_id'])) {
    error_log("CRITICAL: UserTypeID not set in session for UserID: " . $_SESSION['user_id'] . " on " . basename(__FILE__) . ". Forcing logout.");
    session_unset();
    session_destroy();
    header("Location: signIn.php?error=SessionInvalid");
    exit();
}

if ((int)$_SESSION['user_type_id'] !== $customerUserTypeId) {
    if ((int)$_SESSION['user_type_id'] === $adminUserTypeId) {
        header("Location: adminHome.php?message=AdminCheckoutRedirect");
        exit();
    } else {
        error_log("Unauthorized access attempt to " . basename(__FILE__) . " by UserID: " . $_SESSION['user_id'] . " with UserTypeID: " . $_SESSION['user_type_id']);
        header("Location: signIn.php?error=AccessDeniedToCheckout");
        exit();
    }
}
// --- END USER AUTHENTICATION AND TYPE ACCESS CONTROL ---

$host = "localhost";
$db = "ABC_DB";
$user = "root";
$pass = "";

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
$canProceedWithCheckout = false;

// --- Define Page Categories & Icons for Sidenav ---
$categories = [
    "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php",
    "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php"
];
$category_icons = [
    "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film",
    "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill",
    "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill"
];
$currentPage = basename($_SERVER['PHP_SELF']);



try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

    // Fetch cart items - this remains crucial
    $stmtCart = $pdo->prepare("SELECT c.Product_ID, c.Quantity, pt.Product_name AS ProductName, pt.Price AS ProductPrice, pt.StockQuantity AS Stock FROM CartTable c JOIN ProductTable pt ON c.Product_ID = pt.Product_ID WHERE c.UserID = ? AND pt.IsActive = TRUE");
    $stmtCart->execute([$userId]);
    $detailedCartItems = $stmtCart->fetchAll();

    $cartIsEmptyOrInvalid = true;
    if (!empty($detailedCartItems)) {
        $validItems = [];
        foreach ($detailedCartItems as $item) {
            // Still important to check current stock for calculating orderable quantity, even if not decrementing here
            $stock = $item['Stock'] ?? 0; 
            $quantityInCart = $item['Quantity'] ?? 0;
            if ($quantityInCart > 0) { // Customer wants at least one
                 // For this model, we might allow ordering even if stock is 0, if backorders are allowed.
                 // Or, enforce $stock > 0 if backorders are not allowed.
                 // For now, let's assume we check if customer wants a positive quantity.
                $quantityToCalculate = $quantityInCart; // Order the quantity they have in cart
                                                    // Later, admin will verify if this quantity can be fulfilled from stock.
                
                if (isset($item['ProductPrice']) && is_numeric($item['ProductPrice'])) {
                    $totalAmount += $item['ProductPrice'] * $quantityToCalculate;
                    $item['QuantityForOrder'] = $quantityToCalculate; 
                    $validItems[] = $item; 
                    $cartIsEmptyOrInvalid = false;
                } else { 
                    error_log("Checkout: Invalid price for User {$userId}, Product " . ($item['Product_ID'] ?? 'Unknown')); 
                }
            } else { 
                error_log("Checkout: Zero quantity in cart for User {$userId}, Product " . ($item['Product_ID'] ?? 'Unknown')); 
            }
        }
        $detailedCartItems = $validItems;
        if (empty($detailedCartItems)) { 
            $cartIsEmptyOrInvalid = true; 
            if (!$message) { $message = "Your cart has no available items or quantities are invalid. Please update your cart."; $messageType = 'warning'; }
        }
    }
    $grandTotal = $totalAmount + $shippingFee;

    $stmtAddr = $pdo->prepare("SELECT Address_ID, UserID, Street_Address, Barangay, City, Province, Zip_code, Is_Default, Address_Type FROM AddressTable WHERE UserID = ? ORDER BY Is_Default DESC, Address_ID ASC");
    $stmtAddr->execute([$userId]);
    $savedAddresses = $stmtAddr->fetchAll();

    // Initial check if checkout can proceed (based on cart and address existence)
    if (!$cartIsEmptyOrInvalid && !empty($savedAddresses)) { $canProceedWithCheckout = true; } 
    elseif (empty($savedAddresses) && !$cartIsEmptyOrInvalid) { if (!$message) { $message = "You have no saved shipping addresses. Please <a href='userAcc.php#addresses' class='alert-link'>add an address</a> to proceed."; $messageType = 'warning'; } $canProceedWithCheckout = false; } 
    elseif ($cartIsEmptyOrInvalid && empty($message)) { $message = "Your cart is empty. Please add items to cart."; $messageType = 'info'; $canProceedWithCheckout = false; } 
    else { $canProceedWithCheckout = false; }

    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        // Re-validate cart items from DB before processing POST
        $stmtCart->execute([$userId]); 
        $currentCartItems = $stmtCart->fetchAll();
        $currentTotalAmount = 0; 
        $currentValidItems = []; 
        $currentCartIsEmptyOrInvalid = true;
        if (!empty($currentCartItems)) {
             foreach ($currentCartItems as $item) { 
                 $quantityInCart = $item['Quantity'] ?? 0;
                 if ($quantityInCart > 0) { // Only consider items with quantity > 0
                     $quantityToCalculate = $quantityInCart; // Take the quantity from cart
                     if (isset($item['ProductPrice']) && is_numeric($item['ProductPrice'])) {
                         $currentTotalAmount += $item['ProductPrice'] * $quantityToCalculate;
                         $item['QuantityForOrder'] = $quantityToCalculate; 
                         $currentValidItems[] = $item; 
                         $currentCartIsEmptyOrInvalid = false;
                     }
                 }
             }
        }
        $detailedCartItems = $currentValidItems; 
        $totalAmount = $currentTotalAmount; 
        $grandTotal = $totalAmount + $shippingFee;
        if(empty($detailedCartItems)) $currentCartIsEmptyOrInvalid = true;

        // Re-fetch addresses in case they were changed in another tab.
        $stmtAddr->execute([$userId]); 
        $savedAddresses = $stmtAddr->fetchAll();
        // Update $canProceedWithCheckout based on re-validated cart and addresses
        if (!$currentCartIsEmptyOrInvalid && !empty($savedAddresses)) { 
            $canProceedWithCheckout = true; 
        } else { 
            $canProceedWithCheckout = false; 
            // Set messages if cart is empty or no addresses, only if $message isn't already set by a more specific check below
            if (empty($message)) {
                if ($currentCartIsEmptyOrInvalid) { $message = "Your cart became empty or invalid. Please check your cart."; $messageType = 'warning'; }
                else if (empty($savedAddresses)) { $message = "No shipping addresses found. Please <a href='userAcc.php#addresses' class='alert-link'>add an address</a>."; $messageType = 'warning';}
            }
        }
        
        // Initialize address variables for the order
        // MODIFIED: Recipient name is now derived from session, not from POST.
        $customerFirstName = $_SESSION['user_firstname'] ?? '';
        $customerLastName = $_SESSION['user_lastname'] ?? ''; // Assuming this session variable is set (e.g., during login)
        $customerFullName = trim($customerFirstName . ' ' . $customerLastName);
        $recipientName = htmlspecialchars($customerFullName);
        
        $selectedAddressId = $_POST['selected_address_id'] ?? null;
        $paymentMethod = htmlspecialchars(trim($_POST['payment-method'] ?? ''));
        
        $shipName = $recipientName; 
        $shipStreet = null; $shipBarangay = null; $shipCity = null; $shipProvince = null; $shipZip = null;
        $actualShippingAddressId = null; 
        $addressSelected = false; // Assume address is not validly selected initially
        $selectedAddressDetails = null; 

        // Validate form inputs first
        // MODIFIED: Validation for recipientName now checks the session-derived name.
        if (empty($recipientName)) { $message = "Recipient's full name is missing or not set in your profile."; $messageType = 'danger'; $canProceedWithCheckout = false; } 
        elseif (empty($selectedAddressId) || !is_numeric($selectedAddressId)) { $message = "Please select a valid shipping address."; $messageType = 'danger'; $canProceedWithCheckout = false; } 
        elseif (empty($paymentMethod)) { $message = "Please select a payment method."; $messageType = 'danger'; $canProceedWithCheckout = false; } 
        elseif ($currentCartIsEmptyOrInvalid) { if(empty($message)) {$message = "Your cart is empty or invalid. Please check your cart."; $messageType = 'warning';} $canProceedWithCheckout = false; } 
        else { // Basic inputs are present, now validate the selected address details
            $stmtSelectedAddr = $pdo->prepare("SELECT Address_ID, Street_Address, Barangay, City, Province, Zip_code FROM AddressTable WHERE Address_ID = ? AND UserID = ?");
            $stmtSelectedAddr->execute([$selectedAddressId, $userId]); 
            $selectedAddressDetails = $stmtSelectedAddr->fetch();

            if ($selectedAddressDetails) {
                if ($selectedAddressDetails['Street_Address'] === null || trim($selectedAddressDetails['Street_Address']) === '') {
                    $message = "The selected shipping address is incomplete (missing street address). Please update this address in your account or select a different one.";
                    $messageType = 'danger'; $addressSelected = false; 
                } else {
                    $actualShippingAddressId = $selectedAddressDetails['Address_ID']; $shipStreet = $selectedAddressDetails['Street_Address']; $shipBarangay = $selectedAddressDetails['Barangay'];
                    $shipCity = $selectedAddressDetails['City']; $shipProvince = $selectedAddressDetails['Province']; $shipZip = $selectedAddressDetails['Zip_code']; $addressSelected = true;
                }} 
            else { $message = "The selected address was not found or does not belong to you. Please select a valid address."; $messageType = 'danger'; $addressSelected = false; }}

        // --- Optional: Debug address state before transaction ---
        // echo "<pre style='background-color: lightyellow; border: 1px solid orange; padding: 10px; margin:10px; font-size:12px;'><b>DEBUG BEFORE TRANSACTION:</b>...\$addressSelected: "; var_dump($addressSelected); echo "</pre>";

        if ($canProceedWithCheckout && $addressSelected) { // Crucial check: cart must be valid AND a valid, complete address selected
            $paymentSuccessful = true; // Placeholder for actual payment processing
            if ($paymentSuccessful) {
                $pdo->beginTransaction(); $newOrderId = null;
                try {
                    $orderStmt = $pdo->prepare("INSERT INTO Orders (UserID, OrderDate, TotalAmount, ShippingAddress_ID, ShipName, ShipStreetAddress, ShipBarangay, ShipCity, ShipProvince, ShipZipCode, OrderStatus, PaymentMethod, PaymentStatus) VALUES (?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?, 'Pending', ?, 'Pending')");
                    $paramsForOrderExecute = [$userId, $grandTotal, $actualShippingAddressId, $shipName, $shipStreet, $shipBarangay, $shipCity, $shipProvince, $shipZip, $paymentMethod];
                    // echo "<pre style='font-size:10px; background:#eee; padding:5px;'>DEBUG: Orders Insert. Placeholders: " . substr_count($orderStmt->queryString, '?') . "</pre>";
                    if (count($paramsForOrderExecute) !== substr_count($orderStmt->queryString, '?')) { throw new Exception("Order insert parameter count mismatch."); }
                    if ($shipStreet === null) { throw new Exception("Programming error: Attempting to insert order with NULL ShipStreetAddress when it should be non-null based on \$addressSelected logic."); } // Safeguard
                    
                    $orderStmt->execute($paramsForOrderExecute); $newOrderId = $pdo->lastInsertId();
                    // echo "<pre style='font-size:10px; background:#eee; padding:5px;'>POST-EXECUTE: Orders Insert SUCCEEDED. New Order ID: " . htmlspecialchars($newOrderId) . "</pre>"; // DEBUG

                    $orderItemsStmt = $pdo->prepare("INSERT INTO OrderItems (OrderID, ProductID, Quantity, PricePerItem) VALUES (?, ?, ?, ?)");
                    if (empty($detailedCartItems)) { throw new Exception("Cart is empty before processing items loop."); }

                    foreach ($detailedCartItems as $itemIndex => $item) {
                        $productId = $item['Product_ID'] ?? null;
                        $quantityForOrder = $item['QuantityForOrder'] ?? 0; // This is the quantity from cart
                        $pricePerItem = $item['ProductPrice'] ?? 0;
                        // echo "<pre style='font-size:10px; background:#eef; padding:5px;'>LOOP ITEM #".($itemIndex+1)." PID: ".htmlspecialchars($productId)." Qty: ".$quantityForOrder."</pre>"; // DEBUG

                        if ($productId && $quantityForOrder > 0 && is_numeric($pricePerItem)) {
                            //
                            // ===== STOCK UPDATE LOGIC IS NOW REMOVED FROM HERE =====
                            // The stock will be updated by an admin when order status changes to 'Shipped'
                            // echo "<pre style='font-size:10px; background:#efe; padding:5px;'>INFO: Stock update for Product ID ".htmlspecialchars($productId)." will occur upon shipping.</pre>"; // DEBUG
                            // ===== END OF REMOVED STOCK UPDATE LOGIC =====
                            
                            // Insert into OrderItems table
                            $paramsForOrderItems = [$newOrderId, $productId, $quantityForOrder, $pricePerItem];
                            $orderItemsStmt->execute($paramsForOrderItems);
                            // echo "<pre style='font-size:10px; background:#ffe; padding:5px;'>POST-EXECUTE: OrderItems Insert for Product ID ".htmlspecialchars($productId)." SUCCEEDED.</pre>"; // DEBUG
                        } else { 
                            error_log("Checkout: Skipping invalid item in loop for OrderItems creation: Order #{$newOrderId}, Product={$productId}, Qty={$quantityForOrder}"); 
                            // Consider if this scenario should throw an error and rollback, as it implies an issue with $detailedCartItems
                        }
                    } 
                    
                    $clearCartStmt = $pdo->prepare("DELETE FROM CartTable WHERE UserID = ?");
                    $clearCartStmt->execute([$userId]);
                    
                    $pdo->commit();
                    $message = "Thank you, " . htmlspecialchars($recipientName) . "! Your Order #{$newOrderId} has been placed successfully and is pending confirmation."; // $recipientName is now customer's full name
                    $messageType = 'success';
                    $detailedCartItems = []; $totalAmount = 0.00; $grandTotal = 0.00; $canProceedWithCheckout = false; // Reset for display
                } catch (Exception $orderError) { 
                    if($pdo->inTransaction()) { $pdo->rollBack(); }
                    // Enhanced error reporting 
                    $detailedErrorMessageForLog = "Caught Exception. Message: " . $orderError->getMessage() . " | Code: " . $orderError->getCode();
                    $sqlState = 'N/A'; $driverCode = 'N/A'; $driverMessage = 'N/A';
                    if ($orderError instanceof PDOException) {
                        $sqlState = $orderError->errorInfo[0] ?? 'N/A'; $driverCode = $orderError->errorInfo[1] ?? 'N/A'; $driverMessage = $orderError->errorInfo[2] ?? 'N/A';
                        $detailedErrorMessageForLog .= " | SQLSTATE: " . $sqlState . " | Driver Code: " . $driverCode . " | Driver Message: " . $driverMessage;
                    }
                    $detailedErrorMessageForLog .= " | File: " . $orderError->getFile() . " | Line: " . $orderError->getLine();
                    error_log("Checkout Order Processing Error User {$userId}, OrderID attempt {$newOrderId}. Details: " . $detailedErrorMessageForLog);

                    // Construct user-facing message based on error type
                    if (stripos($orderError->getMessage(), 'stock') !== false || ($driverMessage !== 'N/A' && stripos($driverMessage, 'stock') !== false) || stripos($orderError->getMessage(), 'reserve') !== false || stripos($orderError->getMessage(), 'Product does not exist') !== false ) {
                         $message = "Order processing issue: ".htmlspecialchars($orderError->getMessage()); 
                    } else {
                         $userFacingErrorCodeRef = $sqlState !== 'N/A' ? $sqlState . ($driverCode !== 'N/A' && $driverCode != 0 ? ' (DriverErr: ' . $driverCode . ')' : '') : $orderError->getCode();
                         $message = "Error processing order (Ref: " . htmlspecialchars($userFacingErrorCodeRef) . "). Contact support.";
                         if ($sqlState == '23000') { 
                             $message = "There's a data issue with your order (Ref: ".htmlspecialchars($sqlState). ($driverCode != 0 ? ' DriverErr: '.$driverCode : '')."). Please check your inputs or contact support. <br><div style='font-size:0.9em; margin-top:5px; padding:8px; background-color:#f8d7da; border:1px solid #f5c6cb; border-radius:4px;'><b>DB Details:</b> " . htmlspecialchars($driverMessage) . "</div>";
                         } else if ($orderError instanceof PDOException && !empty($driverMessage)) {
                            $message .= " <br><div style='font-size:0.9em; margin-top:5px; padding:8px; background-color:#fff3cd; border:1px solid #ffeeba; border-radius:4px;'><b>DB Details:</b> " . htmlspecialchars($driverMessage) . "</div>";
                         }
                         // Keep HY093 specific message in case it was a different underlying cause before
                         else if ($sqlState == 'HY093') { 
                            $message = "DB processing error (Ref: HY093 - Parameter Mismatch). Contact support. <br><div style='font-size:0.9em; margin-top:5px; padding:8px; background-color:#f8d7da; border:1px solid #f5c6cb; border-radius:4px;'><b>Error Details:</b><br>" .
                                       "<b>Message:</b> " . htmlspecialchars($orderError->getMessage()) . "<br><b>SQLSTATE:</b> " . htmlspecialchars($sqlState) . "<br><b>Driver Code:</b> " . htmlspecialchars($driverCode) . "<br><b>Driver Message:</b> " . htmlspecialchars($driverMessage) . "</div>";
                         }
                    }
                    $messageType = 'danger';
                } // End main order processing try-catch
            } else { $message = "Payment processing failed."; $messageType = 'danger'; } // Corresponds to if($paymentSuccessful)
        } else { // This 'else' corresponds to 'if ($canProceedWithCheckout && $addressSelected)'
            if (empty($message)) { // If a more specific message wasn't already set by input/address validation
                if ($currentCartIsEmptyOrInvalid){ $message = "Cannot proceed: Your cart is empty or has issues."; } 
                else if (!$addressSelected && !empty($_POST['selected_address_id'])) { $message = "Cannot proceed: The selected shipping address is incomplete or invalid."; } 
                else if (empty($_POST['selected_address_id'])) { $message = "Cannot proceed: Please select a shipping address."; } 
                // MODIFIED: Added a check for recipientName being empty, though this should be caught by the earlier validation
                else if (empty($recipientName)) { $message = "Cannot proceed: Recipient's name is missing from your profile.";}
                else { $message = "Cannot proceed with checkout. Please ensure all details are correct."; }
                $messageType = 'warning';
            }
        } // End if ($canProceedWithCheckout && $addressSelected)
    } // End POST request handling
} catch (PDOException $e) { // Catch DB connection errors
    $dbError = "Database connection error: " . $e->getMessage(); 
    error_log("Checkout Page (DB Connection Error): " . $e->getMessage() . " (Code: " . $e->getCode() . " SQLSTATE: " . ($e->errorInfo[0] ?? 'N/A') . ")");
    if(empty($message)) {$message = $dbError; $messageType = 'danger';}
}

require 'userNav.php'; 
?>
<body>
    <div class="main">
        <div class="checkout-container">
            <div class="checkout-form-section">
                <h2 class="page-title mb-4">Shipping & Payment</h2>
                <?php if (!empty($dbError)): ?> <div class='alert alert-danger alert-dismissible fade show' role='alert'><?= htmlspecialchars($dbError) ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div> <?php endif; ?>
                <?php if ($message): ?> <div class="alert alert-<?php echo htmlspecialchars($messageType); ?> alert-dismissible fade show" role="alert">
                        <?php echo nl2br(str_replace(['&lt;a','&gt;','&quot;','&lt;div','&lt;/div&gt;','&lt;small&gt;','&lt;/small&gt;','&lt;b&gt;','&lt;/b&gt;','&lt;br&gt;'],['<a','>','"','<div','</div>','<small>','</small>','<b>','</b>','<br>'],$message)); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div> <?php endif; ?>
                <?php 
                $isSuccessfulOrderPost = ($_SERVER["REQUEST_METHOD"] === "POST" && $messageType === 'success');
                // Determine if the form should be shown
                $showCheckoutForm = true; // Default to show
                if ($isSuccessfulOrderPost) {
                    $showCheckoutForm = false; // Don't show form on success
                } elseif ($_SERVER["REQUEST_METHOD"] === "POST" && !$addressSelected && !empty($_POST['selected_address_id'])) {
                    // If POST, and an address was selected but deemed invalid (e.g. NULL street by PHP logic)
                    // $message is already set by the PHP logic. We might not want to show the form here, just the message.
                    $showCheckoutForm = false; 
                } elseif (!$canProceedWithCheckout) { // Covers initial load if cart empty/no addresses, or if POST makes it not proceedable
                     // Further check: if recipient name is missing on initial load (derived from session for display)
                     $initialFirstName = $_SESSION['user_firstname'] ?? '';
                     $initialLastName = $_SESSION['user_lastname'] ?? '';
                     $initialFullName = trim($initialFirstName . ' ' . $initialLastName);
                     if (empty($initialFullName) && !$cartIsEmptyOrInvalid && !empty($savedAddresses)) { // If name is the only thing missing for an otherwise proceedable checkout
                        if (!$message) { // Only set message if not already set by other conditions
                            $message = "Your name is not fully set up in your profile. Please update your account information.";
                            $messageType = 'warning';
                        }
                        $showCheckoutForm = false; // Don't show form if name is missing
                     } elseif (!$canProceedWithCheckout) { // Original condition
                        $showCheckoutForm = false;
                     }
                }


                if ($showCheckoutForm) { ?>
                    <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="POST" id="checkoutForm" class="needs-validation" novalidate>
                        
                        <div class="form-group mb-3">
                            <label>Recipient Full Name</label>
                            <p class="form-control-plaintext">
                                <?php
                                    $displayFirstName = $_SESSION['user_firstname'] ?? '';
                                    $displayLastName = $_SESSION['user_lastname'] ?? ''; // Assuming this session variable is set
                                    $customerFullNameToDisplay = trim($displayFirstName . ' ' . $displayLastName);
                                    
                                    if (empty($customerFullNameToDisplay)) {
                                        // This should ideally be caught by PHP validation if it proceeds to POST.
                                        // For display, this indicates an issue.
                                        echo '<em>(Name not available - please update your profile)</em>';
                                    } else {
                                        echo htmlspecialchars($customerFullNameToDisplay);
                                    }
                                ?>
                            </p>
                        </div>
                        <div class="address-selection-group form-group"><h5><i class="bi bi-truck"></i> Select Shipping Address</h5> <?php if (!empty($savedAddresses)): ?><?php $first_run_static_check = true; foreach($savedAddresses as $index => $addr): $isChecked = false; $postedAddressId = $_POST['selected_address_id'] ?? null; $hasDefaultAddressInLoop = false; foreach($savedAddresses as $a) { if ($a['Is_Default']) $hasDefaultAddressInLoop = true; } if ($first_run_static_check) { static $checkedADefaultOrFirst_render = false; $first_run_static_check = false; } if ($postedAddressId !== null) { if ($postedAddressId == $addr['Address_ID']) $isChecked = true; } else { if ($addr['Is_Default'] && !$checkedADefaultOrFirst_render) { $isChecked = true; $checkedADefaultOrFirst_render = true; } elseif (!$hasDefaultAddressInLoop && $index === 0 && !$checkedADefaultOrFirst_render) { $isChecked = true; $checkedADefaultOrFirst_render = true;} } ?><div class="address-option"><input type="radio" name="selected_address_id" value="<?= htmlspecialchars((string)$addr['Address_ID']) ?>" id="addr_<?= htmlspecialchars((string)$addr['Address_ID']) ?>" required <?= $isChecked ? 'checked' : '' ?>><label for="addr_<?= htmlspecialchars((string)$addr['Address_ID']) ?>"><strong>Saved Address <?= $addr['Is_Default'] ? '(Default)' : '#' . ($index + 1) ?>:</strong><p><?= htmlspecialchars($addr['Street_Address'] ?? 'N/A - Update required') ?><br><?= htmlspecialchars($addr['Barangay']??'') ?>, <?= htmlspecialchars($addr['City']??'') ?><br><?= htmlspecialchars($addr['Province']??'') ?>, <?= htmlspecialchars($addr['Zip_code']??'') ?></p></label></div><?php endforeach; if (isset($checkedADefaultOrFirst_render)) unset($checkedADefaultOrFirst_render); ?><?php else: ?><p class="text-danger">You have no saved addresses. Please <a href="userAcc.php#addresses" class="alert-link">add an address</a>.</p><?php endif; ?><div class="invalid-feedback d-block" id="address-validation-message" style="display: none;">Please select a shipping address.</div></div>
                        <div class="form-group mt-3"><label for="payment-method">Payment Method</label><select id="payment-method" name="payment-method" class="form-select" required>
                            <option value="" <?= (!isset($_POST['payment-method']) || $_POST['payment-method'] == '') ? 'selected' : ''; ?>>-- Select Method --</option>
                            <option value="COD" <?= (isset($_POST['payment-method']) && $_POST['payment-method'] == 'COD') ? 'selected' : ''; ?>>Cash on Delivery (COD)</option>
                    </select><div class="invalid-feedback">Please select a payment method.</div></div>
                        <button type="submit" class="btn btn-success btn-lg w-100 mt-4" <?php if (!$canProceedWithCheckout && !($isSuccessfulOrderPost || ($_SERVER["REQUEST_METHOD"] === "POST" && !$addressSelected)) ) echo 'disabled'; else if ($_SERVER["REQUEST_METHOD"] === "POST" && !$addressSelected && !$isSuccessfulOrderPost) echo 'disabled'; ?> ><i class="bi bi-lock-fill"></i> Place Order</button>
                    </form>
                <?php } elseif (!$isSuccessfulOrderPost && empty($dbError) && empty($message)) { 
                     // Condition for showing messages when form is hidden due to initial validation failures
                     $initialFirstNameCheck = $_SESSION['user_firstname'] ?? '';
                     $initialLastNameCheck = $_SESSION['user_lastname'] ?? '';
                     $initialFullNameCheck = trim($initialFirstNameCheck . ' ' . $initialLastNameCheck);

                     if ($cartIsEmptyOrInvalid) { echo '<div class="alert alert-warning text-center">Your cart is empty. <a href="userCart.php" class="alert-link">Return to Cart</a> or <a href="page1.php" class="alert-link">continue shopping</a>.</div>'; } 
                     elseif (empty($savedAddresses)) { echo '<div class="alert alert-warning text-center">You have no saved shipping addresses. Please <a href="userAcc.php#addresses" class="alert-link">add an address</a> to proceed.</div>'; } 
                     elseif (empty($initialFullNameCheck) && !$cartIsEmptyOrInvalid && !empty($savedAddresses)) { // Specific message if name is the issue
                        echo '<div class="alert alert-warning text-center">Your recipient name is not set in your profile. Please <a href="userAcc.php" class="alert-link">update your account information</a> before proceeding.</div>';
                     }
                     else { echo '<div class="alert alert-warning text-center">Cannot proceed with checkout at this time. Please check your cart and address details.</div>'; }
                } ?>
            </div>
            <div class="order-summary-sidebar"><h3>Order Summary</h3><?php if (!empty($detailedCartItems)): ?><ul><?php foreach ($detailedCartItems as $item): ?><li><span><?= htmlspecialchars($item['ProductName'] ?? 'N/A'); ?> (x<?= (int)($item['QuantityForOrder'] ?? $item['Quantity'] ?? 0); ?>)</span><span>₱<?php $qtyForSubtotal = $item['QuantityForOrder'] ?? $item['Quantity'] ?? 0; $itemSubtotal = (isset($item['ProductPrice']) && is_numeric($item['ProductPrice'])) ? $item['ProductPrice'] * $qtyForSubtotal : 0; echo number_format($itemSubtotal, 2); ?></span></li><?php endforeach; ?></ul><div class="subtotal-line"><span>Subtotal:</span><span>₱<?= number_format($totalAmount, 2); ?></span></div><div class="shipping-line"><span>Shipping Fee:</span><span>₱<?= number_format($shippingFee, 2); ?></span></div><div class="total"><span>Total:</span><span>₱<?= number_format($grandTotal, 2); ?></span></div><?php else: if (!$isSuccessfulOrderPost): ?><p class="empty-cart-message">Your cart is currently empty.<br><a href="page1.php">Continue shopping?</a></p><?php endif; endif; ?></div>
        </div>
    </div>
    <footer><p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved.</p></footer>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script> 
        (function () { 'use strict'; 
        const cf=document.getElementById('checkoutForm'); // No 'name' input field for standard validation now
        const avm=document.getElementById('address-validation-message');
        if(cf){cf.addEventListener('submit',function(ev){let sao=false;const csr=document.querySelector
        ('input[name="selected_address_id"]:checked');if(csr)sao=true;const hso=document.querySelectorAll
        ('input[name="selected_address_id"]').length>0;if(!sao&&hso) // Check for address selection
        {if(avm)avm.style.display='block';ev.preventDefault();ev.stopPropagation();}
        else if(avm){avm.style.display='none';}
        // Check other required fields if any, besides the now static name
        if(!cf.checkValidity()){ev.preventDefault();ev.stopPropagation();}cf.classList.add('was-validated');},
        false);}})();
    </script>
</body>
</html>
<?php if ($pdo) { $pdo = null; } ?>