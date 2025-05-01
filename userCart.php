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

// --- Connect to Database & Fetch Cart ---
try {
    $pdo = new PDO("mysql:host=$host;dbname=$database;charset=utf8mb4", $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

    // ***** MODIFIED QUERY: Selecting from CartTable *****
    // Assumes ProductTable has a Stock column
    $stmt = $pdo->prepare("
        SELECT
            c.Product_ID,  -- Get Product_ID from CartTable (or ProductTable, should be same)
            p.Product_name,
            p.Price,
            p.Stock,       -- Get Stock from ProductTable
            c.Quantity     -- Get Quantity from CartTable
        FROM CartTable c   -- Select FROM CartTable aliased as 'c'
        JOIN ProductTable p ON c.Product_ID = p.Product_ID -- Join ProductTable to get details
        WHERE c.User_ID = ? -- Filter by the logged-in user's ID
        ORDER BY c.Added_Date DESC -- Optional: Order by when items were added
    ");
    $stmt->execute([$user_id]);
    $cartItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $dbError = "Database error: " . $e->getMessage();
    error_log("Cart Page DB Error: " . $e->getMessage());
}

// Prepare username and current page
$display_username = htmlspecialchars($_SESSION['username'] ?? 'User', ENT_QUOTES, 'UTF-8');
$currentPage = basename($_SERVER['PHP_SELF']);

// Calculate initial total
$initialTotal = 0;
if(!empty($cartItems)) {
    foreach ($cartItems as $item) {
        // Ensure quantity doesn't exceed stock for initial calculation
        $stock = $item['Stock'] ?? 0;
        $quantity = max(1, min($item['Quantity'], $stock > 0 ? $stock : 0));
        $initialTotal += ($item['Price'] * $quantity);
    }
}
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
    <style>
        /* Base Layout & Cart Specific Styles (Same as previous version) */
        html, body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 0; font-size: 16px; height: 100%; background-color: #f8f9fa; color: #333; }
        body { display: flex; flex-direction: column; min-height: 100vh; }
        header { background-color: #2e2e2e; color: white; padding: 15px 20px; position: sticky; top: 0; width: 100%; z-index: 1000; display: flex; justify-content: space-between; align-items: center; box-sizing: border-box; height: 60px; }
        .header-left a img { max-height: 40px; vertical-align: middle;}
        .header-right { display: flex; align-items: center; gap: 15px; }
        .nav-button { background-color: transparent; color: white; border: none; padding: 8px 12px; border-radius: 5px; cursor: pointer; font-size: 16px; text-decoration: none; display: inline-flex; align-items: center; gap: 5px; transition: background-color 0.2s ease; }
        .nav-button i { font-size: 1.2em; }
        .nav-button:hover, .nav-button.active { background-color: rgba(255, 255, 255, 0.1); }
        .sidenav { position: fixed; top: 0; left: 0; height: 100%; width: 180px; background-color: #2e2e2e; padding-top: 20px; overflow-y: auto; overflow-x: hidden; z-index: 999; border-right: 1px solid #444; margin-top: 60px;}
        .sidenav a { padding: 12px 15px; text-decoration: none; font-size: 16px; color: white; display: block; transition: background-color 0.2s ease, transform 0.2s ease; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .sidenav a i { margin-right: 8px; }
        .sidenav a:hover { background-color: rgba(255, 255, 255, 0.14); transform: translateX(5px); }
        .sidenav a.active { background-color: rgba(255, 255, 255, 0.2); font-weight: bold; }
        footer { padding: 15px 0; background-color: #2e2e2e; color: white; text-align: center; width: 100%; z-index: 1000; position: relative; margin-top: auto; font-size: 14px; }
        .main { margin-left: 180px; padding: 30px 20px 60px 20px; box-sizing: border-box; flex: 1; margin-top: 60px; }
        .main h2 { text-align: center; margin-bottom: 30px; color: #333; border-bottom: 2px solid #eee; padding-bottom: 10px; display: inline-block; }
        .cart-table th, .cart-table td { vertical-align: middle; }
        .qty-input { max-width: 80px; text-align: center; }
        .table thead th { background-color: #343a40; color: #fff; }
        .cart-actions { padding-top: 1.5rem; border-top: 1px solid #dee2e6; margin-top: 1rem;}
        .qty-input:disabled { background-color: #e9ecef; cursor: not-allowed; }
        @media (max-width: 768px) {
             .sidenav { width: 100%; height: 60px; position: static; margin-top: 0; border-right: none; border-bottom: 1px solid #444; display: flex; overflow-x: auto; padding-top: 0; z-index: 998; align-items: center;}
             .sidenav a { padding: 10px 12px; white-space: nowrap; border-right: 1px solid #444; height: 100%; display: flex; align-items: center;}
             .sidenav a:last-child { border-right: none; }
             .sidenav a:hover { transform: none; }
             .main { margin-left: 0; padding: 20px 15px 40px 15px; margin-top: 0; }
             header { padding: 10px 15px; }
             .main h2 { font-size: 1.6em; }
         }
         @media (max-width: 576px) {
             .main h2 { font-size: 1.4em; }
             .cart-actions { flex-direction: column; align-items: stretch; }
             .cart-actions a, .cart-actions button { width: 100%; margin-bottom: 10px; }
             .cart-actions a:last-child, .cart-actions button:last-child { margin-bottom: 0; }
         }
    </style>
</head>
<body>

    <header>
        <div class="header-left">
             <a href="Home2.php"><img src="pics/whitelogo.png" alt="ABC|DB Logo"></a>
        </div>
        <div class="header-right">
            <a href="userCart.php" class="nav-button active" aria-label="View Cart"><i class="bi bi-cart-fill"></i> Cart</a>
            <a href="userAcc.php" class="nav-button" aria-label="My Account"><i class="bi bi-person-fill"></i> Account</a>
        </div>
    </header>

    <div class="sidenav">
        <?php
        foreach ($categories as $name => $link) {
            $isActive = ($link === basename($_SERVER['PHP_SELF'])) ? 'active' : '';
            echo "<a href='$link' class='$isActive'>$name</a>";
        }
        ?>
    </div>

    <div class="main">
        <div class="container-fluid">
             <div class="row justify-content-center">
                <div class="col-12">

                     <div style="text-align: center;"><h2 class="mb-4">Your Shopping Cart</h2></div>

                     <div id="messageArea">
                        <?php if (!empty($dbError)): ?><div class='alert alert-danger' role='alert'><?= htmlspecialchars($dbError) ?></div><?php endif; ?>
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
                        <form method="POST" action="updateCart.php">
                            <div class="table-responsive shadow-sm bg-white p-3 rounded">
                                <table class="table cart-table table-hover">
                                    <thead>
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
                                            $stock = $item['Stock'] ?? 0;
                                            $isOutOfStock = $stock <= 0;
                                            // Use quantity from cart, but respect stock limits for display/calculation
                                            $quantityInCart = max(1, min($item['Quantity'], $isOutOfStock ? 0 : $stock));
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
                                                        value="<?= htmlspecialchars($quantityInCart) ?>"
                                                        aria-label="Quantity for <?= htmlspecialchars($item['Product_name']) ?>"
                                                        <?= $isOutOfStock ? 'disabled title="Out of Stock"' : '' ?>
                                                        >
                                                    <?php if ($isOutOfStock): ?>
                                                        <small class="text-danger d-block mt-1">Out of Stock</small>
                                                    <?php else: ?>
                                                         <small class="text-muted d-block mt-1">Max: <?= htmlspecialchars($stock) ?></small>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-end">₱<span class="subtotal"><?= number_format($item['Price'] * $quantityInCart, 2) ?></span></td>
                                                <td class="text-center">
                                                    <button type="submit" name="delete" value="<?= htmlspecialchars($item['Product_ID']) ?>" class="btn btn-outline-danger btn-sm" title="Remove item">
                                                        <i class="bi bi-trash-fill"></i>
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <tr class="table-light fw-bold">
                                            <td colspan="3" class="text-end fs-5">Grand Total:</td>
                                            <td class="text-end fs-5">₱<span id="grandTotal">0.00</span></td>
                                            <td></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <div class="d-flex justify-content-between mt-4 cart-actions">
                                 <a href="page1.php" class="btn btn-outline-secondary">
                                    <i class="bi bi-arrow-left"></i> Continue Shopping
                                </a>
                                <a href="checkout.php" class="btn btn-success btn-lg">
                                    Proceed to Checkout <i class="bi bi-arrow-right"></i>
                                </a>
                            </div>
                        </form>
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
        function formatCurrency(num) {
            return Number(num).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function updateTotals() {
            let total = 0;
            document.querySelectorAll("tr[data-product]").forEach(row => {
                const price = parseFloat(row.dataset.price);
                const qtyInput = row.querySelector(".qty-input");
                let qty = qtyInput.disabled ? 0 : (parseInt(qtyInput.value) || 0);
                 const minQty = parseInt(qtyInput.min) || 1;
                 const maxQty = parseInt(qtyInput.max) || 0;
                 if (qty < minQty && !qtyInput.disabled) qty = minQty;
                 if (qty > maxQty && maxQty > 0) qty = maxQty; // Allow 0 if max is 0
                 else if (qty > 0 && maxQty === 0) qty = 0; // Force 0 if max is 0

                const subtotal = price * qty;
                row.querySelector(".subtotal").textContent = formatCurrency(subtotal);
                total += subtotal;
            });
            document.getElementById("grandTotal").textContent = formatCurrency(total);
        }

        async function updateQuantity(productId, inputElement) {
            const input = $(inputElement);
            let qty = parseInt(input.val());
            const maxStock = parseInt(input.data('stock')) || 0;
            const minQty = parseInt(input.attr('min')) || 1;
            let correctedQty = qty;
            const previousQty = input.data('previous-qty') || minQty; // Get previously stored valid Qty

            // Validate and Correct Quantity
            if (isNaN(qty) || qty < minQty) {
                correctedQty = minQty;
                 alert(`Quantity must be at least ${minQty}.`);
                input.val(correctedQty).addClass('is-invalid');
            } else if (qty > maxStock) {
                correctedQty = maxStock;
                 alert(`Sorry, only ${maxStock} items are available.`);
                input.val(correctedQty).addClass('is-invalid');
            } else {
                 input.removeClass('is-invalid');
            }

            updateTotals(); // Update totals visually immediately

            // Only send AJAX if quantity actually needs changing in DB and is valid
            if (input.prop('disabled') || correctedQty === parseInt(previousQty)) {
                // If value corrected back to original, remove invalid state
                 if (correctedQty === parseInt(previousQty)) input.removeClass('is-invalid');
                 // No need to call AJAX if disabled or value didn't effectively change
                 return;
            }


            // Disable input during AJAX
            input.prop('disabled', true);
            input.siblings('.text-danger, .text-muted').hide();

            const formData = new FormData();
            formData.append("product_id", productId);
            formData.append("quantity", correctedQty); // Send the corrected quantity

            try {
                // IMPORTANT: updateCartAjax.php MUST check stock again server-side
                // and MUST update CartTable, not OrderTable
                const response = await fetch("updateCartAjax.php", {
                    method: "POST",
                    body: formData
                });

                 const result = await response.json(); // Assume JSON response like {success: true/false, message: '...'}

                if (!response.ok || !result.success) {
                    throw new Error(result.message || `Server error ${response.status}`);
                }

                // Success! Store the new quantity as the 'previous'
                 input.data('previous-qty', correctedQty);
                 $('#messageArea').html(`<div class='alert alert-success alert-dismissible fade show'>${result.message || 'Cart updated.'}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);


            } catch (error) {
                console.error("Error updating cart via AJAX:", error);
                 $('#messageArea').html(`<div class='alert alert-danger alert-dismissible fade show'>Update failed: ${error.message}<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>`);
                 // Revert input value to previous valid state on error
                 input.val(previousQty);
                 updateTotals(); // Recalculate totals after revert
            } finally {
                 input.prop('disabled', false); // Re-enable input
                 input.siblings('.text-danger, .text-muted').show();
                 setTimeout(() => input.removeClass('is-invalid'), 1500);
                 setTimeout(() => { $('#messageArea .alert').fadeOut('slow'); }, 5000);
            }
        }

        $(document).ready(function() {
            // Store initial quantities
            $('.qty-input').each(function() {
                $(this).data('previous-qty', $(this).val());
            });

            // Initial calculation
            updateTotals();

            // Attach event listeners
            $('.cart-table').on('change', '.qty-input', function() {
                if(!$(this).prop('disabled')) { updateQuantity($(this).data('product-id'), this); }
            });
            $('.cart-table').on('input', '.qty-input', function() {
                this.value = this.value.replace(/[^0-9]/g, '');
            });

            // Auto-hide initial flash messages
            setTimeout(function() {
                $('#messageArea .alert').not('.ajax-alert').fadeOut('slow'); // Avoid hiding AJAX messages immediately
            }, 4000);
        });
    </script>

</body>
</html>
<?php
// Close connection
if ($pdo) { $pdo = null; }
?>