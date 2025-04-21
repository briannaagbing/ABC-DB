<?php

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "ABC_DB";

try {
    $conn = new PDO("mysql:host=$servername;dbname=$dbname", $username, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // TOTAL sales per DAY
    $dailySalesQuery = "
        SELECT DATE(o.Date) AS date, SUM(o.Quantity * p.Price) AS total_sales
        FROM OrderTable o
        JOIN ProductTable p ON o.Product_ID = p.Product_ID
        GROUP BY DATE(o.Date)
        ORDER BY DATE(o.Date) DESC
    ";
    $dailySalesStmt = $conn->prepare($dailySalesQuery);
    $dailySalesStmt->execute();
    $dailySales = $dailySalesStmt->fetchAll(PDO::FETCH_ASSOC);

    // TOTAL sales per WEEK
    $weeklySalesQuery = "
        SELECT YEARWEEK(o.Date) AS week, SUM(o.Quantity * p.Price) AS total_sales
        FROM OrderTable o
        JOIN ProductTable p ON o.Product_ID = p.Product_ID
        GROUP BY YEARWEEK(o.Date)
        ORDER BY YEARWEEK(o.Date) DESC
    ";
    $weeklySalesStmt = $conn->prepare($weeklySalesQuery);
    $weeklySalesStmt->execute();
    $weeklySales = $weeklySalesStmt->fetchAll(PDO::FETCH_ASSOC);

    // TOTAL sales per MONTH
    $monthlySalesQuery = "
        SELECT DATE_FORMAT(o.Date, '%Y-%m') AS month, SUM(o.Quantity * p.Price) AS total_sales
        FROM OrderTable o
        JOIN ProductTable p ON o.Product_ID = p.Product_ID
        GROUP BY month
        ORDER BY month DESC
    ";
    $monthlySalesStmt = $conn->prepare($monthlySalesQuery);
    $monthlySalesStmt->execute();
    $monthlySales = $monthlySalesStmt->fetchAll(PDO::FETCH_ASSOC);

    // TOTAL sales per YEAR
    $yearlySalesQuery = "
        SELECT YEAR(o.Date) AS year, SUM(o.Quantity * p.Price) AS total_sales
        FROM OrderTable o
        JOIN ProductTable p ON o.Product_ID = p.Product_ID
        GROUP BY year
        ORDER BY year DESC
    ";
    $yearlySalesStmt = $conn->prepare($yearlySalesQuery);
    $yearlySalesStmt->execute();
    $yearlySales = $yearlySalesStmt->fetchAll(PDO::FETCH_ASSOC);

    // Best Selling Items
    $bestSellingItemsQuery = "
        SELECT p.Product_name, SUM(o.Quantity) AS total_sold
        FROM OrderTable o
        JOIN ProductTable p ON o.Product_ID = p.Product_ID
        GROUP BY p.Product_name
        ORDER BY total_sold DESC
        LIMIT 10
    ";
    $bestSellingItemsStmt = $conn->prepare($bestSellingItemsQuery);
    $bestSellingItemsStmt->execute();
    $bestSellingItems = $bestSellingItemsStmt->fetchAll(PDO::FETCH_ASSOC);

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
    <title>Admin Reports</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    <link rel="stylesheet" href="css/pages.css">
</head>
<body>
    <h1>Sales Reports</h1>

    <h2>Total Sales per Day</h2>
    <table>
        <tr>
            <th>Date</th>
            <th>Total Sales</th>
        </tr>
        <?php foreach ($dailySales as $sale): ?>
            <tr>
                <td><?php echo htmlspecialchars($sale['date']); ?></td>
                <td><?php echo htmlspecialchars($sale['total_sales']); ?></td>
            </tr>
        <?php endforeach; ?>
    </table>

    <h2>Total Sales per Week</h2>
    <table>
        <tr>
            <th>Week</th>
            <th>Total Sales</th>
        </tr>
        <?php foreach ($weeklySales as $sale): ?>
            <tr>
                <td><?php echo htmlspecialchars($sale['week']); ?></td>
                <td><?php echo htmlspecialchars($sale['total_sales']); ?></td>
            </tr>
        <?php endforeach; ?>
    </table>

    <h2>Total Sales per Month</h2>
    <table>
        <tr>
            <th>Month</th>
            <th>Total Sales</th>
        </tr>
        <?php foreach ($monthlySales as $sale): ?>
            <tr>
                <td><?php echo htmlspecialchars($sale['month']); ?></td>
                <td><?php echo htmlspecialchars($sale['total_sales']); ?></td>
                </tr>
        <?php endforeach; ?>
    </table>

    <h2>Total Sales per Year</h2>
    <table>
        <tr>
            <th>Year</th>
            <th>Total Sales</th>
        </tr>
        <?php foreach ($yearlySales as $sale): ?>
            <tr>
                <td><?php echo htmlspecialchars($sale['year']); ?></td>
                <td><?php echo htmlspecialchars($sale['total_sales']); ?></td>
            </tr>
        <?php endforeach; ?>
    </table>

    <h2>Best Selling Items</h2>
    <table>
        <tr>
            <th>Product Name</th>
            <th>Total Sold</th>
        </tr>
        <?php foreach ($bestSellingItems as $item): ?>
            <tr>
                <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                <td><?php echo htmlspecialchars($item['total_sold']); ?></td>
            </tr>
        <?php endforeach; ?>
    </table>

</body>
</html>