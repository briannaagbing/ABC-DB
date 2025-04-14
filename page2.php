<?php
    $servername = "localhost";
    $username = "root";
    $password = "";
    $dbname = "abc_db";

    try {
        $conn = new PDO("mysql:host=$servername;dbname=$dbname", $username, $password);
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $stmt = $conn->prepare("SELECT pt.Product_ID, pt.Category_ID, pt.Product_name, pt.Price, i.Img_1, i.Img_2, i.Img_3, i.Img_4

            FROM ProductTable pt
            LEFT JOIN ImageTable i ON pt.Product_ID = i.Product_ID");

        $stmt->execute();
        $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        die("<div class='alert alert-danger' role='alert'>Connection failed: " . $e->getMessage() . "</div>");
    }
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ABC|DB - Digital Cameras </title>
    <style>
        body {
            font-family: Arial, sans-serif;

            font-family: 'San Francisco Pro', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;

        }

        header {
            width: 100%;
            padding: 30px 0;
            background-color: #5f6c5a;
            color: white;
            text-align: center;
        }

        .sidenav {

            height: 100%;
            width: 180px;
            position: fixed;
            top: 0;
            left: -150px;
            background-color: #5f6c5a;
            padding-top: 50px;
            font-family: 'San Francisco Pro', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;

            transition: left 0.3s ease;
            overflow-x: hidden;
            padding: 10px;
        }
        .sidenav:hover {
        left: 0;
        }
        .sidenav a {
            padding: 10px 15px;
            text-decoration: none;
            font-size: 18px;
            color: white;
            display: block;
        }
        .sidenav a:hover {
            background-color: #575757;
        }

        footer {
            background-color: #5f6c5a;
            color: white;
            text-align: center;
            padding: 3cappx 0;
            position: fixed;
            bottom: 0;
            width: 100%;
        }

        .main {
            margin-left: 210px;
            padding: 20px;
        }

        .divbutton{
            position: absolute; 
            top: 120px; 
            right: 20px; 
            padding: 10px; 
            border: 1px solid #ccc; 
            box-shadow: 2px 2px 5px rgba(0, 0, 0, 0.2); 
            border-radius: 5px; 
            background-color: #f9f9f9;
            font-family: 'San Francisco Pro', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;

        }

        .button1{
            margin: 5px; 
            padding: 10px 15px; 
            font-size: 16px; 
            cursor: pointer; 
            background-color: #4CAF50; 
            color: white; 
            border: none; 
            border-radius: 3px;
            font-family: 'San Francisco Pro', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;

        }
        .button2{
            margin: 5px; 
            padding: 10px 15px; 
            font-size: 16px; 
            cursor: pointer; 
            background-color: #008CBA; 
            color: white; 
            border: none; 
            border-radius: 3px;
            font-family: 'San Francisco Pro', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;

        }

        .logo{
            width: 150px; 
            margin: 0 auto; 
            display: block; 
            padding-bottom: 20px;
        }

        .container { 
            display: flex; 
            flex-wrap: wrap; 
            gap: 40px;
            padding: 20px; 
            justify-content: flex-start; 
        }

        .card { 
            border: 9px solid #ddd; 
            padding: 20px; 
            border-radius: 10px; 
            width: calc(33.33% - 20px);  
            box-sizing: border-box; 
        }

        .card img { width: 100%; height: auto; }
        .card h3 { margin-top: 10px; }
        .card ul { padding-left: 20px; }
        .price { font-weight: bold; color: #d9534f; }

    </style>
</head>

        <?php
        $dynamicProducts = [];
        foreach ($products as $row) {
            $dynamicProducts[] = [
                'name' => $row['Product_name'],
                'image' => $row['Img_1'], // You can extend this to a gallery view later
                'description' => [
                    'Category ID: ' . $row['Category_ID'],
                    'More details can be added here...'
                ],
                'price' => '₱' . number_format($row['Price'], 2)
            ];
        }
        $products = $dynamicProducts;
        ?>


<body>
    <header>
    </header>

    <div class="sidenav">
        <img src="pics/whitelogo.png" alt="Logo" class="logo"><br>
        <?php
        $categories = [
            "Action Camera" => "page1.php",
            "Digital Camera" => "page2.php",
            "Film Camera" => "page3.php",
            "Professional Camera" => "page4.php",
            "Studio and Broadcast" => "page5.php",
            "Accessories" => "page6.php"
        ];

        foreach ($categories as $name => $link) {
            echo "<a href='$link'>$name</a>";
        }
        ?>
    </div>

    <div class="container">
        <?php foreach ($products as $product): ?>
            <div class="card">
                <img src="pics/<?= $product['image']; ?>" alt="<?= $product['name']; ?>">
                <h3><?= $product['name']; ?></h3>
                <ul>
                    <?php foreach ($product['description'] as $desc): ?>
                        <li><?= $desc; ?></li>
                    <?php endforeach; ?>
                </ul>
                <p class="price">RRP <?= $product['price']; ?></p>
            </div>
        <?php endforeach; ?>
    </div>

    <footer>
        <p>&copy; 2025 ABC|DB. All rights reserved.</p>
    </footer>
</body>

</html>