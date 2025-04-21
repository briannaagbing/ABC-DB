<?php

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "ABC_DB";

try {
    $conn = new PDO("mysql:host=$servername;dbname=$dbname", $username, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Prepare and execute the SQL query to fetch products
    $stmt = $conn->prepare("
        SELECT 
            ProductTable.Product_ID, 
            ProductTable.Product_name, 
            ProductTable.Price, 
            CategoryTable.Category_name 
        FROM ProductTable
        LEFT JOIN CategoryTable ON ProductTable.Category_ID = CategoryTable.Category_ID
    ");
    $stmt->execute();
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("<div class='alert alert-danger' role='alert'>Connection failed: " . $e->getMessage() . "</div>");
}

// Handle product deletion
if (isset($_GET['delete_id'])) {
    $delete_id = $_GET['delete_id'];

    try {
        $stmt_product = $conn->prepare("DELETE FROM ProductTable WHERE Product_ID = ?");
        $stmt_product->execute([$delete_id]);

        header("Location: adminProductInventory.php");
        exit();
    } catch (PDOException $e) {
        die("<div class='alert alert-danger' role='alert'>Error deleting product: " . $e->getMessage() . "</div>");
    }
}

// Close the connection
$conn = null;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Product Inventory</title>
</head>
<body>
    <div class="container mt-5">
        <h2 class="text-center mb-4">Product Inventory</h2>

        <a href="adminHome.php" class="btn btn-secondary mb-3">Back to Dashboard</a>

        <div class="table-responsive">
            <table id="productTable" class="table table-striped table-bordered">
                <thead class="table-dark">
                    <tr>
                        <th>Product ID</th>
                        <th>Product Name</th>
                        <th>Price</th>
                        <th>Stock</th>
                        <th>Category</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($products as $product): ?>
                        <tr>
                            <td><?= htmlspecialchars($product['Product_ID']) ?></td>
                            <td><?= htmlspecialchars($product['Product_name']) ?></td>
                            <td><?= htmlspecialchars($product['Price']) ?></td>
                            <td><?= htmlspecialchars($product['Stock']) ?></td>
                            <td><?= htmlspecialchars($product['Category_name']) ?></td>
                            <td>
                                <a href="productEdit.php?Product_ID=<?= $product['Product_ID'] ?>" class="btn btn-warning btn-sm">Edit</a>
                                <a href="?delete_id=<?= $product['Product_ID'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Are you sure you want to delete this product?')">Delete</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

    <script>
        $(document).ready(function() {
            $('#productTable').DataTable();
        });
    </script>
</body>
</html>