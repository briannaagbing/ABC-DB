<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(["success" => false, "message" => "You must be logged in to add to cart."]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId = $_SESSION['user_id'];
    $productId = $_POST['product_id'];
    $quantity = $_POST['quantity'] ?? 1;

    $host = "localhost";
    $db = "ABC_DB";
    $user = "root";
    $pass = "";

    try {
        $pdo = new PDO("mysql:host=$host;dbname=$db", $user, $pass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $checkSql = "SELECT * FROM OrderTable WHERE User_ID = ? AND Product_ID = ?";
        $checkStmt = $pdo->prepare($checkSql);
        $checkStmt->execute([$userId, $productId]);

        if ($checkStmt->rowCount() > 0) {
            $updateSql = "UPDATE OrderTable SET Quantity = Quantity + ? WHERE User_ID = ? AND Product_ID = ?";
            $stmt = $pdo->prepare($updateSql);
            $stmt->execute([$quantity, $userId, $productId]);
        } else {
            $orderId = rand(10000, 99999);
            $date = date('Y-m-d');
            $insertSql = "INSERT INTO OrderTable (Order_ID, User_ID, Product_ID, Quantity, Date) VALUES (?, ?, ?, ?, ?)";
            $stmt = $pdo->prepare($insertSql);
            $stmt->execute([$orderId, $userId, $productId, $quantity, $date]);
        }

        echo json_encode(["success" => true, "message" => "Product added to cart!"]);
    } catch (PDOException $e) {
        echo json_encode(["success" => false, "message" => "DB Error: " . $e->getMessage()]);
    }
}
?>
