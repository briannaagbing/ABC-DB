<?php
session_start();
// 1. Check User Authentication
if (!isset($_SESSION['user_id'])) {
    header("Location: signIn.php");
    exit();
}

// --- Configuration & DB Connection ---
$host = "localhost";
$db_user = "root";
$db_pass = "";
$database = "ABC_DB";
$pdo = null;
$dbError = '';
$cartItems = []; // Initialize cart items array

$user_id = $_SESSION['user_id']; // Get logged-in user ID

// --- Define Page Categories for Sidenav ---
$categories = [
    "Action Camera" => "page1.php", "Digital Camera" => "page2.php", "Film Camera" => "page3.php",
    "Professional Camera" => "page4.php", "Studio and Broadcast" => "page5.php", "Accessories" => "page6.php"
];
// Define Icons for Categories
$category_icons = [
    "Action Camera" => "bi bi-camera-video", "Digital Camera" => "bi bi-camera", "Film Camera" => "bi bi-film",
    "Professional Camera" => "bi bi-camera-reels", "Studio and Broadcast" => "bi bi-camera-video-fill",
    "Accessories" => "bi bi-box", "Default" => "bi bi-tag-fill"
];

// --- Connect to Database & Fetch Cart ---
try {
    $pdo = new PDO("mysql:host=$host;dbname=$database;charset=utf8mb4", $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

    // Fetch cart items joined with product details (including stock)
    $stmt = $pdo->prepare("
        SELECT
            c.Product_ID,
            p.Product_name,
            p.Price,
            p.Stock,        -- Get Stock from ProductTable
            c.Quantity      -- Get Quantity from CartTable
        FROM CartTable c
        JOIN ProductTable p ON c.Product_ID = p.Product_ID
        WHERE c.User_ID = ?
        ORDER BY c.Added_Date DESC
    ");
    $stmt->execute([$user_id]);
    $cartItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $dbError = "Database error: " . $e->getMessage();
    error_log("Cart Page DB Error: " . $e->getMessage());
     if (stripos($e->getMessage(), 'Stock') !== false) {
          $dbError .= "<br><b>Note:</b> The 'Stock' column might be missing from 'ProductTable'. Please verify schema.";
     }
     $cartItems = []; // Ensure empty on error
}

// Prepare current page for sidenav active state
$currentPage = basename($_SERVER['PHP_SELF']);

// Note: $initialTotal calculation is removed as total is calculated via JS on page load

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Your Shopping Cart - ABC|DB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link rel="stylesheet" href="css/userCart.css">
    </head>
<body>

    <header>
        <div class="header-left"></div>
        <div class="header-right">
            <a href="userCart.php" class="nav-button active" aria-label="View Cart"><i class="bi bi-cart-fill"></i> Cart</a>
            <a href="userOrders.php" class="nav-button <?= ($currentPage === 'userOrders.php') ? 'active' : '' ?>" aria-label="My Orders"><i class="bi bi-box-seam"></i> Orders</a>
            <a href="userAcc.php" class="nav-button" aria-label="My Account"><i class="bi bi-person-fill"></i> Account</a>
        </div>
    </header>

    <div class="sidenav">
        <div class="logo-container">
           <a href="Home2.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo" class="logo"></a>
        </div>
        <div class="sidenav-links">
            <?php
            // Sidenav Links (Product Categories)
            foreach ($categories as $name => $link) {
                $isActive = ''; // No category active on cart page
                $iconClass = $category_icons[$name] ?? $category_icons['Default'];
                echo "<a href='$link' class='$isActive' title='" . htmlspecialchars($name) . "'>";
                echo "<i class='$iconClass'></i>";
                echo "<span>" . htmlspecialchars($name) . "</span>";
                echo "</a>";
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
    </div>

    <div class="main">
        <div class="container-fluid">
             <div class="row justify-content-center">
                <div class="col-12">

                     <div style="text-align: center;"><h2 class="mb-4">Your Shopping Cart</h2></div>

                     <div id="messageArea">
                        <?php if (!empty($dbError)): ?><div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError) ?></div><?php endif; ?>
                        <?php // Flash messages can be added here if needed ?>
                    </div>

                    <?php if (!$pdo && empty($dbError)): ?>
                        <div class='alert alert-danger text-center' role='alert'>Database connection failed. Cannot load cart.</div>
                    <?php elseif (empty($cartItems)): ?>
                        <div class="alert alert-info text-center">
                           <i class="bi bi-cart-x-fill fs-3"></i><br>
                           Your shopping cart is currently empty.
                        </div>
                         <div class="text-center mt-4">
                             <a href="page1.php" class="btn btn-primary"><i class="bi bi-arrow-left-circle"></i> Start Shopping</a>
                         </div>
                    <?php else: ?>
                        <form id="cartForm">
                            <div class="table-container shadow-sm bg-white p-3 rounded"> <table class="table cart-table table-hover">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>Product</th>
                                            <th class="text-end">Price</th>
                                            <th class="text-center">Quantity</th>
                                            <th class="text-end">Total</th>
                                            <th class="text-center">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($cartItems as $item):
                                            // (PHP logic for stock/qty remains same)
                                             $stock = $item['Stock'] ?? 0; $isOutOfStock = $stock <= 0; $quantityInCart = $item['Quantity'] ?? 1; $quantityDisplay = max(1, min($quantityInCart, $isOutOfStock ? 0 : $stock)); if ($isOutOfStock && $quantityInCart > 0) { $quantityDisplay = 0; } elseif ($isOutOfStock && $quantityInCart <= 0) { $quantityDisplay = 0; }
                                        ?>
                                            <tr data-product="<?= htmlspecialchars($item['Product_ID']) ?>" data-price="<?= htmlspecialchars($item['Price']) ?>">
                                                <td><?= htmlspecialchars($item['Product_name']) ?></td>
                                                <td class="text-end">₱<?= number_format($item['Price'], 2) ?></td>
                                                <td class="text-center">
                                                    <input type="number"
                                                        class="form-control qty-input mx-auto"
                                                        min="1"
                                                        max="<?= $isOutOfStock ? 0 : htmlspecialchars($stock) ?>"
                                                        data-product-id="<?= htmlspecialchars($item['Product_ID']) ?>"
                                                        data-stock="<?= htmlspecialchars($stock) ?>"
                                                        value="<?= htmlspecialchars($quantityDisplay) ?>"
                                                        aria-label="Quantity for <?= htmlspecialchars($item['Product_name']) ?>"
                                                        <?= $isOutOfStock ? 'disabled title="Out of Stock"' : '' ?>>
                                                    <?php if ($isOutOfStock): ?><small class="text-danger d-block mt-1">Out of Stock</small><?php elseif ($stock > 0): ?><small class="text-muted d-block mt-1">Max: <?= htmlspecialchars($stock) ?></small><?php endif; ?>
                                                </td>
                                                <td class="text-end">₱<span class="subtotal"><?= number_format($item['Price'] * $quantityDisplay, 2) ?></span></td>
                                                <td class="text-center">
                                                    <button type="button" class="btn btn-outline-danger btn-sm delete-item-btn" data-product-id="<?= htmlspecialchars($item['Product_ID']) ?>" data-product-name="<?= htmlspecialchars(addslashes($item['Product_name'])) ?>" title="Remove item">
                                                         <i class="bi bi-trash-fill"></i>
                                                     </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <tr class="table-light">
                                            <td colspan="3" class="text-end fs-5"><strong>Grand Total:</strong></td>
                                            <td class="text-end fs-5"><strong>₱<span id="grandTotal">0.00</span></strong></td>
                                            <td></td> </tr>
                                    </tbody>
                                </table>
                            </div>
                         </form> <div class="d-flex justify-content-between mt-4 cart-actions">
                                 <a href="page1.php" class="btn btn-outline-secondary">
                                    <i class="bi bi-arrow-left"></i> Continue Shopping
                                </a>
                                <a href="checkout.php" class="btn btn-success btn-lg <?= empty($cartItems) ? 'disabled' : '' ?>" <?= empty($cartItems) ? 'aria-disabled="true" style="pointer-events: none;"' : '' ?>>
                                    Proceed to Checkout <i class="bi bi-arrow-right"></i>
                                </a>
                            </div>
                    <?php endif; ?>

                 </div>
             </div>
        </div>
    </div><footer>
        <p>&copy; <?php echo date("Y"); ?> ABC|DB. All rights reserved.</p>
    </footer>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        // Format currency function
        function formatCurrency(num) {
            return Number(num).toLocaleString('en-PH', { /* style: 'currency', currency: 'PHP' */ minimumFractionDigits: 2, maximumFractionDigits: 2 }); // Format as number only
        }

        // Update totals function
        function updateTotals() {
            let grandTotal = 0;
            let hasValidItems = false;
            let allItemsOutOfStock = true;
            document.querySelectorAll("tr[data-product]").forEach(row => {
                const price = parseFloat(row.dataset.price) || 0;
                const qtyInput = row.querySelector(".qty-input");
                const subtotalSpan = row.querySelector(".subtotal");
                let qty = 0;
                if (!qtyInput.disabled) {
                    qty = parseInt(qtyInput.value) || 0;
                    const minQty = parseInt(qtyInput.min) || 1;
                    const maxQty = parseInt(qtyInput.max);
                    if (isNaN(qty) || qty < minQty) qty = minQty;
                    if (!isNaN(maxQty) && qty > maxQty) qty = maxQty;
                    hasValidItems = true; // At least one item can be ordered
                    allItemsOutOfStock = false; // Found an item in stock
                } else {
                     // Still consider it an item even if out of stock, for the button logic
                     hasValidItems = true;
                }
                const subtotal = price * qty;
                if (subtotalSpan) subtotalSpan.textContent = formatCurrency(subtotal);
                grandTotal += subtotal;
            });
             const grandTotalSpan = document.getElementById("grandTotal");
            if (grandTotalSpan) grandTotalSpan.textContent = formatCurrency(grandTotal);

            // Disable checkout button if grand total is zero or no items OR all items are out of stock
             const checkoutButton = document.querySelector('.btn-lg[href="checkout.php"]');
             if(checkoutButton) {
                // Disable if total is 0 OR if there are items but ALL are out of stock
                const shouldDisable = (grandTotal <= 0 || (hasValidItems && allItemsOutOfStock));
                checkoutButton.classList.toggle('disabled', shouldDisable);
                checkoutButton.style.pointerEvents = shouldDisable ? 'none' : 'auto';
                if (shouldDisable) checkoutButton.setAttribute('aria-disabled', 'true');
                else checkoutButton.removeAttribute('aria-disabled');
             }
        }

        // AJAX quantity update function
        async function updateQuantity(productId, inputElement) {
            const input = $(inputElement);
            let qty = parseInt(input.val());
            const maxStock = parseInt(input.data('stock')) || 0;
            const minQty = parseInt(input.attr('min')) || 1;
            let correctedQty = qty;
            const previousQty = input.data('previous-qty') || minQty;

            let validationError = false;
            if (isNaN(qty) || qty < minQty) { correctedQty = minQty; input.val(correctedQty); /* No alert */ validationError = true; }
            else if (qty > maxStock) { correctedQty = maxStock; alert(`Sorry, only ${maxStock} items are available.`); input.val(correctedQty); validationError = true; }
            else { input.removeClass('is-invalid'); }

            updateTotals();

            if (input.prop('disabled') || correctedQty === parseInt(previousQty)) { if (correctedQty === parseInt(previousQty)) input.removeClass('is-invalid'); return; }

            input.prop('disabled', true).addClass('opacity-50'); // Indicate loading
            input.siblings('.text-danger, .text-muted').hide();
            $('#messageArea .ajax-alert').remove();

            const formData = new FormData();
            formData.append("action", "update_item");
            formData.append("product_id", productId);
            formData.append("quantity", correctedQty);

            try {
                const response = await fetch("updateCartAjax.php", { method: "POST", body: formData });
                const contentType = response.headers.get("content-type");
                if (!response.ok) { let errorText = await response.text(); throw new Error(errorText || `Server error ${response.status}`); }
                if (contentType && contentType.indexOf("application/json") !== -1) {
                     const result = await response.json(); if (!result.success) { throw new Error(result.message || 'Update failed.'); }
                     input.data('previous-qty', correctedQty); // Update previous qty on success
                     $('#messageArea').prepend(`<div class='alert alert-success alert-dismissible fade show ajax-alert'>${result.message || 'Cart updated.'}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
                } else { let text = await response.text(); throw new Error("Received non-JSON response: " + text.substring(0, 200) + "..."); }
            } catch (error) {
                console.error("Error updating cart via AJAX:", error);
                 $('#messageArea').prepend(`<div class='alert alert-danger alert-dismissible fade show ajax-alert'>Update failed: ${error.message}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
                 input.val(previousQty); input.addClass('is-invalid'); updateTotals();
            } finally {
                 input.prop('disabled', false).removeClass('opacity-50');
                 input.siblings('.text-danger, .text-muted').show();
                 if(!validationError) { setTimeout(() => input.removeClass('is-invalid'), 1500); }
                 setTimeout(() => { $('#messageArea .ajax-alert').fadeOut('slow', function(){ $(this).remove(); }); }, 5000);
            }
        }

        // Function to handle item deletion via AJAX
        async function deleteItem(productId, productName, buttonElement) {
             if (!confirm(`Remove ${productName} from cart?`)) { return; }

             const button = $(buttonElement);
             button.prop('disabled', true).addClass('opacity-50');
             $('#messageArea .ajax-alert').remove();

             const formData = new FormData();
             formData.append("action", "delete_item");
             formData.append("delete_id", productId);

            try {
                const response = await fetch("updateCartAjax.php", { method: "POST", body: formData }); // Point to AJAX handler
                const contentType = response.headers.get("content-type");
                 if (!response.ok) { let errorText = await response.text(); throw new Error(errorText || `Server error ${response.status}`); }
                 if (contentType && contentType.indexOf("application/json") !== -1) {
                     const result = await response.json();
                     if (!result.success) { throw new Error(result.message || 'Delete failed.'); }
                     // Success: Remove row from table and update totals
                     button.closest('tr').fadeOut(300, function() { $(this).remove(); updateTotals(); });
                     $('#messageArea').prepend(`<div class='alert alert-success alert-dismissible fade show ajax-alert'>${result.message || 'Item removed.'}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
                 } else { let text = await response.text(); throw new Error("Received non-JSON response: " + text.substring(0, 200) + "..."); }
            } catch (error) {
                 console.error("Error deleting item via AJAX:", error);
                 $('#messageArea').prepend(`<div class='alert alert-danger alert-dismissible fade show ajax-alert'>Remove failed: ${error.message}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
                 button.prop('disabled', false).removeClass('opacity-50'); // Re-enable button on error
            } finally {
                 setTimeout(() => { $('#messageArea .ajax-alert').fadeOut('slow', function(){ $(this).remove(); }); }, 5000);
            }
        }


        // Document Ready
        $(document).ready(function() {
            // Store initial quantities
            $('.qty-input').each(function() { $(this).data('previous-qty', $(this).val()); });
            updateTotals(); // Initial calculation

            // Debounced quantity update listener
            let debounceTimer;
            $('.cart-table').on('input change', '.qty-input', function() {
                 const inputElement = this; const productId = $(inputElement).data('product-id');
                 clearTimeout(debounceTimer);
                 if(!$(inputElement).prop('disabled')) { debounceTimer = setTimeout(() => { updateQuantity(productId, inputElement); }, 750); }
                 updateTotals(); // Update totals visually immediately
            });

            // Delete button listener
            $('.cart-table').on('click', '.delete-item-btn', function() {
                 const button = this;
                 const productId = $(button).data('product-id');
                 const productName = $(button).data('product-name');
                 deleteItem(productId, productName, button);
            });

            // Auto-hide initial flash messages
            setTimeout(function() { $('#messageArea .alert').not('.ajax-alert').fadeOut('slow'); }, 4000);
        });
    </script>

</body>
</html>
<?php
if ($pdo) { $pdo = null; } // Close connection
?>