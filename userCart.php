<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: signIn.php");
    exit();
}

$host = "localhost";
$db = "ABC_DB";
$user = "root";
$pass = "";

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $stmt = $pdo->prepare("SELECT o.Product_ID, p.Product_name, p.Price, o.Quantity
                           FROM OrderTable o
                           JOIN ProductTable p ON o.Product_ID = p.Product_ID
                           WHERE o.User_ID = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $cartItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Database error: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Your Cart</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <script>
    function updateTotals() {
        let total = 0;
        document.querySelectorAll("tr[data-product]").forEach(row => {
            const price = parseFloat(row.dataset.price);
            const qtyInput = row.querySelector(".qty-input");
            const qty = parseInt(qtyInput.value) || 1;
            const subtotal = price * qty;
            row.querySelector(".subtotal").textContent = subtotal.toFixed(2);
            total += subtotal;
        });
        document.getElementById("grandTotal").textContent = total.toFixed(2);
    }

    async function updateQuantity(productId, input) {
        const qty = input.value;
        if (qty < 1) {
            input.value = 1;
        }
        updateTotals();
        const formData = new FormData();
        formData.append("product_id", productId);
        formData.append("quantity", qty);

        await fetch("updateCartAjax.php", {
            method: "POST",
            body: formData
        });
    }

    document.addEventListener("DOMContentLoaded", () => {
        document.querySelectorAll(".qty-input").forEach(input => {
            input.addEventListener("change", function () {
                updateQuantity(this.dataset.productId, this);
            });
        });
        updateTotals();
    });
    </script>
</head>
<body class="bg-light">
<div class="container mt-5">
    <h2 class="mb-4">Your Shopping Cart</h2>
    <?php if (empty($cartItems)): ?>
        <div class="alert alert-warning">Your cart is empty.</div>
    <?php else: ?>
        <form method="POST" action="updateCart.php">
            <table class="table table-striped">
                <thead class="table-dark">
                    <tr>
                        <th>Product Name</th>
                        <th>Price (₱)</th>
                        <th>Quantity</th>
                        <th>Total (₱)</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($cartItems as $item): ?>
                        <tr data-product="<?= $item['Product_ID'] ?>" data-price="<?= $item['Price'] ?>">
                            <td><?= htmlspecialchars($item['Product_name']) ?></td>
                            <td>₱<?= number_format($item['Price'], 2) ?></td>
                            <td>
                                <input type="number" class="form-control qty-input" min="1" style="width:80px"
                                    data-product-id="<?= $item['Product_ID'] ?>" value="<?= $item['Quantity'] ?>">
                            </td>
                            <td>₱<span class="subtotal"><?= number_format($item['Price'] * $item['Quantity'], 2) ?></span></td>
                            <td>
                                <button name="delete" value="<?= $item['Product_ID'] ?>" class="btn btn-danger btn-sm">Remove</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="table-secondary">
                        <td colspan="3" class="text-end"><strong>Grand Total:</strong></td>
                        <td><strong>₱<span id="grandTotal"><?= number_format(array_sum(array_map(fn($item) => $item['Price'] * $item['Quantity'], $cartItems)), 2) ?></span></strong></td>
                        <td></td>
                    </tr>
                </tbody>

            </table>
            <div class="d-flex justify-content-between">
                <a onclick="history.back()" class="btn btn-outline-primary">Continue Shopping</a>
                <a href="checkout.php" class="btn btn-primary">Checkout</a>
            </div>
        </form>
    <?php endif; ?>
</div>
<script>
    function formatCurrency(num) {
    return Number(num).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function updateTotals() {
    let total = 0;
    document.querySelectorAll("tr[data-product]").forEach(row => {
        const price = parseFloat(row.dataset.price);
        const qtyInput = row.querySelector(".qty-input");
        const qty = parseInt(qtyInput.value) || 1;
        const subtotal = price * qty;
        row.querySelector(".subtotal").textContent = formatCurrency(subtotal);
        total += subtotal;
    });
    document.getElementById("grandTotal").textContent = formatCurrency(total);
}

</script>
</body>
</html>
