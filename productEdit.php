<?php
// Establish the connection using PDO
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "ABC_DB";

try {
    $conn = new PDO("mysql:host=$servername;dbname=$dbname", $username, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Get product details based on Product_ID
    if (isset($_GET['Product_ID'])) {
        $product_id = $_GET['Product_ID'];

        $stmt = $conn->prepare("SELECT * FROM ProductTable WHERE Product_ID = ?");
        $stmt->execute([$product_id]);
        $product = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // Handle form submission to update product
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        $Product_ID = $_POST['Product_ID'];
        $Product_name = $_POST['Product_name'];
        $Price = $_POST['Price'];
        $Stock = $_POST['Stock'];
        $Category_ID = $_POST['Category_ID'];

        // Update the product in the database
        $stmt_update = $conn->prepare("UPDATE ProductTable SET Product_name = ?, Price = ?, Stock = ?, Category_ID = ? WHERE Product_ID = ?");
        $stmt_update->execute([$Product_name, $Price, $Stock, $Category_ID, $Product_ID]);

        // Redirect to product list page
        header("Location: adminProduct.php");
        exit();
    }

} catch (PDOException $e) {
    die("<div class='alert alert-danger' role='alert'>Connection failed: " . $e->getMessage() . "</div>");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Product</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <h2>Edit Product</h2>

        <form method="POST">
            <input type="hidden" name="Product_ID" value="<?= htmlspecialchars($product['Product_ID']) ?>">
            
            <div class="mb-3">
                <label for="Product_name" class="form-label">Product Name</label>
                <input type="text" class="form-control" id="Product_name" name="Product_name" value="<?= htmlspecialchars($product['Product_name']) ?>" required>
            </div>

            <div class="mb-3">
                <label for="Price" class="form-label">Price</label>
                <input type="number" class="form-control" id="Price" name="Price" value="<?= htmlspecialchars($product['Price']) ?>" required>
            </div>

            <div class="mb-3">
                <label for="Stock" class="form-label">Stock</label>
                <input type="number" class="form-control" id="Stock" name="Stock" value="<?= htmlspecialchars($product['Stock']) ?>" required>
            </div>

            <div class="mb-3">
                <label for="Category_ID" class="form-label">Category</label>
                <select class="form-select" id="Category_ID" name="Category_ID" required>
                    <!-- Populate categories -->
                    <?php
                    $stmt_categories = $conn->prepare("SELECT * FROM CategoryTable");
                    $stmt_categories->execute();
                    $categories = $stmt_categories->fetchAll(PDO::FETCH_ASSOC);

                    foreach ($categories as $category):
                    ?>
                        <option value="<?= $category['Category_ID'] ?>" <?= $category['Category_ID'] == $product['Category_ID'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($category['Category_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <button type="submit" class="btn btn-primary">Save Changes</button>
        </form>

        <a href="adminProduct.php" class="btn btn-secondary mt-3">Back to Product List</a>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

<?php
// Close the PDO connection
$conn = null;
?>
