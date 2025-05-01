<?php
session_start(); // Start session to access user ID and set flash messages

// 1. Check User Authentication
if (!isset($_SESSION['user_id'])) {
    // If not logged in, redirect to sign-in
    header("Location: signIn.php");
    exit();
}

// --- Configuration & DB Connection ---
$host = "localhost";
$db = "ABC_DB";
$user = "root";
$pass = "";
$pdo = null;

// --- Database Connection ---
try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

} catch (PDOException $e) {
    // If DB connection fails, set error and redirect back
    error_log("updateCart.php DB Connection Error: " . $e->getMessage());
    $_SESSION['flash_error'] = "Database error. Could not update cart.";
    header("Location: userCart.php");
    exit();
}

// --- Process Actions ---

$user_id = $_SESSION['user_id']; // Get user ID securely from session

// Handle DELETE item action
// This is triggered when a 'Remove' button (name="delete") is clicked
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])) {
    $productIdToDelete = $_POST['delete']; // Get the Product_ID from the button's value

    if (!empty($productIdToDelete)) {
        try {
            // Delete the specific product from the user's CartTable
            $stmt = $pdo->prepare("DELETE FROM CartTable WHERE User_ID = :user_id AND Product_ID = :product_id");
            $stmt->execute([
                ':user_id' => $user_id,
                ':product_id' => $productIdToDelete
            ]);

            // Check if any row was actually deleted
            if ($stmt->rowCount() > 0) {
                $_SESSION['flash_message'] = "Item successfully removed from your cart.";
            } else {
                // This might happen if the user clicked remove twice quickly, etc.
                $_SESSION['flash_warning'] = "Item was not found in your cart or already removed.";
            }

        } catch (PDOException $e) {
            error_log("Error deleting cart item for User ID $user_id, Product ID $productIdToDelete: " . $e->getMessage());
            $_SESSION['flash_error'] = "Error removing item from cart. Please try again.";
        }
    } else {
         $_SESSION['flash_error'] = "Invalid product specified for removal.";
    }

    // Redirect back to the cart page after processing
    header("Location: userCart.php");
    exit();

} else {
    // If the script is accessed without a valid POST action, just redirect back
    // Or handle other potential POST actions if needed in the future
    header("Location: userCart.php");
    exit();
}

// Close the PDO connection (optional as script exits, but good practice)
$pdo = null;

?>