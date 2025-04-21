<?php

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "ABC_DB";

try {
    $conn = new PDO("mysql:host=$servername;dbname=$dbname", $username, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $stmt = $conn->prepare("
        SELECT 
            OrderTable.Order_ID, 
            UserTable.User_ID, 
            CONCAT(UserTable.First_name, ' ', UserTable.Last_name) AS Customer_Name, 
            OrderTable.Quantity, 
            OrderTable.Date AS order_date, 
            ProductTable.Product_ID, 
            ProductTable.Product_name
        FROM OrderTable
        JOIN UserTable ON OrderTable.User_ID = UserTable.User_ID
        JOIN ProductTable ON OrderTable.Product_ID = ProductTable.Product_ID
        ORDER BY OrderTable.Date DESC
    ");
    $stmt->execute();
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("<div class='alert alert-danger' role='alert'>Connection failed: " . $e->getMessage() . "</div>");
}

$conn = null;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Track Progress of Orders</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link rel="stylesheet" href="css/pages.css">
</head>
<body>
    <div class="container mt-5">
        <h2>Track Progress of Orders</h2>
        <table id="orderTable" class="table table-striped">
            <thead>
                <tr>
                    <th>Order ID</th>
                    <th>Customer Name</th>
                    <th>Product Name</th> 
                    <th>Quantity</th> 
                    <th>Order Status</th>
                    <th>Order Date</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($orders as $order): ?>
                    <tr>
                        <td><?= htmlspecialchars($order['Order_ID']) ?></td> 
                        <td><?= htmlspecialchars($order['Customer_Name']) ?></td> 
                        <td><?= htmlspecialchars($order['Product_Name']) ?></td>
                        <td><?= htmlspecialchars($order['Quantity']) ?></td> 
                        <td><?= htmlspecialchars($order['order_status']) ?></td>
                        <td><?= htmlspecialchars($order['order_date']) ?></td>
                        <td>
                            <a href="orderDetails.php?order_id=<?= $order['Order_ID'] ?>" class="btn btn-info btn-sm">View Details</a>
                            <a href="updateOrderStatus.php?order_id=<?= $order['Order_ID'] ?>" class="btn btn-warning btn-sm">Update Status</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

    <script>
        $(document).ready(function() {
            $('#orderTable').DataTable();
        });
    </script>
</body>
</html>