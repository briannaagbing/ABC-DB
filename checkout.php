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

$totalAmount = 0.00;
$message = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $userId = $_SESSION['user_id'];

    // GET items of user from cart
    $stmt = $pdo->prepare("SELECT Product_ID, Quantity FROM OrderTable WHERE User_ID = ?");
    $stmt->execute([$userId]);
    $cartItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // TOTAL amount of items
    foreach ($cartItems as $item) {
        
        $productId = $item['Product_ID'];
        $quantity = $item['Quantity']; 

        // PRODUCT PRICE
        $productStmt = $pdo->prepare("SELECT Price FROM Products WHERE Product_ID = ?");
        $productStmt->execute([$productId]);
        $product = $productStmt->fetch(PDO::FETCH_ASSOC);

        if ($product) {
            $totalAmount += $product['Price'] * $quantity;
        }
    }

    // has it been submitted?
    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        
        // validating form data
        $name = htmlspecialchars(trim($_POST['name']));
        $address = htmlspecialchars(trim($_POST['address']));
        $city = htmlspecialchars(trim($_POST['city']));
        $state = htmlspecialchars(trim($_POST['state']));
        $zip = htmlspecialchars(trim($_POST['zip']));
        $country = htmlspecialchars(trim($_POST['country']));
        $paymentMethod = htmlspecialchars(trim($_POST['payment-method']));

        // success message
        $message = "Thank you, $name! Your order has been placed successfully.";
    }
} catch (PDOException $e) {
    die("Database error: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout</title>
    <link rel="icon" type="image/png" href="pics/whitelogo.png">
    
</head>
<body