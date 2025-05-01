<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging *****
// ***** REMOVE or disable these lines for production! *****
error_reporting(E_ALL);
ini_set('display_errors', 1);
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
$user = "root";
$pass = "";
// --- End Configuration ---

// +++ Define Page Categories for Navigation Sidenav +++
$categories = [
    "Action Camera" => "page1.php",
    "Digital Camera" => "page2.php",
    "Film Camera" => "page3.php",
    "Professional Camera" => "page4.php",
    "Studio and Broadcast" => "page5.php",
    "Accessories" => "page6.php"
];
$currentPage = basename($_SERVER['PHP_SELF']); // Get current script name
// +++ End Categories +++

$totalAmount = 0.00;
$detailedCartItems = [];
$message = '';
$userId = $_SESSION['user_id'];
$pdo = null;

try {
    // Establish PDO connection
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

    // --- Fetch Cart Items and Product Details ---
    $stmt = $pdo->prepare("
        SELECT
            c.Product_ID,
            c.Quantity,
            pt.Product_name AS ProductName,
            pt.Price AS ProductPrice
        FROM
            CartTable c
        JOIN
            ProductTable pt ON c.Product_ID = pt.Product_ID
        WHERE
            c.User_ID = ?
    ");
    $stmt->execute([$userId]);
    $detailedCartItems = $stmt->fetchAll();

    // --- Calculate Total Amount ---
    if (!empty($detailedCartItems)) {
        foreach ($detailedCartItems as $item) {
            if (isset($item['ProductPrice'], $item['Quantity']) && is_numeric($item['ProductPrice']) && is_numeric($item['Quantity'])) {
                $totalAmount += $item['ProductPrice'] * $item['Quantity'];
            } else {
                error_log("Invalid price or quantity for User {$userId}, Product " . ($item['Product_ID'] ?? 'Unknown'));
            }
        }
    }

    // --- Handle Checkout Form Submission ---
    if ($_SERVER["REQUEST_METHOD"] == "POST") {

        $name = htmlspecialchars(trim($_POST['name'] ?? ''));
        $address = htmlspecialchars(trim($_POST['address'] ?? ''));
        $city = htmlspecialchars(trim($_POST['city'] ?? ''));
        $state = htmlspecialchars(trim($_POST['state'] ?? ''));
        $zip = htmlspecialchars(trim($_POST['zip'] ?? ''));
        $country = htmlspecialchars(trim($_POST['country'] ?? ''));
        $paymentMethod = htmlspecialchars(trim($_POST['payment-method'] ?? ''));

        if ($name && $address && $city && $zip && $country && $paymentMethod && !empty($detailedCartItems)) {

            $paymentSuccessful = true; // <<< Placeholder

            if ($paymentSuccessful) {
                $pdo->beginTransaction();
                $newOrderId = null;
                try {
                    // Create Order Record
                    $orderStmt = $pdo->prepare("INSERT INTO Orders (User_ID, OrderDate, TotalAmount, ShipName, ShipAddress, ShipCity, ShipState, ShipZip, ShipCountry, OrderStatus, PaymentMethod) VALUES (?, NOW(), ?, ?, ?, ?, ?, ?, ?, 'Processing', ?)");
                    $orderStmt->execute([$userId, $totalAmount, $name, $address, $city, $state, $zip, $country, $paymentMethod]);
                    $newOrderId = $pdo->lastInsertId();

                    // Create OrderItems Records
                    $orderItemsStmt = $pdo->prepare("INSERT INTO OrderItems (OrderID, ProductID, Quantity, PricePerItem) VALUES (?, ?, ?, ?)");
                    foreach ($detailedCartItems as $item) {
                        $productId = $item['Product_ID'] ?? null;
                        $quantity = $item['Quantity'] ?? 0;
                        $price = $item['ProductPrice'] ?? 0;
                        if ($productId && $quantity > 0 && is_numeric($price)) {
                            $orderItemsStmt->execute([$newOrderId, $productId, $quantity, $price]);
                        } else {
                             error_log("Skipping invalid item for Order #{$newOrderId}: Product={$productId}, Qty={$quantity}, Price={$price}");
                        }
                    }

                    // Clear User's Cart
                    $clearCartStmt = $pdo->prepare("DELETE FROM CartTable WHERE User_ID = ?");
                    $clearCartStmt->execute([$userId]);

                    // Commit transaction
                    $pdo->commit();

                    // Set Success Message & Clear Local Data
                    $message = "Thank you, " . htmlspecialchars($name) . "! Your Order #{$newOrderId} has been placed successfully.";
                    $detailedCartItems = [];
                    $totalAmount = 0.00;

                } catch (PDOException $orderError) {
                    $pdo->rollBack();
                    error_log("Order Processing Error for User {$userId}, OrderID attempt " . ($newOrderId ?? 'N/A') . ": " . $orderError->getMessage());
                    $message = "There was an error processing your order (Code: DB-PROC). Please try again or contact support. Details: " . $orderError->getMessage();
                }
            } else {
                $message = "Payment failed. Please check your payment details and try again.";
            }

        } elseif (empty($detailedCartItems)) {
            $message = "Your cart is empty. Cannot place an order.";
        } else {
            $message = "Please fill in all required shipping and payment fields.";
        }
    }

} catch (PDOException $e) {
    error_log("Database error in checkout.php (Connection/Fetch): " . $e->getMessage());
    $message = "We encountered a database issue (Code: DB-LOAD). Please refresh the page or try again later. Details: " . $e->getMessage();
} finally {
    // $pdo = null;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css"> <style>
        /* --- Global Styles --- */
        body {
            font-family: sans-serif;
            margin: 0;
            padding: 0;
            background-color: #f4f4f4;
            padding-top: 60px; /* ADDED: Space for fixed header */
            display: flex; /* Needed for flex layout with sidenav */
            min-height: 100vh;
        }
        html {
             box-sizing: border-box;
        }
        *, *:before, *:after {
             box-sizing: inherit;
        }

        /* --- Header Styles --- */
        header {
            background-color: #2e2e2e;
            color: white;
            padding: 10px 20px;
            position: fixed; /* Fixed Header */
            top: 0;
            left: 0; /* Ensure it spans full width */
            width: 100%;
            z-index: 1001;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-sizing: border-box;
            height: 60px;
        }
        .header-left a img { max-height: 40px; vertical-align: middle; }
        .header-right { display: flex; align-items: center; gap: 15px; }
        .nav-button { background-color: transparent; color: white; border: none; padding: 8px 12px; border-radius: 5px; cursor: pointer; font-size: 16px; text-decoration: none; display: inline-flex; align-items: center; gap: 5px; transition: background-color 0.2s ease; }
        .nav-button i { font-size: 1.2em; }
        .nav-button:hover, .nav-button.active { background-color: rgba(255, 255, 255, 0.1); }

        /* +++ Navigation Sidenav Styles (NEW) +++ */
        .navigation-sidenav {
            position: fixed;
            top: 60px; /* Below header */
            left: 0;
            height: calc(100vh - 60px); /* Full height minus header */
            width: 190px; /* Width of the navigation */
            background-color: #2e2e2e;
            padding-top: 20px;
            overflow-y: auto;
            overflow-x: hidden;
            z-index: 1000; /* Below header */
            border-right: 1px solid #444;
            box-sizing: border-box;
        }
        .navigation-sidenav .logo-container {
            padding: 0 15px 20px 15px;
            text-align: center;
        }
        .navigation-sidenav .logo {
            max-width: 80%;
            height: auto;
        }
        .navigation-sidenav a {
            padding: 12px 15px;
            text-decoration: none;
            font-size: 16px;
            color: white;
            display: block;
            transition: background-color 0.2s ease, transform 0.2s ease;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .navigation-sidenav a:hover {
            background-color: rgba(255, 255, 255, 0.14);
            transform: translateX(5px);
        }
        .navigation-sidenav a.active { /* No link likely active on checkout */
            background-color: rgba(255, 255, 255, 0.2);
            font-weight: bold;
        }

        /* +++ Main Content Area Styles (NEW) +++ */
        .main-content-area {
            margin-left: 190px; /* Space for the navigation sidenav */
            padding: 20px;      /* Padding inside the main area */
            flex-grow: 1;       /* Take remaining width */
            box-sizing: border-box;
            width: calc(100% - 190px); /* Explicit width calculation */
        }

        /* --- Checkout Specific Container Styles --- */
        .checkout-container { /* Renamed from .container */
            display: flex;
            flex-wrap: wrap;
            gap: 30px;
            max-width: 1200px;
            margin: 0 auto; /* Center within main-content-area if max-width applies */
            background-color: #fff;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
        }
        .checkout-form {
            flex: 1.5;
            min-width: 300px;
         }

        /* --- Order Summary Sidenav Styles (Renamed class) --- */
        .order-summary-sidenav { /* Renamed from .sidenav */
            flex: 1;
            min-width: 300px;
            background-color: #f9f9f9;
            padding: 20px;
            border: 1px solid #ddd;
            border-radius: 5px;
            height: fit-content;
         }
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
        .empty-cart { text-align: center; color: #666; }

        /* --- Responsive Adjustments (Optional but Recommended) --- */
        @media (max-width: 992px) { /* Adjust breakpoint as needed */
            .navigation-sidenav {
                 width: 60px; /* Collapse sidenav */
                 overflow: hidden;
            }
             .navigation-sidenav .logo-container { display: none; }
             .navigation-sidenav a span { display: none; } /* Hide text, show only icons */
             .navigation-sidenav a i { /* Assuming icons are used */
                 font-size: 1.5em;
                 padding: 10px 0;
                 text-align: center;
                 width: 100%;
             }
            .main-content-area {
                margin-left: 60px; /* Adjust margin */
                width: calc(100% - 60px);
            }
        }
        @media (max-width: 768px) {
             .navigation-sidenav {
                 display: none; /* Hide completely on smaller screens */
             }
            .main-content-area {
                 margin-left: 0; /* Full width */
                 width: 100%;
                 padding: 10px; /* Reduce padding */
             }
            .checkout-container {
                 padding: 15px;
                 gap: 20px;
            }
            .checkout-form, .order-summary-sidenav {
                 flex-basis: 100%; /* Stack form and summary */
                 min-width: unset;
            }
        }

    </style>
</head>
<body>

    <header>
        <div class="header-left">
             <a href="Home2.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo"></a> </div>
        <div class="header-right">
            <a href="userCart.php" class="nav-button" aria-label="View Cart"><i class="bi bi-cart-fill"></i> Cart</a>
            <a href="userAcc.php" class="nav-button" aria-label="My Account"><i class="bi bi-person-fill"></i> Account</a>
        </div>
    </header>

    <div class="navigation-sidenav">
        <?php
        // Loop through categories to create navigation links
        foreach ($categories as $name => $link) {
            // No link will be 'active' on the checkout page itself
            $isActive = ''; // ($link === $currentPage) ? 'active' : '';
            // Add icons potentially here if desired, e.g., <i class="bi bi-..."></i>
            echo "<a href='$link' class='$isActive' title='" . htmlspecialchars($name) . "'>$name</a>";
        }
        ?>
    </div>

    <div class="main-content-area">

        <div class="checkout-container">

            <div class="checkout-form">
                <h2>Shipping & Payment Details</h2>

                <?php if ($message): ?>
                    <div class="message <?php echo (stripos($message, 'success') !== false || stripos($message, 'Thank you') !== false) ? 'success' : 'error'; ?>">
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>

                <?php
                // Determine if the form should be shown
                $isSuccessPost = ($_SERVER["REQUEST_METHOD"] === "POST" && (stripos($message, 'success') !== false || stripos($message, 'Thank you') !== false));
                $showForm = !$isSuccessPost;
                $isCartEmpty = empty($detailedCartItems);

                if ($isCartEmpty && !$isSuccessPost && $_SERVER["REQUEST_METHOD"] !== "POST") {
                    echo '<p class="empty-cart">Your cart is empty. <a href="page1.php">Continue shopping?</a></p>';
                } elseif ($showForm && !$isCartEmpty) {
                ?>
                    <form action="checkout.php" method="POST">
                         <div class="form-group">
                            <label for="name">Full Name</label>
                            <input type="text" id="name" name="name" required value="<?php echo isset($_POST['name']) ? htmlspecialchars($_POST['name']) : ''; ?>">
                        </div>
                        <div class="form-group">
                            <label for="address">Street Address</label>
                            <input type="text" id="address" name="address" required value="<?php echo isset($_POST['address']) ? htmlspecialchars($_POST['address']) : ''; ?>">
                        </div>
                        <div class="form-group">
                            <label for="city">City</label>
                            <input type="text" id="city" name="city" required value="<?php echo isset($_POST['city']) ? htmlspecialchars($_POST['city']) : ''; ?>">
                        </div>
                        <div class="form-group">
                            <label for="state">State/Province</label>
                            <input type="text" id="state" name="state" required value="<?php echo isset($_POST['state']) ? htmlspecialchars($_POST['state']) : ''; ?>">
                        </div>
                        <div class="form-group">
                            <label for="zip">ZIP/Postal Code</label>
                            <input type="text" id="zip" name="zip" required value="<?php echo isset($_POST['zip']) ? htmlspecialchars($_POST['zip']) : ''; ?>">
                        </div>
                        <div class="form-group">
                            <label for="country">Country</label>
                            <input type="text" id="country" name="country" required value="<?php echo isset($_POST['country']) ? htmlspecialchars($_POST['country']) : ''; ?>">
                        </div>
                        <div class="form-group">
                            <label for="payment-method">Payment Method</label>
                            <select id="payment-method" name="payment-method" required>
                                <option value="" <?php echo (!isset($_POST['payment-method']) || $_POST['payment-method'] == '') ? 'selected' : ''; ?>>-- Select Method --</option>
                                <option value="credit_card" <?php echo (isset($_POST['payment-method']) && $_POST['payment-method'] == 'credit_card') ? 'selected' : ''; ?>>Credit Card (Placeholder)</option>
                                <option value="paypal" <?php echo (isset($_POST['payment-method']) && $_POST['payment-method'] == 'paypal') ? 'selected' : ''; ?>>PayPal (Placeholder)</option>
                                <option value="bank_transfer" <?php echo (isset($_POST['payment-method']) && $_POST['payment-method'] == 'bank_transfer') ? 'selected' : ''; ?>>Bank Transfer (Placeholder)</option>
                            </select>
                        </div>
                        <button type="submit" <?php if ($isCartEmpty) echo 'disabled'; ?> >Place Order</button>
                    </form>
                <?php
                } elseif ($isCartEmpty && !$isSuccessPost && $message && stripos($message, 'empty') !== false) {
                     echo '<p class="empty-cart">' . htmlspecialchars($message) . ' <a href="page1.php">Continue shopping?</a></p>';
                }
                ?>

            </div> <div class="order-summary-sidenav"> <h3>Order Summary</h3>
                <?php if (!empty($detailedCartItems)): ?>
                    <ul>
                        <?php foreach ($detailedCartItems as $item): ?>
                            <li>
                                <span><?php echo htmlspecialchars($item['ProductName'] ?? 'N/A'); ?> (x<?php echo (int)($item['Quantity'] ?? 0); ?>)</span>
                                <span>₱<?php
                                    $subtotal = (isset($item['ProductPrice'], $item['Quantity']) && is_numeric($item['ProductPrice']) && is_numeric($item['Quantity']))
                                              ? $item['ProductPrice'] * $item['Quantity']
                                              : 0;
                                    echo number_format($subtotal, 2);
                                ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <div class="total">
                        <span>Total:</span>
                        <span>₱<?php echo number_format($totalAmount, 2); ?></span>
                    </div>
                <?php else: ?>
                     <?php
                        if (!$isSuccessPost) {
                             echo '<p class="empty-cart">Your cart is empty.</p>';
                        }
                     ?>
                <?php endif; ?>
            </div> </div> </div> </body>
</html>