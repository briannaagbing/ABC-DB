<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['product_id'], $_POST['quantity'])) {
    $productId = (int) $_POST['product_id'];
    $quantity = max(1, (int) $_POST['quantity']);

    $host = "localhost";
    $db = "ABC_DB";
    $user = "root";
    $pass = "";

    try {
        $pdo = new PDO("mysql:host=$host;dbname=$db", $user, $pass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $stmt = $pdo->prepare("UPDATE OrderTable SET Quantity = ? WHERE User_ID = ? AND Product_ID = ?");
        $stmt->execute([$quantity, $_SESSION['user_id'], $productId]);
        http_response_code(200);
    } catch (PDOException $e) {
        http_response_code(500);
        echo "Database error: " . $e->getMessage();
    }
} else {
    http_response_code(400);
    echo "Invalid request";
}
