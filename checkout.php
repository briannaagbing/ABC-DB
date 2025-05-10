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
$currentPage = basename($_SERVER['PHP_SELF']); // To highlight active nav link if needed
// --- End Sidenav Data ---

// --- Initialize Variables ---
$totalAmount = 0.00;        // Subtotal of products
$shippingFee = 0.00;        // Shipping fee (currently fixed at 0)
$grandTotal = 0.00;         // Total amount including shipping
$detailedCartItems = [];    // Array to hold cart items with details
$savedAddresses = [];       // Array to hold user's saved addresses
$message = '';              // For displaying messages to the user
$messageType = 'danger';    // Default message type (danger, success, warning)
$dbError = '';              // To store database error messages
$userId = $_SESSION['user_id']; // Logged-in user's ID
$pdo = null;                // PDO connection object

try {
    // Establish PDO connection
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

    // --- Fetch Cart Items and Product Details ---
    // Uses CartTable.UserID and ProductTable.StockQuantity as per schema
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
    $cartIsEmptyOrInvalid = true; // Assume cart is empty or all items are invalid initially
    if (!empty($detailedCartItems)) {
        $validItems = []; // Store items that are actually in stock and valid
        foreach ($detailedCartItems as $item) {
            $stock = $item['Stock'] ?? 0;
            $quantityInCart = $item['Quantity'] ?? 0;

            if ($stock > 0 && $quantityInCart > 0) { // Check if item is in stock and quantity is positive
                $quantityToCalculate = min($quantityInCart, $stock); // Can only order up to available stock
                if (isset($item['ProductPrice']) && is_numeric($item['ProductPrice'])) {
                    $totalAmount += $item['ProductPrice'] * $quantityToCalculate;
                    $item['QuantityForOrder'] = $quantityToCalculate; // Store the quantity that can actually be ordered
                    $validItems[] = $item;
                    $cartIsEmptyOrInvalid = false; // Found at least one valid item
                } else {
                    error_log("Invalid price for User {$userId}, Product " . ($item['Product_ID'] ?? 'Unknown'));
                }
            } else {
                error_log("Item out of stock or invalid quantity for User {$userId}, Product " . ($item['Product_ID'] ?? 'Unknown'));
            }
        }
        $detailedCartItems = $validItems; // Update cart items to only those valid for checkout
        if (empty($detailedCartItems)) { // If all items were filtered out (e.g., out of stock)
             $cartIsEmptyOrInvalid = true;
             $message = "Your cart contains items that are currently out of stock or have invalid quantities. Please update your cart.";
             $messageType = 'warning';
        }
    }
    // Calculate Grand Total (Subtotal + Shipping Fee)
    $grandTotal = $totalAmount + $shippingFee;


    // --- Fetch Saved Addresses for the User ---
    // Uses AddressTable.UserID as per schema
    $stmtAddr = $pdo->prepare("
        SELECT Address_ID, UserID, Street_Address, Barangay, City, Province, Zip_code, Is_Default, Address_Type
        FROM AddressTable
        WHERE UserID = ?
        ORDER BY Is_Default DESC, Address_ID ASC
    ");
    $stmtAddr->execute([$userId]);
    $savedAddresses = $stmtAddr->fetchAll();
    $hasDefaultAddress = false; // Flag to check if a default address exists for UI logic

    // --- Handle Checkout Form Submission ---
    if ($_SERVER["REQUEST_METHOD"] == "POST") {

        // Re-fetch cart items inside POST to ensure data is absolutely current before processing order
        $stmtCart->execute([$userId]);
        $currentCartItems = $stmtCart->fetchAll();
        $currentTotalAmount = 0;    // Recalculate subtotal based on current cart state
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
             $detailedCartItems = $currentValidItems; // Use only currently valid items for the order
             $totalAmount = $currentTotalAmount;     // Update subtotal for the order
             $grandTotal = $totalAmount + $shippingFee; // Update grand total for the order
             if(empty($detailedCartItems)) $currentCartIsEmptyOrInvalid = true;
        }
        // --- End re-fetch and recalculation ---

        // --- Retrieve Form Data ---
        $recipientName = htmlspecialchars(trim($_POST['name'] ?? ''));
        $selectedAddressId = $_POST['selected_address_id'] ?? null; // 'new' or a numeric Address_ID
        $paymentMethod = htmlspecialchars(trim($_POST['payment-method'] ?? ''));

        // Initialize shipping details variables
        $shipStreet = null;
        $shipBarangay = null;
        $shipCity = null;
        $shipProvince = null;
        $shipZip = null;

        $addressSelectedOrEntered = false; // Validation flag

        // --- Determine Shipping Address based on form input ---
        if ($selectedAddressId === 'new') {
            // User chose to enter a new address
            $shipStreet = htmlspecialchars(trim($_POST['new_street'] ?? ''));
            $shipBarangay = htmlspecialchars(trim($_POST['new_barangay'] ?? ''));
            $shipCity = htmlspecialchars(trim($_POST['new_city'] ?? ''));
            $shipProvince = htmlspecialchars(trim($_POST['new_province'] ?? ''));
            $shipZip = htmlspecialchars(trim($_POST['new_zip'] ?? ''));

            // Validate new address fields
            if ($shipStreet && $shipBarangay && $shipCity && $shipProvince && $shipZip) {
                 $addressSelectedOrEntered = true;
            } else {
                 $message = "Please fill in all fields for the new shipping address.";
                 $messageType = 'danger';
            }
        } elseif (is_numeric($selectedAddressId)) {
            // User selected a saved address; fetch its details securely
            // Uses AddressTable.UserID for security check
            $stmtSelectedAddr = $pdo->prepare("
                SELECT Street_Address, Barangay, City, Province, Zip_code
                FROM AddressTable
                WHERE Address_ID = ? AND UserID = ?
            ");
            $stmtSelectedAddr->execute([$selectedAddressId, $userId]);
            $selectedAddressDetails = $stmtSelectedAddr->fetch();

            if ($selectedAddressDetails) {
                $shipStreet = $selectedAddressDetails['Street_Address'];
                $shipBarangay = $selectedAddressDetails['Barangay'];
                $shipCity = $selectedAddressDetails['City'];
                $shipProvince = $selectedAddressDetails['Province'];
                $shipZip = $selectedAddressDetails['Zip_code'];
                $addressSelectedOrEntered = true;
            } else {
                $message = "Selected address not found or does not belong to you.";
                $messageType = 'danger';
            }
        } else {
            // No valid address option was selected
            $message = "Please select a shipping address or enter a new one.";
            $messageType = 'danger';
        }

        // --- Process Order if all validations pass ---
        if ($recipientName && $addressSelectedOrEntered && $paymentMethod && !$currentCartIsEmptyOrInvalid) {

            // Placeholder for actual payment gateway integration
            $paymentSuccessful = true; // Assume payment is successful for this example

            if ($paymentSuccessful) {
                $pdo->beginTransaction(); // Start a database transaction
                $newOrderId = null;
                try {
                    // 1. Create Order Record in `Orders` table
                    // Uses Orders.UserID, TotalAmount (grand total), and specific shipping columns
                    $orderStmt = $pdo->prepare("
                        INSERT INTO Orders
                            (UserID, OrderDate, TotalAmount, ShipName, ShipStreetAddress, ShipBarangay, ShipCity, ShipProvince, ShipZipCode, OrderStatus, PaymentMethod, PaymentStatus)
                        VALUES
                            (?, NOW(), ?, ?, ?, ?, ?, ?, ?, 'Pending', ?, 'Pending')
                    ");
                    $orderStmt->execute([
                        $userId, $grandTotal, $recipientName, $shipStreet, $shipBarangay, $shipCity, $shipProvince, $shipZip, $paymentMethod
                    ]);
                    $newOrderId = $pdo->lastInsertId(); // Get the ID of the newly inserted order

                    // 2. Create OrderItems Records for each product in the order
                    $orderItemsStmt = $pdo->prepare("
                        INSERT INTO OrderItems (OrderID, ProductID, Quantity, PricePerItem)
                        VALUES (?, ?, ?, ?)
                    ");
                    // 3. Update Product Stock in `ProductTable`
                    // Uses ProductTable.StockQuantity
                    $stockUpdateStmt = $pdo->prepare("
                        UPDATE ProductTable SET StockQuantity = GREATEST(0, StockQuantity - :quantity)
                        WHERE Product_ID = :productId AND StockQuantity >= :quantity
                    ");

                    foreach ($detailedCartItems as $item) { // Loop through VALIDATED items only
                        $productId = $item['Product_ID'] ?? null;
                        $quantityForOrder = $item['QuantityForOrder'] ?? 0;
                        $pricePerItem = $item['ProductPrice'] ?? 0;

                        if ($productId && $quantityForOrder > 0 && is_numeric($pricePerItem)) {
                            // Attempt to update stock first
                            $stockUpdateStmt->execute([':quantity' => $quantityForOrder, ':productId' => $productId]);
                            if ($stockUpdateStmt->rowCount() == 0) {
                                 // Stock update failed (either insufficient stock now or product missing)
                                 throw new Exception("Could not reserve stock for product " . htmlspecialchars($item['ProductName'] ?? $productId) . ". Order cancelled.");
                            }
                            // If stock update was successful, insert into OrderItems
                            $orderItemsStmt->execute([$newOrderId, $productId, $quantityForOrder, $pricePerItem]);
                        } else {
                            error_log("Skipping invalid item during order insertion: Order #{$newOrderId}: Product={$productId}, Qty={$quantityForOrder}, Price={$pricePerItem}");
                        }
                    }

                    // 4. Clear User's Cart from `CartTable`
                    // Uses CartTable.UserID
                    $clearCartStmt = $pdo->prepare("DELETE FROM CartTable WHERE UserID = ?");
                    $clearCartStmt->execute([$userId]);

                    // If all steps are successful, commit the transaction
                    $pdo->commit();

                    // Set Success Message & Clear Local Data for display
                    $message = "Thank you, " . htmlspecialchars($recipientName) . "! Your Order #{$newOrderId} has been placed successfully.";
                    $messageType = 'success';
                    $detailedCartItems = []; // Clear local array for display
                    $totalAmount = 0.00;     // Clear local total for display
                    $grandTotal = 0.00;      // Clear local grand total
                    // Optional: Redirect to a dedicated order success page
                    // header("Location: order_success.php?orderId=" . $newOrderId);
                    // exit;

                } catch (Exception $orderError) { // Catch PDOException or general Exception
                    if($pdo->inTransaction()) { $pdo->rollBack(); } // Ensure rollback on error
                    // Log the detailed error for debugging
                    error_log("Order Processing Error for User {$userId}, OrderID attempt " . ($newOrderId ?? 'N/A') . ". PDO Error Code: " . $orderError->getCode() . ". Message: " . $orderError->getMessage());
                    // Provide a user-friendly message
                    if (stripos($orderError->getMessage(), 'stock') !== false) {
                         $message = "There was an issue processing your order due to stock availability changes. Please review your cart and try again.";
                    } else {
                         // Include the specific PDO error code (like HY093) in the user message for better support
                         $message = "There was an error processing your order (Code: DB-PROC-" . $orderError->getCode() . "). Please try again or contact support.";
                    }
                    $messageType = 'danger';
                }
            } else {
                // Payment failed (if actual payment gateway was used)
                $message = "Payment failed. Please check your payment details and try again.";
                $messageType = 'danger';
            }

        } elseif ($currentCartIsEmptyOrInvalid && $_SERVER["REQUEST_METHOD"] == "POST") {
            $message = "Your cart is empty or contains only out-of-stock items. Cannot place an order.";
            $messageType = 'warning';
        } elseif (!$addressSelectedOrEntered && $_SERVER["REQUEST_METHOD"] == "POST") {
             // Message is already set inside the address determination logic
             $messageType = 'danger';
        } elseif (!$recipientName && $_SERVER["REQUEST_METHOD"] == "POST") {
             $message = "Please enter the recipient's full name.";
             $messageType = 'danger';
        } elseif (!$paymentMethod && $_SERVER["REQUEST_METHOD"] == "POST") {
             $message = "Please select a payment method.";
             $messageType = 'danger';
        }
    } // End of POST handling

} catch (PDOException $e) {
    // This catch block handles errors during initial DB connection or pre-POST operations (cart/address fetching)
    $dbError = "Database error encountered: " . $e->getMessage() . " (Code: " . $e->getCode() . ")";
    error_log("Checkout Page (checkout.php) DB Error: " . $e->getMessage() . " (Code: " . $e->getCode() . ")");
    if (stripos($e->getMessage(), 'StockQuantity') !== false || stripos($e->getMessage(), 'CartTable') !== false || stripos($e->getMessage(), 'AddressTable') !== false) {
        $dbError .= "<br><b>Note:</b> There might be an issue accessing cart, stock, or address information.";
    }
    $detailedCartItems = [];
    $totalAmount = 0.00;
    $grandTotal = 0.00;
    $savedAddresses = [];
} finally {
    $pdo = null; // Close the database connection
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout (v2) - ABC|DB</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <style>
        /* --- Base Layout Styles (Consistent User Layout) --- */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        html { box-sizing: border-box; }
        *, *:before, *:after { box-sizing: inherit; }
        body { display: flex; flex-direction: column; min-height: 100vh; padding-top: 60px; } /* Body padding for fixed header */
        header { background-color: #2e2e2e; color: white; padding: 10px 20px; position: fixed; top: 0; left: 0; width: 100%; z-index: 1020; display: flex; justify-content: space-between; align-items: center; box-sizing: border-box; height: 60px; }
        .header-left { min-width: 50px; /* Placeholder for logo or menu toggle if sidenav is collapsible */ }
        .header-right { display: flex; align-items: center; gap: 10px; }
        .nav-button { background-color: transparent; color: white; border: none; padding: 8px 12px; border-radius: 5px; cursor: pointer; font-size: 16px; text-decoration: none; display: inline-flex; align-items: center; gap: 5px; transition: background-color 0.2s ease; }
        .nav-button i { font-size: 1.2em; }
        .nav-button:hover, .nav-button.active { background-color: rgba(255, 255, 255, 0.1); }

        /* Sidenav */
        .sidenav { position: fixed; top: 60px; left: 0; height: calc(100vh - 60px); width: 190px; background-color: #2e2e2e; display: flex; flex-direction: column; overflow-y: hidden; overflow-x: hidden; z-index: 1000; border-right: 1px solid #444; box-sizing: border-box; transition: width 0.3s ease; }
        .sidenav:hover { overflow-y: auto; } /* Allow scroll on hover if content exceeds height */
        .sidenav .logo-container { padding: 15px; text-align: center; border-bottom: 1px solid #444; margin-bottom: 10px; flex-shrink: 0; }
        .sidenav .logo { max-width: 70%; height: auto; }
        .sidenav-links { flex-grow: 1; overflow-y: auto; /* For scrolling category links if many */ }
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

        /* Footer */
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; margin-left: 190px; width: calc(100% - 190px); box-sizing: border-box; transition: margin-left 0.3s ease, width 0.3s ease;}

        /* Main Content Area */
        .main { margin-left: 190px; padding: 20px 30px; box-sizing: border-box; flex: 1; width: calc(100% - 190px); transition: margin-left 0.3s ease, width 0.3s ease; }
        .main h2.page-title { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; font-size: 1.8em; margin-top: 0; } /* Renamed for clarity */

        /* --- Checkout Specific Container Styles --- */
        .checkout-container { display: flex; flex-wrap: wrap; gap: 30px; max-width: 1200px; margin: 0 auto; background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 0 10px rgba(0,0,0,0.1); }
        .checkout-form-section { flex: 1.5; min-width: 300px; } /* Renamed for clarity */

        /* --- Order Summary Sidenav Styles --- */
        .order-summary-sidebar { flex: 1; min-width: 300px; background-color: #f9f9f9; padding: 20px; border: 1px solid #ddd; border-radius: 5px; height: fit-content; } /* Renamed for clarity */
        .order-summary-sidebar h3 { margin-top: 0; border-bottom: 1px solid #ccc; padding-bottom: 10px; margin-bottom: 15px; }
        .order-summary-sidebar ul { list-style: none; padding: 0; margin: 0 0 15px 0; }
        .order-summary-sidebar li { display: flex; justify-content: space-between; margin-bottom: 10px; font-size: 1em; }
        .order-summary-sidebar li span:first-child { flex-basis: 70%; margin-right: 10px; word-break: break-word; }
        .order-summary-sidebar li span:last-child { text-align: right; white-space: nowrap; }
        .order-summary-sidebar .subtotal-line, .order-summary-sidebar .shipping-line { display: flex; justify-content: space-between; margin-top:5px; font-size: 1em; }
        .order-summary-sidebar .total { font-weight: bold; font-size: 1.2em; border-top: 1px solid #ccc; padding-top: 10px; margin-top: 15px; display: flex; justify-content: space-between; }

        /* --- Form/Message Styles --- */
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: bold; }
        .form-group input, .form-group select, .form-control, .form-select { width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; }
        .alert { padding: 15px; margin-bottom: 20px; border-radius: 5px; word-wrap: break-word; border: 1px solid transparent; }
        .empty-cart-message { text-align: center; color: #666; margin-top: 1rem; } /* Renamed for clarity */
        button[type="submit"] { background-color: #28a745; color: white; padding: 12px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 1em; transition: background-color 0.2s; }
        button[type="submit"]:hover { background-color: #218838; }
        button[type="submit"]:disabled { background-color: #aaa; cursor: not-allowed; }

         /* --- Address Selection Styles --- */
        .address-selection-group { margin-bottom: 20px; border: 1px solid #eee; padding: 15px; border-radius: 5px; background-color: #fdfdfd;} /* Renamed for clarity */
        .address-selection-group h5 { margin-top: 0; margin-bottom: 15px; }
        .address-option { margin-bottom: 10px; padding: 10px; border: 1px solid #ddd; border-radius: 4px; cursor: pointer; transition: background-color 0.2s ease; }
        .address-option:has(input[type="radio"]:checked) { background-color: #e7f1ff; border-color: #9cbbff; }
        .address-option label { display: block; font-weight: normal; margin-bottom: 0; cursor: pointer; }
        .address-option input[type="radio"] { margin-right: 10px; vertical-align: top; }
        .address-option p { margin: 2px 0 2px 25px; /* Indent address lines */ font-size: 0.95em; color: #333; }
        #new-address-fields-container { margin-top: 15px; padding-top: 15px; border-top: 1px dashed #ccc; } /* Renamed for clarity */

        /* --- Responsive Styles --- */
         @media (max-width: 992px) { /* For tablets and smaller desktops where sidenav collapses */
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
         @media (max-width: 768px) { /* For mobile devices */
             body { padding-top: 0; } /* Remove top padding as header becomes static */
             header { position: static; height: auto; flex-direction: column; align-items: stretch; }
             .header-right { margin-top: 10px; width: 100%; justify-content: space-between;}
             .sidenav { display: none; } /* Hide sidenav on mobile */
             .main { margin-left: 0; padding: 20px 15px 40px 15px; width: 100%; } .main h2.page-title { font-size: 1.6em; }
             .checkout-container { padding: 15px; gap: 20px; flex-direction: column; } /* Stack form and summary */
             .checkout-form-section, .order-summary-sidebar { flex-basis: 100%; min-width: unset; }
             footer { margin-left: 0; width: 100%; }
         }
         @media (max-width: 480px) { .main h2.page-title { font-size: 1.4em; } }
    </style>
</head>
<body>

<header>
    <div class="header-left">
        </div>
    <div class="header-right">
        <a href="userCart.php" class="nav-button <?= ($currentPage === 'userCart.php') ? 'active' : '' ?>" aria-label="View Cart"><i class="bi bi-cart"></i> Cart</a>
        <a href="userOrders.php" class="nav-button <?= ($currentPage === 'userOrders.php') ? 'active' : '' ?>" aria-label="My Orders"><i class="bi bi-box-seam"></i> Orders</a>
        <a href="userAcc.php" class="nav-button <?= ($currentPage === 'userAcc.php') ? 'active' : '' ?>" aria-label="My Account"><i class="bi bi-person-fill"></i> Account</a>
    </div>
</header>

<div class="sidenav">
    <div class="logo-container"><a href="Home2.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a></div>
    <div class="sidenav-links">
        <?php
        if (isset($categories) && is_array($categories)) {
            foreach ($categories as $name => $link) {
                 $isActive = ''; // No category link is active on checkout page itself
                 $iconClass = $category_icons[$name] ?? $category_icons['Default'];
                 echo "<a href='$link' class='$isActive' title='" . htmlspecialchars($name) . "'><i class='$iconClass'></i><span>" . htmlspecialchars($name) . "</span></a>";
            }
        }
        ?>
    </div>
    <div class="ask-us-section">
         <a href="contact.php" title="Ask Us" class="<?= (basename($_SERVER['PHP_SELF']) === 'contact.php') ? 'active' : '' ?>">
             <i class="bi bi-question-circle-fill"></i>
             <span>Ask Us</span>
        </a>
    </div>
    <div class="about-section">
         <a href="abcdb.php" title="About Us" class="<?= (basename($_SERVER['PHP_SELF']) === 'abcdb.php') ? 'active' : '' ?>">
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
</div>

<div class="main">
    <div class="checkout-container">

        <div class="checkout-form-section">
            <h2 class="page-title mb-4">Shipping & Payment</h2>

            <?php if (!empty($dbError)): ?>
                <div class='alert alert-danger'><?= htmlspecialchars($dbError) ?></div>
            <?php endif; ?>
            <?php if ($message): ?>
                <div class="alert alert-<?php echo htmlspecialchars($messageType); ?>">
                    <?php echo nl2br(htmlspecialchars($message)); // nl2br for potential multiline error messages ?>
                </div>
            <?php endif; ?>

            <?php
            $isSuccessfulOrderPost = ($_SERVER["REQUEST_METHOD"] === "POST" && $messageType === 'success');
            $canProceedToCheckout = !$cartIsEmptyOrInvalid;
            $showCheckoutForm = !$isSuccessfulOrderPost && $canProceedToCheckout;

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
                        <h5><i class="bi bi-truck"></i> Shipping Address</h5>
                        <?php if (!empty($savedAddresses)): ?>
                            <?php
                            $postedAddressId = $_POST['selected_address_id'] ?? null;
                            $checkedADefaultOrFirst = false;
                            $hasDefaultAddress = false; // Re-check within this scope
                            foreach($savedAddresses as $addr) { if ($addr['Is_Default']) $hasDefaultAddress = true; }
                            ?>
                            <?php foreach($savedAddresses as $index => $addr): ?>
                                <?php
                                $isChecked = false;
                                if ($postedAddressId !== null) {
                                    if ($postedAddressId == $addr['Address_ID']) $isChecked = true;
                                } else {
                                    if ($addr['Is_Default'] && !$checkedADefaultOrFirst) {
                                        $isChecked = true;
                                        $checkedADefaultOrFirst = true;
                                    } elseif (!$hasDefaultAddress && $index === 0 && !$checkedADefaultOrFirst) {
                                        $isChecked = true;
                                        $checkedADefaultOrFirst = true;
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
                             <div class="address-option">
                                <input type="radio" name="selected_address_id" value="new" id="addr_new" required
                                       <?= ($postedAddressId === 'new') ? 'checked' : ((empty($savedAddresses) && $postedAddressId === null && !$checkedADefaultOrFirst) ? 'checked' : '') ?>>
                                <label for="addr_new">Enter a new shipping address</label>
                             </div>
                        <?php else: ?>
                             <p class="text-muted">No saved addresses found. Please enter a new one.</p>
                             <input type="hidden" name="selected_address_id" value="new">
                        <?php endif; ?>
                        <div class="invalid-feedback d-block" id="address-validation-message" style="display: none;">Please select or enter a shipping address.</div>
                    </div>

                    <div id="new-address-fields-container" style="display: <?= (empty($savedAddresses) || (isset($_POST['selected_address_id']) && $_POST['selected_address_id'] === 'new') || (!isset($_POST['selected_address_id']) && empty($savedAddresses)) ) ? 'block' : 'none'; ?>;">
                        <div class="form-group">
                            <label for="new_street">Street Address</label>
                            <input type="text" id="new_street" name="new_street" class="form-control"
                                   value="<?php echo isset($_POST['new_street']) ? htmlspecialchars($_POST['new_street']) : ''; ?>">
                            <div class="invalid-feedback">Street Address is required for a new address.</div>
                        </div>
                         <div class="form-group">
                            <label for="new_barangay">Barangay</label>
                            <input type="text" id="new_barangay" name="new_barangay" class="form-control"
                                   value="<?php echo isset($_POST['new_barangay']) ? htmlspecialchars($_POST['new_barangay']) : ''; ?>">
                            <div class="invalid-feedback">Barangay is required for a new address.</div>
                        </div>
                        <div class="form-group">
                            <label for="new_city">City</label>
                            <input type="text" id="new_city" name="new_city" class="form-control"
                                   value="<?php echo isset($_POST['new_city']) ? htmlspecialchars($_POST['new_city']) : ''; ?>">
                            <div class="invalid-feedback">City is required for a new address.</div>
                        </div>
                        <div class="form-group">
                            <label for="new_province">Province</label>
                            <input type="text" id="new_province" name="new_province" class="form-control"
                                   value="<?php echo isset($_POST['new_province']) ? htmlspecialchars($_POST['new_province']) : ''; ?>">
                            <div class="invalid-feedback">Province is required for a new address.</div>
                        </div>
                        <div class="form-group">
                            <label for="new_zip">ZIP/Postal Code</label>
                            <input type="text" id="new_zip" name="new_zip" class="form-control" pattern="\d{4,10}"
                                   value="<?php echo isset($_POST['new_zip']) ? htmlspecialchars($_POST['new_zip']) : ''; ?>">
                            <div class="invalid-feedback">A valid ZIP code (4-10 digits) is required for a new address.</div>
                        </div>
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

                    <button type="submit" class="btn btn-success btn-lg w-100 mt-4" <?php if (!$canProceedToCheckout) echo 'disabled'; ?> >
                        <i class="bi bi-lock-fill"></i> Place Order
                    </button>
                </form>
            <?php
            } elseif (!$canProceedToCheckout && !$isSuccessfulOrderPost) {
                 echo '<div class="alert alert-warning text-center">Your cart is empty or contains only out-of-stock items that cannot be ordered. <a href="userCart.php">Return to Cart</a> to make changes.</div>';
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

        const addressRadios = document.querySelectorAll('input[name="selected_address_id"]');
        const newAddressFieldsContainer = document.getElementById('new-address-fields-container');
        const newAddressRequiredInputs = newAddressFieldsContainer ? newAddressFieldsContainer.querySelectorAll('input[id^="new_"]') : [];
        const checkoutForm = document.getElementById('checkoutForm');
        const addressValidationMessage = document.getElementById('address-validation-message');
        const newAddressRadio = document.getElementById('addr_new');

        const hasAnySavedAddressOptions = Array.from(addressRadios).some(radio => radio.value !== 'new' && radio.id !== 'addr_new');

        function toggleNewAddressFieldsVisibility() {
            let showNewFields = false;
            const currentlySelectedRadio = document.querySelector('input[name="selected_address_id"]:checked');

            if (currentlySelectedRadio && currentlySelectedRadio.value === 'new') {
                showNewFields = true;
            } else if (!hasAnySavedAddressOptions && newAddressRadio) {
                newAddressRadio.checked = true;
                showNewFields = true;
            }

            if (newAddressFieldsContainer) {
                newAddressFieldsContainer.style.display = showNewFields ? 'block' : 'none';
                newAddressRequiredInputs.forEach(input => {
                    input.required = showNewFields;
                    if (!showNewFields) {
                        input.classList.remove('is-invalid', 'is-valid');
                    }
                });
            }

            if (addressValidationMessage) {
                 addressValidationMessage.style.display = 'none';
            }
        }

        addressRadios.forEach(radio => {
            radio.addEventListener('change', toggleNewAddressFieldsVisibility);
        });

        if (!hasAnySavedAddressOptions && newAddressRadio) {
            newAddressRadio.checked = true;
        }
        toggleNewAddressFieldsVisibility();


        if (checkoutForm) {
            checkoutForm.addEventListener('submit', function (event) {
                let isAnAddressOptionSelected = false;
                const currentSelectedRadio = document.querySelector('input[name="selected_address_id"]:checked');

                if (currentSelectedRadio) {
                    isAnAddressOptionSelected = true;
                }

                if (!isAnAddressOptionSelected && hasAnySavedAddressOptions) {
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
