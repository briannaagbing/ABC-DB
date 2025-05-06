<?php
session_start();
// 1. Check User Authentication
if (!isset($_SESSION['user_id'])) {
    header("Location: signIn.php");
    exit();
}

// --- BEGIN USER TYPE ACCESS CONTROL ---
$requiredUserTypeId = 2; // Only UserTypeID 2 can access this cart page
$adminUserTypeId = 1;    // Assuming admin UserTypeID is 1, for specific redirection

// 2. Check if user_type_id is set in session
if (!isset($_SESSION['user_type_id'])) {
    error_log("CRITICAL: UserTypeID not set in session for UserID: " . $_SESSION['user_id'] . " on userCart.php. Forcing logout.");
    session_unset();
    session_destroy();
    header("Location: signIn.php?error=SessionInvalidForCart");
    exit();
}

// 3. Check if the logged-in user has the correct UserTypeID
if ((int)$_SESSION['user_type_id'] !== $requiredUserTypeId) {
    if ((int)$_SESSION['user_type_id'] === $adminUserTypeId) {
        header("Location: adminHome.php?error=AdminAccessDeniedToUserCart");
        exit();
    } else {
        error_log("Unauthorized access attempt to userCart.php by UserID: " . $_SESSION['user_id'] . " with UserTypeID: " . $_SESSION['user_type_id']);
        header("Location: signIn.php?error=AccessDeniedRoleForCartPage");
        exit();
    }
}
// --- END USER TYPE ACCESS CONTROL ---

// --- Page Specific Configuration ---
$pageTitle = "Shopping Cart - ABC|DB";

// --- Configuration & DB Connection ---
$host = "localhost";
$db_user = "root";
$db_pass = "";
$database = "ABC_DB";
$pdo = null;
$dbError = '';
$cartItems = [];
$userFirstName = 'User';

$user_id = $_SESSION['user_id'];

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


// --- Connect to Database & Fetch User Name & Cart ---
try {
    $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, $db_user, $db_pass, $options);

    // Fetch User's First Name
    try {
        $stmtName = $pdo->prepare("SELECT First_name FROM Users WHERE UserID = :userId LIMIT 1");
        $stmtName->bindParam(':userId', $user_id, PDO::PARAM_INT);
        $stmtName->execute();
        $fetchedName = $stmtName->fetchColumn();
        if ($fetchedName) {
            $userFirstName = htmlspecialchars($fetchedName, ENT_QUOTES, 'UTF-8');
        } else {
            $userFirstName = htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');
        }
    } catch (PDOException $nameError) {
        error_log("Error fetching user first name (Cart Page - UserID: {$user_id}): " . $nameError->getMessage());
        $userFirstName = htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');
    }

    // Fetch cart items for active products only
    $stmt = $pdo->prepare("
        SELECT
            c.Cart_ID,      -- Schema uses Cart_ID
            c.Product_ID,
            p.Product_name,
            p.Price,
            p.StockQuantity,
            c.Quantity,
            p.IsActive AS ProductIsActive -- For reference, primarily filtered in WHERE
        FROM CartTable c
        JOIN ProductTable p ON c.Product_ID = p.Product_ID
        WHERE c.UserID = :user_id AND p.IsActive = TRUE -- Ensure product is active
        ORDER BY c.Added_Date DESC
    ");
    $stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
    $stmt->execute();
    $cartItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $dbError = "Database connection or query failed: " . $e->getMessage();
    error_log("Cart Page DB Error (UserID: {$user_id}): " . $e->getMessage());
     if (stripos($e->getMessage(), 'StockQuantity') !== false ||
         stripos($e->getMessage(), 'Unknown column') !== false ||
         stripos($e->getMessage(), 'Cart_ID') !== false ||
         stripos($e->getMessage(), 'IsActive') !== false
        ) {
          $dbError .= "<br><b>Note:</b> There might be a schema mismatch. Verify column names like 'StockQuantity', 'IsActive' in ProductTable, and 'UserID', 'Cart_ID' in CartTable.";
     }
     $cartItems = [];
     $pdo = null;
}

// --- Include Navigation ---
require 'userNav.php'; // Ensure this file also uses standard spaces if it contains PHP.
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
    <link rel="stylesheet" href="css/userCart.css">
</head>
<body>
<div class="main">
    <div class="container-fluid">
         <div class="row justify-content-center">
            <div class="col-12">

                 <div style="text-align: center;"><h2 class="mb-4">Your Shopping Cart</h2></div>

                 <div id="messageArea">
                    <?php if (!empty($dbError) && !$pdo): ?>
                        <div class='alert alert-danger fw-bold' role='alert'>
                            <i class="bi bi-exclamation-octagon-fill"></i> Database Connection Error: <?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?><br>
                            Your cart cannot be loaded at this time. Please try again later.
                        </div>
                    <?php elseif (!empty($dbError)): ?>
                        <div class='alert alert-warning' role='alert'><?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?></div>
                    <?php endif; ?>
                </div>

                <?php if (!$pdo && empty($cartItems) && empty($dbError)): ?>
                    <div class='alert alert-danger text-center' role='alert'>Database connection is not available. Cannot load cart.</div>
                <?php elseif (empty($cartItems) && $pdo): ?>
                    <div class="alert alert-info text-center">
                       <i class="bi bi-cart-x-fill fs-3"></i><br>
                       Your shopping cart is currently empty. Active products you add will appear here.
                    </div>
                     <div class="text-center mt-4">
                         <a href="page1.php" class="btn btn-primary"><i class="bi bi-arrow-left-circle"></i> Start Shopping</a>
                     </div>
                <?php elseif (!empty($cartItems)): ?>
                    <form id="cartForm">
                        <div class="table-container shadow-sm bg-white p-3 rounded">
                            <table class="table cart-table table-hover align-middle">
                                <thead class="table-dark">
                                    <tr>
                                        <th>Product</th>
                                        <th class="text-end">Price</th>
                                        <th class="text-center" style="min-width: 120px;">Quantity</th>
                                        <th class="text-end">Total</th>
                                        <th class="text-center">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($cartItems as $item): ?>
                                        <?php
                                            $stock = $item['StockQuantity'] ?? 0;
                                            $isOutOfStock = $stock <= 0;
                                            $quantityInCart = $item['Quantity'] ?? 1;
                                            $quantityDisplay = $isOutOfStock ? 0 : max(1, min($quantityInCart, $stock));
                                            if ($isOutOfStock && $quantityInCart > 0) $quantityDisplay = 0;
                                        ?>
                                        <tr data-product="<?= htmlspecialchars($item['Product_ID']) ?>" data-price="<?= htmlspecialchars($item['Price']) ?>">
                                            <td><?= htmlspecialchars($item['Product_name']) ?></td>
                                            <td class="text-end">₱<?= number_format($item['Price'], 2) ?></td>
                                            <td class="text-center">
                                                <input type="number"
                                                    class="form-control qty-input mx-auto"
                                                    style="max-width: 80px;"
                                                    min="1"
                                                    max="<?= $isOutOfStock ? 0 : htmlspecialchars($stock) ?>"
                                                    data-product-id="<?= htmlspecialchars($item['Product_ID']) ?>"
                                                    data-stock="<?= htmlspecialchars($stock) ?>"
                                                    value="<?= htmlspecialchars($quantityDisplay) ?>"
                                                    aria-label="Quantity for <?= htmlspecialchars($item['Product_name']) ?>"
                                                    <?= $isOutOfStock ? 'disabled title="Out of Stock"' : '' ?>>
                                                <?php if ($isOutOfStock): ?>
                                                    <small class="text-danger d-block mt-1 fw-bold">Out of Stock</small>
                                                <?php elseif ($stock > 0 && $quantityDisplay >= $stock && $quantityDisplay > 0): ?>
                                                    <small class="text-warning d-block mt-1">Max stock reached</small>
                                                <?php elseif ($stock > 0): ?>
                                                    <small class="text-muted d-block mt-1">In Stock: <?= htmlspecialchars($stock) ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end">₱<span class="subtotal"><?= number_format($item['Price'] * $quantityDisplay, 2) ?></span></td>
                                            <td class="text-center">
                                                <button type="button" class="btn btn-outline-danger btn-sm delete-item-btn"
                                                        data-product-id="<?= htmlspecialchars($item['Product_ID']) ?>"
                                                        data-product-name="<?= htmlspecialchars($item['Product_name']) // Using just htmlspecialchars here, addslashes might not be needed if JS handles names carefully ?>"
                                                        title="Remove <?= htmlspecialchars($item['Product_name']) ?> from cart">
                                                     <i class="bi bi-trash-fill"></i>
                                                 </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr class="table-light">
                                        <td colspan="3" class="text-end fs-5"><strong>Grand Total:</strong></td>
                                        <td class="text-end fs-5"><strong>₱<span id="grandTotal">0.00</span></strong></td>
                                        <td></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </form>

                     <div class="d-flex justify-content-between mt-4 cart-actions">
                         <a href="page1.php" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-left"></i> Continue Shopping
                        </a>
                        <a href="checkout.php" class="btn btn-success btn-lg <?= (empty($cartItems) || array_sum(array_column($cartItems, 'Quantity')) == 0) ? 'disabled' : '' ?>"
                           <?= (empty($cartItems) || array_sum(array_column($cartItems, 'Quantity')) == 0) ? 'aria-disabled="true" style="pointer-events: none;"' : '' ?>>
                            Proceed to Checkout <i class="bi bi-arrow-right"></i>
                        </a>
                    </div>
                <?php endif; ?>

             </div>
         </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
    function formatCurrency(num) { return Number(num).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }

    function updateTotals() {
        let grandTotal = 0;
        let hasValidItemsInCart = false;

        document.querySelectorAll("tr[data-product]").forEach(row => {
            const price = parseFloat(row.dataset.price) || 0;
            const qtyInput = row.querySelector(".qty-input");
            const subtotalSpan = row.querySelector(".subtotal");
            let qty = 0;

            if (qtyInput && !qtyInput.disabled) {
                qty = parseInt(qtyInput.value) || 0;
                if (qty > 0) {
                    hasValidItemsInCart = true;
                }
            }
            const subtotal = price * qty;
            if (subtotalSpan) subtotalSpan.textContent = formatCurrency(subtotal);
            grandTotal += subtotal;
        });

        const grandTotalSpan = document.getElementById("grandTotal");
        if (grandTotalSpan) grandTotalSpan.textContent = formatCurrency(grandTotal);

        const checkoutButton = document.querySelector('.btn-lg[href="checkout.php"]');
        if(checkoutButton) {
            const shouldDisable = (grandTotal <= 0 || !hasValidItemsInCart);
            checkoutButton.classList.toggle('disabled', shouldDisable);
            checkoutButton.style.pointerEvents = shouldDisable ? 'none' : 'auto';
            if (shouldDisable) checkoutButton.setAttribute('aria-disabled', 'true');
            else checkoutButton.removeAttribute('aria-disabled');
        }
    }

    async function updateQuantity(productId, inputElement) {
        const input = $(inputElement);
        let qty = parseInt(input.val());
        const maxStock = parseInt(input.data('stock')) || 0;
        const minQty = parseInt(input.attr('min')) || 1;
        let correctedQty = qty;
        const previousQty = input.data('previous-qty') || minQty; // Store previous valid quantity
        let validationError = false;

        if (isNaN(qty) || qty < minQty) {
            correctedQty = minQty;
            // input.val(correctedQty); // Don't immediately revert, let user see their input briefly
            validationError = true;
            // No alert here, user might still be typing or made a mistake
        } else if (qty > maxStock && maxStock >= 0) { // maxStock can be 0 for out of stock
            correctedQty = maxStock;
            alert(`Sorry, only ${maxStock} items of ${input.closest('tr').find('td:first').text().trim()} are available.`);
            input.val(correctedQty); // Correct the input visually
            validationError = true;
        } else {
            input.removeClass('is-invalid');
        }

        updateTotals(); // Update totals based on current input value for immediate feedback

        // Only send AJAX if not disabled and quantity actually changed from previous server-confirmed value
        if (input.prop('disabled') || correctedQty === parseInt(previousQty)) {
            if (correctedQty === parseInt(previousQty) && !validationError) input.removeClass('is-invalid');
            return;
        }

        input.prop('disabled', true).addClass('opacity-50');
        input.siblings('.text-danger, .text-muted, .text-warning').hide();
        $('#messageArea .ajax-alert').remove(); // Clear previous AJAX messages

        const formData = new FormData();
        formData.append("action", "update_item");
        formData.append("product_id", productId);
        formData.append("quantity", correctedQty); // Send the corrected quantity

        try {
            const response = await fetch("updateCartAjax.php", { method: "POST", body: formData });
            const contentType = response.headers.get("content-type");

            if (!response.ok) {
                let errorText = await response.text();
                throw new Error(errorText || `Server error ${response.status}`);
            }

            if (contentType && contentType.indexOf("application/json") !== -1) {
                const result = await response.json();
                if (!result.success) {
                    throw new Error(result.message || 'Update failed.');
                }
                input.data('previous-qty', correctedQty); // Update previous quantity on success
                $('#messageArea').prepend(`<div class='alert alert-success alert-dismissible fade show ajax-alert'>${result.message || 'Cart updated.'}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
            } else {
                let text = await response.text();
                throw new Error("Received non-JSON response: " + text.substring(0, 200) + "...");
            }
        } catch (error) {
            console.error("Error updating cart via AJAX:", error);
            $('#messageArea').prepend(`<div class='alert alert-danger alert-dismissible fade show ajax-alert'>Update failed: ${error.message}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
            input.val(previousQty); // Revert to previous server-confirmed quantity on error
            input.addClass('is-invalid');
            updateTotals(); // Recalculate totals after reverting
        } finally {
            input.prop('disabled', false).removeClass('opacity-50');
            input.siblings('.text-danger, .text-muted, .text-warning').show();
            if(!validationError && input.val() == correctedQty) { // Clear invalid state if value matches corrected and no validation error
                 setTimeout(() => input.removeClass('is-invalid'), 1500);
            }
             // Auto-hide AJAX messages
            setTimeout(() => {
                $('#messageArea .ajax-alert').fadeOut('slow', function(){ $(this).remove(); });
            }, 5000);
        }
    }

    async function deleteItem(productId, productName, buttonElement) {
        if (!confirm(`Are you sure you want to remove "${productName}" from your cart?`)) {
            return;
        }
        const button = $(buttonElement);
        button.prop('disabled', true).addClass('opacity-50');
        $('#messageArea .ajax-alert').remove(); // Clear previous AJAX messages

        const formData = new FormData();
        formData.append("action", "delete_item");
        // The AJAX handler `updateCartAjax.php` should expect `product_id` for deletion, not `delete_id`
        // based on how `updateQuantity` sends `product_id`. Let's keep it consistent.
        formData.append("product_id", productId); // CHANGED: from delete_id to product_id for consistency

        try {
            const response = await fetch("updateCartAjax.php", { method: "POST", body: formData });
            const contentType = response.headers.get("content-type");

            if (!response.ok) {
                let errorText = await response.text();
                throw new Error(errorText || `Server error ${response.status}`);
            }

            if (contentType && contentType.indexOf("application/json") !== -1) {
                const result = await response.json();
                if (!result.success) {
                    throw new Error(result.message || 'Delete failed.');
                }
                button.closest('tr').fadeOut(300, function() {
                    $(this).remove();
                    updateTotals();
                    if ($('.cart-table tbody tr[data-product]').length === 0) {
                        // If cart becomes empty, reload the page to show "empty cart" message
                        location.reload();
                    }
                });
                $('#messageArea').prepend(`<div class='alert alert-success alert-dismissible fade show ajax-alert'>${result.message || `"${productName}" removed from cart.`}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
            } else {
                let text = await response.text();
                throw new Error("Received non-JSON response: " + text.substring(0, 200) + "...");
            }
        } catch (error) {
            console.error("Error deleting item via AJAX:", error);
            $('#messageArea').prepend(`<div class='alert alert-danger alert-dismissible fade show ajax-alert'>Remove failed: ${error.message}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
            button.prop('disabled', false).removeClass('opacity-50');
        } finally {
            // Auto-hide AJAX messages
            setTimeout(() => {
                $('#messageArea .ajax-alert').fadeOut('slow', function(){ $(this).remove(); });
            }, 5000);
        }
    }

    $(document).ready(function() {
        // Store initial quantity for comparison
        $('.qty-input').each(function() {
            $(this).data('previous-qty', $(this).val());
        });

        updateTotals(); // Initial calculation

        let debounceTimer;
        // Event delegation for quantity inputs
        $('.cart-table').on('input change', '.qty-input', function() {
            const inputElement = this;
            const productId = $(inputElement).data('product-id');
            clearTimeout(debounceTimer);
            if(!$(inputElement).prop('disabled')) { // Only if not disabled (e.g. out of stock)
                debounceTimer = setTimeout(() => {
                    updateQuantity(productId, inputElement);
                }, 750); // Debounce time
            } else {
                 updateTotals(); // Update totals immediately if disabled (e.g. value was set to 0)
            }
        });

        // Event delegation for delete buttons
        $('.cart-table').on('click', '.delete-item-btn', function() {
            const button = this;
            const productId = $(button).data('product-id');
            const productName = $(button).data('product-name'); // Make sure this is correctly escaped if names have quotes
            deleteItem(productId, productName, button);
        });

        // Auto-hide non-AJAX page load messages
        setTimeout(function() {
            $('#messageArea .alert').not('.ajax-alert').fadeOut('slow');
        }, 4000);
    });
</script>

</body>
</html>
<?php
if ($pdo) { $pdo = null; }
?>