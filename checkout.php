<?php
// ***** TEMPORARY: Enable FULL Error Reporting for Debugging (REMOVE FOR PRODUCTION) *****
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// *************************************************************************************

session_start();

// 1. Check User Authentication
if (!isset($_SESSION['user_id'])) {
    $_SESSION['redirect_message'] = "Please log in to proceed to checkout.";
    $_SESSION['redirect_message_type'] = 'warning';
    header("Location: signIn.php");
    exit();
}

// --- BEGIN USER TYPE ACCESS CONTROL ---
$requiredUserTypeId = 2; // Only UserTypeID 2 can access checkout
$adminUserTypeId = 1;    // Assuming admin UserTypeID is 1

if (!isset($_SESSION['user_type_id'])) {
    error_log("CRITICAL: UserTypeID not set in session for UserID: " . $_SESSION['user_id'] . " on checkout.php. Forcing logout.");
    session_unset();
    session_destroy();
    if (session_status() === PHP_SESSION_NONE) session_start();
    $_SESSION['redirect_message'] = "Your session is invalid. Please log in again.";
    $_SESSION['redirect_message_type'] = 'danger';
    header("Location: signIn.php?error=SessionInvalidCheckout");
    exit();
}

if ((int)$_SESSION['user_type_id'] !== $requiredUserTypeId) {
    if ((int)$_SESSION['user_type_id'] === $adminUserTypeId) {
        $_SESSION['redirect_message'] = "Checkout is for customers. Admins should use the admin panel.";
        $_SESSION['redirect_message_type'] = 'info';
        header("Location: adminHome.php?error=AccessDeniedToCheckout");
        exit();
    } else {
        error_log("Unauthorized access attempt to checkout.php by UserID: " . $_SESSION['user_id'] . " with UserTypeID: " . $_SESSION['user_type_id']);
        $_SESSION['redirect_message'] = "You are not authorized to access the checkout page.";
        $_SESSION['redirect_message_type'] = 'danger';
        header("Location: signIn.php?error=AccessDeniedRoleCheckout");
        exit();
    }
}
// --- END USER TYPE ACCESS CONTROL ---

$pageTitle = "Checkout - ABC|DB";
$host = "localhost";
$db_username = "root";
$db_password = "";
$database = "ABC_DB";
$pdo = null;
$dbError = '';
$userFirstName = 'User';

$categories = [ "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php", "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php" ];
$category_icons = [ "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film", "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill", "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill" ];
$currentPage = basename($_SERVER['PHP_SELF']);

$totalAmount = 0.00;
$detailedCartItems = [];
$message = '';
$messageType = 'danger';
$userId = $_SESSION['user_id'];
$cartIsEmptyOrInvalid = true;
$shippingFee = 0.00; // MODIFIED: Shipping fee set to 0
$savedAddresses = [];
$userProfileName = '';
$newOrderId = null;

try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $options = [ PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false ];
    $pdo = new PDO($dsn, $db_username, $db_password, $options);

    try {
        $stmtUser = $pdo->prepare("SELECT First_name, Last_name FROM Users WHERE UserID = :userId LIMIT 1");
        $stmtUser->bindParam(':userId', $userId, PDO::PARAM_INT);
        $stmtUser->execute();
        $userRow = $stmtUser->fetch();
        if ($userRow) {
            $userFirstName = !empty($userRow['First_name']) ? htmlspecialchars($userRow['First_name'], ENT_QUOTES, 'UTF-8') : ($_SESSION['username'] ?? 'User');
            $userProfileName = trim(htmlspecialchars($userRow['First_name'] ?? '', ENT_QUOTES, 'UTF-8') . ' ' . htmlspecialchars($userRow['Last_name'] ?? '', ENT_QUOTES, 'UTF-8'));
            if(empty(trim($userProfileName))) {
                $userProfileName = htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');
            }
        } else {
            $userFirstName = htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');
            $userProfileName = $userFirstName;
        }
    } catch (PDOException $nameError) {
        error_log("Error fetching user name (Checkout Page - UserID: {$userId}): " . $nameError->getMessage());
        $userFirstName = htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');
        $userProfileName = $userFirstName;
    }

    try {
        $stmtAddr = $pdo->prepare("SELECT * FROM AddressTable WHERE UserID = :user_id ORDER BY Is_Default DESC, Address_ID ASC");
        $stmtAddr->execute([':user_id' => $userId]);
        $savedAddresses = $stmtAddr->fetchAll();
    } catch (PDOException $e) {
        error_log("Error fetching saved addresses for UserID {$userId} on checkout: " . $e->getMessage());
        $dbError .= (empty($dbError) ? "" : "<br>") . "Could not load your saved addresses.";
    }

    $stmtCartCheck = $pdo->prepare("
        SELECT c.Product_ID, c.Quantity, pt.Product_name AS ProductName,
               pt.Price AS ProductPrice, pt.StockQuantity
        FROM CartTable c
        JOIN ProductTable pt ON c.Product_ID = pt.Product_ID
        WHERE c.UserID = :userId AND pt.IsActive = TRUE
    ");
    $stmtCartCheck->execute([':userId' => $userId]);
    $initialCartItems = $stmtCartCheck->fetchAll();

    $subTotalAmount = 0.00;
    if (!empty($initialCartItems)) {
        $validItems = [];
        foreach ($initialCartItems as $item) {
            $stock = $item['StockQuantity'] ?? 0;
            $quantityInCart = $item['Quantity'] ?? 0;
            if ($stock > 0 && $quantityInCart > 0) {
                $quantityToCalculate = min($quantityInCart, $stock);
                if (isset($item['ProductPrice']) && is_numeric($item['ProductPrice'])) {
                    $subTotalAmount += $item['ProductPrice'] * $quantityToCalculate;
                    $item['QuantityForOrder'] = $quantityToCalculate;
                    $validItems[] = $item;
                    $cartIsEmptyOrInvalid = false;
                }
            }
        }
        $detailedCartItems = $validItems;
        if (empty($detailedCartItems) && !empty($initialCartItems)) {
            $cartIsEmptyOrInvalid = true;
            if ($_SERVER["REQUEST_METHOD"] !== "POST") {
                $message = "Some items in your cart are out of stock or unavailable and have been excluded from this order. Please review your order summary or cart.";
                $messageType = 'warning';
            }
        }
    }
    $totalAmount = $subTotalAmount + $shippingFee; // shippingFee is now 0

    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        $stmtCartPostCheck = $pdo->prepare("
            SELECT c.Product_ID, c.Quantity, pt.Product_name AS ProductName,
                   pt.Price AS ProductPrice, pt.StockQuantity
            FROM CartTable c
            JOIN ProductTable pt ON c.Product_ID = pt.Product_ID
            WHERE c.UserID = :userId AND pt.IsActive = TRUE
        ");
        $stmtCartPostCheck->execute([':userId' => $userId]);
        $currentCartItemsOnPost = $stmtCartPostCheck->fetchAll();

        $postSubTotalAmount = 0;
        $validItemsForOrder = [];
        $postCartIsEmptyOrInvalid = true;

        if (!empty($currentCartItemsOnPost)) {
            foreach ($currentCartItemsOnPost as $item) {
                $stock = $item['StockQuantity'] ?? 0;
                $quantityInCart = $item['Quantity'] ?? 0;
                if ($stock > 0 && $quantityInCart > 0) {
                    $quantityToOrder = min($quantityInCart, $stock);
                    if (isset($item['ProductPrice']) && is_numeric($item['ProductPrice'])) {
                        $postSubTotalAmount += $item['ProductPrice'] * $quantityToOrder;
                        $item['QuantityForOrder'] = $quantityToOrder;
                        $validItemsForOrder[] = $item;
                        $postCartIsEmptyOrInvalid = false;
                    }
                }
            }
            if (empty($validItemsForOrder)) $postCartIsEmptyOrInvalid = true;
        }
        $postTotalAmount = $postSubTotalAmount + $shippingFee; // shippingFee is now 0

        $shipName = trim($_POST['name'] ?? '');
        $shipStreetAddress = trim($_POST['street_address'] ?? '');
        $shipBarangay = trim($_POST['barangay'] ?? '');
        $shipCity = trim($_POST['city'] ?? '');
        $shipProvince = trim($_POST['province'] ?? '');
        $shipZipCode = trim($_POST['zip'] ?? '');
        $paymentMethod = trim($_POST['payment_method'] ?? '');
        $selectedAddressIdInput = $_POST['selected_address_id'] ?? 'new_address';
        $selectedAddressId = ($selectedAddressIdInput !== 'new_address' && filter_var($selectedAddressIdInput, FILTER_VALIDATE_INT)) ? (int)$selectedAddressIdInput : null;

        if ($shipName && $shipStreetAddress && $shipBarangay && $shipCity && $shipProvince && $shipZipCode && $paymentMethod && !$postCartIsEmptyOrInvalid) {
            $paymentSuccessful = true; 

            if ($paymentSuccessful) {
                $pdo->beginTransaction();
                $orderParams = []; // Initialize for logging in catch block
                try {
                    $sqlOrderInsert = "INSERT INTO Orders (
                        UserID, OrderDate, TotalAmount, ShippingAddress_ID,
                        ShipName, ShipStreetAddress, ShipBarangay, ShipCity, ShipProvince, ShipZipCode,
                        OrderStatus, PaymentMethod, PaymentStatus
                    ) VALUES (
                        :userId, NOW(), :totalAmount, :shippingAddressId,
                        :shipName, :shipStreetAddress, :shipBarangay, :shipCity, :shipProvince, :shipZipCode,
                        'Processing', :paymentMethod, 'Paid'
                    )";
                    $orderStmt = $pdo->prepare($sqlOrderInsert);
                    $orderParams = [
                        ':userId' => $userId,
                        ':totalAmount' => $postTotalAmount,
                        ':shippingAddressId' => $selectedAddressId,
                        ':shipName' => $shipName,
                        ':shipStreetAddress' => $shipStreetAddress,
                        ':shipBarangay' => $shipBarangay,
                        ':shipCity' => $shipCity,
                        ':shipProvince' => $shipProvince,
                        ':shipZipCode' => $shipZipCode,
                        ':paymentMethod' => $paymentMethod
                    ];
                    $orderStmt->execute($orderParams);
                    $newOrderId = $pdo->lastInsertId();

                    $orderItemsStmt = $pdo->prepare("INSERT INTO OrderItems (OrderID, ProductID, Quantity, PricePerItem) VALUES (?, ?, ?, ?)");
                    $stockUpdateStmt = $pdo->prepare("UPDATE ProductTable SET StockQuantity = StockQuantity - :quantity WHERE Product_ID = :productId AND StockQuantity >= :quantity");

                    foreach ($validItemsForOrder as $item) {
                        $productId = $item['Product_ID'] ?? null;
                        $quantityForOrder = $item['QuantityForOrder'] ?? 0;
                        $price = $item['ProductPrice'] ?? 0;

                        if ($productId && $quantityForOrder > 0 && is_numeric($price)) {
                            $orderItemsStmt->execute([$newOrderId, $productId, $quantityForOrder, $price]);
                            $stockUpdateStmt->execute([':quantity' => $quantityForOrder, ':productId' => $productId]);
                            if ($stockUpdateStmt->rowCount() == 0) {
                                throw new Exception("Critical: Stock update failed for product ID {$productId} during order {$newOrderId}.");
                            }
                        }
                    }

                    $clearCartStmt = $pdo->prepare("DELETE FROM CartTable WHERE UserID = ?");
                    $clearCartStmt->execute([$userId]);
                    $pdo->commit();

                    $message = "Thank you, " . htmlspecialchars($shipName, ENT_QUOTES, 'UTF-8') . "! Your Order #{$newOrderId} has been placed successfully.";
                    $messageType = 'success';
                    $detailedCartItems = [];
                    $totalAmount = 0.00;
                    $subTotalAmount = 0.00;
                    $cartIsEmptyOrInvalid = true;

                } catch (Exception $orderError) {
                    if($pdo->inTransaction()) { $pdo->rollBack(); }
                    // Enhanced error logging
                    $errorDetails = "Order Processing Error User {$userId}, Order attempt " . ($newOrderId ?? 'N/A') . ": " . $orderError->getMessage();
                    if (!empty($orderParams)) { // Log parameters if available
                        $errorDetails .= " SQL Params: " . print_r($orderParams, true);
                    }
                    error_log($errorDetails);
                    $message = "There was an error processing your order. Please try again or contact support. Error: " . $orderError->getMessage();
                    $messageType = 'danger';
                    $detailedCartItems = $validItemsForOrder;
                    $subTotalAmount = $postSubTotalAmount;
                    $totalAmount = $postTotalAmount;
                    $cartIsEmptyOrInvalid = $postCartIsEmptyOrInvalid;
                }
            } else {
                $message = "Payment failed. Please check your payment details and try again.";
                $messageType = 'danger';
                $detailedCartItems = $validItemsForOrder;
                $subTotalAmount = $postSubTotalAmount;
                $totalAmount = $postTotalAmount;
                $cartIsEmptyOrInvalid = $postCartIsEmptyOrInvalid;
            }
        } elseif ($postCartIsEmptyOrInvalid && $_SERVER["REQUEST_METHOD"] == "POST") {
            $message = "Your order cannot be placed as the cart is empty or all items became out of stock. Please review your cart.";
            $messageType = 'danger';
            $detailedCartItems = []; $totalAmount = 0.00; $subTotalAmount = 0.00; $cartIsEmptyOrInvalid = true;
        } else if ($_SERVER["REQUEST_METHOD"] == "POST") {
            $message = "Please fill in all required shipping and payment fields.";
            $messageType = 'warning';
            $detailedCartItems = $validItemsForOrder ?? $detailedCartItems;
            $subTotalAmount = $postSubTotalAmount ?? $subTotalAmount;
            $totalAmount = $postTotalAmount ?? $totalAmount;
            $cartIsEmptyOrInvalid = $postCartIsEmptyOrInvalid ?? $cartIsEmptyOrInvalid;
        }
    }

} catch (PDOException $e) {
    $dbError = "Database error encountered: " . $e->getMessage();
    error_log("Checkout Page DB Error: " . $e->getMessage());
    $detailedCartItems = []; $totalAmount = 0.00; $subTotalAmount = 0.00; $cartIsEmptyOrInvalid = true; $pdo = null;
}

require 'userNav.php'; // Ensure this file is also free of non-standard spaces in PHP.
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link rel="stylesheet" href="css/base_design.css"> <link rel="stylesheet" href="css/checkout.css"> </head>
<body>

<div class="main">
    <div class="container-fluid mt-4">
        <div class="row g-4">
            <div class="col-lg-7 col-md-6 order-md-first">
                <div class="checkout-form-card card">
                    <div class="card-header bg-primary text-white">
                        <h2 class="h4 mb-0"><i class="bi bi-truck"></i> Shipping & <i class="bi bi-credit-card"></i> Payment</h2>
                    </div>
                    <div class="card-body p-4">
                        <?php if (!empty($dbError) && !$pdo): ?>
                            <div class='alert alert-danger fw-bold'><i class="bi bi-exclamation-octagon-fill"></i> Database Connection Error: <?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?><br>Checkout is currently unavailable. Please try again later.</div>
                        <?php elseif (!empty($dbError)): ?>
                            <div class='alert alert-warning'><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></div>
                        <?php endif; ?>

                        <?php if ($message): ?>
                            <div class="message alert alert-dismissible fade show <?= ($messageType === 'success') ? 'alert-success' : (($messageType === 'warning') ? 'alert-warning' : 'alert-danger') ?>" role="alert">
                                <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
                                <?php if ($messageType === 'success' && isset($newOrderId)): ?>
                                    <hr><a href="userOrderDetails.php?order_id=<?= $newOrderId ?>" class="alert-link fw-bold">View Your Order (#<?= $newOrderId ?>)</a>
                                <?php elseif ($messageType !== 'success' && $cartIsEmptyOrInvalid && $_SERVER["REQUEST_METHOD"] !== "POST"): ?>
                                    <hr><a href="userCart.php" class="alert-link fw-bold">Return to Cart</a>
                                <?php endif; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        <?php endif; ?>

                        <?php
                        $isOrderSuccess = ($_SERVER["REQUEST_METHOD"] === "POST" && $messageType === 'success');
                        $showForm = !$isOrderSuccess && (!$cartIsEmptyOrInvalid || ($_SERVER["REQUEST_METHOD"] === "POST" && $messageType !== 'success') );

                        if ($showForm && $pdo) {
                        ?>
                            <form action="checkout.php" method="POST" id="checkoutForm" class="needs-validation" novalidate>
                                <h4 class="mb-3">Shipping Address</h4>

                                <?php if (!empty($savedAddresses)): ?>
                                <div class="mb-3">
                                    <label for="saved_address_select" class="form-label">Choose a Saved Address (Optional)</label>
                                    <select id="saved_address_select" name="saved_address_select" class="form-select">
                                        <option value="new_address" <?= (!isset($_POST['selected_address_id']) || $_POST['selected_address_id'] === 'new_address' || $_POST['selected_address_id'] === '') ? 'selected' : '' ?>>-- Enter New Address Below --</option>
                                        <?php foreach ($savedAddresses as $addr):
                                            $isSelected = (isset($_POST['selected_address_id']) && $_POST['selected_address_id'] == $addr['Address_ID']);
                                        ?>
                                            <option value="<?= $addr['Address_ID'] ?>"
                                                <?= $isSelected ? 'selected' : '' ?>
                                                data-name="<?= htmlspecialchars($userProfileName, ENT_QUOTES, 'UTF-8') ?>"
                                                data-street="<?= htmlspecialchars($addr['Street_Address'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-barangay="<?= htmlspecialchars($addr['Barangay'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-city="<?= htmlspecialchars($addr['City'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-province="<?= htmlspecialchars($addr['Province'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-zip="<?= htmlspecialchars($addr['Zip_code'], ENT_QUOTES, 'UTF-8') ?>">
                                                <?= htmlspecialchars($addr['Street_Address'] . ', ' . $addr['Barangay'] . ($addr['Is_Default'] ? ' (Default)' : '')) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <?php endif; ?>
                                <input type="hidden" name="selected_address_id" id="selected_address_id" value="<?= htmlspecialchars($_POST['selected_address_id'] ?? 'new_address', ENT_QUOTES, 'UTF-8') ?>">

                                <div class="row g-3">
                                    <div class="col-12">
                                        <label for="name" class="form-label">Full Name (Recipient)</label>
                                        <input type="text" id="name" name="name" class="form-control" required value="<?= htmlspecialchars($_POST['name'] ?? $userProfileName, ENT_QUOTES, 'UTF-8') ?>">
                                        <div class="invalid-feedback">Recipient's full name is required.</div>
                                    </div>
                                    <div class="col-12">
                                        <label for="street_address" class="form-label">Street Address</label>
                                        <input type="text" id="street_address" name="street_address" class="form-control" required placeholder="House No., Street Name, Subdivision" value="<?= htmlspecialchars($_POST['street_address'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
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
                                        <div class="invalid-feedback">Valid ZIP Code required (4-10 digits).</div>
                                    </div>
                                </div>
                                <hr class="my-4">

                                <h4 class="mb-3">Payment</h4>
                                <div class="mb-4">
                                    <label for="payment_method" class="form-label">Payment Method</label>
                                    <select id="payment_method" name="payment_method" class="form-select" required>
                                        <option value="" <?= empty($_POST['payment_method']) ? 'selected' : ''; ?>>-- Select Payment Method --</option>
                                        <option value="CashOnDelivery" <?= (isset($_POST['payment_method']) && $_POST['payment_method'] == 'CashOnDelivery') ? 'selected' : ''; ?>>Cash on Delivery (COD)</option>
                                        <option value="GCash" <?= (isset($_POST['payment_method']) && $_POST['payment_method'] == 'GCash') ? 'selected' : ''; ?>>GCash (Online Payment - Placeholder)</option>
                                    </select>
                                    <div class="invalid-feedback">Please select a payment method.</div>
                                </div>
                                <hr class="my-4">

                                <div class="d-grid">
                                    <button type="submit" class="btn btn-primary btn-lg" <?php if ($cartIsEmptyOrInvalid && $_SERVER["REQUEST_METHOD"] !== "POST") echo 'disabled'; ?> >
                                        <i class="bi bi-lock-fill"></i> Place Order (₱<?= number_format($totalAmount, 2) ?>)
                                    </button>
                                    <?php if ($cartIsEmptyOrInvalid && $_SERVER["REQUEST_METHOD"] !== "POST"): ?>
                                        <small class="text-center text-danger mt-2">Cannot place order: your cart is empty or items are out of stock.</small>
                                    <?php endif; ?>
                                </div>
                            </form>
                        <?php
                        } elseif ($cartIsEmptyOrInvalid && !$isOrderSuccess) {
                            echo '<div class="alert alert-warning text-center">Your cart is empty or contains only out-of-stock items. <a href="userCart.php" class="alert-link">Return to Cart</a> to make changes or <a href="page1.php" class="alert-link">continue shopping</a>.</div>';
                        } elseif ($isOrderSuccess) {
                            echo '<div class="text-center mt-3"><a href="page1.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Continue Shopping</a></div>';
                        } elseif (!$pdo) {
                            // DB connection failure message handled above
                        }
                        ?>
                    </div> </div> </div> <div class="col-lg-5 col-md-6">
                <div class="order-summary-card card">
                    <div class="card-header bg-secondary text-white">
                        <h3 class="h5 mb-0"><i class="bi bi-basket3-fill"></i> Order Summary</h3>
                    </div>
                    <div class="card-body p-4">
                        <?php if (!empty($detailedCartItems)): ?>
                            <ul class="list-unstyled mb-3">
                                <?php foreach ($detailedCartItems as $item): ?>
                                    <li class="d-flex justify-content-between py-2 border-bottom">
                                        <div>
                                            <span class="d-block item-name"><?= htmlspecialchars($item['ProductName'] ?? 'N/A'); ?></span>
                                            <small class="text-muted">Qty: <?= (int)($item['QuantityForOrder'] ?? 0); ?></small>
                                        </div>
                                        <span class="text-muted item-subtotal">
                                            ₱<?php
                                                $qtyForSubtotal = $item['QuantityForOrder'] ?? 0;
                                                $price = $item['ProductPrice'] ?? 0;
                                                $itemSubtotalDisplay = is_numeric($price) ? $price * $qtyForSubtotal : 0;
                                                echo number_format($itemSubtotalDisplay, 2);
                                            ?>
                                        </span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <hr>
                            <div class="summary-line d-flex justify-content-between mb-2">
                                <span>Subtotal:</span>
                                <span id="summarySubtotal">₱<?= number_format($subTotalAmount, 2); ?></span>
                            </div>
                            <div class="summary-line d-flex justify-content-between mb-2">
                                <span>Shipping Fee:</span>
                                <span id="summaryShipping">₱<?= number_format($shippingFee, 2); // Will show 0.00 ?></span>
                            </div>
                            <div class="total d-flex justify-content-between fw-bold mt-3 pt-2 border-top fs-5">
                                <span>Total Amount:</span>
                                <span id="summaryTotalAmount">₱<?= number_format($totalAmount, 2); ?></span>
                            </div>
                        <?php else: ?>
                            <?php if (!$isOrderSuccess): ?>
                                <p class="text-center text-muted p-3 fst-italic">Your cart is currently empty or items are unavailable.</p>
                                <div class="text-center"><a href="page1.php" class="btn btn-sm btn-outline-primary">Start Shopping</a></div>
                            <?php else: ?>
                                 <p class="text-center text-muted p-3 fst-italic">Your order has been placed.</p>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div> </div> </div> </div> </div> </div> <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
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

    document.addEventListener('DOMContentLoaded', function() {
        const messageAlerts = document.querySelectorAll('.checkout-form-card .alert-dismissible');
        messageAlerts.forEach(alert => {
            if (!alert.classList.contains('alert-danger') && !alert.classList.contains('alert-warning')) {
                const alertInstance = bootstrap.Alert.getOrCreateInstance(alert);
                setTimeout(() => {
                    if (alertInstance && document.body.contains(alert)) alertInstance.close();
                }, 7000);
            }
        });

        const savedAddressSelect = document.getElementById('saved_address_select');
        const nameInput = document.getElementById('name');
        const streetInput = document.getElementById('street_address');
        const barangayInput = document.getElementById('barangay');
        const cityInput = document.getElementById('city');
        const provinceInput = document.getElementById('province');
        const zipInput = document.getElementById('zip');
        const selectedAddressIdInput = document.getElementById('selected_address_id');
        const userProfileNameJS = <?= json_encode($userProfileName ?? '') ?>;

        function populateAddressFields(option) {
            if(nameInput) nameInput.value = option.dataset.name || userProfileNameJS;
            if(streetInput) streetInput.value = option.dataset.street || '';
            if(barangayInput) barangayInput.value = option.dataset.barangay || '';
            if(cityInput) cityInput.value = option.dataset.city || '';
            if(provinceInput) provinceInput.value = option.dataset.province || '';
            if(zipInput) zipInput.value = option.dataset.zip || '';
        }

        function clearAddressFields() {
            if(nameInput) nameInput.value = userProfileNameJS;
            if(streetInput) streetInput.value = '';
            if(barangayInput) barangayInput.value = '';
            if(cityInput) cityInput.value = '';
            if(provinceInput) provinceInput.value = '';
            if(zipInput) zipInput.value = '';
        }

        if (savedAddressSelect) {
            savedAddressSelect.addEventListener('change', function() {
                const selectedOption = this.options[this.selectedIndex];
                if (this.value === 'new_address' || this.value === '') {
                    if(selectedAddressIdInput) selectedAddressIdInput.value = 'new_address';
                    clearAddressFields();
                    [nameInput, streetInput, barangayInput, cityInput, provinceInput, zipInput].forEach(el => { if(el) el.readOnly = false; });
                } else {
                    if(selectedAddressIdInput) selectedAddressIdInput.value = this.value;
                    populateAddressFields(selectedOption);
                }
            });

            const initialSelectedAddressId = selectedAddressIdInput ? selectedAddressIdInput.value : 'new_address';
            if (initialSelectedAddressId && initialSelectedAddressId !== 'new_address' && initialSelectedAddressId !== '') {
                let optionToSelect = Array.from(savedAddressSelect.options).find(opt => opt.value === initialSelectedAddressId);
                if (optionToSelect) {
                    savedAddressSelect.value = initialSelectedAddressId;
                     <?php if ($_SERVER["REQUEST_METHOD"] !== "POST"): ?>
                        populateAddressFields(optionToSelect);
                     <?php endif; ?>
                } else {
                    savedAddressSelect.value = 'new_address';
                    if(selectedAddressIdInput) selectedAddressIdInput.value = 'new_address';
                }
            } else if (initialSelectedAddressId === 'new_address' || initialSelectedAddressId === '') {
                savedAddressSelect.value = 'new_address';
                if(selectedAddressIdInput) selectedAddressIdInput.value = 'new_address';
            }
        }
    });
</script>

</body>
</html>
<?php
if ($pdo) {
    $pdo = null;
}
?>