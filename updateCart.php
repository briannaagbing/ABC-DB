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

    $userId = $_SESSION['user_id'];

    // DELETE item
    if (isset($_POST['delete'])) {
        $productId = $_POST['delete'];
        $stmt = $pdo->prepare("DELETE FROM OrderTable WHERE User_ID = ? AND Product_ID = ?");
        $stmt->execute([$userId, $productId]);
    }

    // UPDATE quantities
    if (isset($_POST['update']) && isset($_POST['quantities']) && is_array($_POST['quantities'])) {
        foreach ($_POST['quantities'] as $productId => $qty) {
            $qty = max(1, (int)$qty); // minimum quantity of 1
            $stmt = $pdo->prepare("UPDATE OrderTable SET Quantity = ? WHERE User_ID = ? AND Product_ID = ?");
            $stmt->execute([$qty, $userId, $productId]);
        }
    }

    header("Location: userCart.php");
    exit();

} catch (PDOException $e) {
    die("Database error: " . $e->getMessage());
}
